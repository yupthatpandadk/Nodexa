<?php

namespace Pterodactyl\Services\Nodexa;

use Carbon\Carbon;
use RuntimeException;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\Servers\BuildModificationService;

/**
 * Quotes like in WHMCS: an admin writes a quote with lines, sends it, and
 * the customer accepts it (an invoice is created) or declines it.
 */
class QuoteService
{
    public const STATUSES = ['draft' => 'Kladde', 'sent' => 'Afventer svar', 'accepted' => 'Accepteret', 'declined' => 'Afvist', 'expired' => 'Udløbet'];

    /** Billing cycles for quote lines, like in WHMCS: key => [label, short suffix, months]. */
    public const CYCLES = [
        'one_time' => ['Engangsbeløb', '', 0],
        'monthly' => ['Månedlig', '/md.', 1],
        'quarterly' => ['Kvartalsvis', '/kvartal', 3],
        'semiannually' => ['Halvårlig', '/halvår', 6],
        'annually' => ['Årlig', '/år', 12],
        'biennially' => ['Hvert 2. år', '/2 år', 24],
    ];

    /**
     * Totals for a set of quote lines: what the first invoice charges (every line once)
     * and the recurring amount per cycle afterwards.
     *
     * @return array{first: float, recurring: array<string, float>}
     */
    public static function totals(iterable $items): array
    {
        $first = 0.0;
        $recurring = [];
        foreach ($items as $item) {
            $item = (object) $item;
            $first += (float) $item->total;
            $cycle = $item->billing_cycle ?? 'one_time';
            if ($cycle !== 'one_time' && isset(self::CYCLES[$cycle])) {
                $recurring[$cycle] = round(($recurring[$cycle] ?? 0) + (float) $item->total, 2);
            }
        }
        // Keep the cycle order of CYCLES.
        $ordered = [];
        foreach (array_keys(self::CYCLES) as $key) {
            if (isset($recurring[$key])) {
                $ordered[$key] = $recurring[$key];
            }
        }

        return ['first' => round($first, 2), 'recurring' => $ordered];
    }

    /** "89,00 kr./md. + 300,00 kr./år" for the recurring part, or null. */
    public static function recurringText(array $recurring, string $currency = 'DKK'): ?string
    {
        if ($recurring === []) {
            return null;
        }

        return implode(' + ', array_map(
            fn ($cycle, $amount) => number_format($amount, 2, ',', '.') . ' ' . $currency . self::CYCLES[$cycle][1],
            array_keys($recurring),
            $recurring
        ));
    }

    /**
     * Every package the website sells, grouped by game, plus the VPS plans.
     *
     * @return list<array{group: string, items: list<array{value: string, name: string, label: string, specs: string, price: float, cycle: string}>}>
     */
    public static function products(): array
    {
        $groups = [];
        // A single catalog option. The actual key is selected only after payment.
        $groups['EUP Keys'][] = [
            'value' => 'cfx_eup:1',
            'name' => 'EUP Key',
            'label' => 'EUP Key',
            'specs' => '',
            'price' => null,
            'cycle' => 'one_time',
        ];

        $labels = EggHostingPackageService::GAME_LABELS;
        if (\Illuminate\Support\Facades\Schema::hasTable('nodexa_store_products')) {
            $rows = DB::table('nodexa_store_products')->where('enabled', true)->orderBy('game')->orderBy('price_monthly')->orderBy('name')->get();
            foreach ($rows as $p) {
                $game = $labels[$p->game] ?? ucfirst((string) $p->game ?: 'Gameservere');
                $specs = array_filter([
                    $p->memory ? self::size((int) $p->memory) . ' RAM' : null,
                    $p->cpu ? round($p->cpu / 100, 2) . ' CPU' : null,
                    $p->disk ? self::size((int) $p->disk) . ' disk' : null,
                ]);
                $groups[$game][] = [
                    'value' => 'game:' . $p->id,
                    'name' => $p->name,
                    'label' => str_contains(mb_strtolower($p->name), mb_strtolower($game)) ? $p->name : $game . ' ' . $p->name,
                    'specs' => implode(' · ', $specs),
                    'price' => (float) $p->price_monthly,
                    'cycle' => 'monthly',
                ];
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('nodexa_flax_products')) {
            $rows = DB::table('nodexa_flax_products')->where('enabled', true)->orderBy('sort_order')->orderBy('monthly_price')->get();
            foreach ($rows as $p) {
                $specs = array_filter([
                    $p->vcpu ? $p->vcpu . ' vCPU' : null,
                    $p->memory_mb ? self::size((int) $p->memory_mb) . ' RAM' : null,
                    $p->disk_gb ? $p->disk_gb . ' GB disk' : null,
                ]);
                $groups['VPS'][] = [
                    'value' => 'vps:' . $p->id,
                    'name' => $p->name,
                    'label' => $p->name,
                    'specs' => implode(' · ', $specs),
                    'price' => (float) $p->monthly_price,
                    'cycle' => 'monthly',
                ];
            }
        }

        return array_map(fn ($group, $items) => ['group' => $group, 'items' => $items], array_keys($groups), $groups);
    }

    /** Name of the package a quote is for, e.g. "Minecraft Dirt", or null. */
    public static function productFor(object $quote): ?string
    {
        if (empty($quote->product_type) || empty($quote->product_id)) {
            return null;
        }
        if ($quote->product_type === 'cfx_eup') {
            return 'EUP Key';
        }
        if ($quote->product_type === 'vps') {
            return DB::table('nodexa_flax_products')->where('id', $quote->product_id)->value('name') ?: 'VPS #' . $quote->product_id;
        }
        $p = DB::table('nodexa_store_products')->where('id', $quote->product_id)->first(['name', 'game']);
        if (!$p) {
            return 'Pakke #' . $quote->product_id;
        }
        $game = EggHostingPackageService::GAME_LABELS[$p->game] ?? ucfirst((string) $p->game);

        return str_contains(mb_strtolower($p->name), mb_strtolower($game)) ? $p->name : trim($game . ' ' . $p->name);
    }

    /** "måned", "kvartal", ... for invoice line text. */
    public static function periodName(string $cycle): string
    {
        return ['monthly' => 'måned', 'quarterly' => 'kvartal', 'semiannually' => 'halvår', 'annually' => 'år', 'yearly' => 'år', 'biennially' => '2 år'][$cycle] ?? 'måned';
    }

    private static function size(int $mb): string
    {
        return $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1, ',', ''), '0'), ',') . ' GB' : $mb . ' MB';
    }

    public function __construct(private NodexaEventService $events)
    {
    }

    /**
     * @param array<int, array{description: string, quantity: float|int|string, unit_price: float|int|string}> $items
     */
    public function save(?int $quoteId, int $userId, string $subject, ?string $notes, ?string $validUntil, array $items, ?int $adminId, ?string $service = null, ?string $product = null, array $upgrade = [], ?string $currency = null): int
    {
        $currency = strtoupper($currency ?: Currencies::BASE);
        if (!array_key_exists($currency, Currencies::enabled())) {
            throw new RuntimeException('Valutaen ' . $currency . ' er ikke slået til.');
        }
        $upgradeValues = [
            'upgrade_memory' => max(0, min(1048576, (int) ($upgrade['memory'] ?? 0))),
            'upgrade_cpu' => max(0, min(10000, (int) ($upgrade['cpu'] ?? 0))),
            'upgrade_disk' => max(0, min(10485760, (int) ($upgrade['disk'] ?? 0))),
        ];
        [$serviceType, $serviceId] = $this->parseService($userId, $service);
        [$productType, $productId] = $this->parseProduct($product);
        $lines = [];
        foreach ($items as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            if ($description === '') {
                continue;
            }
            $quantity = round(max(0.01, (float) str_replace(',', '.', (string) ($item['quantity'] ?? 1))), 2);
            $price = round((float) str_replace(',', '.', (string) ($item['unit_price'] ?? 0)), 2);
            $cycle = (string) ($item['billing_cycle'] ?? 'one_time');
            $lines[] = [
                'description' => mb_substr($description, 0, 255),
                'quantity' => $quantity,
                'unit_price' => $price,
                'total' => round($quantity * $price, 2),
                'billing_cycle' => isset(self::CYCLES[$cycle]) ? $cycle : 'one_time',
            ];
        }
        if ($lines === []) {
            throw new RuntimeException('Tilføj mindst én linje til tilbuddet.');
        }
        $total = round(array_sum(array_column($lines, 'total')), 2);
        if ($total <= 0) {
            throw new RuntimeException('Tilbuddets total skal være over 0.');
        }
        if ($currency !== Currencies::BASE && ($serviceType || $productType || collect($lines)->contains(fn ($l) => $l['billing_cycle'] !== 'one_time'))) {
            throw new RuntimeException('Tilbud på servere, produkter og abonnementer skal være i DKK. Andre valutaer kan kun bruges til engangsbeløb.');
        }

        return DB::transaction(function () use ($quoteId, $userId, $subject, $notes, $validUntil, $lines, $total, $adminId, $serviceType, $serviceId, $productType, $productId, $upgradeValues, $currency) {
            $values = [
                'user_id' => $userId,
                'service_type' => $serviceType,
                'service_id' => $serviceId,
                'product_type' => $productType,
                'product_id' => $productId,
                // Resources can only be added to a game server (VPS plans are fixed upstream).
                'upgrade_memory' => $serviceType === 'server' ? $upgradeValues['upgrade_memory'] : 0,
                'upgrade_cpu' => $serviceType === 'server' ? $upgradeValues['upgrade_cpu'] : 0,
                'upgrade_disk' => $serviceType === 'server' ? $upgradeValues['upgrade_disk'] : 0,
                'subject' => mb_substr($subject, 0, 160),
                'notes' => $notes,
                'valid_until' => $validUntil,
                'subtotal' => $total,
                'total' => $total,
                'currency' => $currency,
                'updated_at' => now(),
            ];
            if ($quoteId) {
                $quote = DB::table('nodexa_quotes')->where('id', $quoteId)->lockForUpdate()->first();
                if (!$quote || !in_array($quote->status, ['draft', 'sent', 'expired'], true)) {
                    throw new RuntimeException('Et accepteret eller afvist tilbud kan ikke ændres.');
                }
                if ($quote->status === 'expired' && $validUntil && now()->startOfDay()->lte(\Carbon\Carbon::parse($validUntil))) {
                    $values['status'] = 'sent';
                }
                DB::table('nodexa_quotes')->where('id', $quoteId)->update($values);
                DB::table('nodexa_quote_items')->where('quote_id', $quoteId)->delete();
            } else {
                $quoteId = DB::table('nodexa_quotes')->insertGetId($values + [
                    'number' => 'NX-Q-' . now()->format('Ym') . '-' . strtoupper(Str::random(6)),
                    'status' => 'draft',
                    'created_by' => $adminId,
                    'created_at' => now(),
                ]);
            }
            foreach ($lines as $line) {
                DB::table('nodexa_quote_items')->insert($line + ['quote_id' => $quoteId, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $quoteId;
        });
    }

    /**
     * The game servers and VPS each customer owns, for the server picker.
     *
     * @return array<int, list<array{value: string, label: string, type: string}>> keyed by user id
     */
    public static function servicesByUser(): array
    {
        $out = [];
        foreach (DB::table('servers')->orderBy('name')->get(['id', 'owner_id', 'name']) as $s) {
            $out[$s->owner_id][] = ['value' => 'server:' . $s->id, 'label' => $s->name, 'type' => 'Gameserver'];
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('nodexa_flax_services')) {
            $vps = DB::table('nodexa_flax_services')->whereNull('terminated_at')->whereNotIn('status', ['terminated', 'cancelled'])
                ->orderBy('hostname')->get(['id', 'user_id', 'hostname']);
            foreach ($vps as $v) {
                $out[$v->user_id][] = ['value' => 'vps:' . $v->id, 'label' => $v->hostname ?: 'VPS #' . $v->id, 'type' => 'VPS'];
            }
        }

        return $out;
    }

    /** Name and Client Area link of the server a quote is for, or null. */
    public static function serviceFor(object $quote): ?array
    {
        if (empty($quote->service_type) || empty($quote->service_id)) {
            return null;
        }
        $name = $quote->service_type === 'vps'
            ? DB::table('nodexa_flax_services')->where('id', $quote->service_id)->value('hostname')
            : DB::table('servers')->where('id', $quote->service_id)->value('name');

        return [
            'type' => $quote->service_type === 'vps' ? 'VPS' : 'Gameserver',
            'name' => $name ?: ($quote->service_type === 'vps' ? 'VPS #' : 'Server #') . $quote->service_id,
            'url' => url('/client/services/' . $quote->service_type . '/' . $quote->service_id),
            'admin_url' => $quote->service_type === 'server' ? url('/admin/servers/view/' . $quote->service_id) : null,
        ];
    }

    /** @return array{0: ?string, 1: ?int} */
    private function parseProduct(?string $product): array
    {
        if (!$product) {
            return [null, null];
        }
        if ($product === 'cfx_eup:1') {
            return ['cfx_eup', 1];
        }
        if (!preg_match('/^(game|vps):(\d+)$/', $product, $m)) {
            throw new RuntimeException('Ugyldigt produkt.');
        }
        $exists = $m[1] === 'vps'
            ? DB::table('nodexa_flax_products')->where('id', (int) $m[2])->exists()
            : DB::table('nodexa_store_products')->where('id', (int) $m[2])->exists();
        if (!$exists) {
            throw new RuntimeException('Produktet findes ikke længere.');
        }

        return [$m[1], (int) $m[2]];
    }

    /** @return array{0: ?string, 1: ?int} */
    private function parseService(int $userId, ?string $service): array
    {
        if (!$service) {
            return [null, null];
        }
        if (!preg_match('/^(server|vps):(\d+)$/', $service, $m)) {
            throw new RuntimeException('Ugyldig server.');
        }
        $owned = $m[1] === 'vps'
            ? DB::table('nodexa_flax_services')->where('id', (int) $m[2])->where('user_id', $userId)->exists()
            : DB::table('servers')->where('id', (int) $m[2])->where('owner_id', $userId)->exists();
        if (!$owned) {
            throw new RuntimeException('Serveren tilhører ikke den valgte kunde.');
        }

        return [$m[1], (int) $m[2]];
    }

    public function send(int $quoteId): void
    {
        $quote = DB::table('nodexa_quotes')->where('id', $quoteId)->first();
        if (!$quote || !in_array($quote->status, ['draft', 'sent', 'expired'], true)) {
            throw new RuntimeException('Tilbuddet kan ikke sendes.');
        }
        if ($quote->valid_until && now()->startOfDay()->gt(\Carbon\Carbon::parse($quote->valid_until))) {
            throw new RuntimeException('Gyldighedsdatoen er overskredet. Ret datoen, før du sender tilbuddet.');
        }
        DB::table('nodexa_quotes')->where('id', $quoteId)->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
        $this->events->notify((int) $quote->user_id, 'Nyt tilbud ' . $quote->number, $quote->subject, 'billing', '/client/quotes/' . $quoteId);
        app(InvoiceMailService::class)->quote($quoteId);
    }

    /**
     * Accept a sent quote: creates an unpaid invoice with the same lines.
     * Returns the invoice id.
     */
    public function accept(int $quoteId, int $userId, ?string $serverName = null): int
    {
        $result = DB::transaction(function () use ($quoteId, $userId, $serverName) {
            $quote = DB::table('nodexa_quotes')->where('id', $quoteId)->where('user_id', $userId)->lockForUpdate()->first();
            if (!$quote) {
                throw new RuntimeException('Tilbuddet blev ikke fundet.');
            }
            if ($quote->status === 'accepted' && $quote->invoice_id) {
                return ['invoice' => (int) $quote->invoice_id, 'new' => false];
            }
            if ($quote->status !== 'sent') {
                throw new RuntimeException('Tilbuddet kan ikke længere accepteres.');
            }
            if ($quote->valid_until && now()->startOfDay()->gt(\Carbon\Carbon::parse($quote->valid_until))) {
                DB::table('nodexa_quotes')->where('id', $quoteId)->update(['status' => 'expired', 'updated_at' => now()]);
                throw new RuntimeException('Tilbuddet er udløbet. Kontakt os for et nyt tilbud.');
            }

            $items = DB::table('nodexa_quote_items')->where('quote_id', $quoteId)->orderBy('id')->get();
            $plan = self::billingPlan($quote, $items);
            $invoiceId = DB::table('nodexa_invoices')->insertGetId([
                'user_id' => $userId,
                'number' => 'NX-' . now()->format('Ym') . '-' . strtoupper(Str::random(8)),
                'status' => 'unpaid',
                'subtotal' => $plan['now'],
                'tax' => 0,
                'total' => $plan['now'],
                'currency' => $quote->currency,
                'due_at' => now()->addDays(7),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($plan['lines'] as $line) {
                DB::table('nodexa_invoice_items')->insert([
                    'invoice_id' => $invoiceId,
                    'description' => mb_substr($line['description'], 0, 255),
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'total' => $line['total'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('nodexa_quotes')->where('id', $quoteId)->update([
                'status' => 'accepted',
                'accepted_at' => now(),
                'server_name' => $serverName !== null && trim($serverName) !== '' ? mb_substr(trim($serverName), 0, 80) : ($quote->server_name ?? null),
                'invoice_id' => $invoiceId,
                'updated_at' => now(),
            ]);

            return ['invoice' => $invoiceId, 'new' => true, 'number' => $quote->number];
        });

        if ($result['new']) {
            $this->events->audit($userId, 'billing', 'quote.accepted', 'Tilbud ' . $result['number'] . ' er accepteret', 'quote', $quoteId);
            $this->events->emit('quote.accepted', ['quote_id' => $quoteId, 'invoice_id' => $result['invoice']], $userId);
            PushService::pingAdmins('store');
            app(InvoiceMailService::class)->created($result['invoice']);
        }

        return $result['invoice'];
    }

    /** Months per subscription interval; unknown intervals count as monthly. */
    public static function intervalMonths(?string $interval): int
    {
        return match ((string) $interval) {
            'quarterly' => 3,
            'semiannually', 'semi_annually', 'semiannual' => 6,
            'annually', 'annual', 'yearly' => 12,
            'biennially' => 24,
            default => 1,
        };
    }

    /**
     * Creates the game server (and its monthly subscription) a paid quote was for.
     * VPS orders need a hostname and operating system, so those are flagged for an
     * admin to deliver. Returns a warning for the admin, or null.
     */
    private function deliverNewService(object $quote, $items, int $invoiceId): ?string
    {
        // Monthly price: the recurring lines converted to a month (fallback: the package price).
        $monthly = 0.0;
        foreach ($items as $item) {
            $cycle = $item->billing_cycle ?? 'one_time';
            if ($cycle !== 'one_time' && isset(self::CYCLES[$cycle])) {
                $monthly += (float) $item->total / self::CYCLES[$cycle][2];
            }
        }

        if ($quote->product_type === 'vps') {
            $warning = 'VPS’en skal leveres manuelt: vælg hostname og styresystem under Flax VPS Reseller.';
            DB::table('nodexa_quotes')->where('id', $quote->id)->update(['apply_error' => $warning]);
            PushService::pingAdmins('store');

            return $warning;
        }

        try {
            $product = \Pterodactyl\Models\StoreProduct::query()->findOrFail($quote->product_id);
            $monthly = round($monthly > 0 ? $monthly : (float) $product->price_monthly, 2);
            $order = $quote->order_id ? \Pterodactyl\Models\StoreOrder::query()->where('id', $quote->order_id)->where('user_id', $quote->user_id)->first() : null;
            if (!$order) {
                $order = \Pterodactyl\Models\StoreOrder::create([
                    'user_id' => $quote->user_id,
                    'product_id' => $product->id,
                    'status' => 'paid',
                    'amount' => $monthly,
                    'subtotal' => $monthly,
                    'discount' => 0,
                    'currency' => $quote->currency ?: 'DKK',
                    'server_name' => $quote->server_name ?: $product->name,
                    'payment_method' => 'quote',
                    'payment_reference' => $quote->number,
                    'paid_at' => now(),
                ]);
                // Saved before provisioning, so a retry resumes the same order.
                DB::table('nodexa_quotes')->where('id', $quote->id)->update(['order_id' => $order->id]);
            }
            if (!$order->server_id) {
                app(\Pterodactyl\Services\Store\ProvisionStoreOrderService::class)->handle($order);
                $order->refresh();
            }
            if (!$order->server_id) {
                throw new RuntimeException('Serveren blev ikke oprettet.');
            }
            DB::table('nodexa_subscriptions')->updateOrInsert(['order_id' => $order->id], [
                'user_id' => $order->user_id,
                'server_id' => $order->server_id,
                'status' => 'active',
                'amount' => $monthly,
                'currency' => $order->currency ?: 'DKK',
                'interval' => 'monthly',
                // The quote's invoice paid the first month.
                'next_invoice_at' => now()->addMonth(),
                'service_type' => 'game_server',
                'description' => $product->name . ' · ' . ($order->server_name ?: 'Server'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('nodexa_quotes')->where('id', $quote->id)->update(['service_type' => 'server', 'service_id' => $order->server_id, 'apply_error' => null]);
            $this->events->notify((int) $quote->user_id, 'Din server er klar', ($order->server_name ?: $product->name) . ' er oprettet.', 'services', '/client/services/server/' . $order->server_id);

            return null;
        } catch (\Throwable $e) {
            report($e);
            $warning = 'Fakturaen er betalt, men serveren kunne ikke oprettes automatisk: ' . $e->getMessage();
            DB::table('nodexa_quotes')->where('id', $quote->id)->update(['apply_error' => mb_substr($warning, 0, 500)]);
            PushService::pingAdmins('store');

            return $warning;
        }
    }

    /** Clears a failed delivery and runs it again (admin action). */
    public function retryDelivery(int $quoteId): ?string
    {
        $quote = DB::table('nodexa_quotes')->where('id', $quoteId)->first();
        if (!$quote || !$quote->invoice_id || !$quote->apply_error) {
            return null;
        }
        if (!DB::table('nodexa_invoices')->where('id', $quote->invoice_id)->where('status', 'paid')->exists()) {
            throw new RuntimeException('Fakturaen er ikke betalt endnu.');
        }
        if (empty($quote->service_type) && in_array($quote->product_type, ['game', 'vps'], true)) {
            return $this->deliverNewService($quote, DB::table('nodexa_quote_items')->where('quote_id', $quote->id)->get(), (int) $quote->invoice_id);
        }

        return $quote->apply_error;
    }

    /** "/md.", "/år" … for a subscription interval. */
    public static function intervalSuffix(?string $interval): string
    {
        $key = match (self::intervalMonths($interval)) { 3 => 'quarterly', 6 => 'semiannually', 12 => 'annually', 24 => 'biennially', default => 'monthly' };

        return self::CYCLES[$key][1];
    }

    /** The active subscription of the existing server a quote is linked to, or null. */
    public static function subscriptionFor(object $quote): ?object
    {
        if (empty($quote->service_type) || empty($quote->service_id)) {
            return null;
        }
        $query = DB::table('nodexa_subscriptions')->where('user_id', $quote->user_id)->whereIn('status', ['active', 'cancel_pending']);
        $query = $quote->service_type === 'vps'
            ? $query->where('service_type', 'flax_vps')->where('service_reference', $quote->service_id)
            : $query->where('server_id', $quote->service_id);

        return $query->orderByDesc('id')->first();
    }

    /**
     * What accepting the quote costs right now.
     *
     * Recurring lines on a quote for a server the customer already pays for are
     * added to that server's subscription. The first invoice only charges the rest
     * of the period that is already paid (e.g. paid 1 April, accepted 13 April:
     * 18 of 30 days), and every renewal after that includes the new price.
     * Without such a subscription, recurring lines are charged for a full first period.
     *
     * @return array{lines: list<array{description: string, quantity: float, unit_price: float, total: float}>,
     *               now: float, prorated: bool, subscription: ?object, increase: float, interval: ?string,
     *               period_end: ?Carbon, remaining_days: int, period_days: int}
     */
    public static function billingPlan(object $quote, iterable $items, ?Carbon $at = null): array
    {
        $at = $at ?? now();
        $sub = self::subscriptionFor($quote);
        $periodMonths = $sub ? self::intervalMonths($sub->interval) : 1;
        $end = $sub && $sub->next_invoice_at ? Carbon::parse($sub->next_invoice_at) : null;
        $prorate = $end && $end->gt($at);
        $periodDays = $remaining = 0;
        if ($prorate) {
            $start = $end->copy()->subMonthsNoOverflow($periodMonths);
            $periodDays = max(1, (int) round($start->diffInSeconds($end) / 86400));
            $remaining = (int) min($periodDays, max(1, (int) ceil($at->diffInSeconds($end) / 86400)));
        }
        $fmt = fn (Carbon $d) => $d->format('d.m.');

        $lines = [];
        $increase = 0.0;
        foreach ($items as $item) {
            $cycle = $item->billing_cycle ?? 'one_time';
            if ($cycle === 'one_time' || !isset(self::CYCLES[$cycle])) {
                $lines[] = ['description' => $item->description, 'quantity' => (float) $item->quantity, 'unit_price' => (float) $item->unit_price, 'total' => (float) $item->total];
                continue;
            }
            if ($sub) {
                // Convert the line to the subscription's billing period (e.g. yearly line, monthly subscription).
                $perPeriod = round((float) $item->total / self::CYCLES[$cycle][2] * $periodMonths, 2);
                $increase += $perPeriod;
                if ($prorate) {
                    $amount = round($perPeriod * $remaining / $periodDays, 2);
                    $lines[] = [
                        'description' => $item->description . ' (' . $fmt($at) . '–' . $fmt($end) . ', ' . $remaining . ' af ' . $periodDays . ' dage)',
                        'quantity' => 1.0, 'unit_price' => $amount, 'total' => $amount,
                    ];
                    continue;
                }
                $lines[] = ['description' => $item->description . ' (første ' . self::periodName($sub->interval) . ')', 'quantity' => 1.0, 'unit_price' => $perPeriod, 'total' => $perPeriod];
                continue;
            }
            $lines[] = [
                'description' => $item->description . ' (første ' . self::periodName($cycle) . ')',
                'quantity' => (float) $item->quantity, 'unit_price' => (float) $item->unit_price, 'total' => (float) $item->total,
            ];
        }

        return [
            'lines' => $lines,
            'now' => round(array_sum(array_column($lines, 'total')), 2),
            'prorated' => (bool) $prorate,
            'subscription' => $sub,
            'increase' => round($increase, 2),
            'interval' => $sub->interval ?? null,
            'period_end' => $end,
            'remaining_days' => $remaining,
            'period_days' => $periodDays,
        ];
    }

    /** "+4 GB RAM, +50 % CPU" for the quote's server upgrade, or null. */
    public static function upgradeText(object $quote): ?string
    {
        $gb = fn (int $mb) => rtrim(rtrim(number_format($mb / 1024, 1, ',', ''), '0'), ',') . ' GB';
        $parts = array_filter([
            ($quote->upgrade_memory ?? 0) > 0 ? '+' . $gb((int) $quote->upgrade_memory) . ' RAM' : null,
            ($quote->upgrade_cpu ?? 0) > 0 ? '+' . (int) $quote->upgrade_cpu . ' % CPU' : null,
            ($quote->upgrade_disk ?? 0) > 0 ? '+' . $gb((int) $quote->upgrade_disk) . ' disk' : null,
        ]);

        return $parts ? implode(', ', $parts) : null;
    }

    /**
     * Called when an invoice is paid. If it came from a quote on an existing server,
     * the recurring lines are added to the server's subscription and the extra
     * resources are applied. Runs once per quote. Returns a warning if the server
     * could not be changed (the payment and the new price stand).
     */
    public function applyPaidInvoice(int $invoiceId): ?string
    {
        $claimed = DB::transaction(function () use ($invoiceId) {
            $quote = DB::table('nodexa_quotes')->where('invoice_id', $invoiceId)->whereNull('applied_at')->lockForUpdate()->first();
            if (!$quote) {
                return null;
            }
            if ($quote->product_type === 'cfx_eup') {
                if ($quote->status !== 'accepted' || !DB::table('nodexa_invoices')
                    ->where('id', $invoiceId)->where('user_id', $quote->user_id)->where('status', 'paid')->exists()) {
                    return null;
                }

                $key = DB::table('nodexa_cfx_eup_keys')->where('status', 'available')->orderBy('id')->lockForUpdate()->first();
                if (!$key) {
                    $warning = 'Ingen ledige EUP Keys. Tildelingen forsøges igen automatisk.';
                    DB::table('nodexa_quotes')->where('id', $quote->id)->update(['apply_error' => $warning]);

                    return ['warning' => $warning];
                }

                $orderId = app(CfxEupService::class)->assignDirect((int) $quote->user_id, $key->id, 'EUP Key · ' . $quote->number, null);
                DB::table('nodexa_cfx_eup_orders')->where('id', $orderId)->update(['first_invoice_id' => $invoiceId]);
            }
            $items = DB::table('nodexa_quote_items')->where('quote_id', $quote->id)->get();
            $plan = self::billingPlan($quote, $items);
            if ($plan['subscription'] && $plan['increase'] > 0) {
                DB::table('nodexa_subscriptions')->where('id', $plan['subscription']->id)->update([
                    'amount' => round((float) $plan['subscription']->amount + $plan['increase'], 2),
                    'updated_at' => now(),
                ]);
            }
            // A package upgrade: the server's order now points at the new package.
            if ($quote->product_type === 'game' && $quote->service_type === 'server' && $plan['subscription'] && $plan['subscription']->order_id) {
                $package = DB::table('nodexa_store_products')->where('id', $quote->product_id)->first();
                if ($package) {
                    DB::table('nodexa_store_orders')->where('id', $plan['subscription']->order_id)->where('user_id', $quote->user_id)->update([
                        'product_id' => $package->id,
                        'amount' => round((float) $plan['subscription']->amount + $plan['increase'], 2),
                        'updated_at' => now(),
                    ]);
                }
            }
            DB::table('nodexa_quotes')->where('id', $quote->id)->update(['applied_at' => now(), 'apply_error' => null, 'updated_at' => now()]);

            return ['quote' => $quote, 'plan' => $plan];
        });
        if (!$claimed) {
            return null;
        }
        if (isset($claimed['warning'])) {
            return $claimed['warning'];
        }
        $quote = $claimed['quote'];
        $plan = $claimed['plan'];
        $warning = null;

        $hasUpgrade = ($quote->upgrade_memory + $quote->upgrade_cpu + $quote->upgrade_disk) > 0 || $quote->product_type === 'game';
        if ($hasUpgrade && $quote->service_type === 'server') {
            $expected = null;
            $failure = null;
            try {
                $server = Server::query()->findOrFail($quote->service_id);
                // 0 means unlimited in the panel, so unlimited CPU/disk stays unlimited.
                $expected = [
                    'memory' => $server->memory > 0 ? $server->memory + (int) $quote->upgrade_memory : 0,
                    'cpu' => $server->cpu > 0 ? $server->cpu + (int) $quote->upgrade_cpu : 0,
                    'disk' => $server->disk > 0 ? $server->disk + (int) $quote->upgrade_disk : 0,
                ];
                // Moving to a bigger package also raises its database, backup and port limits.
                $package = $quote->product_type === 'game' ? DB::table('nodexa_store_products')->where('id', $quote->product_id)->first() : null;
                app(BuildModificationService::class)->handle($server, $expected + [
                    'swap' => $server->swap,
                    'io' => $server->io,
                    'threads' => $server->threads,
                    'allocation_id' => $server->allocation_id,
                    'database_limit' => max((int) $server->database_limit, (int) ($package->databases ?? 0)),
                    'allocation_limit' => max((int) $server->allocation_limit, (int) ($package->allocations ?? 0)),
                    'backup_limit' => max((int) $server->backup_limit, (int) ($package->backups ?? 0)),
                    'oom_disabled' => $server->oom_disabled,
                ]);
            } catch (\Throwable $e) {
                report($e);
                // The new limits are saved before Wings is told about them. If only that
                // last step failed, Wings picks the limits up on the next server restart.
                $now = $expected ? DB::table('servers')->where('id', $quote->service_id)->first(['memory', 'cpu', 'disk']) : null;
                $saved = $now && (int) $now->memory === $expected['memory'] && (int) $now->cpu === $expected['cpu'] && (int) $now->disk === $expected['disk'];
                $failure = $saved ? null : $e;
            }
            if ($failure) {
                $warning = 'Fakturaen er betalt, men serveren kunne ikke opgraderes automatisk: ' . $failure->getMessage();
                DB::table('nodexa_quotes')->where('id', $quote->id)->update(['apply_error' => mb_substr($warning, 0, 500)]);
                PushService::pingAdmins('store');
            }
        }

        // A new server: create it now that it is paid.
        if (empty($quote->service_type) && in_array($quote->product_type, ['game', 'vps'], true)) {
            $warning = $this->deliverNewService($quote, DB::table('nodexa_quote_items')->where('quote_id', $quote->id)->get(), $invoiceId) ?? $warning;
        }

        $what = array_filter([
            self::upgradeText($quote),
            $plan['subscription'] && $plan['increase'] > 0
                ? 'nyt abonnement ' . number_format((float) $plan['subscription']->amount + $plan['increase'], 2, ',', '.') . ' ' . ($plan['subscription']->currency ?: 'DKK') . self::intervalSuffix($plan['interval'])
                : null,
        ]);
        $this->events->audit($quote->user_id, 'billing', 'quote.applied', 'Tilbud ' . $quote->number . ' er aktiveret' . ($what ? ': ' . implode(', ', $what) : ''), 'quote', $quote->id, ['invoice_id' => $invoiceId, 'error' => $warning]);
        if ($what && !$warning) {
            $this->events->notify((int) $quote->user_id, 'Opgradering aktiveret', ucfirst(implode(', ', $what)) . '.', 'billing', '/client/quotes/' . $quote->id);
        }

        return $warning;
    }

    public function decline(int $quoteId, int $userId, ?string $reason): void
    {
        $updated = DB::table('nodexa_quotes')->where('id', $quoteId)->where('user_id', $userId)->where('status', 'sent')->update([
            'status' => 'declined',
            'declined_at' => now(),
            'decline_reason' => $reason ? mb_substr($reason, 0, 500) : null,
            'updated_at' => now(),
        ]);
        if ($updated === 0) {
            throw new RuntimeException('Tilbuddet kan ikke længere afvises.');
        }
        $number = DB::table('nodexa_quotes')->where('id', $quoteId)->value('number');
        $this->events->audit($userId, 'billing', 'quote.declined', 'Tilbud ' . $number . ' er afvist', 'quote', $quoteId);
        $this->events->emit('quote.declined', ['quote_id' => $quoteId], $userId);
    }

    public function retryPaidEupQuotes(): void
    {
        $ids = DB::table('nodexa_quotes as q')
            ->join('nodexa_invoices as i', 'i.id', '=', 'q.invoice_id')
            ->where('q.product_type', 'cfx_eup')->where('q.status', 'accepted')
            ->whereNull('q.applied_at')->where('i.status', 'paid')
            ->orderBy('i.paid_at')->limit(50)->pluck('q.invoice_id');

        foreach ($ids as $id) {
            try {
                if (!DB::table('nodexa_cfx_eup_keys')->where('status', 'available')->exists()) {
                    break;
                }
                $this->applyPaidInvoice($id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    /** Marks sent quotes past their date as expired. Returns the count. */
    public function expire(): int
    {
        return DB::table('nodexa_quotes')->where('status', 'sent')->whereNotNull('valid_until')
            ->where('valid_until', '<', now()->toDateString())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }
}
