<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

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
        return ['monthly' => 'måned', 'quarterly' => 'kvartal', 'semiannually' => 'halvår', 'annually' => 'år', 'biennially' => '2 år'][$cycle] ?? 'periode';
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
    public function save(?int $quoteId, int $userId, string $subject, ?string $notes, ?string $validUntil, array $items, ?int $adminId, ?string $service = null, ?string $product = null): int
    {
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

        return DB::transaction(function () use ($quoteId, $userId, $subject, $notes, $validUntil, $lines, $total, $adminId, $serviceType, $serviceId, $productType, $productId) {
            $values = [
                'user_id' => $userId,
                'service_type' => $serviceType,
                'service_id' => $serviceId,
                'product_type' => $productType,
                'product_id' => $productId,
                'subject' => mb_substr($subject, 0, 160),
                'notes' => $notes,
                'valid_until' => $validUntil,
                'subtotal' => $total,
                'total' => $total,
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
                    'currency' => 'DKK',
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
    public function accept(int $quoteId, int $userId): int
    {
        $result = DB::transaction(function () use ($quoteId, $userId) {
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

            $invoiceId = DB::table('nodexa_invoices')->insertGetId([
                'user_id' => $userId,
                'number' => 'NX-' . now()->format('Ym') . '-' . strtoupper(Str::random(8)),
                'status' => 'unpaid',
                'subtotal' => $quote->subtotal,
                'tax' => 0,
                'total' => $quote->total,
                'currency' => $quote->currency,
                'due_at' => now()->addDays(7),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $items = DB::table('nodexa_quote_items')->where('quote_id', $quoteId)->orderBy('id')->get();
            foreach ($items as $item) {
                DB::table('nodexa_invoice_items')->insert([
                    'invoice_id' => $invoiceId,
                    'description' => mb_substr($item->description . (($item->billing_cycle ?? 'one_time') !== 'one_time' ? ' (første ' . self::periodName($item->billing_cycle) . ')' : ''), 0, 255),
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'total' => $item->total,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('nodexa_quotes')->where('id', $quoteId)->update([
                'status' => 'accepted',
                'accepted_at' => now(),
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

    /** Marks sent quotes past their date as expired. Returns the count. */
    public function expire(): int
    {
        return DB::table('nodexa_quotes')->where('status', 'sent')->whereNotNull('valid_until')
            ->where('valid_until', '<', now()->toDateString())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }
}
