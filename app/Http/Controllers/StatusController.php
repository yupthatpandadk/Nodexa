<?php

namespace Pterodactyl\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Pterodactyl\Services\Nodexa\StatusMonitor;
use Pterodactyl\Services\Nodexa\StatusSubscriptions;

class StatusController extends Controller
{
    /** Worst first. */
    private const RANK = ['major_outage' => 4, 'partial_outage' => 3, 'degraded' => 2, 'maintenance' => 1, 'operational' => 0];

    public function index(): View
    {
        return view('store.status', $this->data());
    }

    /** Subscribe to updates by e-mail or Discord webhook. */
    public function subscribe(Request $request, StatusSubscriptions $subscriptions): RedirectResponse
    {
        $data = $request->validate([
            'type' => 'required|in:email,discord',
            'email' => 'required_if:type,email|nullable|email:rfc|max:190',
            'webhook' => 'required_if:type,discord|nullable|string|max:300',
            'website' => 'nullable|max:0', // honeypot
        ]);
        try {
            if ($data['type'] === 'email') {
                $subscriptions->subscribeEmail((string) $data['email']);
                $message = 'Tjek din indbakke, og klik på linket for at bekræfte.';
            } else {
                $subscriptions->subscribeDiscord((string) $data['webhook']);
                $message = 'Discord-kanalen får nu besked om driftsforstyrrelser.';
            }
        } catch (\RuntimeException $e) {
            return redirect()->to(route('store.status') . '#subscribe')->withInput()->with('status_error', $e->getMessage());
        }

        return redirect()->to(route('store.status') . '#subscribe')->with('status_ok', $message);
    }

    public function confirm(string $token, StatusSubscriptions $subscriptions): RedirectResponse
    {
        return redirect()->to(route('store.status') . '#subscribe')->with(
            ...($subscriptions->confirm($token) ? ['status_ok', 'Tak! Du får nu en mail, når der er driftsforstyrrelser.'] : ['status_error', 'Linket er ugyldigt eller udløbet.'])
        );
    }

    /** Mail scanners open links, so unsubscribing takes a click on the page. */
    public function unsubscribePage(string $token): RedirectResponse
    {
        return redirect()->to(route('store.status') . '?afmeld=' . $token . '#subscribe');
    }

    public function unsubscribe(string $token, StatusSubscriptions $subscriptions): RedirectResponse
    {
        $subscriptions->unsubscribe($token);

        return redirect()->to(route('store.status') . '#subscribe')->with('status_ok', 'Du er afmeldt og får ikke flere driftsbeskeder.');
    }

    /** Machine-readable status, e.g. for a Discord bot or monitoring. */
    public function json(): JsonResponse
    {
        $d = $this->data();

        return response()->json([
            'status' => $d['overall'],
            'description' => $d['headline'],
            'updated_at' => $d['updatedAt']?->toIso8601String(),
            'components' => $d['components']->map(fn ($c) => [
                'name' => $c->name, 'status' => $c->status, 'uptime_90d' => $c->uptime,
                'response_ms' => $c->response_ms, 'checked_at' => $c->last_checked_at,
            ])->values(),
            'nodes' => $d['nodes']->map(fn ($n) => [
                'name' => $n->name, 'location' => $n->location, 'status' => $n->status, 'uptime_90d' => $n->uptime,
                'response_ms' => $n->response_ms, 'checked_at' => $n->last_checked_at,
            ])->values(),
            'incidents' => $d['activeIncidents']->map(fn ($i) => [
                'title' => $i->title, 'status' => $i->status, 'severity' => $i->severity, 'started_at' => $i->started_at,
            ])->values(),
        ])->header('Cache-Control', 'public, max-age=30');
    }

    /** 90 daily bars and the uptime over the period from daily rows (checks, down_checks, degraded_checks). */
    private function bars($rows, CarbonImmutable $from, int $days): array
    {
        $bars = [];
        $checks = 0;
        $up = 0;
        for ($i = 0; $i < $days; $i++) {
            $day = $from->addDays($i);
            $r = $rows[$day->toDateString()] ?? null;
            $total = (int) ($r->checks ?? 0);
            $down = (int) ($r->down_checks ?? 0);
            $slow = (int) ($r->degraded_checks ?? 0);
            $checks += $total;
            $up += $total - $down;
            $level = $total === 0 ? 'none' : ($down === 0 ? ($slow > $total * 0.1 ? 'degraded' : 'operational')
                : ($down / $total > 0.1 ? 'major_outage' : 'partial_outage'));
            $bars[] = ['date' => $day, 'level' => $level, 'uptime' => $total ? round(($total - $down) / $total * 100, 2) : null, 'down_minutes' => $down];
        }

        return [$bars, $checks ? round($up / $checks * 100, 2) : null];
    }

    private function data(): array
    {
        $days = 90;
        $from = CarbonImmutable::now()->subDays($days - 1)->startOfDay();
        $components = DB::table('nodexa_status_components')->where('is_public', true)->orderBy('sort_order')->orderBy('name')->get();
        $daily = DB::table('nodexa_status_daily')->whereIn('component_id', $components->pluck('id'))
            ->where('day', '>=', $from->toDateString())->get()->groupBy('component_id');

        $allIncidents = DB::table('nodexa_incidents')->where('published', true)
            ->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $from))
            ->orderByDesc('started_at')->orderByDesc('id')->get();

        foreach ($components as $c) {
            $rows = ($daily[$c->id] ?? collect())->keyBy(fn ($r) => substr((string) $r->day, 0, 10));
            [$c->bars, $c->uptime] = $this->bars($rows, $from, $days);
        }

        $active = $allIncidents->whereNull('resolved_at')->values();
        $maintenance = $active->where('severity', 'maintenance')->values();
        $activeIncidents = $active->where('severity', '!=', 'maintenance')->values();
        $resolved = $allIncidents->whereNotNull('resolved_at')->values();
        $updates = DB::table('nodexa_incident_updates')->whereIn('incident_id', $allIncidents->pluck('id'))
            ->orderByDesc('created_at')->get()->groupBy('incident_id');

        // Overall status is the worst component; open incidents count too.
        $worst = $components->reduce(fn ($carry, $c) => (self::RANK[$c->status] ?? 0) > (self::RANK[$carry] ?? 0) ? $c->status : $carry, 'operational');
        foreach ($activeIncidents as $i) {
            $fromIncident = in_array($i->severity, ['major', 'critical'], true) ? 'major_outage' : 'degraded';
            if (self::RANK[$fromIncident] > self::RANK[$worst]) {
                $worst = $fromIncident;
            }
        }
        if ($worst === 'operational' && $maintenance->isNotEmpty()) {
            $worst = 'maintenance';
        }
        $headline = [
            'operational' => 'Alle systemer kører normalt',
            'degraded' => 'Nogle systemer er langsomme',
            'partial_outage' => 'Nogle systemer er delvist nede',
            'major_outage' => 'Større driftsforstyrrelse',
            'maintenance' => 'Planlagt vedligehold i gang',
        ][$worst];

        // Incident history for the last 7 days, one entry per day.
        $history = [];
        for ($i = 0; $i < 7; $i++) {
            $day = CarbonImmutable::now()->subDays($i)->startOfDay();
            $history[] = [
                'date' => $day,
                'incidents' => $resolved->filter(fn ($x) => CarbonImmutable::parse($x->resolved_at)->isSameDay($day))->values(),
            ];
        }

        // Each node with its own 90-day bar, unless an admin hid them.
        $nodes = collect();
        if (StatusMonitor::showNodes()) {
            try {
                $nodes = DB::table('nodes as n')->leftJoin('nodexa_status_nodes as s', 's.node_id', '=', 'n.id')
                    ->leftJoin('locations as l', 'l.id', '=', 'n.location_id')
                    ->orderBy('n.name')->get(['n.id', 'n.name', 'n.maintenance_mode', 'l.short as location', 'l.long as location_long', 's.engine_status', 's.sftp_status', 's.response_ms', 's.last_checked_at']);
                $nodeDaily = DB::table('nodexa_status_node_daily')->whereIn('node_id', $nodes->pluck('id'))
                    ->where('day', '>=', $from->toDateString())->get()->groupBy('node_id');
                foreach ($nodes as $n) {
                    $rows = ($nodeDaily[$n->id] ?? collect())->keyBy(fn ($r) => substr((string) $r->day, 0, 10));
                    [$n->bars, $n->uptime] = $this->bars($rows, $from, $days);
                    $n->status = $n->maintenance_mode ? 'maintenance'
                        : ($n->engine_status === null ? 'operational'
                        : ($n->engine_status !== 'operational' ? 'major_outage' : ($n->sftp_status !== 'operational' ? 'partial_outage' : 'operational')));
                    $n->note = $n->engine_status === 'operational' && $n->sftp_status !== 'operational' && $n->sftp_status !== null ? 'SFTP svarer ikke' : null;
                }
            } catch (\Throwable $e) {
                report($e);
                $nodes = collect();
            }
        }

        $updatedAt = $components->max('last_checked_at');

        return [
            'components' => $components,
            'nodes' => $nodes,
            'activeIncidents' => $activeIncidents,
            'maintenance' => $maintenance,
            'history' => $history,
            'updates' => $updates,
            'overall' => $worst,
            'headline' => $headline,
            'updatedAt' => $updatedAt ? CarbonImmutable::parse($updatedAt) : null,
            'labels' => StatusMonitor::LABELS,
            'days' => $days,
        ];
    }
}
