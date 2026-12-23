<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Query\Builder;
use Pterodactyl\Services\Nodexa\InvoicePdf;
use Pterodactyl\Services\Nodexa\AutoPayService;
use Pterodactyl\Services\Nodexa\CustomerBranding;
use Pterodactyl\Services\Nodexa\StripePaymentService;
use Pterodactyl\Services\Nodexa\InvoiceCheckoutService;

/**
 * WHMCS-style invoices: list, invoice page with "Betal nu", PDF download.
 */
class ClientInvoicesController extends Controller
{
    public const STATUS_LABELS = [
        'unpaid' => 'Ubetalt',
        'overdue' => 'Forfalden',
        'paid' => 'Betalt',
        'cancelled' => 'Annulleret',
        'refunded' => 'Refunderet',
    ];

    /** Sidebar filters: key => [label, statuses]. "unpaid" includes overdue, like WHMCS. */
    private const FILTERS = [
        'unpaid' => ['Ubetalte', ['unpaid', 'overdue']],
        'overdue' => ['Forfaldne', ['overdue']],
        'paid' => ['Betalte', ['paid']],
        'cancelled' => ['Annullerede', ['cancelled']],
        'refunded' => ['Refunderede', ['refunded']],
    ];

    public function __construct(private InvoiceCheckoutService $checkout)
    {
    }

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $status = (string) $request->query('status', '');
        if (!array_key_exists($status, self::FILTERS)) {
            $status = '';
        }

        $counts = $this->visible($userId)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $filters = ['' => ['Alle fakturaer', (int) $counts->sum()]];
        foreach (self::FILTERS as $key => [$label, $statuses]) {
            $filters[$key] = [$label, (int) collect($statuses)->sum(fn ($s) => $counts[$s] ?? 0)];
        }

        $invoices = $this->visible($userId)
            ->when($status !== '', fn ($q) => $q->whereIn('status', self::FILTERS[$status][1]))
            ->orderByRaw("CASE status WHEN 'overdue' THEN 0 WHEN 'unpaid' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $due = $this->visible($userId)->whereIn('status', ['unpaid', 'overdue'])
            ->selectRaw('currency, SUM(total) as amount')->groupBy('currency')->get();

        return view('store.client.invoices.index', [
            'invoices' => $invoices,
            'filters' => $filters,
            'status' => $status,
            'labels' => self::STATUS_LABELS,
            'due' => $due,
            'autopay' => AutoPayService::available() ? ['method' => app(AutoPayService::class)->method($userId)] : null,
        ]);
    }

    public function show(Request $request, int $invoice): View
    {
        $user = $request->user();
        $row = $this->find((int) $user->id, $invoice);
        $items = DB::table('nodexa_invoice_items')->where('invoice_id', $row->id)->orderBy('id')->get();

        return view('store.client.invoices.show', [
            'autopayMethod' => AutoPayService::available() ? app(AutoPayService::class)->method((int) $user->id) : null,
            'invoice' => $row,
            'items' => $items,
            'service' => $this->serviceFor($row),
            'options' => $this->checkout->options($row, (int) $user->id),
            'labels' => self::STATUS_LABELS,
            'company' => $this->company(),
            'customer' => $user,
            'creditNotes' => \Illuminate\Support\Facades\Schema::hasTable('nodexa_credit_notes') ? DB::table('nodexa_credit_notes')->where('invoice_id', $row->id)->orderBy('id')->get() : collect(),
        ]);
    }

    public function creditNotePdf(Request $request, int $invoice, int $note, \Pterodactyl\Services\Nodexa\CreditNotePdf $pdf): Response
    {
        $row = $this->find((int) $request->user()->id, $invoice);
        $credit = DB::table('nodexa_credit_notes')->where('id', $note)->where('invoice_id', $row->id)->where('user_id', $request->user()->id)->first();
        abort_unless($credit, 404);

        return $pdf->response($credit, $request->boolean('download'));
    }

    public function reportTransfer(Request $request, int $invoice, InvoiceCheckoutService $checkout): RedirectResponse
    {
        try {
            $checkout->reportTransfer($invoice, (int) $request->user()->id);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Tak! Vi markerer fakturaen som betalt, så snart overførslen er modtaget. Det tager normalt 1–2 bankdage.');
    }

    public function payWallet(Request $request, int $invoice): RedirectResponse
    {
        try {
            $result = $this->checkout->payWithWallet($invoice, (int) $request->user()->id);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['invoice' => CustomerBranding::errorMessage($exception)]);
        }

        $redirect = redirect()->route('store.client.invoices.show', $invoice)->with('success', 'Tak! Fakturaen er betalt med din Wallet-kredit.');

        return $result['warning'] ? $redirect->with('warning', 'Betalingen er registreret, men servicen kunne ikke opdateres automatisk. Support er underrettet.') : $redirect;
    }

    public function payCard(Request $request, int $invoice): RedirectResponse
    {
        try {
            $session = $this->checkout->startCardPayment($invoice, (int) $request->user()->id);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['invoice' => CustomerBranding::errorMessage($exception)]);
        }

        return $session['paid']
            ? redirect()->route('store.client.invoices.show', $invoice)->with('success', 'Fakturaen er betalt.')
            : redirect()->away($session['url']);
    }

    /** Save a card for automatic payment (Stripe Checkout in setup mode). */
    public function autopaySetup(Request $request, AutoPayService $autopay): RedirectResponse
    {
        try {
            return redirect()->away($autopay->startSetup((int) $request->user()->id));
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('store.client.invoices')->withErrors(['invoice' => CustomerBranding::errorMessage($exception)]);
        }
    }

    public function autopayReturn(Request $request, AutoPayService $autopay): RedirectResponse
    {
        try {
            $method = $autopay->completeSetup((int) $request->user()->id, trim((string) $request->query('session_id')));
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('store.client.invoices')->withErrors(['invoice' => CustomerBranding::errorMessage($exception)]);
        }

        return redirect()->route('store.client.invoices')->with('success', 'Automatisk betaling er slået til med ' . AutoPayService::label($method) . '. Fakturaer trækkes på forfaldsdagen.');
    }

    public function autopayDisable(Request $request, AutoPayService $autopay): RedirectResponse
    {
        $autopay->disable((int) $request->user()->id);

        return redirect()->route('store.client.invoices')->with('success', 'Automatisk betaling er slået fra, og kortet er fjernet.');
    }

    public function cardReturn(Request $request, int $invoice, StripePaymentService $stripe): RedirectResponse
    {
        $sessionId = trim((string) $request->query('session_id'));
        $redirect = redirect()->route('store.client.invoices.show', $invoice);
        if ($sessionId === '') {
            return $redirect->withErrors(['invoice' => 'Stripe sendte ikke et betalings-id tilbage.']);
        }

        try {
            $result = $stripe->confirmInvoiceSession($invoice, (int) $request->user()->id, $sessionId);
        } catch (\Throwable $exception) {
            report($exception);

            return $redirect->withErrors(['invoice' => CustomerBranding::errorMessage($exception)]);
        }

        return $result['paid'] ? $redirect->with('success', $result['message']) : $redirect->with('warning', $result['message']);
    }

    public function pdf(Request $request, int $invoice, InvoicePdf $pdf): Response
    {
        $user = $request->user();
        $row = $this->find((int) $user->id, $invoice);
        $items = DB::table('nodexa_invoice_items')->where('invoice_id', $row->id)->orderBy('id')->get();
        $filename = 'Faktura-' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $row->number) . '.pdf';

        $vat = \Pterodactyl\Services\Nodexa\InvoiceSettings::invoiceVat($row);

        return response($pdf->render($row, $items, $user, $this->company(), ['vat' => $vat]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline') . '; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function visible(int $userId): Builder
    {
        return DB::table('nodexa_invoices')
            ->where('user_id', $userId)
            ->where(fn (Builder $q) => $q->whereNull('hidden_from_client')->orWhere('hidden_from_client', false));
    }

    private function find(int $userId, int $invoice): object
    {
        $row = $this->visible($userId)->where('id', $invoice)->first();
        abort_unless($row, 404);

        return $row;
    }

    /** Link from an invoice to the product it is for, when we know it. */
    private function serviceFor(object $invoice): ?array
    {
        $subscription = $invoice->subscription_id
            ? DB::table('nodexa_subscriptions')->where('id', $invoice->subscription_id)->first()
            : null;
        $addon = DB::table('nodexa_service_addons')->where('invoice_id', $invoice->id)->first();

        if ($subscription?->server_id || $addon) {
            return ['server', (int) ($subscription->server_id ?? $addon->server_id)];
        }
        if ($subscription && $subscription->service_type === 'flax_vps') {
            $id = DB::table('nodexa_flax_services')->where('subscription_id', $subscription->id)->value('id');

            return $id ? ['vps', (int) $id] : null;
        }
        if ($subscription && $subscription->service_type === 'cfx_eup') {
            $id = DB::table('nodexa_cfx_eup_orders')->where('subscription_id', $subscription->id)->value('id');

            return $id ? ['eup', (int) $id] : null;
        }

        return null;
    }

    private function company(): array
    {
        return \Pterodactyl\Services\Nodexa\InvoiceSettings::company();
    }
}
