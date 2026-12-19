<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Pterodactyl\Services\Nodexa\ClientServiceCatalog;

/**
 * WHMCS-style "Mine services" list and product details page.
 */
class ClientServicesController extends Controller
{
    public function __construct(private ClientServiceCatalog $catalog)
    {
    }

    public function index(Request $request): View
    {
        $services = $this->catalog->forUser($request->user());
        $counts = $this->catalog->counts($services);

        $status = (string) $request->query('status', '');
        if (!array_key_exists($status, ClientServiceCatalog::STATUS_LABELS)) {
            $status = '';
        }

        $search = trim((string) $request->query('q', ''));
        $visible = $services
            ->when($status !== '', fn ($c) => $c->where('status', $status))
            ->when($search !== '', fn ($c) => $c->filter(fn ($s) => str_contains(
                mb_strtolower($s->name . ' ' . $s->product . ' ' . $s->address),
                mb_strtolower($search)
            )))
            ->values();

        return view('store.client.services.index', [
            'services' => $visible,
            'counts' => $counts,
            'status' => $status,
            'search' => $search,
            'statusLabels' => ClientServiceCatalog::STATUS_LABELS,
        ]);
    }

    public function show(Request $request, string $type, int $id): View
    {
        $service = $this->catalog->find($request->user(), $type, $id);
        abort_unless($service, 404);

        $addons = collect();
        $activeAddons = collect();
        if ($service->type === 'server' && $service->owned) {
            $taken = DB::table('nodexa_service_addons')
                ->where('server_id', $service->id)
                ->whereIn('status', ['pending', 'active'])
                ->get(['addon_id', 'status']);
            $activeAddons = DB::table('nodexa_store_addons')
                ->whereIn('id', $taken->pluck('addon_id')->all())
                ->get()
                ->map(fn ($a) => (object) ((array) $a + ['state' => $taken->firstWhere('addon_id', $a->id)->status ?? 'active']));
            $addons = DB::table('nodexa_store_addons')
                ->where('enabled', true)
                ->whereNotIn('id', $taken->pluck('addon_id')->all())
                ->orderBy('price_monthly')
                ->get();
        }

        return view('store.client.services.show', [
            'service' => $service,
            'invoices' => $service->owned ? $this->catalog->invoices($service, (int) $request->user()->id) : collect(),
            'addons' => $addons,
            'activeAddons' => $activeAddons,
        ]);
    }
}
