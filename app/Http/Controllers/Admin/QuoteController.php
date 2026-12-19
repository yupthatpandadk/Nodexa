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
        $query = DB::table('nodexa_quotes as q')->leftJoin('users as u', 'u.id', '=', 'q.user_id')
            ->select('q.*', 'u.username', 'u.email', 'u.name_first', 'u.name_last');
        if ($status && array_key_exists($status, QuoteService::STATUSES)) {
            $query->where('q.status', $status);
        }

        return view('admin.quotes.index', [
            'quotes' => $query->orderByDesc('q.id')->paginate(25)->withQueryString(),
            'counts' => DB::table('nodexa_quotes')->select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status'),
            'status' => $status,
        ]);
    }

    public function create(Request $request): View
    {
        $customer = $request->query('user') ? DB::table('users')->where('id', (int) $request->query('user'))->first(['id', 'email']) : null;

        return view('admin.quotes.form', ['quote' => null, 'items' => collect(), 'customer' => $customer]);
    }

    public function edit(int $quote): View
    {
        $row = DB::table('nodexa_quotes')->where('id', $quote)->first();
        abort_unless($row, 404);

        return view('admin.quotes.form', [
            'quote' => $row,
            'items' => DB::table('nodexa_quote_items')->where('quote_id', $quote)->orderBy('id')->get(),
            'customer' => DB::table('users')->where('id', $row->user_id)->first(['id', 'email', 'username', 'name_first', 'name_last']),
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

    public function destroy(int $quote): RedirectResponse
    {
        $deleted = DB::table('nodexa_quotes')->where('id', $quote)->whereIn('status', ['draft', 'declined', 'expired'])->delete();
        if ($deleted) {
            DB::table('nodexa_quote_items')->where('quote_id', $quote)->delete();
            $this->alert->success('Tilbuddet er slettet.')->flash();

            return redirect()->route('admin.quotes');
        }
        $this->alert->danger('Kun kladder, afviste og udløbne tilbud kan slettes.')->flash();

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
        ]);
        $lookup = trim($data['customer']);
        $user = DB::table('users')->where('email', $lookup)->orWhere('username', $lookup)
            ->when(ctype_digit($lookup), fn ($q) => $q->orWhere('id', (int) $lookup))->first(['id']);
        if (!$user) {
            return back()->withInput()->withErrors(['customer' => 'Kunden blev ikke fundet. Skriv e-mail, brugernavn eller bruger-ID.']);
        }

        try {
            $id = $this->quotes->save($quoteId, (int) $user->id, $data['subject'], $data['notes'] ?? null, $data['valid_until'] ?? null, $data['items'], $request->user()->id);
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
