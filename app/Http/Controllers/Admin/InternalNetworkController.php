<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\InternalNetwork;

/** Admin → Interne IP'er: what customers see for BungeeCord/Velocity. */
class InternalNetworkController extends Controller
{
    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(): View
    {
        $nodes = DB::table('nodes')->orderBy('name')->get(['id', 'name', 'fqdn']);
        $ips = DB::table('allocations')->whereIn('node_id', $nodes->pluck('id'))->select('node_id', 'ip')->distinct()->get()->groupBy('node_id');

        return view('admin.network.index', [
            'settings' => InternalNetwork::settings(),
            'nodes' => $nodes->map(function ($node) use ($ips) {
                $nodeIps = ($ips[$node->id] ?? collect())->pluck('ip')->unique()->values();
                $node->ips = $nodeIps->all();
                $node->public = InternalNetwork::publicAllocations((int) $node->id)->count();
                $node->resolved = $nodeIps->map(fn ($ip) => InternalNetwork::ipFor($ip, (int) $node->id))->filter()->unique()->values()->all();

                return $node;
            }),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nodes' => 'nullable|array',
            'nodes.*.ip' => 'nullable|ipv4',
            'nodes.*.show' => 'nullable|boolean',
        ]);
        $nodes = [];
        foreach ($data['nodes'] ?? [] as $id => $node) {
            $nodes[(int) $id] = ['ip' => (string) ($node['ip'] ?? ''), 'show' => (bool) ($node['show'] ?? false)];
        }
        InternalNetwork::save($request->boolean('enabled'), $nodes);
        $this->alert->success('Gemt.')->flash();

        return redirect()->route('admin.network');
    }

    public function convert(int $node): RedirectResponse
    {
        abort_unless(DB::table('nodes')->where('id', $node)->exists(), 404);
        try {
            $result = InternalNetwork::convertNode($node);
            $this->alert->success(sprintf(
                '%d porte er flyttet til 0.0.0.0, med den offentlige IP som alias. %s',
                $result['changed'],
                $result['servers'] ? 'Genstart disse servere, så de får en intern adresse: ' . implode(', ', array_slice($result['servers'], 0, 30)) . (count($result['servers']) > 30 ? ' …' : '') . '.' : ''
            ))->flash();
        } catch (\RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.network');
    }
}
