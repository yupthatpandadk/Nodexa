<?php

namespace Pterodactyl\Http\Controllers\Admin;

use RuntimeException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\DomainService;
use Pterodactyl\Services\Nodexa\RegistrarService;

class DomainController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private DomainService $domains)
    {
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $base = fn () => DB::table('nodexa_domains as d')->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->select('d.*', 'u.email', 'u.username');

        return view('admin.domains.index', [
            'actions' => $base()->whereNotNull('d.action_required')->whereNotIn('d.status', ['cancelled'])->orderBy('d.updated_at')->get(),
            'domains' => $base()->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('d.domain', 'like', '%' . $q . '%')->orWhere('u.email', 'like', '%' . $q . '%')))
                ->orderByRaw("CASE d.status WHEN 'active' THEN 1 WHEN 'pending' THEN 0 ELSE 2 END")->orderBy('d.expires_at')->paginate(30)->withQueryString(),
            'tlds' => DomainService::tlds(false),
            'q' => $q,
            'registrar' => app(RegistrarService::class)->settings(),
            'registrarOn' => app(RegistrarService::class)->enabled(),
        ]);
    }

    public function done(Request $request, int $domain): RedirectResponse
    {
        $data = $request->validate(['expires_at' => 'nullable|date|after:today']);
        try {
            $this->domains->markDone($domain, $data['expires_at'] ?? null, (int) $request->user()->id);
            $this->alert->success('Markeret som udført.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.domains');
    }

    public function update(Request $request, int $domain): RedirectResponse
    {
        $data = $request->validate([
            'status' => 'required|in:awaiting_payment,pending,active,expired,cancelled',
            'expires_at' => 'nullable|date',
            'auto_renew' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
            'owner_handle' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
        ]);
        DB::table('nodexa_domains')->where('id', $domain)->update([
            'status' => $data['status'],
            'expires_at' => $data['expires_at'] ? \Carbon\Carbon::parse($data['expires_at'])->endOfDay() : null,
            'auto_renew' => (bool) ($data['auto_renew'] ?? false),
            'notes' => $data['notes'] ?? null,
            'owner_handle' => isset($data['owner_handle']) && $data['owner_handle'] !== '' ? strtoupper($data['owner_handle']) : null,
            'action_required' => $data['status'] === 'cancelled' ? null : DB::raw('action_required'),
            'updated_at' => now(),
        ]);
        $this->alert->success('Domænet er gemt.')->flash();

        return redirect()->route('admin.domains', ['q' => DB::table('nodexa_domains')->where('id', $domain)->value('domain')]);
    }

    /** Shows the EPP code once, for doing the transfer at the registrar. */
    public function epp(int $domain): RedirectResponse
    {
        $row = DB::table('nodexa_domains')->where('id', $domain)->first();
        abort_unless($row && $row->epp_code, 404);
        try {
            $code = Crypt::decryptString($row->epp_code);
        } catch (\Throwable) {
            $code = '(kunne ikke læses)';
        }
        $this->alert->info('EPP-kode for ' . $row->domain . ': ' . e($code))->flash();

        return redirect()->route('admin.domains');
    }

    public function tlds(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tlds' => 'nullable|array',
            'tlds.*.register_price' => 'required|numeric|min:0|max:100000',
            'tlds.*.renew_price' => 'required|numeric|min:0|max:100000',
            'tlds.*.transfer_price' => 'required|numeric|min:0|max:100000',
            'tlds.*.enabled' => 'nullable|boolean',
            'new_tld' => ['nullable', 'regex:/^\.?[a-z]{2,20}(\.[a-z]{2,20})?$/'],
        ]);
        foreach ($data['tlds'] ?? [] as $tld => $row) {
            DB::table('nodexa_domain_tlds')->where('tld', $tld)->update([
                'register_price' => $row['register_price'], 'renew_price' => $row['renew_price'], 'transfer_price' => $row['transfer_price'],
                'enabled' => (bool) ($row['enabled'] ?? false), 'updated_at' => now(),
            ]);
        }
        if (!empty($data['new_tld'])) {
            DB::table('nodexa_domain_tlds')->insertOrIgnore(['tld' => ltrim($data['new_tld'], '.'), 'register_price' => 0, 'renew_price' => 0, 'transfer_price' => 0, 'enabled' => false, 'sort' => 100, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->alert->success('Priserne er gemt.')->flash();

        return redirect()->to(route('admin.domains') . '#tlds');
    }

    /** Registrar (Openprovider) settings. Owner only: holds the login. */
    public function registrar(Request $request, RegistrarService $registrar): RedirectResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        $data = $request->validate([
            'mode' => 'required|in:live,sandbox',
            'username' => 'nullable|string|max:190',
            'password' => 'nullable|string|max:190',
            'handle' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]*$/'],
            'nameservers' => 'nullable|string|max:500',
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $registrar->saveSettings($data);
        $error = $registrar->test();
        if ($data['enabled'] || $error === null) {
            $error === null
                ? $this->alert->success('Gemt. Forbindelsen til Openprovider virker.')->flash()
                : $this->alert->danger('Gemt, men forbindelsen fejlede: ' . $error)->flash();
        } else {
            $this->alert->success('Gemt.')->flash();
        }

        return redirect()->to(route('admin.domains') . '#registrar');
    }

    /** Try the registrar work for one domain now. */
    public function process(Request $request, int $domain, RegistrarService $registrar): RedirectResponse
    {
        if (!$registrar->enabled()) {
            $this->alert->danger('Openprovider er ikke slået til.')->flash();

            return redirect()->route('admin.domains');
        }
        DB::table('nodexa_domains')->where('id', $domain)->update(['registrar_attempts' => 0]);
        $done = $registrar->process($domain, (int) $request->user()->id);
        $row = DB::table('nodexa_domains')->where('id', $domain)->first(['domain', 'registrar_error', 'action_required']);
        if ($done) {
            $this->alert->success($row->domain . ' er klar hos Openprovider.')->flash();
        } elseif ($row?->registrar_error) {
            $this->alert->danger($row->domain . ': ' . $row->registrar_error)->flash();
        } else {
            $this->alert->info($row?->domain . ' er sendt til Openprovider og venter på godkendelse.')->flash();
        }

        return redirect()->route('admin.domains');
    }
}
