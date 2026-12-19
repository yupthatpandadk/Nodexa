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

    public function __construct(private NodexaEventService $events)
    {
    }

    /**
     * @param array<int, array{description: string, quantity: float|int|string, unit_price: float|int|string}> $items
     */
    public function save(?int $quoteId, int $userId, string $subject, ?string $notes, ?string $validUntil, array $items, ?int $adminId, ?string $service = null): int
    {
        [$serviceType, $serviceId] = $this->parseService($userId, $service);
        $lines = [];
        foreach ($items as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            if ($description === '') {
                continue;
            }
            $quantity = round(max(0.01, (float) str_replace(',', '.', (string) ($item['quantity'] ?? 1))), 2);
            $price = round((float) str_replace(',', '.', (string) ($item['unit_price'] ?? 0)), 2);
            $lines[] = ['description' => mb_substr($description, 0, 255), 'quantity' => $quantity, 'unit_price' => $price, 'total' => round($quantity * $price, 2)];
        }
        if ($lines === []) {
            throw new RuntimeException('Tilføj mindst én linje til tilbuddet.');
        }
        $total = round(array_sum(array_column($lines, 'total')), 2);
        if ($total <= 0) {
            throw new RuntimeException('Tilbuddets total skal være over 0.');
        }

        return DB::transaction(function () use ($quoteId, $userId, $subject, $notes, $validUntil, $lines, $total, $adminId, $serviceType, $serviceId) {
            $values = [
                'user_id' => $userId,
                'service_type' => $serviceType,
                'service_id' => $serviceId,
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
                    'description' => $item->description,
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
