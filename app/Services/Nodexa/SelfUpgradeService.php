<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

/**
 * Lets customers move a game server to a bigger package themselves
 * (e.g. Minecraft Dirt → Stone). Behind the scenes this is an accepted quote,
 * so it reuses the same billing: the first invoice is prorated for the rest of
 * the paid period, and when it is paid the server gets the package's resources
 * and the subscription the new price (QuoteService::applyPaidInvoice).
 */
class SelfUpgradeService
{
    public function __construct(private QuoteService $quotes)
    {
    }

    /**
     * Upgrade options for one of the user's game servers, or null when the server
     * can't be upgraded here (no active subscription or no package to compare with).
     *
     * @return array{current: object, subscription: object, pending: ?object, options: list<array>}|null
     */
    public function options(int $userId, int $serverId): ?array
    {
        $server = DB::table('servers')->where('id', $serverId)->where('owner_id', $userId)->first();
        if (!$server) {
            return null;
        }
        $subscription = DB::table('nodexa_subscriptions')->where('user_id', $userId)->where('server_id', $serverId)
            ->where('status', 'active')->orderByDesc('id')->first();
        if (!$subscription || !$subscription->order_id) {
            return null;
        }
        $order = DB::table('nodexa_store_orders')->where('id', $subscription->order_id)->where('user_id', $userId)->first();
        $current = $order ? DB::table('nodexa_store_products')->where('id', $order->product_id)->first() : null;
        if (!$current) {
            return null;
        }

        $pending = $this->pendingUpgrade($userId, $serverId);
        $rows = DB::table('nodexa_store_products')->where('enabled', true)->where('game', $current->game)
            ->where('id', '!=', $current->id)->where('price_monthly', '>', $current->price_monthly)
            ->orderBy('price_monthly')->get();

        $options = [];
        foreach ($rows as $product) {
            // Only packages that actually give the server more (0 = unlimited).
            $more = fn ($new, $old) => ((int) $old !== 0) && ((int) $new === 0 || (int) $new > (int) $old);
            if (!$more($product->memory, $server->memory) && !$more($product->disk, $server->disk) && !$more($product->cpu, $server->cpu)) {
                continue;
            }
            $diff = round((float) $product->price_monthly - (float) $current->price_monthly, 2);
            $quote = (object) ['user_id' => $userId, 'service_type' => 'server', 'service_id' => $serverId];
            $plan = QuoteService::billingPlan($quote, [(object) ['description' => '', 'quantity' => 1, 'unit_price' => $diff, 'total' => $diff, 'billing_cycle' => 'monthly']]);
            $options[] = [
                'product' => $product,
                'diff' => $diff,
                'now' => $plan['now'],
                'new_amount' => round((float) $subscription->amount + $plan['increase'], 2),
                'prorated' => $plan['prorated'],
                'remaining_days' => $plan['remaining_days'],
                'period_end' => $plan['period_end'],
            ];
        }

        return ['current' => $current, 'subscription' => $subscription, 'server' => $server, 'pending' => $pending, 'options' => $options];
    }

    /** Creates the upgrade (an accepted quote) and returns the invoice to pay. */
    public function start(int $userId, int $serverId, int $productId): int
    {
        $info = $this->options($userId, $serverId);
        if (!$info) {
            throw new RuntimeException('Serveren kan ikke opgraderes her. Kontakt support.');
        }
        if ($info['pending']) {
            return (int) $info['pending']->invoice_id;
        }
        $option = collect($info['options'])->first(fn ($o) => (int) $o['product']->id === $productId);
        if (!$option) {
            throw new RuntimeException('Pakken kan ikke vælges som opgradering.');
        }
        $product = $option['product'];
        $server = $info['server'];
        $game = EggHostingPackageService::GAME_LABELS[$product->game] ?? ucfirst((string) $product->game);

        $quoteId = DB::transaction(function () use ($userId, $serverId, $product, $option, $server, $info, $game) {
            $id = DB::table('nodexa_quotes')->insertGetId([
                'user_id' => $userId,
                'service_type' => 'server',
                'service_id' => $serverId,
                'product_type' => 'game',
                'product_id' => $product->id,
                'upgrade_memory' => max(0, (int) $product->memory - (int) $server->memory),
                'upgrade_cpu' => max(0, (int) $product->cpu - (int) $server->cpu),
                'upgrade_disk' => max(0, (int) $product->disk - (int) $server->disk),
                'number' => 'NX-U-' . now()->format('Ym') . '-' . strtoupper(Str::random(6)),
                'subject' => 'Opgradering af ' . $server->name . ' til ' . $game . ' ' . $product->name,
                'status' => 'sent',
                'notes' => 'Bestilt af kunden i kundeområdet.',
                'subtotal' => $option['diff'],
                'total' => $option['diff'],
                'currency' => $info['subscription']->currency ?: 'DKK',
                'valid_until' => now()->addDay()->toDateString(),
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('nodexa_quote_items')->insert([
                'quote_id' => $id,
                'description' => 'Opgradering fra ' . $info['current']->name . ' til ' . $product->name,
                'quantity' => 1,
                'unit_price' => $option['diff'],
                'total' => $option['diff'],
                'billing_cycle' => 'monthly',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });

        return $this->quotes->accept($quoteId, $userId);
    }

    /** An upgrade that was ordered but whose invoice isn't paid yet. */
    public function pendingUpgrade(int $userId, int $serverId): ?object
    {
        return DB::table('nodexa_quotes as q')->join('nodexa_invoices as i', 'i.id', '=', 'q.invoice_id')
            ->where('q.user_id', $userId)->where('q.service_type', 'server')->where('q.service_id', $serverId)
            ->where('q.product_type', 'game')->where('q.status', 'accepted')->whereNull('q.applied_at')
            ->whereIn('i.status', ['unpaid', 'overdue'])
            ->orderByDesc('q.id')->first(['q.id', 'q.subject', 'q.invoice_id', 'q.product_id', 'i.total', 'i.number']);
    }
}
