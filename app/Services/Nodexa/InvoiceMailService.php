<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Billing emails like WHMCS sends them: new invoice, reminder, overdue,
 * receipt and quote. Copies go to the account's billing contacts.
 * Turn them off with NODEXA_INVOICE_EMAILS=false.
 */
class InvoiceMailService
{
    public function created(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, 'Ny faktura {number}', "Der er oprettet en ny faktura til dig.\n\nFaktura: {number}\nBeløb: {total}\nForfalder: {due}\n\nSe og betal fakturaen her:\n{url}");
    }

    public function reminder(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, 'Påmindelse: faktura {number} forfalder snart', "Dette er en venlig påmindelse om, at faktura {number} på {total} forfalder {due}.\n\nBetal den her, så dine services kører videre uden afbrydelse:\n{url}\n\nHar du allerede betalt, kan du se bort fra denne mail.");
    }

    public function overdue(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, 'Faktura {number} er forfalden', "Faktura {number} på {total} forfaldt {due} og er endnu ikke betalt.\n\nTilknyttede services kan blive suspenderet, indtil betalingen er registreret. Betal fakturaen her:\n{url}\n\nKontakt os, hvis du har spørgsmål til fakturaen.");
    }

    public function paid(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, 'Kvittering for faktura {number}', "Tak for din betaling.\n\nFaktura: {number}\nBeløb: {total}\nBetalt: {paid}\n\nDu kan se og downloade fakturaen her:\n{url}");
    }

    public function quote(int $quoteId): void
    {
        if (!$this->enabled()) {
            return;
        }
        $quote = DB::table('nodexa_quotes')->where('id', $quoteId)->first();
        if (!$quote) {
            return;
        }
        $vars = [
            '{number}' => $quote->number,
            '{subject}' => $quote->subject,
            '{total}' => $this->money($quote->total, $quote->currency),
            '{valid}' => $quote->valid_until ? \Carbon\Carbon::parse($quote->valid_until)->format('d.m.Y') : 'indtil videre',
            '{url}' => url('/client/quotes/' . $quote->id),
        ];
        $this->send((int) $quote->user_id, 'Tilbud {number}: {subject}', "Vi har lavet et tilbud til dig.\n\nTilbud: {number}\nEmne: {subject}\nPris: {total}\nGælder til: {valid}\n\nSe tilbuddet, og accepter eller afvis det her:\n{url}", $vars);
    }

    private function invoiceMail(int $invoiceId, string $subject, string $body): void
    {
        if (!$this->enabled()) {
            return;
        }
        $invoice = DB::table('nodexa_invoices')->where('id', $invoiceId)->first();
        if (!$invoice || !empty($invoice->hidden_from_client)) {
            return;
        }
        $vars = [
            '{number}' => $invoice->number,
            '{total}' => $this->money($invoice->total, $invoice->currency),
            '{due}' => $invoice->due_at ? \Carbon\Carbon::parse($invoice->due_at)->format('d.m.Y') : 'snarest',
            '{paid}' => $invoice->paid_at ? \Carbon\Carbon::parse($invoice->paid_at)->format('d.m.Y') : now()->format('d.m.Y'),
            '{url}' => url('/client/invoices/' . $invoice->id),
        ];
        $this->send((int) $invoice->user_id, $subject, $body, $vars);
    }

    private function send(int $userId, string $subject, string $body, array $vars): void
    {
        $user = DB::table('users')->where('id', $userId)->first(['email', 'username', 'name_first', 'name_last']);
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $name = trim($user->name_first . ' ' . $user->name_last) ?: $user->username;
        $company = (string) config('nodexa.invoice.company', config('app.name', 'Nodexa'));
        $subject = strtr($subject, $vars);
        $text = 'Hej ' . $name . ",\n\n" . strtr($body, $vars) . "\n\nVenlig hilsen\n" . $company;

        try {
            Mail::send('emails.nodexa-message', ['recipient' => $name, 'body' => $text], function ($mail) use ($user, $subject) {
                $mail->to($user->email)->subject($subject);
                CustomerMail::tag($mail, 'billing');
            });
        } catch (\Throwable $e) {
            Log::warning('Billing email failed', ['user_id' => $userId, 'exception' => get_class($e)]);
        }
    }

    private function enabled(): bool
    {
        return (bool) config('nodexa.invoice.emails', true);
    }

    private function money(mixed $amount, ?string $currency): string
    {
        return number_format((float) $amount, 2, ',', '.') . ' ' . ($currency ?: 'DKK');
    }
}
