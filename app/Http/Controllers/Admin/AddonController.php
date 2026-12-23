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
}
