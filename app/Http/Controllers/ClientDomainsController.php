<?php

namespace Pterodactyl\Http\Controllers;

use RuntimeException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Pterodactyl\Services\Nodexa\DomainService;

class ClientDomainsController extends Controller
{
    public const STATUSES = ['awaiting_payment' => 'Afventer betaling', 'pending' => 'Behandles', 'active' => 'Aktiv', 'expired' => 'Udløbet', 'cancelled' => 'Annulleret'];

    public function __construct(private DomainService $domains)
    {
    }

    public function index(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $results = [];
        $error = null;
        if ($query !== '') {
            try {
                $results = $this->domains->search(mb_substr($query, 0, 120));
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        }

        return view('store.client.domains', [
            'domains' => DB::table('nodexa_domains')->where('user_id', $request->user()->id)->whereNot('status', 'cancelled')->orderBy('domain')->get(),
            'tlds' => DomainService::tlds(),
            'query' => $query,
            'results' => $results,
            'searchError' => $error,
            'labels' => self::STATUSES,
        ]);
    }

    public function order(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:120',
            'type' => 'required|in:register,transfer',
            'years' => 'nullable|integer|min:1|max:' . DomainService::MAX_YEARS,
            'epp_code' => 'nullable|string|max:120',
            'nameservers' => 'nullable|array|max:4',
            'nameservers.*' => 'nullable|string|max:253',
        ]);
        try {
            $invoiceId = $this->domains->order((int) $request->user()->id, $data['domain'], $data['type'], (int) ($data['years'] ?? 1), $data['nameservers'] ?? [], $data['epp_code'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if ($invoiceId) {
            return redirect()->route('store.client.invoices.show', $invoiceId)->with('success', 'Domænet er reserveret til dig. Betal fakturaen, så går vi i gang.');
        }

        return redirect()->route('store.client.domains')->with('success', 'Tak! Vi går i gang med at flytte domænet og giver besked, når det er klar.');
    }

    public function update(Request $request, int $domain): RedirectResponse
    {
        $row = DB::table('nodexa_domains')->where('id', $domain)->where('user_id', $request->user()->id)->first();
        abort_unless($row, 404);
        $data = $request->validate(['auto_renew' => 'nullable|boolean', 'nameservers' => 'nullable|array|max:4', 'nameservers.*' => 'nullable|string|max:253']);
        $ns = array_values(array_filter(array_map(fn ($n) => strtolower(trim((string) $n)), $data['nameservers'] ?? [])));
        foreach ($ns as $n) {
            if (!preg_match('/^(?=.{4,253}$)([a-z0-9-]{1,63}\.)+[a-z]{2,}$/', $n)) {
                return back()->with('error', 'Navneserveren "' . $n . '" er ikke gyldig.');
            }
        }
        $changedNs = json_encode($ns) !== ($row->nameservers ?: '[]');
        DB::table('nodexa_domains')->where('id', $domain)->update([
            'auto_renew' => (bool) ($data['auto_renew'] ?? false),
            'nameservers' => $ns ? json_encode($ns) : null,
            'notes' => $changedNs && $row->status === 'active' ? mb_substr(trim(($row->notes ? $row->notes . "\n" : '') . now()->format('d.m.Y') . ': kunden ændrede navneservere'), -1000) : $row->notes,
            'updated_at' => now(),
        ]);

        return back()->with('success', $changedNs && $row->status === 'active'
            ? 'Gemt. Vi opdaterer navneserverne hos registraren inden for 1 hverdag.'
            : 'Indstillingerne er gemt.');
    }
}
