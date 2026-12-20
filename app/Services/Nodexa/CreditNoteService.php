<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

/**
 * Credit notes (kreditnotaer) for paid invoices, with the refund.
 *
 * A credit note can cover the whole invoice or part of it, and several can be
 * issued until the invoice is fully credited. The money goes back as Wallet
 * credit, as a Stripe refund (card/MobilePay/PayPal paid via Stripe), by bank
 * transfer (done by the admin), or not at all (e.g. a correction).
 */
class CreditNoteService
{
    public const METHODS = ['wallet' => 'Kredit på kontoen', 'stripe' => 'Tilbage til kortet (Stripe)', 'bank_transfer' => 'Bankoverførsel (du overfører selv)', 'none' => 'Ingen refundering'];

    public function __construct(private WalletService $wallet, private StripePaymentService $stripe, private NodexaEventService $events)
    {
    }

    /** Amount of the invoice not yet credited. */
    public static function remaining(object $invoice): float
    {
        $credited = (float) DB::table('nodexa_credit_notes')->where('invoice_id', $invoice->id)->sum('total');

        return round(max(0, (float) $invoice->total - $credited), 2);
    }

    /** The Stripe payment intent an invoice was paid with, if known. */
    public static function paymentIntent(object $invoice): ?string
    {
        foreach ([$invoice->stripe_payment_intent_id ?? null, $invoice->payment_reference ?? null] as $value) {
            if (is_string($value) && str_starts_with($value, 'pi_')) {
                return $value;
            }
        }

        return null;
    }

    /** Refund methods that fit how the invoice was paid. */
    public static function methodsFor(object $invoice): array
    {
        $methods = self::METHODS;
        if ($invoice->payment_method !== 'stripe' || self::paymentIntent($invoice) === null) {
            unset($methods['stripe']);
        }
        if (strtoupper((string) $invoice->currency) !== 'DKK') {
            unset($methods['wallet']);
        }

        return $methods;
    }

    /**
     * @param array<int, array{description: string, quantity?: float|string, unit_price: float|string}> $lines
     */
    public function issue(int $invoiceId, array $lines, string $method, ?string $reason, ?int $adminId): int
    {
        $invoice = DB::table('nodexa_invoices')->where('id', $invoiceId)->first();
        if (!$invoice || $invoice->status !== 'paid' && $invoice->status !== 'refunded') {
            throw new RuntimeException('Der kan kun laves kreditnota på en betalt faktura.');
        }
        if (!array_key_exists($method, self::methodsFor($invoice))) {
            throw new RuntimeException('Den valgte refundering passer ikke til fakturaen.');
        }
        $clean = [];
        foreach ($lines as $line) {
            $description = trim((string) ($line['description'] ?? ''));
            $quantity = round(max(0.01, (float) str_replace(',', '.', (string) ($line['quantity'] ?? 1))), 2);
            $price = round((float) str_replace(',', '.', (string) ($line['unit_price'] ?? 0)), 2);
            if ($description === '' || $price <= 0) {
                continue;
            }
            $clean[] = ['description' => mb_substr($description, 0, 255), 'quantity' => $quantity, 'unit_price' => $price, 'total' => round($quantity * $price, 2)];
        }
        if ($clean === []) {
            throw new RuntimeException('Tilføj mindst én linje med et beløb.');
        }
        $total = round(array_sum(array_column($clean, 'total')), 2);

        // Create the credit note first (locked against the invoice), then refund.
        $noteId = DB::transaction(function () use ($invoice, $clean, $total, $method, $reason, $adminId) {
            DB::table('nodexa_invoices')->where('id', $invoice->id)->lockForUpdate()->first();
            $remaining = self::remaining($invoice);
            if ($total > $remaining + 0.001) {
                throw new RuntimeException('Kreditnotaen kan højst være på ' . number_format($remaining, 2, ',', '.') . ' ' . $invoice->currency . ' (resten af fakturaen).');
            }
            $rate = $invoice->vat_rate !== null ? (float) $invoice->vat_rate : InvoiceSettings::get('vat_rate');
            $vat = $rate > 0 ? round($total * $rate / (100 + $rate), 2) : null;
            $id = DB::table('nodexa_credit_notes')->insertGetId([
                'invoice_id' => $invoice->id,
                'user_id' => $invoice->user_id,
                'number' => 'CN-' . now()->format('Ym') . '-' . strtoupper(Str::random(8)),
                'total' => $total,
                'vat_rate' => $rate > 0 ? $rate : null,
                'vat_amount' => $vat,
                'currency' => $invoice->currency ?: 'DKK',
                'reason' => $reason ? mb_substr($reason, 0, 500) : null,
                'refund_method' => $method,
                'created_by' => $adminId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($clean as $line) {
                DB::table('nodexa_credit_note_items')->insert($line + ['credit_note_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($total >= $remaining - 0.001) {
                DB::table('nodexa_invoices')->where('id', $invoice->id)->update(['status' => 'refunded', 'updated_at' => now()]);
            }

            return $id;
        });

        $note = DB::table('nodexa_credit_notes')->where('id', $noteId)->first();
        $this->events->audit($adminId, 'billing', 'credit_note.issued', 'Kreditnota ' . $note->number . ' på ' . number_format($total, 2, ',', '.') . ' ' . $note->currency . ' for faktura ' . $invoice->number, 'credit_note', $noteId, ['invoice_id' => $invoice->id, 'method' => $method]);
        $this->refund($note, $invoice);
        EmailTemplates::sendMessage('credit_note', (int) $invoice->user_id, [
            'kreditnota' => (string) $note->number,
            'fakturanummer' => (string) $invoice->number,
            'beløb' => number_format($total, 2, ',', '.') . ' ' . $note->currency,
            'refundering' => ['wallet' => 'Lagt på din kredit hos os', 'stripe' => 'Sendt tilbage til din betalingsmetode. Det tager typisk 5–10 dage.', 'bank_transfer' => 'Vi overfører beløbet til din bankkonto.', 'none' => 'Ingen (rettelse af fakturaen)'][$method] ?? $method,
            'årsag' => (string) ($reason ?? ''),
            'link' => url('/client/invoices/' . $invoice->id),
        ]);
        $this->events->notify((int) $invoice->user_id, 'Kreditnota ' . $note->number, 'Du har fået en kreditnota på ' . number_format($total, 2, ',', '.') . ' ' . $note->currency . ' for faktura ' . $invoice->number . '.', 'billing', '/client/invoices/' . $invoice->id);

        return $noteId;
    }

    /** Sends the money back. Safe to call again for a note whose refund failed. */
    public function refund(object $note, ?object $invoice = null): void
    {
        if ($note->refunded_at || $note->refund_method === 'none' || $note->refund_method === 'bank_transfer') {
            if (!$note->refunded_at && $note->refund_method === 'none') {
                DB::table('nodexa_credit_notes')->where('id', $note->id)->update(['refunded_at' => now()]);
            }

            return;
        }
        $invoice = $invoice ?? DB::table('nodexa_invoices')->where('id', $note->invoice_id)->first();
        $cents = (int) round((float) $note->total * 100);

        if ($note->refund_method === 'wallet') {
            $this->wallet->credit((int) $note->user_id, $cents, 'refund_credit', 'credit-note-' . $note->id, 'Kreditnota ' . $note->number, $note->created_by, 'credit_note', (int) $note->id);
            DB::table('nodexa_credit_notes')->where('id', $note->id)->update(['refunded_at' => now(), 'refund_reference' => 'wallet']);

            return;
        }

        try {
            $refundId = $this->stripe->refundPayment((string) self::paymentIntent($invoice), $cents, 'nodexa-credit-note-' . $note->id, 'Kreditnota ' . $note->number);
        } catch (\Throwable $e) {
            DB::table('nodexa_credit_notes')->where('id', $note->id)->update(['refund_reference' => mb_substr('Fejl: ' . $e->getMessage(), 0, 120)]);
            throw new RuntimeException('Kreditnotaen er oprettet, men Stripe-refunderingen fejlede: ' . $e->getMessage() . ' Prøv igen fra kreditnotaen.');
        }
        DB::table('nodexa_credit_notes')->where('id', $note->id)->update(['refunded_at' => now(), 'refund_reference' => $refundId]);
    }

    /** Admin marks a bank transfer refund as done. */
    public function markRefunded(int $noteId, ?string $reference): void
    {
        DB::table('nodexa_credit_notes')->where('id', $noteId)->whereNull('refunded_at')->update([
            'refunded_at' => now(),
            'refund_reference' => $reference ? mb_substr($reference, 0, 120) : 'manuel',
            'updated_at' => now(),
        ]);
    }
}
