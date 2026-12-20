<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Renders a credit note with the invoice PDF writer. */
class CreditNotePdf
{
    public function __construct(private InvoicePdf $pdf)
    {
    }

    public function response(object $note, bool $download = false): Response
    {
        $invoice = DB::table('nodexa_invoices')->where('id', $note->invoice_id)->first();
        $customer = DB::table('users')->where('id', $note->user_id)->first();
        $items = DB::table('nodexa_credit_note_items')->where('credit_note_id', $note->id)->orderBy('id')->get();
        $doc = (object) [
            'number' => $note->number, 'status' => 'credit', 'created_at' => $note->created_at, 'currency' => $note->currency,
            'subtotal' => $note->total, 'discount' => 0, 'tax' => 0, 'total' => $note->total,
        ];
        $notes = array_filter([
            'Krediterer faktura ' . ($invoice->number ?? '#' . $note->invoice_id) . '.',
            $note->reason ? 'Årsag: ' . $note->reason : null,
            'Refundering: ' . (CreditNoteService::METHODS[$note->refund_method] ?? $note->refund_method) . ($note->refunded_at ? ' (gennemført ' . \Carbon\Carbon::parse($note->refunded_at)->format('d.m.Y') . ')' : ''),
        ]);
        $vat = $note->vat_amount !== null ? ['rate' => (float) $note->vat_rate, 'vat' => (float) $note->vat_amount, 'net' => round((float) $note->total - (float) $note->vat_amount, 2)] : null;
        $body = $this->pdf->render($doc, $items, $customer, InvoiceSettings::company(), [
            'title' => 'KREDITNOTA',
            'statuses' => ['credit' => 'KREDITNOTA'],
            'to' => 'KREDITNOTA TIL',
            'date_label' => 'DATO',
            'due_label' => 'FAKTURADATO',
            'due' => $invoice->created_at ?? null,
            'notes' => implode("\n", $notes),
            'footer' => 'Kreditnota udstedt af ' . (InvoiceSettings::company()['name'] ?? 'os') . '.',
            'vat' => $vat,
        ]);
        $filename = 'Kreditnota-' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $note->number) . '.pdf';

        return response($body, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
