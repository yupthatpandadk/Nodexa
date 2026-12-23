<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Backups\DeleteBackupService;
use Pterodactyl\Services\Backups\InitiateBackupService;
use Pterodactyl\Services\Servers\SuspensionService;

class NodexaAutomationService
{
    public function __construct(
        private InitiateBackupService $backups,
        private DeleteBackupService $deleteBackups,
        private SuspensionService $suspension,
        private NodexaEventService $events,
        private CfxEupService $cfxEup,
        private FlaxResellerService $flaxReseller,
        private SubscriptionCancellationService $cancellations,
    ) {
    }

    public function run(): array
    {
        $health = $this->runHealthChecks();
        $backups = $this->runBackupPolicies();
        // Process period-end cancellations before any new renewal invoices.
        $cancelled = Schema::hasTable('nodexa_subscriptions')
            ? $this->cancellations->processDue() : 0;
        $billing = $this->runBilling();
        $flax = Schema::hasTable('nodexa_flax_services') ? $this->flaxReseller->syncStaleServices() : 0;
        if (Schema::hasColumn('nodexa_quotes', 'product_type')) {
            app(QuoteService::class)->retryPaidEupQuotes();
        }
        $quotes = Schema::hasTable('nodexa_quotes') ? app(QuoteService::class)->expire() : 0;
        $this->pruneEmailLog();
        Currencies::dailyUpdate();
        try {
            app(DomainService::class)->runRenewals();
        } catch (\Throwable $exception) {
            report($exception);
        }
        try {
            app(Addons\RestartScheduleService::class)->realign();
            app(Addons\DailyBackupService::class)->realign();
        } catch (\Throwable $exception) {
            report($exception);
        }
        try {
            app(RegistrarService::class)->processPending();
        } catch (\Throwable $exception) {
            report($exception);
        }

        return compact('health', 'backups', 'billing', 'flax', 'cancelled', 'quotes');
    }

    /** Email history is kept for NODEXA_EMAIL_LOG_DAYS days (default 365). */
    private function pruneEmailLog(): void
    {
        $days = (int) config('nodexa.email_log_days', 365);
        if ($days > 0 && Schema::hasTable('nodexa_email_logs')) {
            DB::table('nodexa_email_logs')->where('sent_at', '<', now()->subDays($days))->limit(1000)->delete();
        }
    }

    public function runHealthChecks(): int
    {
        $count = 0;

        foreach (Node::query()->orderBy('id')->get() as $node) {
            $started = microtime(true);
            $errno = 0;
            $error = '';

            $socket = @fsockopen($node->fqdn, $node->daemonListen, $errno, $error, 2.0);
            $latency = (int) round((microtime(true) - $started) * 1000);
            $status = $socket ? 'online' : 'offline';

            if (is_resource($socket)) {
                fclose($socket);
            }

            $previous = DB::table('nodexa_health_checks')->where('node_id', $node->id)->orderByDesc('checked_at')->value('status');
            if ($previous !== null && $previous !== $status) {
                \Pterodactyl\Services\Nodexa\Discord\DiscordNotifier::nodeStatus($node->name, $status, $status === 'online' ? null : ($error ?: null));
            }

            DB::table('nodexa_health_checks')->insert([
                'node_id' => $node->id,
                'status' => $status,
                'latency_ms' => $latency,
                'message' => $status === 'online' ? null : substr($error ?: ('Connection error ' . $errno), 0, 1000),
                'checked_at' => now(),
            ]);

            DB::table('nodexa_health_checks')
                ->where('node_id', $node->id)
                ->where('checked_at', '<', now()->subDays(30))
                ->delete();

            $count++;
        }

        // The status page component is updated every minute by StatusMonitor
        // (nodexa:status:check); only components set to manual are left alone.
        if (DB::table('nodexa_status_components')->where('slug', 'game-nodes')->where('auto', false)->exists() === false
            && !DB::table('nodexa_status_components')->where('check_type', 'nodes')->where('auto', true)->exists()) {
            $latest = DB::table('nodexa_health_checks as h')
                ->joinSub(
                    DB::table('nodexa_health_checks')->selectRaw('node_id, MAX(checked_at) as checked_at')->groupBy('node_id'),
                    'latest',
                    fn ($join) => $join->on('h.node_id', '=', 'latest.node_id')->on('h.checked_at', '=', 'latest.checked_at')
                )
                ->pluck('h.status');
            if ($latest->isNotEmpty()) {
                $offline = $latest->filter(fn ($status) => $status !== 'online')->count();
                DB::table('nodexa_status_components')->where('slug', 'game-nodes')->update([
                    'status' => $offline === 0 ? 'operational' : ($offline === $latest->count() ? 'major_outage' : 'degraded'),
                    'updated_at' => now(),
                ]);
            }
        }

        return $count;
    }

    public function runBackupPolicies(): int
    {
        $policies = DB::table('nodexa_backup_policies')
            ->where('enabled', true)
            ->where(function ($query) {
                $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', now());
            })
            ->get();

        $count = 0;

        foreach ($policies as $policy) {
            $server = Server::query()->find($policy->server_id);

            if (!$server || $server->owner_id !== $policy->user_id) {
                DB::table('nodexa_backup_policies')->where('id', $policy->id)->update([
                    'last_status' => 'failed',
                    'last_error' => 'Server not found or ownership changed.',
                    'next_run_at' => now()->addHours(max(1, (int) $policy->frequency_hours)),
                    'updated_at' => now(),
                ]);
                continue;
            }

            try {
                $retention = max(1, min((int) $policy->retention_count, max(1, $server->backup_limit)));
                $existing = $server->backups()
                    ->where('is_successful', true)
                    ->where('is_locked', false)
                    ->orderByDesc('created_at')
                    ->get();

                foreach ($existing->slice(max(0, $retention - 1)) as $oldBackup) {
                    try {
                        $this->deleteBackups->handle($oldBackup);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }

                $backup = $this->backups->handle(
                    $server,
                    trim((string) $policy->name_prefix) . ' ' . now()->format('Y-m-d H:i'),
                    true
                );

                DB::table('nodexa_backup_policies')->where('id', $policy->id)->update([
                    'last_run_at' => now(),
                    'last_status' => 'started',
                    'last_error' => null,
                    'next_run_at' => now()->addHours(max(1, (int) $policy->frequency_hours)),
                    'updated_at' => now(),
                ]);

                $this->events->notify(
                    $policy->user_id,
                    'Automatisk backup startet',
                    'Backup af ' . $server->name . ' er startet.',
                    'backup',
                    '/server/' . $server->uuidShort . '/backups',
                    ['backup_uuid' => $backup->uuid]
                );

                $count++;
            } catch (\Throwable $exception) {
                report($exception);
                DB::table('nodexa_backup_policies')->where('id', $policy->id)->update([
                    'last_run_at' => now(),
                    'last_status' => 'failed',
                    'last_error' => substr($exception->getMessage(), 0, 2000),
                    'next_run_at' => now()->addHours(max(1, (int) $policy->frequency_hours)),
                    'updated_at' => now(),
                ]);
            }
        }

        return $count;
    }

    public function runBilling(): int
    {
        $created = 0;

        // Adopt existing paid/active Storefront orders into recurring billing.
        if (Schema::hasTable('nodexa_store_orders')) {
            $orders = DB::table('nodexa_store_orders')
                ->whereIn('status', ['paid', 'active'])
                ->whereNotNull('server_id')
                ->get();

            foreach ($orders as $order) {
                $exists = DB::table('nodexa_subscriptions')->where('order_id', $order->id)->exists();
                if (!$exists) {
                    DB::table('nodexa_subscriptions')->insert([
                        'user_id' => $order->user_id,
                        'server_id' => $order->server_id,
                        'order_id' => $order->id,
                        'status' => 'active',
                        'amount' => $order->amount,
                        'currency' => $order->currency ?: 'DKK',
                        'interval' => 'monthly',
                        'next_invoice_at' => now()->addMonth(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // Limited free periods that are over get their normal price back first,
        // so they are invoiced in this same run.
        try {
            app(ServerBillingService::class)->endFreePeriods();
        } catch (\Throwable $exception) {
            report($exception);
        }

        $subscriptions = DB::table('nodexa_subscriptions')
            ->where('status', 'active')
            ->whereNotNull('next_invoice_at')
            ->where('next_invoice_at', '<=', now())
            ->get();

        foreach ($subscriptions as $candidate) {
            // Lock the same subscription row that customer cancellation uses.
            // Billing and cancellation therefore cannot race or invoice after
            // a successful cancellation request.
            $issued = DB::transaction(function () use ($candidate) {
                $subscription = DB::table('nodexa_subscriptions')
                    ->where('id', $candidate->id)->lockForUpdate()->first();
                if (!$subscription || $subscription->status !== 'active'
                    || !$subscription->next_invoice_at || $subscription->next_invoice_at > now()
                    || $subscription->cancel_at || !empty($subscription->free)
                ) {
                    return null;
                }

            $number = 'NX-' . now()->format('Ym') . '-' . strtoupper(Str::random(8));
            $description = CustomerBranding::label($subscription->description ?? null, 'Nodexa hosting subscription');

            $subtotal = round((float) $subscription->amount, 2);

            $saleMonthsTotal = max(0, (int) ($subscription->sale_months_total ?? 0));
            $saleMonthsUsed = max(0, (int) ($subscription->sale_months_used ?? 0));
            $saleDiscount = 0.0;

            if ($saleMonthsTotal > 0 && $saleMonthsUsed < $saleMonthsTotal) {
                $saleDiscount = min(
                    $subtotal,
                    max(0.0, round((float) ($subscription->sale_discount_amount ?? 0), 2))
                );
            }

            $afterSale = max(0.0, round($subtotal - $saleDiscount, 2));

            $discountMonthsTotal = max(0, (int) ($subscription->discount_months_total ?? 0));
            $discountMonthsUsed = max(0, (int) ($subscription->discount_months_used ?? 0));
            $couponDiscount = 0.0;

            if (
                !empty($subscription->discount_code)
                && $discountMonthsTotal > 0
                && $discountMonthsUsed < $discountMonthsTotal
            ) {
                if (($subscription->discount_type ?? null) === 'percent') {
                    $percent = max(0.0, min(100.0, (float) ($subscription->discount_value ?? 0)));
                    $couponDiscount = round($afterSale * ($percent / 100), 2);
                } else {
                    $couponDiscount = max(0.0, round((float) ($subscription->discount_amount ?? 0), 2));
                }

                $couponDiscount = min($afterSale, $couponDiscount);
            }

            $discount = round($saleDiscount + $couponDiscount, 2);
            $total = max(0.0, round($subtotal - $discount, 2));

            $saleMonthNumber = $saleDiscount > 0 ? ($saleMonthsUsed + 1) : null;
            $discountMonthNumber = $couponDiscount > 0 ? ($discountMonthsUsed + 1) : null;

            $invoiceId = DB::table('nodexa_invoices')->insertGetId([
                'user_id' => $subscription->user_id,
                'subscription_id' => $subscription->id,
                'number' => $number,
                'status' => 'unpaid',
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax' => 0,
                'total' => $total,
                'currency' => $subscription->currency,
                'due_at' => now()->addDays(7),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $itemDescription = $description;

            if ($saleDiscount > 0) {
                $itemDescription .= ' — Globalt udsalg'
                    . ' (måned ' . $saleMonthNumber . '/' . $saleMonthsTotal . ')';
            }

            if ($couponDiscount > 0) {
                $itemDescription .= ' — Rabatkode ' . $subscription->discount_code
                    . ' (måned ' . $discountMonthNumber . '/' . $discountMonthsTotal . ')';
            }

            DB::table('nodexa_invoice_items')->insert([
                'invoice_id' => $invoiceId,
                'description' => $itemDescription,
                'quantity' => 1,
                'unit_price' => $subtotal,
                'total' => $total,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $next = now()->addMonths(QuoteService::intervalMonths($subscription->interval));

            $subscriptionUpdate = [
                'next_invoice_at' => $next,
                'updated_at' => now(),
            ];

            if ($saleDiscount > 0) {
                $subscriptionUpdate['sale_months_used'] = $saleMonthNumber;
            }

            if ($couponDiscount > 0) {
                $subscriptionUpdate['discount_months_used'] = $discountMonthNumber;
            }

            DB::table('nodexa_subscriptions')->where('id', $subscription->id)->update($subscriptionUpdate);

            $notification = 'En ny faktura på ' . number_format($total, 2, ',', '.') . ' ' . $subscription->currency
                . ' er klar for ' . $description . '.';

            if ($saleDiscount > 0) {
                $notification .= ' Globalt udsalg er anvendt (måned '
                    . $saleMonthNumber . '/' . $saleMonthsTotal . ').';
            }

            if ($couponDiscount > 0) {
                $notification .= ' Rabatkode ' . $subscription->discount_code
                    . ' er anvendt (måned ' . $discountMonthNumber . '/' . $discountMonthsTotal . ').';
            }

            return [
                'user_id' => (int) $subscription->user_id,
                'number' => $number,
                'notification' => $notification,
                'event' => [
                    'invoice_id' => $invoiceId,
                    'number' => $number,
                    'subtotal' => $subtotal,
                    'sale_discount' => $saleDiscount,
                    'coupon_discount' => $couponDiscount,
                    'discount' => $discount,
                    'total' => $total,
                    'currency' => $subscription->currency,
                    'sale_month' => $saleMonthNumber,
                    'sale_months_total' => $saleMonthsTotal,
                    'discount_code' => $couponDiscount > 0 ? $subscription->discount_code : null,
                    'discount_month' => $discountMonthNumber,
                    'discount_months_total' => $discountMonthsTotal,
                    'service_type' => $subscription->service_type ?? null,
                ],
            ];
            }, 3);

            if (!$issued) {
                continue;
            }

            $this->events->notify($issued['user_id'], 'Ny faktura ' . $issued['number'],
                $issued['notification'], 'billing', '/client/invoices/' . $issued['event']['invoice_id']);
            $this->events->emit('invoice.created', $issued['event'], $issued['user_id']);
            app(InvoiceMailService::class)->created((int) $issued['event']['invoice_id']);
            $created++;
        }
        // Customers with auto-pay are charged on the due date instead of reminded.
        $autopayUsers = AutoPayService::userIds();
        $reminders = DB::table('nodexa_invoices')
            ->where('status', 'unpaid')
            ->when($autopayUsers !== [], fn ($q) => $q->whereNotIn('user_id', $autopayUsers))
            ->whereNull('reminder_sent_at')
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now()->addDays(3))
            ->where('due_at', '>=', now())
            ->get();

        foreach ($reminders as $invoice) {
            $this->events->notify(
                $invoice->user_id,
                'Betalingspåmindelse ' . $invoice->number,
                'Fakturaen på ' . number_format((float) $invoice->total, 2, ',', '.') . ' ' . $invoice->currency . ' forfalder snart.',
                'billing',
                '/client/invoices/' . $invoice->id
            );

            DB::table('nodexa_invoices')->where('id', $invoice->id)->update([
                'reminder_sent_at' => now(),
                'updated_at' => now(),
            ]);
            app(InvoiceMailService::class)->reminder((int) $invoice->id);
        }

        try {
            app(AutoPayService::class)->chargeDue();
        } catch (\Throwable $exception) {
            report($exception);
        }

        $overdue = DB::table('nodexa_invoices')
            ->where('status', 'unpaid')
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->get();

        foreach ($overdue as $invoice) {
            $updated = DB::table('nodexa_invoices')->where('id', $invoice->id)
                ->where('status', 'unpaid')
                ->update([
                    'status' => 'overdue',
                    'overdue_notified_at' => now(),
                    'updated_at' => now(),
                ]);
            if ($updated === 0) {
                continue;
            }

            $this->events->notify(
                $invoice->user_id,
                'Faktura forfalden ' . $invoice->number,
                $this->overdueText(),
                'warning',
                '/client/invoices/' . $invoice->id
            );
            app(InvoiceMailService::class)->overdue((int) $invoice->id);

        }

        $this->runDunning();

        // Re-activate CFX EUP entitlements automatically when payment has been
        // registered and no other invoice on the subscription remains overdue.
        if (Schema::hasTable('nodexa_cfx_eup_orders')) {
            $cfxSubscriptions = DB::table('nodexa_subscriptions')
                ->where('service_type', 'cfx_eup')
                ->whereIn('status', ['pending', 'active'])
                ->get();

            foreach ($cfxSubscriptions as $subscription) {
                $hasOverdue = DB::table('nodexa_invoices')
                    ->where('subscription_id', $subscription->id)
                    ->where('status', 'overdue')
                    ->exists();

                if ($hasOverdue) {
                    continue;
                }

                $paidInvoice = DB::table('nodexa_invoices')
                    ->where('subscription_id', $subscription->id)
                    ->where('status', 'paid')
                    ->orderByDesc('paid_at')
                    ->orderByDesc('id')
                    ->first();

                if ($paidInvoice) {
                    try {
                        $this->cfxEup->activateInvoice($paidInvoice->id);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            }
        }

        if (Schema::hasTable('nodexa_flax_services')) {
            $flaxSubscriptions = DB::table('nodexa_subscriptions')
                ->where('service_type', 'flax_vps')
                ->whereIn('status', ['pending', 'active'])
                ->get();

            foreach ($flaxSubscriptions as $subscription) {
                $hasOverdue = DB::table('nodexa_invoices')
                    ->where('subscription_id', $subscription->id)
                    ->where('status', 'overdue')
                    ->exists();

                $paidInvoice = DB::table('nodexa_invoices')
                    ->where('subscription_id', $subscription->id)
                    ->where('status', 'paid')
                    ->orderByDesc('paid_at')
                    ->orderByDesc('id')
                    ->first();

                if ($paidInvoice) {
                    try {
                        $this->flaxReseller->activateInvoice($paidInvoice->id);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }

                if (!$hasOverdue) {
                    try {
                        $this->flaxReseller->unsuspendSubscription($subscription->id);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            }
        }

        return $created;
    }

    /**
     * Dunning for overdue invoices, with the delays set under
     * Admin → Fakturaindstillinger: suspend the service, add a late fee
     * (rykkergebyr) and finally close the service (off by default).
     */
    private function runDunning(): void
    {
        $suspendDays = (int) InvoiceSettings::get('suspend_days');
        $toSuspend = DB::table('nodexa_invoices')->where('status', 'overdue')->whereNull('suspended_at')
            ->whereNotNull('subscription_id')->where('due_at', '<=', now()->subDays($suspendDays))->get();
        foreach ($toSuspend as $invoice) {
            if (DB::table('nodexa_invoices')->where('id', $invoice->id)->whereNull('suspended_at')->update(['suspended_at' => now()]) === 0) {
                continue;
            }
            $this->suspendFor($invoice);
        }

        $fee = round((float) InvoiceSettings::get('late_fee'), 2);
        if ($fee > 0) {
            $feeDays = max(1, (int) InvoiceSettings::get('late_fee_days'));
            $due = DB::table('nodexa_invoices')->where('status', 'overdue')->whereNull('late_fee')
                ->where('due_at', '<=', now()->subDays($feeDays))->where('total', '>', 0)->get();
            foreach ($due as $invoice) {
                $added = DB::transaction(function () use ($invoice, $fee) {
                    $claimed = DB::table('nodexa_invoices')->where('id', $invoice->id)->where('status', 'overdue')->whereNull('late_fee')->update([
                        'late_fee' => $fee,
                        'subtotal' => DB::raw('subtotal + ' . $fee),
                        'total' => DB::raw('total + ' . $fee),
                        'updated_at' => now(),
                    ]);
                    if ($claimed === 0) {
                        return false;
                    }
                    DB::table('nodexa_invoice_items')->insert([
                        'invoice_id' => $invoice->id, 'description' => 'Rykkergebyr (momsfrit)', 'quantity' => 1,
                        'unit_price' => $fee, 'total' => $fee, 'created_at' => now(), 'updated_at' => now(),
                    ]);

                    return true;
                });
                if (!$added) {
                    continue;
                }
                $this->events->notify((int) $invoice->user_id, 'Rykker for faktura ' . $invoice->number,
                    'Fakturaen er stadig ikke betalt, og der er lagt et rykkergebyr på ' . number_format($fee, 2, ',', '.') . ' ' . $invoice->currency . ' til.',
                    'warning', '/client/invoices/' . $invoice->id);
                $this->events->audit(null, 'billing', 'invoice.late_fee', 'Rykkergebyr på faktura ' . $invoice->number, 'invoice', (int) $invoice->id, ['fee' => $fee]);
                app(InvoiceMailService::class)->overdue((int) $invoice->id);
            }
        }

        $terminateDays = (int) InvoiceSettings::get('terminate_days');
        if ($terminateDays <= 0) {
            return;
        }
        $warnAt = now()->subDays(max(0, $terminateDays - 3));
        $warn = DB::table('nodexa_invoices')->where('status', 'overdue')->whereNull('termination_warned_at')
            ->whereNotNull('subscription_id')->where('due_at', '<=', $warnAt)->get();
        foreach ($warn as $invoice) {
            if (DB::table('nodexa_invoices')->where('id', $invoice->id)->whereNull('termination_warned_at')->update(['termination_warned_at' => now()]) === 0) {
                continue;
            }
            $date = \Carbon\Carbon::parse($invoice->due_at)->addDays($terminateDays);
            $this->events->notify((int) $invoice->user_id, 'Servicen lukkes snart',
                'Faktura ' . $invoice->number . ' er ikke betalt. Servicen bliver lukket ' . $date->locale('da')->isoFormat('D. MMMM') . ', hvis fakturaen ikke er betalt inden.',
                'warning', '/client/invoices/' . $invoice->id);
        }

        $terminated = 0;
        $close = DB::table('nodexa_invoices')->where('status', 'overdue')->whereNotNull('subscription_id')
            ->where('due_at', '<=', now()->subDays($terminateDays))->get();
        foreach ($close as $invoice) {
            $subscription = DB::table('nodexa_subscriptions')->where('id', $invoice->subscription_id)->first();
            if (!$subscription || in_array($subscription->status, ['cancelled', 'cancel_pending'], true)) {
                continue;
            }
            DB::transaction(function () use ($invoice, $subscription) {
                DB::table('nodexa_subscriptions')->where('id', $subscription->id)->update([
                    'status' => 'cancel_pending',
                    'cancel_at' => now(),
                    'cancellation_requested_at' => now(),
                    'cancellation_reason' => 'Lukket automatisk: faktura ' . $invoice->number . ' blev ikke betalt',
                    'updated_at' => now(),
                ]);
                DB::table('nodexa_invoices')->where('id', $invoice->id)->where('status', 'overdue')->update(['status' => 'cancelled', 'updated_at' => now()]);
            });
            $terminated++;
            EmailTemplates::sendMessage('service_closed', (int) $invoice->user_id, [
                'service' => $this->serviceName($subscription),
                'fakturanummer' => (string) $invoice->number,
            ], 'services');
            $this->events->notify((int) $invoice->user_id, 'Servicen er lukket',
                'Abonnement #' . $subscription->id . ' er lukket, fordi faktura ' . $invoice->number . ' ikke blev betalt. Kontakt support, hvis du vil have den tilbage.',
                'warning', '/client/billing');
            $this->events->audit(null, 'billing', 'subscription.terminated_unpaid', 'Abonnement #' . $subscription->id . ' lukket for manglende betaling af ' . $invoice->number, 'subscription', (int) $subscription->id, ['invoice_id' => $invoice->id]);
        }
        if ($terminated > 0) {
            $this->cancellations->processDue();
        }
    }

    private function serviceName(object $subscription): string
    {
        if ($subscription->server_id) {
            $name = DB::table('servers')->where('id', $subscription->server_id)->value('name');
            if ($name) {
                return (string) $name;
            }
        }

        return (string) ($subscription->description ?: (['flax_vps' => 'Din VPS', 'cfx_eup' => 'Din EUP-licens'][$subscription->service_type ?? ''] ?? 'Din service #' . $subscription->id));
    }

    private function overdueText(): string
    {
        $days = (int) InvoiceSettings::get('suspend_days');
        $text = $days > 0
            ? 'Fakturaen er forfalden. Betal den inden ' . $days . ' dage, ellers bliver tilknyttede services suspenderet.'
            : 'Fakturaen er forfalden. Tilknyttede services kan blive suspenderet, indtil betalingen er registreret.';
        $fee = (float) InvoiceSettings::get('late_fee');
        if ($fee > 0) {
            $text .= ' Efter ' . (int) InvoiceSettings::get('late_fee_days') . ' dage lægges et rykkergebyr på ' . number_format($fee, 2, ',', '.') . ' kr. til.';
        }

        return $text;
    }

    private function suspendFor(object $invoice): void
    {
        $subscription = $invoice->subscription_id
            ? DB::table('nodexa_subscriptions')->where('id', $invoice->subscription_id)->first()
            : null;

        if ($subscription && in_array($subscription->status, ['active', 'past_due', 'cancel_pending', 'pending'], true)) {
            EmailTemplates::sendMessage('service_suspended', (int) $invoice->user_id, [
                'service' => $this->serviceName($subscription),
                'fakturanummer' => (string) $invoice->number,
                'beløb' => number_format((float) $invoice->total, 2, ',', '.') . ' ' . ($invoice->currency ?: 'DKK'),
                'link' => url('/client/invoices/' . $invoice->id),
            ], 'services');
        }

        if ($subscription?->server_id) {
            $server = Server::query()->find($subscription->server_id);
            if ($server && !$server->isSuspended()) {
                try {
                    $this->suspension->toggle($server, SuspensionService::ACTION_SUSPEND);
                    $this->events->notify(
                        $invoice->user_id,
                        'Service suspenderet',
                        'Serveren ' . $server->name . ' er suspenderet på grund af en forfalden faktura.',
                        'warning',
                        '/client/billing'
                    );
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }

        if (($subscription->service_type ?? null) === 'cfx_eup') {
            try {
                $this->cfxEup->suspendSubscription($subscription->id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        if (($subscription->service_type ?? null) === 'flax_vps') {
            try {
                $this->flaxReseller->suspendSubscription($subscription->id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }
}
