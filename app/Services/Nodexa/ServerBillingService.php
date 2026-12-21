<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Facades\DB;

/**
 * Puts a server that was created by hand in the admin panel on recurring
 * billing, the same way as a server bought in the shop: it gets a store
 * order and a subscription, so invoices, reminders, suspension, upgrades and
 * cancellation all work for it.
 */
class ServerBillingService
{
    public const INTERVALS = ['monthly' => 'Månedlig', 'quarterly' => 'Kvartalsvis', 'semiannual' => 'Halvårlig', 'yearly' => 'Årlig'];

    public function __construct(private NodexaEventService $events)
    {
    }

    /** Servers with no active billing, customers' servers first. */
    public function unbilled()
    {
        $billed = DB::table('nodexa_subscriptions')->whereNotNull('server_id')
            ->whereNotIn('status', ['cancelled'])->pluck('server_id')->all();

        return DB::table('servers as s')
            ->join('users as u', 'u.id', '=', 's.owner_id')
            ->leftJoin('eggs as e', 'e.id', '=', 's.egg_id')
            ->leftJoin('nodes as n', 'n.id', '=', 's.node_id')
            ->whereNotIn('s.id', $billed ?: [0])
            ->orderBy('u.root_admin')->orderBy('u.email')->orderBy('s.name')
            ->get(['s.id', 's.uuidShort', 's.name', 's.memory', 's.disk', 's.cpu', 's.egg_id', 's.status', 's.created_at',
                'u.id as user_id', 'u.email', 'u.username', 'u.name_first', 'u.name_last', 'u.root_admin', 'e.name as egg_name', 'n.name as node_name']);
    }

    /** The shop product that best matches a server: same egg, closest RAM. */
    public static function suggestProduct(object $server, $products): ?object
    {
        $sameEgg = $products->where('egg_id', $server->egg_id);
        $pool = $sameEgg->isNotEmpty() ? $sameEgg : $products;
        if ((int) $server->memory <= 0) {
            return $sameEgg->sortByDesc('memory')->first();
        }

        return $pool->sortBy(fn ($p) => abs((int) $p->memory - (int) $server->memory))->first();
    }

    public function start(int $serverId, int $productId, float $amount, string $interval, string $firstInvoice, ?int $adminId, bool $free = false, ?int $freeMonths = null): int
    {
        $freeMonths = $free && $freeMonths ? max(1, min(12, $freeMonths)) : null;
        if ($freeMonths && $amount <= 0) {
            throw new RuntimeException('Skriv den pris, kunden skal betale, når den gratis periode er slut.');
        }
        if (!array_key_exists($interval, self::INTERVALS)) {
            throw new RuntimeException('Vælg en gyldig periode.');
        }
        if ($amount <= 0 && !$free) {
            throw new RuntimeException('Prisen skal være over 0 kr.');
        }
        $server = DB::table('servers')->where('id', $serverId)->first();
        $product = DB::table('nodexa_store_products')->where('id', $productId)->first();
        if (!$server || !$product) {
            throw new RuntimeException('Serveren eller produktet findes ikke.');
        }
        $first = $firstInvoice === 'now' ? now() : \Carbon\Carbon::parse($firstInvoice)->startOfDay()->setTime(9, 0);
        if ($first->lt(now()->subMinute()) && $firstInvoice !== 'now') {
            throw new RuntimeException('Datoen for første faktura kan ikke ligge i fortiden.');
        }

        $subscriptionId = DB::transaction(function () use ($server, $product, $amount, $interval, $first, $free, $freeMonths) {
            DB::table('servers')->where('id', $server->id)->lockForUpdate()->first();
            if (DB::table('nodexa_subscriptions')->where('server_id', $server->id)->whereNotIn('status', ['cancelled'])->exists()) {
                throw new RuntimeException($server->name . ' har allerede et abonnement.');
            }
            $orderId = DB::table('nodexa_store_orders')->insertGetId([
                'user_id' => $server->owner_id, 'product_id' => $product->id, 'status' => 'active',
                'amount' => $free ? 0 : $amount, 'subtotal' => $free ? 0 : $amount, 'discount' => 0, 'currency' => 'DKK',
                'server_id' => $server->id, 'server_name' => $server->name, 'payment_method' => 'admin',
                'paid_at' => now(), 'provisioned_at' => $server->created_at ?? now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('nodexa_subscriptions')->insertGetId([
                'user_id' => $server->owner_id, 'server_id' => $server->id, 'order_id' => $orderId,
                'service_type' => 'game_server', 'description' => $product->name . ' · ' . $server->name,
                'status' => 'active', 'amount' => $free ? 0 : round($amount, 2), 'currency' => 'DKK', 'interval' => $interval,
                'free' => $free, 'regular_amount' => round(max(0, $amount), 2),
                'free_until' => $freeMonths ? now()->addMonthsNoOverflow($freeMonths) : null,
                'next_invoice_at' => $free ? null : $first, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->events->audit($adminId, 'billing', $free ? 'subscription.free_by_admin' : 'subscription.started_by_admin',
            $free ? $server->name . ' er sat til gratis' . ($freeMonths ? ' i ' . $freeMonths . ' md.' : '') : 'Betaling startet for ' . $server->name . ': ' . number_format($amount, 2, ',', '.') . ' kr. ' . strtolower(self::INTERVALS[$interval]),
            'subscription', $subscriptionId, ['server_id' => $server->id, 'product_id' => $product->id]);

        return $subscriptionId;
    }

    /**
     * Makes a subscription free, for good or for 1–12 months. No invoices are
     * made in the free period, open invoices for it are cancelled and a server
     * suspended for an unpaid invoice is started again. A limited free period
     * starts after the time the customer has already paid for; when it ends,
     * the automation invoices the normal price again.
     */
    public function makeFree(int $subscriptionId, ?int $adminId, ?int $months = null): void
    {
        $sub = DB::table('nodexa_subscriptions')->where('id', $subscriptionId)->first();
        if (!$sub || !in_array($sub->status, ['active', 'past_due', 'pending'], true)) {
            throw new RuntimeException('Kun aktive abonnementer kan gøres gratis.');
        }
        $months = $months ? max(1, min(12, $months)) : null;
        if ($sub->free && !$months && !$sub->free_until) {
            return;
        }
        $until = null;
        $cancelled = DB::transaction(function () use ($sub, $months, &$until) {
            $cancelled = DB::table('nodexa_invoices')->where('subscription_id', $sub->id)->whereIn('status', ['unpaid', 'overdue'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            if ($months) {
                // Extending a free period adds to it; otherwise start after the paid-up time.
                $from = $sub->free && $sub->free_until ? \Carbon\Carbon::parse($sub->free_until)
                    : ($cancelled === 0 && $sub->next_invoice_at && \Carbon\Carbon::parse($sub->next_invoice_at)->isFuture()
                        ? \Carbon\Carbon::parse($sub->next_invoice_at) : now());
                $until = $from->copy()->addMonthsNoOverflow($months);
            }
            DB::table('nodexa_subscriptions')->where('id', $sub->id)->update([
                'free' => true, 'free_until' => $until,
                'regular_amount' => $sub->free ? $sub->regular_amount : $sub->amount,
                'amount' => 0, 'next_invoice_at' => null, 'status' => 'active', 'updated_at' => now(),
            ]);

            return $cancelled;
        });
        $this->unsuspend($sub);
        $this->events->audit($adminId, 'billing', 'subscription.made_free',
            'Abonnement #' . $sub->id . ' er gjort gratis' . ($until ? ' til ' . $until->format('d.m.Y') : ''),
            'subscription', (int) $sub->id, ['cancelled_invoices' => $cancelled, 'months' => $months]);
        if ($until) {
            $this->events->notify((int) $sub->user_id, 'Gratis periode',
                'Din service er gratis til ' . $until->locale('da')->isoFormat('D. MMMM YYYY') . '. Derefter betaler du som normalt.',
                'billing', '/client/billing');
        }
    }

    /**
     * Ends limited free periods that have run out: the normal price applies
     * again and the next invoice is made right away. Run by the automation.
     */
    public function endFreePeriods(): int
    {
        $ended = 0;
        $due = DB::table('nodexa_subscriptions')->where('free', true)->whereNotNull('free_until')
            ->where('free_until', '<=', now())->where('status', 'active')->get();
        foreach ($due as $sub) {
            $amount = (float) ($sub->regular_amount ?? 0);
            if ($amount <= 0) {
                continue;
            }
            $done = DB::table('nodexa_subscriptions')->where('id', $sub->id)->where('free', true)->whereNotNull('free_until')->update([
                'free' => false, 'free_until' => null, 'amount' => $amount, 'regular_amount' => null,
                'next_invoice_at' => now(), 'updated_at' => now(),
            ]);
            if ($done) {
                $ended++;
                $this->events->audit(null, 'billing', 'subscription.free_ended', 'Gratis periode slut for abonnement #' . $sub->id, 'subscription', (int) $sub->id);
            }
        }

        return $ended;
    }

    /** Starts billing again for a free subscription. */
    public function resume(int $subscriptionId, float $amount, string $firstInvoice, ?int $adminId): void
    {
        $sub = DB::table('nodexa_subscriptions')->where('id', $subscriptionId)->first();
        if (!$sub || !$sub->free) {
            throw new RuntimeException('Abonnementet er ikke gratis.');
        }
        if ($amount <= 0) {
            throw new RuntimeException('Prisen skal være over 0 kr.');
        }
        $first = $firstInvoice === 'now' ? now() : \Carbon\Carbon::parse($firstInvoice)->startOfDay()->setTime(9, 0);
        DB::table('nodexa_subscriptions')->where('id', $sub->id)->update([
            'free' => false, 'free_until' => null, 'amount' => round($amount, 2), 'regular_amount' => null, 'next_invoice_at' => $first, 'updated_at' => now(),
        ]);
        $this->events->audit($adminId, 'billing', 'subscription.billing_resumed', 'Betaling startet igen for abonnement #' . $sub->id, 'subscription', (int) $sub->id);
    }

    private function unsuspend(object $sub): void
    {
        if (!$sub->server_id) {
            return;
        }
        try {
            $server = \Pterodactyl\Models\Server::query()->find($sub->server_id);
            if ($server && $server->isSuspended()) {
                app(\Pterodactyl\Services\Servers\SuspensionService::class)->toggle($server, \Pterodactyl\Services\Servers\SuspensionService::ACTION_UNSUSPEND);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
