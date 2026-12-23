<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Addon;
use Pterodactyl\Models\Egg;
use Pterodactyl\Services\Nodexa\Addons\AddonRegistry;
use Pterodactyl\Services\Nodexa\Addons\SubdomainService;
use Pterodactyl\Services\Nodexa\Addons\ScriptStoreService;
use Illuminate\Support\Facades\DB;

class AddonController extends Controller
{
    private const DEFINITIONS = AddonRegistry::DEFINITIONS;

    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(): View
    {
        $eggs = Egg::query()->with('nest')->orderBy('name')->get();

        return view('admin.addons.index', [
            'addons' => AddonRegistry::all($eggs),
            'definitions' => self::DEFINITIONS,
            'eggs' => $eggs,
        ]);
    }

    public function show(Addon $addon): View
    {
        $meta = self::DEFINITIONS[$addon->name] ?? null;
        abort_unless($meta !== null, 404);

        return view('admin.addons.show', [
            'addon' => $addon,
            'meta' => $meta,
            'eggs' => Egg::query()->with('nest')->get()->sortBy('name')->values(),
            'subdomains' => $addon->name === 'subdomains' ? app(SubdomainService::class)->settings() : null,
            'scripts' => $addon->name === 'fivem-script-store' ? $this->scriptList() : null,
        ]);
    }

    public function update(Request $request, Addon $addon): RedirectResponse
    {
        $meta = self::DEFINITIONS[$addon->name] ?? null;
        abort_unless($meta !== null, 404);

        $data = $request->validate([
            'egg_ids' => 'nullable|array',
            'egg_ids.*' => 'integer|exists:eggs,id',
        ]);

        $addon->update([
            'egg_ids' => collect($data['egg_ids'] ?? [])->map(fn ($id) => (int) $id)->implode(',') ?: null,
            'enabled' => $request->boolean('enabled'),
        ]);

        $this->alert->success($meta['title'] . ' er opdateret.')->flash();

        return redirect()->route('admin.addons.show', $addon);
    }

    /** Cloudflare settings for the Subdomæner addon. Owner only: holds the API token. */
    public function subdomains(Request $request, Addon $addon, SubdomainService $service): RedirectResponse
    {
        abort_unless($request->user()?->root_admin && $addon->name === 'subdomains', 403);
        $data = $request->validate([
            'token' => 'nullable|string|max:200',
            'domains' => 'nullable|string|max:2000',
            'max' => 'required|integer|min:1|max:10',
            'blocked' => 'nullable|string|max:2000',
        ]);
        $split = fn ($v) => array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $v) ?: [])));
        try {
            $service->save((string) ($data['token'] ?? ''), $split($data['domains'] ?? ''), (int) $data['max'], $split($data['blocked'] ?? ''));
            $error = $service->test();
            $error === null
                ? $this->alert->success('Gemt. Forbindelsen til Cloudflare virker.')->flash()
                : $this->alert->danger('Gemt, men: ' . $error)->flash();
        } catch (\RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.addons.show', $addon);
    }

    // ------------------------------------------------------------ Script Store

    private function scriptList(): array
    {
        $grants = DB::table('nodexa_script_grants as g')->join('users as u', 'u.id', '=', 'g.user_id')
            ->get(['g.script_id', 'g.user_id', 'g.note', 'u.email', 'u.username'])->groupBy('script_id');
        $installs = DB::table('nodexa_script_installs')->selectRaw('script_id, count(*) as n')->groupBy('script_id')->pluck('n', 'script_id');

        return DB::table('nodexa_scripts')->orderBy('name')->get()->map(fn ($s) => (array) $s + [
            'grants' => ($grants[$s->id] ?? collect())->values()->all(),
            'installs' => (int) ($installs[$s->id] ?? 0),
        ])->all();
    }

    public function saveScript(Request $request, Addon $addon, ScriptStoreService $service): RedirectResponse
    {
        abort_unless($addon->name === 'fivem-script-store', 404);
        $data = $request->validate([
            'id' => 'nullable|integer|exists:nodexa_scripts,id',
            'name' => 'required|string|max:120', 'slug' => 'nullable|string|max:60', 'version' => 'nullable|string|max:40',
            'description' => 'nullable|string|max:5000', 'buy_url' => 'nullable|url|max:255',
            'file' => 'nullable|file|mimes:zip|max:102400',
        ]);
        try {
            $script = $service->save($data + ['free' => $request->boolean('free'), 'enabled' => $request->boolean('enabled')], $request->file('file'), isset($data['id']) ? (int) $data['id'] : null);
            $this->alert->success($script->name . ' ' . $script->version . ' er gemt.')->flash();
        } catch (\RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.addons.show', $addon);
    }

    public function deleteScript(Addon $addon, int $script, ScriptStoreService $service): RedirectResponse
    {
        abort_unless($addon->name === 'fivem-script-store', 404);
        $row = DB::table('nodexa_scripts')->where('id', $script)->first();
        if ($row) {
            if ($path = $service->filePath($row)) {
                @unlink($path);
            }
            DB::table('nodexa_script_grants')->where('script_id', $script)->delete();
            DB::table('nodexa_script_installs')->where('script_id', $script)->delete();
            DB::table('nodexa_scripts')->where('id', $script)->delete();
            $this->alert->success($row->name . ' er slettet. Det er ikke fjernet fra servere, hvor det er installeret.')->flash();
        }

        return redirect()->route('admin.addons.show', $addon);
    }

    public function grantScript(Request $request, Addon $addon, int $script, ScriptStoreService $service): RedirectResponse
    {
        abort_unless($addon->name === 'fivem-script-store', 404);
        $data = $request->validate(['email' => 'required|string|max:191', 'note' => 'nullable|string|max:191']);
        try {
            $service->grant($script, $data['email'], $data['note'] ?? null);
            $this->alert->success($data['email'] . ' har nu adgang.')->flash();
        } catch (\RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.addons.show', $addon);
    }

    public function revokeScript(Addon $addon, int $script, int $user, ScriptStoreService $service): RedirectResponse
    {
        abort_unless($addon->name === 'fivem-script-store', 404);
        $service->revoke($script, $user);
        $this->alert->success('Adgangen er fjernet.')->flash();

        return redirect()->route('admin.addons.show', $addon);
    }
}
