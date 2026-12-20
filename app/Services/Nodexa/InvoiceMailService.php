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
        $this->invoiceMail($invoiceId, 'invoice_created', fn ($i, $v) => [
            'preheader' => 'Faktura på ' . $v['total'] . ', forfalder ' . $v['due'] . '.',
            'badge' => ['text' => 'NY FAKTURA', 'tone' => 'info'],
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Forfaldsdato' => $v['due']],
        ]);
    }

    public function reminder(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, 'invoice_reminder', fn ($i, $v) => [
            'preheader' => 'Faktura ' . $i->number . ' på ' . $v['total'] . ' forfalder ' . $v['due'] . '.',
            'badge' => ['text' => 'FORFALDER SNART', 'tone' => 'warn'],
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Forfaldsdato' => $v['due']],
        ]);
    }

    public function overdue(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, 'invoice_overdue', fn ($i, $v) => [
            'preheader' => 'Betal ' . $v['total'] . ' for at undgå, at dine services bliver suspenderet.',
            'badge' => ['text' => (float) ($i->late_fee ?? 0) > 0 ? 'RYKKER' : 'FORFALDEN', 'tone' => 'bad'],
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Forfaldt' => $v['due']]
                + ((float) ($i->late_fee ?? 0) > 0 ? ['Heraf rykkergebyr' => $this->money($i->late_fee, $i->currency)] : []),
        ]);
    }

    public function paid(int $invoiceId): void
    {
        $this->invoiceMail($invoiceId, 'invoice_paid', fn ($i, $v) => [
            'preheader' => 'Tak for din betaling på ' . $v['total'] . '.',
            'badge' => ['text' => '✓ BETALT', 'tone' => 'good'],
            'details' => ['Fakturanummer' => $i->number, 'Beløb' => $v['total'], 'Betalt' => $v['paid']] + ($v['method'] ? ['Betalingsmetode' => $v['method']] : []),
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

        if (!EmailTemplates::enabled('quote')) {
            return;
        }
        $upgradeQuote = $plan['subscription'] && $plan['increase'] > 0;
        $texts = EmailTemplates::render('quote', [
            'tilbudsnummer' => $quote->number, 'emne' => $quote->subject,
            'beløb' => $money($quote->total), 'gyldig_til' => $valid ?? '', 'link' => url('/client/quotes/' . $quote->id),
            'betales_nu' => $money($upgradeQuote ? $plan['now'] : $quote->total),
            'derefter' => $upgradeQuote
                ? $money((float) $plan['subscription']->amount + $plan['increase']) . QuoteService::intervalSuffix($plan['interval'])
                : ($recurring ?: ''),
        ], (int) $quote->user_id);
        $this->send((int) $quote->user_id, [
            'subject' => $texts['subject'],
            'preheader' => 'Vi har lavet et tilbud til dig på ' . $money($quote->total) . ($valid ? '. Gælder til ' . $valid . '.' : '.'),
            'badge' => ['text' => 'NYT TILBUD', 'tone' => 'info'],
            'heading' => $texts['heading'] ?? $quote->subject,
            'intro' => $texts['intro'] ?? 'Vi har lavet et tilbud til dig' . ($service ? ' på ' . $service['name'] : '') . '. Se det igennem, og accepter eller afvis det i kundeområdet.',
            'details' => $details,
            'items' => $items,
            'total' => $money($quote->total),
            'vatLine' => ($vat = InvoiceSettings::vat((float) $quote->total)) ? 'Priserne er inkl. ' . InvoiceSettings::rateLabel($vat['rate']) . ' moms.' : null,
            'totalLabel' => $plan['subscription'] && $plan['increase'] > 0 ? 'Fuld pris' : ($recurring ? 'Første betaling' : 'Total'),
            'cycles' => QuoteService::CYCLES,
            'notes' => $quote->notes,
            'money' => $money,
            'button' => ['label' => $texts['button'] ?? 'Se tilbuddet', 'url' => url('/client/quotes/' . $quote->id)],
            'outro' => $texts['outro'] ?? ($plan['prorated'] && $plan['increase'] > 0
                    ? 'Du betaler kun for resten af den periode, du allerede har betalt for. Beløbet beregnes den dag, du accepterer.'
                    : 'Accepterer du tilbuddet, får du en faktura med det samme.') . ($valid ? ' Tilbuddet gælder til ' . $valid . '.' : ''),
        ]);
    }

    private function invoiceMail(int $invoiceId, string $template, callable $build): void
    {
        if (!$this->enabled() || !EmailTemplates::enabled($template)) {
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
        $texts = EmailTemplates::render($template, [
            'fakturanummer' => $invoice->number, 'beløb' => $vars['total'], 'fakturadato' => $date($invoice->created_at) ?? '',
            'forfaldsdato' => $vars['due'], 'betalt_dato' => $vars['paid'], 'link' => $vars['url'],
            'betalingsmetode' => $vars['method'] ?? '',
            'rykkergebyr' => (float) ($invoice->late_fee ?? 0) > 0 ? $this->money($invoice->late_fee, $invoice->currency) : '',
            'dage_forfalden' => $invoice->due_at && Carbon::parse($invoice->due_at)->isPast() ? (string) (int) Carbon::parse($invoice->due_at)->diffInDays(now()) : '0',
            'services' => $this->servicesFor($invoice),
        ], (int) $invoice->user_id);
        $mail = $build($invoice, $vars) + [
            'subject' => $texts['subject'],
            'heading' => $texts['heading'] ?? $texts['subject'],
            'intro' => $texts['intro'],
            'outro' => $texts['outro'],
            'button' => ['label' => $texts['button'] ?? 'Se fakturaen', 'url' => $vars['url']],
        ];
        $mail['items'] = DB::table('nodexa_invoice_items')->where('invoice_id', $invoice->id)->orderBy('id')->get();
        $mail['total'] = $vars['total'];
        if ($vat = InvoiceSettings::invoiceVat($invoice)) {
            $mail['vatLine'] = 'Heraf moms ' . InvoiceSettings::rateLabel($vat['rate']) . ': ' . $this->money($vat['vat'], $invoice->currency);
        }
        $mail['money'] = fn ($v) => $this->money($v, $invoice->currency);
        $this->send((int) $invoice->user_id, $mail);
    }

    /** Names of the services an invoice covers, for {services}. */
    private function servicesFor(object $invoice): string
    {
        if ($invoice->subscription_id) {
            $sub = DB::table('nodexa_subscriptions as s')->leftJoin('servers as v', 'v.id', '=', 's.server_id')
                ->where('s.id', $invoice->subscription_id)->first(['v.name as server_name', 's.description', 's.service_type']);
            if ($sub && ($sub->server_name || $sub->description)) {
                return (string) ($sub->server_name ?: $sub->description);
            }
        }

        return DB::table('nodexa_invoice_items')->where('invoice_id', $invoice->id)->orderBy('id')->limit(3)->pluck('description')->implode(', ');
    }


    /** Everything the emails.nodexa-billing view needs. */
    public function viewData(array $mail, string $name): array
    {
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
            'name' => $name,
            'details' => [],
            'items' => collect(),
            'notes' => null,
            'button' => null,
            'outro' => null,
            'footer' => ($footer !== '' ? $footer : $brand . ' · Du får denne mail, fordi du har en konto hos os.') . ($cvr !== '' ? "\nCVR " . $cvr : ''),
        ];

        return $data;
    }

    private function send(int $userId, array $mail): void
    {
        $user = DB::table('users')->where('id', $userId)->first(['email', 'username', 'name_first', 'name_last']);
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $data = $this->viewData($mail, trim($user->name_first . ' ' . $user->name_last) ?: $user->username);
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
