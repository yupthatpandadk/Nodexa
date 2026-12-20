<?php

namespace Pterodactyl\Http\Controllers;

use RuntimeException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Query\Builder;
use Pterodactyl\Services\Nodexa\InvoicePdf;
use Pterodactyl\Services\Nodexa\QuoteService;
use Pterodactyl\Services\Knowledgebase\KnowledgebaseRenderer;

/**
 * WHMCS-style extras in the Client Area: announcements, email history,
 * account contacts and quotes.
 */
class ClientExtrasController extends Controller
{
    public const EMAIL_CATEGORIES = ['billing' => 'Fakturering', 'support' => 'Support', 'services' => 'Services', 'security' => 'Sikkerhed', 'general' => 'Generelt'];
    public const MAX_CONTACTS = 10;

    // Announcements -----------------------------------------------------

    public static function publishedAnnouncements(): Builder
    {
        return DB::table('nodexa_announcements')->where('published', true)
            ->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function announcements(): View
    {
        return view('store.client.announcements.index', [
            'announcements' => self::publishedAnnouncements()->orderByDesc('pinned')->orderByDesc('published_at')->paginate(10),
        ]);
    }

    public function announcement(int $announcement, KnowledgebaseRenderer $renderer): View
    {
        $row = self::publishedAnnouncements()->where('id', $announcement)->first();
        abort_unless($row, 404);

        return view('store.client.announcements.show', [
            'announcement' => $row,
            'html' => $renderer->render($row->body),
            'recent' => self::publishedAnnouncements()->where('id', '!=', $row->id)->orderByDesc('published_at')->limit(5)->get(['id', 'title', 'published_at']),
        ]);
    }

    // Email history -----------------------------------------------------

    public function emails(Request $request): View
    {
        $category = $request->query('category');
        $query = DB::table('nodexa_email_logs')->where('user_id', $request->user()->id);
        if ($category && array_key_exists($category, self::EMAIL_CATEGORIES)) {
            $query->where('category', $category);
        }

        return view('store.client.emails.index', [
            'emails' => $query->orderByDesc('sent_at')->orderByDesc('id')->paginate(25, ['id', 'subject', 'category', 'redacted', 'cc', 'sent_at'])->withQueryString(),
            'category' => $category,
        ]);
    }

    public function email(Request $request, int $email): View
    {
        $row = $this->findEmail($request, $email);

        return view('store.client.emails.show', ['email' => $row]);
    }

    /** The mail's own HTML, shown in a sandboxed iframe on the email page. */
    public function emailBody(Request $request, int $email): Response
    {
        return self::emailBodyResponse($this->findEmail($request, $email));
    }

    /** The logged mail's HTML with a strict sandbox policy (also used by the admin view). */
    public static function emailBodyResponse(object $row): Response
    {
        $body = '';
        if (!$row->redacted && $row->body_encrypted) {
            try {
                $body = Crypt::decryptString($row->body_encrypted);
            } catch (\Throwable) {
                $body = '';
            }
        }
        if ($body === '') {
            $body = '<p style="font-family:Arial,sans-serif;color:#64748b;padding:20px">Indholdet af denne mail vises ikke.</p>';
        } elseif (!preg_match('/<(html|body|div|p|table)\b/i', $body)) {
            $body = '<pre style="font-family:Arial,sans-serif;white-space:pre-wrap;padding:20px">' . e($body) . '</pre>';
        }

        return response($body, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            // No scripts, no forms, no plugins; images over https only.
            'Content-Security-Policy' => "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; font-src https: data:; sandbox allow-popups allow-popups-to-escape-sandbox; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function findEmail(Request $request, int $email): object
    {
        $row = DB::table('nodexa_email_logs')->where('user_id', $request->user()->id)->where('id', $email)->first();
        abort_unless($row, 404);

        return $row;
    }

    // Contacts ----------------------------------------------------------

    public function contacts(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $teams = DB::table('nodexa_organizations as o')
            ->join('nodexa_organization_members as m', 'm.organization_id', '=', 'o.id')
            ->where('m.user_id', $userId)
            ->select('o.id', 'o.name', 'm.role')
            ->selectSub(fn ($q) => $q->from('nodexa_organization_members as mm')->whereColumn('mm.organization_id', 'o.id')->selectRaw('count(*)'), 'members')
            ->selectSub(fn ($q) => $q->from('nodexa_organization_servers as os')->whereColumn('os.organization_id', 'o.id')->selectRaw('count(*)'), 'servers')
            ->orderBy('o.name')->get();

        return view('store.client.contacts', [
            'contacts' => DB::table('nodexa_account_contacts')->where('user_id', $userId)->orderBy('name')->get(),
            'teams' => $teams,
            'edit' => $request->query('edit') ? DB::table('nodexa_account_contacts')->where('user_id', $userId)->where('id', (int) $request->query('edit'))->first() : null,
        ]);
    }

    public function storeContact(Request $request): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        if (DB::table('nodexa_account_contacts')->where('user_id', $userId)->count() >= self::MAX_CONTACTS) {
            return back()->with('error', 'Du kan højst have ' . self::MAX_CONTACTS . ' kontakter.');
        }
        $data = $this->validatedContact($request, $userId, null);
        DB::table('nodexa_account_contacts')->insert($data + ['user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('store.client.contacts')->with('success', 'Kontakten er tilføjet.');
    }

    public function updateContact(Request $request, int $contact): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless(DB::table('nodexa_account_contacts')->where('user_id', $userId)->where('id', $contact)->exists(), 404);
        $data = $this->validatedContact($request, $userId, $contact);
        DB::table('nodexa_account_contacts')->where('id', $contact)->update($data + ['updated_at' => now()]);

        return redirect()->route('store.client.contacts')->with('success', 'Kontakten er opdateret.');
    }

    public function destroyContact(Request $request, int $contact): RedirectResponse
    {
        DB::table('nodexa_account_contacts')->where('user_id', $request->user()->id)->where('id', $contact)->delete();

        return redirect()->route('store.client.contacts')->with('success', 'Kontakten er fjernet.');
    }

    private function validatedContact(Request $request, int $userId, ?int $contactId): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email:rfc|max:191',
            'phone' => 'nullable|string|max:40',
            'title' => 'nullable|string|max:80',
            'notify_billing' => 'nullable|boolean',
            'notify_support' => 'nullable|boolean',
            'notify_services' => 'nullable|boolean',
        ]);
        $email = mb_strtolower(trim($data['email']));
        if ($email === mb_strtolower((string) $request->user()->email)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'Det er din egen e-mail. Du får allerede alle mails.']);
        }
        $duplicate = DB::table('nodexa_account_contacts')->where('user_id', $userId)->where('email', $email)
            ->when($contactId, fn ($q) => $q->where('id', '!=', $contactId))->exists();
        if ($duplicate) {
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'Der findes allerede en kontakt med denne e-mail.']);
        }

        return [
            'name' => $data['name'],
            'email' => $email,
            'phone' => $data['phone'] ?? null,
            'title' => $data['title'] ?? null,
            'notify_billing' => (bool) ($data['notify_billing'] ?? false),
            'notify_support' => (bool) ($data['notify_support'] ?? false),
            'notify_services' => (bool) ($data['notify_services'] ?? false),
        ];
    }

    // Quotes ------------------------------------------------------------

    public function quotes(Request $request, QuoteService $quotes): View
    {
        $quotes->expire();

        return view('store.client.quotes.index', [
            'quotes' => $this->visibleQuotes((int) $request->user()->id)->orderByDesc('id')->paginate(20),
        ]);
    }

    public function quote(Request $request, int $quote, QuoteService $quotes): View
    {
        $quotes->expire();
        $row = $this->findQuote($request, $quote);

        return view('store.client.quotes.show', [
            'quote' => $row,
            'items' => DB::table('nodexa_quote_items')->where('quote_id', $row->id)->orderBy('id')->get(),
            'company' => $this->company(),
            'customer' => $request->user(),
            'service' => QuoteService::serviceFor($row),
            'product' => QuoteService::productFor($row),
        ]);
    }

    public function acceptQuote(Request $request, int $quote, QuoteService $quotes): RedirectResponse
    {
        $this->findQuote($request, $quote);
        $data = $request->validate(['confirm' => 'accepted', 'server_name' => 'nullable|string|max:80']);
        try {
            $invoiceId = $quotes->accept($quote, (int) $request->user()->id, $data['server_name'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('store.client.invoices.show', $invoiceId)->with('success', 'Tak! Tilbuddet er accepteret, og her er fakturaen. Vi går i gang, når den er betalt.');
    }

    public function declineQuote(Request $request, int $quote, QuoteService $quotes): RedirectResponse
    {
        $this->findQuote($request, $quote);
        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        try {
            $quotes->decline($quote, (int) $request->user()->id, $data['reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('store.client.quotes.show', $quote)->with('success', 'Tilbuddet er afvist. Tak for dit svar.');
    }

    public function quotePdf(Request $request, int $quote, InvoicePdf $pdf): Response
    {
        $row = $this->findQuote($request, $quote);
        $items = DB::table('nodexa_quote_items')->where('quote_id', $row->id)->orderBy('id')->get();
        $recurring = QuoteService::recurringText(QuoteService::totals($items)['recurring'], $row->currency ?: 'DKK');
        $items = $items->map(function ($item) {
            $cycle = $item->billing_cycle ?? 'one_time';
            if ($cycle !== 'one_time') {
                $item->description .= ' (' . mb_strtolower(QuoteService::CYCLES[$cycle][0] ?? '') . ')';
            }

            return $item;
        });
        $product = QuoteService::productFor($row);
        $filename = 'Tilbud-' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $row->number) . '.pdf';

        return response($pdf->render($row, $items, $request->user(), $this->company(), [
            'title' => 'TILBUD',
            'statuses' => ['sent' => 'AFVENTER SVAR', 'accepted' => 'ACCEPTERET', 'declined' => 'AFVIST', 'expired' => 'UDLØBET'],
            'to' => 'TILBUD TIL',
            'date_label' => 'DATO',
            'date' => $row->sent_at ?? $row->created_at,
            'due_label' => 'GÆLDER TIL',
            'due' => $row->valid_until,
            'notes' => trim(implode("\n", array_filter([
                $product ? 'Produkt: ' . $product : null,
                $recurring ? 'Første betaling er totalen ovenfor. Derefter: ' . $recurring . '.' : null,
                $row->notes,
            ]))),
            'footer' => 'Accepter tilbuddet i kundeområdet.',
            'vat' => \Pterodactyl\Services\Nodexa\InvoiceSettings::vat((float) $row->total),
        ]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline') . '; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Drafts are never shown to the customer. */
    private function visibleQuotes(int $userId): Builder
    {
        return DB::table('nodexa_quotes')->where('user_id', $userId)->where('status', '!=', 'draft');
    }

    private function findQuote(Request $request, int $quote): object
    {
        $row = $this->visibleQuotes((int) $request->user()->id)->where('id', $quote)->first();
        abort_unless($row, 404);

        return $row;
    }

    private function company(): array
    {
        return \Pterodactyl\Services\Nodexa\InvoiceSettings::company();
    }
}
