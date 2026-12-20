<?php

namespace Pterodactyl\Services\Nodexa;

use Carbon\Carbon;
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
        $this->invoiceMail($invoiceId, fn ($i, $v) => [
            'subject' => 'Ny faktura ' . $i->number,
            'preheader' => 'Faktura på ' . $v['total'] . ', forfalder ' . $v['due'] . '.',
            'badge' => ['text' => 'NY FAKTURA', 'tone' => 'info'],
            'heading' => 'Ny faktura ' . $i->number,
            'intro' => 'Der er oprettet en ny faktura til dig. Du kan betale den med kort eller kredit i kundeområdet.',
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Forfaldsdato' => $v['due']],
            'button' => ['label' => 'Se og betal fakturaen', 'url' => $v['url']],
            'outro' => 'Betal inden forfaldsdatoen, så dine services kører videre uden afbrydelse.',
        ]);
    }

    public function reminder(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, fn ($i, $v) => [
            'subject' => 'Påmindelse: faktura ' . $i->number . ' forfalder snart',
            'preheader' => 'Faktura ' . $i->number . ' på ' . $v['total'] . ' forfalder ' . $v['due'] . '.',
            'badge' => ['text' => 'FORFALDER SNART', 'tone' => 'warn'],
            'heading' => 'Din faktura forfalder snart',
            'intro' => 'Dette er en venlig påmindelse om, at faktura ' . $i->number . ' forfalder ' . $v['due'] . '.',
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Forfaldsdato' => $v['due']],
            'button' => ['label' => 'Betal fakturaen', 'url' => $v['url']],
            'outro' => 'Har du allerede betalt, kan du se bort fra denne mail.',
        ]);
    }

    public function overdue(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, fn ($i, $v) => [
            'subject' => 'Faktura ' . $i->number . ' er forfalden',
            'preheader' => 'Betal ' . $v['total'] . ' for at undgå, at dine services bliver suspenderet.',
            'badge' => ['text' => 'FORFALDEN', 'tone' => 'bad'],
            'heading' => 'Din faktura er forfalden',
            'intro' => 'Faktura ' . $i->number . ' forfaldt ' . $v['due'] . ' og er endnu ikke betalt. Tilknyttede services kan blive suspenderet, indtil betalingen er registreret.',
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Forfaldt' => $v['due']],
            'button' => ['label' => 'Betal nu', 'url' => $v['url']],
            'outro' => 'Kontakt os, hvis du har spørgsmål til fakturaen.',
        ]);
    }

    public function paid(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, fn ($i, $v) => [
            'subject' => 'Kvittering for faktura ' . $i->number,
            'preheader' => 'Tak for din betaling på ' . $v['total'] . '.',
            'badge' => ['text' => '✓ BETALT', 'tone' => 'good'],
            'heading' => 'Tak for din betaling',
            'intro' => 'Vi har modtaget din betaling. Her er din kvittering.',
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Betalt' => $v['paid']] + ($v['method'] ? ['Betalingsmetode' => $v['method']] : []),
            'button' => ['label' => 'Se og download fakturaen', 'url' => $v['url']],
            'outro' => 'Fakturaen kan altid hentes som PDF i kundeområdet.',
        ]);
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
        $money = fn ($v) => $this->money($v, $quote->currency);
        $valid = $quote->valid_until ? Carbon::parse($quote->valid_until)->locale('da')->isoFormat('D. MMMM YYYY') : null;
        $service = QuoteService::serviceFor($quote);
        $details = ['Tilbudsnummer' => $quote->number];
        if ($service) {
            $details[$service['type']] = $service['name'];
        }
        if ($product = QuoteService::productFor($quote)) {
            $details['Produkt'] = $product;
        }
        $items = DB::table('nodexa_quote_items')->where('quote_id', $quote->id)->orderBy('id')->get();
        $totals = QuoteService::totals($items);
        $recurring = QuoteService::recurringText($totals['recurring'], $quote->currency ?: 'DKK');
        if ($upgrade = QuoteService::upgradeText($quote)) {
            $details['Opgradering'] = $upgrade;
        }
        $plan = QuoteService::billingPlan($quote, $items);
        if ($plan['subscription'] && $plan['increase'] > 0) {
            // Upgrade of a server the customer already pays for: prorated now, new price after.
            $details['Betales nu'] = $money($plan['now']) . ($plan['prorated'] ? ' (hvis du accepterer i dag)' : '');
            $details['Nyt abonnement'] = $money((float) $plan['subscription']->amount + $plan['increase']) . QuoteService::intervalSuffix($plan['interval'])
                . ' (i dag ' . $money($plan['subscription']->amount) . ')';
        } else {
            $details[$recurring ? 'Første betaling' : 'Pris i alt'] = $money($quote->total);
            if ($recurring) {
                $details['Derefter'] = $recurring;
            }
        }
        if ($valid) {
            $details['Gælder til'] = $valid;
        }

        $this->send((int) $quote->user_id, [
            'subject' => 'Tilbud ' . $quote->number . ': ' . $quote->subject,
            'preheader' => 'Vi har lavet et tilbud til dig på ' . $money($quote->total) . ($valid ? '. Gælder til ' . $valid . '.' : '.'),
            'badge' => ['text' => 'NYT TILBUD', 'tone' => 'info'],
            'heading' => $quote->subject,
            'intro' => 'Vi har lavet et tilbud til dig' . ($service ? ' på ' . $service['name'] : '') . '. Se det igennem, og accepter eller afvis det i kundeområdet.',
            'details' => $details,
            'items' => $items,
            'total' => $money($quote->total),
            'vatLine' => ($vat = InvoiceSettings::vat((float) $quote->total)) ? 'Priserne er inkl. ' . InvoiceSettings::rateLabel($vat['rate']) . ' moms.' : null,
            'totalLabel' => $plan['subscription'] && $plan['increase'] > 0 ? 'Fuld pris' : ($recurring ? 'Første betaling' : 'Total'),
            'cycles' => QuoteService::CYCLES,
            'notes' => $quote->notes,
            'money' => $money,
            'button' => ['label' => 'Se tilbuddet', 'url' => url('/client/quotes/' . $quote->id)],
            'outro' => ($plan['prorated'] && $plan['increase'] > 0
                    ? 'Du betaler kun for resten af den periode, du allerede har betalt for. Beløbet beregnes den dag, du accepterer.'
                    : 'Accepterer du tilbuddet, får du en faktura med det samme.') . ($valid ? ' Tilbuddet gælder til ' . $valid . '.' : ''),
        ]);
    }

    private function invoiceMail(int $invoiceId, callable $build): void
    {
        if (!$this->enabled()) {
            return;
        }
        $invoice = DB::table('nodexa_invoices')->where('id', $invoiceId)->first();
        if (!$invoice || !empty($invoice->hidden_from_client)) {
            return;
        }
        $date = fn ($v) => $v ? Carbon::parse($v)->locale('da')->isoFormat('D. MMMM YYYY') : null;
        $methods = ['stripe' => 'Kort', 'wallet' => 'Wallet-kredit', 'manual' => 'Manuel betaling', 'bank_transfer' => 'Bankoverførsel', 'discount' => 'Rabat'];
        $vars = [
            'total' => $this->money($invoice->total, $invoice->currency),
            'due' => $date($invoice->due_at) ?? 'snarest',
            'paid' => $date($invoice->paid_at) ?? $date(now()),
            'method' => $methods[$invoice->payment_method] ?? null,
            'url' => url('/client/invoices/' . $invoice->id),
        ];
        $mail = $build($invoice, $vars);
        $mail['items'] = DB::table('nodexa_invoice_items')->where('invoice_id', $invoice->id)->orderBy('id')->get();
        $mail['total'] = $vars['total'];
        if ($vat = InvoiceSettings::vat((float) $invoice->total, $invoice->vat_amount !== null ? (float) $invoice->vat_amount : null, $invoice->vat_rate !== null ? (float) $invoice->vat_rate : null)) {
            $mail['vatLine'] = 'Heraf moms ' . InvoiceSettings::rateLabel($vat['rate']) . ': ' . $this->money($vat['vat'], $invoice->currency);
        }
        $mail['money'] = fn ($v) => $this->money($v, $invoice->currency);
        $this->send((int) $invoice->user_id, $mail);
    }

    private function send(int $userId, array $mail): void
    {
        $user = DB::table('users')->where('id', $userId)->first(['email', 'username', 'name_first', 'name_last']);
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $brand = InvoiceSettings::get('company');
        try {
            $logo = app(LogoService::class)->url();
        } catch (\Throwable) {
            $logo = null;
        }
        $footer = InvoiceSettings::get('footer');
        $cvr = trim(InvoiceSettings::get('cvr'));
        $data = $mail + [
            'brand' => $brand,
            'logoUrl' => $logo ? (str_starts_with($logo, 'http') ? $logo : rtrim((string) config('app.url'), '/') . $logo) : null,
            'name' => trim($user->name_first . ' ' . $user->name_last) ?: $user->username,
            'details' => [],
            'items' => collect(),
            'notes' => null,
            'button' => null,
            'outro' => null,
            'footer' => ($footer !== '' ? $footer : $brand . ' · Du får denne mail, fordi du har en konto hos os.') . ($cvr !== '' ? "\nCVR " . $cvr : ''),
        ];
        $subject = $mail['subject'];

        try {
            Mail::send('emails.nodexa-billing', $data, function ($message) use ($user, $subject) {
                $message->to($user->email)->subject($subject);
                CustomerMail::tag($message, 'billing');
            });
        } catch (\Throwable $e) {
            Log::warning('Billing email failed', ['user_id' => $userId, 'exception' => get_class($e)]);
        }
    }

    private function enabled(): bool
    {
        return InvoiceSettings::get('emails');
    }

    private function money(mixed $amount, ?string $currency): string
    {
        return number_format((float) $amount, 2, ',', '.') . ' ' . ($currency ?: 'DKK');
    }
}
