<?php

namespace Pterodactyl\Services\Nodexa;

use Carbon\Carbon;
use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\Servers\SuspensionService;
use Pterodactyl\Services\Servers\BuildModificationService;

/**
 * Marks an invoice as paid and runs everything that has to follow: pending
 * add-ons are applied, a suspended server is reactivated, CFX EUP keys are
 * reactivated and Flax VPS services are provisioned or extended.
 *
 * Used by the admin "mark paid" action, Wallet payments and Stripe payments,
 * so every payment path behaves the same. Safe to call twice: only the first
 * call moves the invoice from unpaid/overdue to paid.
 */
class InvoicePaymentService
{
    public function __construct(
        private NodexaEventService $events,
        private BuildModificationService $builds,
        private SuspensionService $suspension,
        private CfxEupService $cfxEup,
        private FlaxResellerService $flaxReseller,
    ) {
    }

    /**
     * @return array{paid: bool, already_paid: bool, warning: ?string}
     *
     * @throws RuntimeException when the invoice can't be paid
     */
    public function markPaid(int $invoiceId, string $method, ?string $reference = null): array
    {
        $row = DB::table('nodexa_invoices')->where('id', $invoiceId)->first();
        if (!$row) {
            throw new RuntimeException('Fakturaen blev ikke fundet.');
        }

        if ($row->status === 'paid') {
            return ['paid' => true, 'already_paid' => true, 'warning' => null];
        }

        if (!in_array($row->status, ['unpaid', 'overdue'], true)) {
            throw new RuntimeException('Kun ubetalte eller forfaldne fakturaer kan betales.');
        }

        $vat = InvoiceSettings::invoiceVat((object) ['total' => $row->total, 'late_fee' => $row->late_fee ?? 0]);
        $updated = DB::table('nodexa_invoices')->where('id', $invoiceId)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->update([
                'vat_rate' => $vat['rate'] ?? null,
                'vat_amount' => $vat['vat'] ?? null,
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $method,
                'payment_reference' => $reference !== null && trim($reference) !== '' ? trim($reference) : null,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            // Another request paid it in the meantime.
            $current = DB::table('nodexa_invoices')->where('id', $invoiceId)->value('status');
            if ($current === 'paid') {
                return ['paid' => true, 'already_paid' => true, 'warning' => null];
            }

            throw new RuntimeException('Fakturaens status er ændret. Genindlæs siden og kontrollér fakturaen.');
        }

        $this->activateAddons($invoiceId);
        $warning = $this->reactivateSubscription($row, $invoiceId);
        try {
            $warning = app(QuoteService::class)->applyPaidInvoice($invoiceId) ?? $warning;
        } catch (\Throwable $exception) {
            report($exception);
        }
        try {
            app(DomainService::class)->applyPaidInvoice($invoiceId);
        } catch (\Throwable $exception) {
            report($exception);
        }

        $this->events->notify($row->user_id, 'Faktura betalt', 'Faktura ' . $row->number . ' er registreret som betalt.', 'billing', '/client/invoices/' . $invoiceId);
        $this->events->emit('invoice.paid', ['invoice_id' => $invoiceId, 'number' => $row->number, 'method' => $method], $row->user_id);
        app(InvoiceMailService::class)->paid($invoiceId);

        return ['paid' => true, 'already_paid' => false, 'warning' => $warning];
    }

    private function activateAddons(int $invoiceId): void
    {
        $pendingAddons = DB::table('nodexa_service_addons')->where('invoice_id', $invoiceId)->where('status', 'pending')->get();

        foreach ($pendingAddons as $serviceAddon) {
            $addon = DB::table('nodexa_store_addons')->where('id', $serviceAddon->addon_id)->first();
            $server = Server::query()->find($serviceAddon->server_id);

            if (!$addon || !$server) {
                continue;
            }

            $this->builds->handle($server, [
                'memory' => $server->memory + (int) $addon->memory_delta,
                'swap' => $server->swap,
                'io' => $server->io,
                'cpu' => $server->cpu + (int) $addon->cpu_delta,
                'threads' => $server->threads,
                'disk' => $server->disk + (int) $addon->disk_delta,
                'allocation_id' => $server->allocation_id,
                'database_limit' => $server->database_limit,
                'allocation_limit' => $server->allocation_limit,
                'backup_limit' => $server->backup_limit + (int) $addon->backup_delta,
                'oom_disabled' => $server->oom_disabled,
            ]);

            DB::table('nodexa_service_addons')->where('id', $serviceAddon->id)->update([
                'status' => 'active',
                'started_at' => now(),
                'updated_at' => now(),
            ]);

            $subscription = DB::table('nodexa_subscriptions')
                ->where('server_id', $server->id)
                ->where('status', 'active')
                ->orderByDesc('id')
                ->first();

            if ($subscription) {
                DB::table('nodexa_subscriptions')->where('id', $subscription->id)->update([
                    'amount' => (float) $subscription->amount + (float) $addon->price_monthly,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /** Returns a warning when the follow-up action failed (the payment stands). */
    private function reactivateSubscription(object $row, int $invoiceId): ?string
    {
        if (!$row->subscription_id) {
            return null;
        }

        $subscription = DB::table('nodexa_subscriptions')->where('id', $row->subscription_id)->first();
        if (!$subscription) {
            return null;
        }

        $hasOverdue = DB::table('nodexa_invoices')
            ->where('subscription_id', $subscription->id)
            ->where('status', 'overdue')
            ->where('id', '!=', $invoiceId)
            ->exists();

        if ($subscription->server_id) {
            $server = Server::query()->find($subscription->server_id);

            $canReactivate = in_array($subscription->status, ['active', 'cancel_pending'], true)
                && ($subscription->status !== 'cancel_pending'
                    || ($subscription->cancel_at && Carbon::parse($subscription->cancel_at)->isFuture()));

            if ($server && $server->isSuspended() && !$hasOverdue && $canReactivate) {
                try {
                    $this->suspension->toggle($server, SuspensionService::ACTION_UNSUSPEND);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }

        if (($subscription->service_type ?? null) === 'cfx_eup' && !$hasOverdue) {
            try {
                $this->cfxEup->activateInvoice($invoiceId);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        if (($subscription->service_type ?? null) === 'flax_vps') {
            try {
                // FlaxResellerService is idempotent per invoice. The first paid
                // invoice provisions the VPS; recurring invoices extend it.
                $this->flaxReseller->activateInvoice($invoiceId);
            } catch (\Throwable $exception) {
                report($exception);

                return 'Fakturaen er registreret som betalt, men Flax VPS-handlingen fejlede: ' . $exception->getMessage();
            }
        }

        return null;
    }
}
