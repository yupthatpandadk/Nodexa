<?php

namespace Pterodactyl\Http\Controllers\Admin;

use RuntimeException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\QuoteService;

class QuoteController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private QuoteService $quotes)
    {
    }

    public function index(Request $request): View
    {
        $this->quotes->expire();
        $status = $request->query('status');
        $search = trim((string) $request->query('q', ''));
        $customerId = (int) $request->query('user', 0);
        $query = DB::table('nodexa_quotes as q')->leftJoin('users as u', 'u.id', '=', 'q.user_id')
            ->select('q.*', 'u.username', 'u.email', 'u.name_first', 'u.name_last');
        if ($status && array_key_exists($status, QuoteService::STATUSES)) {
            $query->where('q.status', $status);
        }
        if ($customerId > 0) {
            $query->where('q.user_id', $customerId);
        }
        if ($search !== '') {
            // Every word must match the quote number, subject or the customer's name, e-mail or username.
            foreach (array_slice(preg_split('/\s+/', mb_substr($search, 0, 100)) ?: [], 0, 5) as $word) {
                $like = '%' . $word . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('q.number', 'like', $like)->orWhere('q.subject', 'like', $like)
                        ->orWhere('u.email', 'like', $like)->orWhere('u.username', 'like', $like)
                        ->orWhere('u.name_first', 'like', $like)->orWhere('u.name_last', 'like', $like);
                });
            }
        }

        return view('admin.quotes.index', [
            'quotes' => $query->orderByDesc('q.id')->paginate(25)->withQueryString(),
            'counts' => DB::table('nodexa_quotes')->select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status'),
            'status' => $status,
            'search' => $search,
            'productNames' => collect(QuoteService::products())->pluck('items')->flatten(1)->pluck('label', 'value'),
            'serviceNames' => collect(QuoteService::servicesByUser())->flatten(1)->pluck('label', 'value'),
            'customerId' => $customerId,
            'customers' => $this->customers(),
        ]);
    }

    /** Every customer, for the pickers. Kept small: id, name, e-mail and username. */
    private function customers(): \Illuminate\Support\Collection
    {
        $quoteCounts = DB::table('nodexa_quotes')->select('user_id', DB::raw('count(*) as c'))->groupBy('user_id')->pluck('c', 'user_id');

        return DB::table('users')->orderBy('name_first')->orderBy('name_last')->orderBy('username')->limit(5000)
            ->get(['id', 'email', 'username', 'name_first', 'name_last'])
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'name' => trim($u->name_first . ' ' . $u->name_last) ?: $u->username,
                'email' => $u->email,
                'username' => $u->username,
                'quotes' => (int) ($quoteCounts[$u->id] ?? 0),
            ]);
    }

    public function create(Request $request): View
    {
        $customer = $request->query('user') ? DB::table('users')->where('id', (int) $request->query('user'))->first(['id', 'email']) : null;

        return view('admin.quotes.form', ['quote' => null, 'items' => collect(), 'customer' => $customer, 'customers' => $this->customers(), 'services' => QuoteService::servicesByUser(), 'products' => QuoteService::products()]);
    }

    public function edit(int $quote): View
    {
        $row = DB::table('nodexa_quotes')->where('id', $quote)->first();
        abort_unless($row, 404);

        return view('admin.quotes.form', [
            'quote' => $row,
            'items' => DB::table('nodexa_quote_items')->where('quote_id', $quote)->orderBy('id')->get(),
            'customer' => DB::table('users')->where('id', $row->user_id)->first(['id', 'email', 'username', 'name_first', 'name_last']),
            'customers' => $this->customers(),
            'services' => QuoteService::servicesByUser(),
            'products' => QuoteService::products(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $quote): RedirectResponse
    {
        abort_unless(DB::table('nodexa_quotes')->where('id', $quote)->exists(), 404);

        return $this->save($request, $quote);
    }

    public function send(int $quote): RedirectResponse
    {
        try {
            $this->quotes->send($quote);
            $this->alert->success('Tilbuddet er sendt til kunden.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.quotes.edit', $quote);
    }

    /**
     * Deletes a quote in any status. The customer no longer sees it. An invoice
     * already created from an accepted quote is kept, because it may be paid.
     */
    public function destroy(Request $request, int $quote): RedirectResponse
    {
        $row = DB::table('nodexa_quotes')->where('id', $quote)->first();
        if (!$row) {
            $this->alert->warning('Tilbuddet findes ikke længere.')->flash();

            return redirect()->route('admin.quotes');
        }
        DB::transaction(function () use ($quote) {
            DB::table('nodexa_quote_items')->where('quote_id', $quote)->delete();
            DB::table('nodexa_quotes')->where('id', $quote)->delete();
        });
        app(\Pterodactyl\Services\Nodexa\NodexaEventService::class)->audit(
            $request->user()->id, 'billing', 'quote.deleted',
            'Tilbud ' . $row->number . ' (' . (QuoteService::STATUSES[$row->status] ?? $row->status) . ') er slettet',
            'quote', $quote, ['user_id' => $row->user_id, 'invoice_id' => $row->invoice_id], $request
        );
        $this->alert->success('Tilbud ' . $row->number . ' er slettet.' . ($row->invoice_id ? ' Fakturaen, der blev oprettet fra det, findes stadig.' : ''))->flash();

        // Back to the list the admin came from (keeps search and filters).
        $back = (string) $request->input('back', '');
        $list = route('admin.quotes');
        if ($back !== '' && ($back === $list || str_starts_with($back, $list . '?'))) {
            return redirect()->to($back);
        }

        return redirect()->route('admin.quotes');
    }

    public function retry(int $quote): RedirectResponse
    {
        try {
            $warning = $this->quotes->retryDelivery($quote);
            $warning ? $this->alert->warning($warning)->flash() : $this->alert->success('Serveren er oprettet.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.quotes.edit', $quote);
    }

    private function save(Request $request, ?int $quoteId): RedirectResponse
    {
        $data = $request->validate([
            'customer' => 'required|string|max:191',
            'subject' => 'required|string|max:160',
            'notes' => 'nullable|string|max:5000',
            'valid_until' => 'nullable|date',
            'items' => 'required|array|min:1|max:50',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.quantity' => 'nullable|numeric|min:0.01|max:100000',
            'items.*.unit_price' => 'nullable|numeric|min:0|max:10000000',
            'send' => 'nullable|boolean',
            'service' => 'nullable|string|max:30',
            'product' => 'nullable|string|max:30',
            'upgrade_memory_gb' => 'nullable|numeric|min:0|max:1024',
            'upgrade_cpu' => 'nullable|integer|min:0|max:10000',
            'upgrade_disk_gb' => 'nullable|numeric|min:0|max:10240',
            'items.*.billing_cycle' => 'nullable|in:' . implode(',', array_keys(QuoteService::CYCLES)),
            'currency' => 'nullable|string|size:3',
        ]);
        $lookup = trim($data['customer']);
        $user = DB::table('users')->where('email', $lookup)->orWhere('username', $lookup)
            ->when(ctype_digit($lookup), fn ($q) => $q->orWhere('id', (int) $lookup))->first(['id']);
        if (!$user) {
            return back()->withInput()->withErrors(['customer' => 'Kunden blev ikke fundet. Skriv e-mail, brugernavn eller bruger-ID.']);
        }

        try {
            $id = $this->quotes->save($quoteId, (int) $user->id, $data['subject'], $data['notes'] ?? null, $data['valid_until'] ?? null, $data['items'], $request->user()->id, $data['service'] ?? null, $data['product'] ?? null, [
                'memory' => (int) round(((float) ($data['upgrade_memory_gb'] ?? 0)) * 1024),
                'cpu' => (int) ($data['upgrade_cpu'] ?? 0),
                'disk' => (int) round(((float) ($data['upgrade_disk_gb'] ?? 0)) * 1024),
            ], $data['currency'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['items' => $e->getMessage()]);
        }

        if (empty($data['send'])) {
            $this->alert->success('Tilbuddet er gemt.')->flash();
        } else {
            try {
                $this->quotes->send($id);
                $this->alert->success('Tilbuddet er gemt og sendt til kunden.')->flash();
            } catch (RuntimeException $e) {
                $this->alert->warning('Tilbuddet er gemt, men ikke sendt: ' . $e->getMessage())->flash();
            }
        }

        return redirect()->route('admin.quotes.edit', $id);
    }
}
