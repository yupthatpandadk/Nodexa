<?php

namespace Pterodactyl\Services\Nodexa;

use Pterodactyl\Models\Node;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Automatic status for the public status page.
 *
 * Every minute each automatic component is checked: the website and panel
 * over HTTPS, the database with a query, and game nodes and SFTP with a TCP
 * connection to every node. A component only changes to an outage after two
 * failed checks in a row, so a single slow answer does not flip the page.
 * Long outages open an incident automatically and close it again when the
 * component has recovered.
 */
class StatusMonitor
{
    public const CHECK_TYPES = [
        'website' => 'Hjemmeside (HTTPS)',
        'panel' => 'Kontrolpanel (HTTPS)',
        'nodes' => 'Game nodes (Nodexa Engine)',
        'sftp' => 'SFTP på alle nodes',
        'database' => 'Database',
        'manual' => 'Manuel (ingen automatik)',
    ];

    public const LABELS = [
        'operational' => 'Kører',
        'degraded' => 'Langsom',
        'partial_outage' => 'Delvist nede',
        'major_outage' => 'Nede',
        'maintenance' => 'Vedligehold',
    ];

    /** Failed checks in a row before an outage is shown. */
    private const CONFIRM_AFTER = 2;
    /** Failed checks in a row before an incident is opened (about 5 minutes). */
    private const INCIDENT_AFTER = 5;
    /** A response slower than this (ms) counts as degraded. */
    private const SLOW_MS = 3000;

    /** @var callable|null test hook: fn(string $type): array{status: string, ms: ?int, error: ?string} */
    public $probe = null;

    public function __construct(private NodexaEventService $events)
    {
    }

    public static function autoIncidents(): bool
    {
        try {
            $value = DB::table('settings')->where('key', 'nodexa:status:auto_incidents')->value('value');
        } catch (\Throwable) {
            return true;
        }

        return $value === null ? true : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** @var callable|null test hook: fn(object $node): array{engine: bool, sftp: bool, ms: ?int} */
    public $nodeProbe = null;

    /** @var array<int, array{engine: bool, sftp: bool, ms: ?int}>|null results for this run */
    private ?array $nodeResults = null;

    public static function showNodes(): bool
    {
        try {
            $value = DB::table('settings')->where('key', 'nodexa:status:show_nodes')->value('value');
        } catch (\Throwable) {
            return true;
        }

        return $value === null ? true : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function run(): int
    {
        $this->nodeResults = null;
        $this->checkNodes();
        $components = DB::table('nodexa_status_components')->where('auto', true)->where('check_type', '!=', 'manual')->get();
        $results = [];
        foreach ($components as $component) {
            // Planned maintenance set by an admin is left alone.
            if ($component->status === 'maintenance') {
                continue;
            }
            $type = $component->check_type;
            $results[$type] ??= $this->probe ? ($this->probe)($type) : $this->check($type);
            $this->record($component, $results[$type]);
        }
        $this->prune();

        return count($results);
    }

    /** Checks the Engine and SFTP port of every node once, and records each node for the status page. */
    private function checkNodes(): array
    {
        if ($this->nodeResults !== null) {
            return $this->nodeResults;
        }
        $this->nodeResults = [];
        foreach (Node::query()->orderBy('name')->get() as $node) {
            $r = $this->nodeProbe ? ($this->nodeProbe)($node) : [
                'engine' => $this->tcp($node->fqdn, (int) $node->daemonListen, $ms),
                'sftp' => $this->tcp($node->fqdn, (int) $node->daemonSFTP, $ignored),
                'ms' => $ms,
            ];
            $this->nodeResults[$node->id] = $r + ['name' => $node->name];
            try {
                $prev = DB::table('nodexa_status_nodes')->where('node_id', $node->id)->first();
                $bad = !$r['engine'] || !$r['sftp'];
                $fails = $bad ? (int) ($prev->fail_count ?? 0) + 1 : 0;
                // Same rule as components: show a problem after two failed checks.
                $confirmed = !$bad || $fails >= self::CONFIRM_AFTER;
                DB::table('nodexa_status_nodes')->updateOrInsert(['node_id' => $node->id], [
                    'engine_status' => $confirmed ? ($r['engine'] ? 'operational' : 'major_outage') : ($prev->engine_status ?? 'operational'),
                    'sftp_status' => $confirmed ? ($r['sftp'] ? 'operational' : 'major_outage') : ($prev->sftp_status ?? 'operational'),
                    'fail_count' => min($fails, 65000), 'response_ms' => $r['ms'], 'last_checked_at' => now(),
                ]);
                $day = now()->toDateString();
                DB::table('nodexa_status_node_daily')->insertOrIgnore(['node_id' => $node->id, 'day' => $day]);
                DB::table('nodexa_status_node_daily')->where('node_id', $node->id)->where('day', $day)->update([
                    'checks' => DB::raw('checks + 1'),
                    'down_checks' => DB::raw('down_checks + ' . (!$r['engine'] ? 1 : 0)),
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $this->nodeResults;
    }

    private function tcp(string $host, int $port, ?int &$ms): bool
    {
        $start = microtime(true);
        $socket = @fsockopen($host, $port, $errno, $error, 3.0);
        $ms = (int) round((microtime(true) - $start) * 1000);
        if (is_resource($socket)) {
            fclose($socket);

            return true;
        }
        $ms = null;

        return false;
    }

    /** @return array{status: string, ms: ?int, error: ?string} */
    public function check(string $type): array
    {
        try {
            return match ($type) {
                'website' => $this->http(rtrim((string) config('app.url'), '/') . '/'),
                'panel' => $this->http(rtrim((string) config('app.url'), '/') . '/auth/login'),
                'database' => $this->database(),
                'nodes' => $this->nodes('engine'),
                'sftp' => $this->nodes('sftp'),
                default => ['status' => 'operational', 'ms' => null, 'error' => null],
            };
        } catch (\Throwable $e) {
            return ['status' => 'major_outage', 'ms' => null, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }

    private function http(string $url): array
    {
        $start = microtime(true);
        try {
            $response = Http::timeout(10)->connectTimeout(5)->withHeaders(['User-Agent' => 'NodexaStatus/1.0'])->get($url);
        } catch (\Throwable $e) {
            return ['status' => 'major_outage', 'ms' => null, 'error' => 'Svarer ikke: ' . mb_substr(preg_replace('/\s*\(see https?:[^)]*\)/', '', $e->getMessage()), 0, 200)];
        }
        $ms = (int) round((microtime(true) - $start) * 1000);
        if ($response->serverError()) {
            return ['status' => 'major_outage', 'ms' => $ms, 'error' => 'HTTP ' . $response->status()];
        }
        if ($response->status() === 503) {
            return ['status' => 'maintenance', 'ms' => $ms, 'error' => null];
        }

        return ['status' => $ms > self::SLOW_MS ? 'degraded' : 'operational', 'ms' => $ms, 'error' => null];
    }

    private function database(): array
    {
        $start = microtime(true);
        DB::select('select 1');
        $ms = (int) round((microtime(true) - $start) * 1000);

        return ['status' => $ms > self::SLOW_MS ? 'degraded' : 'operational', 'ms' => $ms, 'error' => null];
    }

    /** Every node's Engine or SFTP port; partial outage when some fail. */
    private function nodes(string $port): array
    {
        $results = $this->checkNodes();
        if ($results === []) {
            return ['status' => 'operational', 'ms' => null, 'error' => null];
        }
        $down = array_column(array_filter($results, fn ($r) => !$r[$port]), 'name');
        $times = array_filter(array_column($results, 'ms'), fn ($v) => $v !== null);
        $status = $down === [] ? 'operational' : (count($down) === count($results) ? 'major_outage' : 'partial_outage');

        return ['status' => $status, 'ms' => $times ? (int) round(array_sum($times) / count($times)) : null, 'error' => $down ? 'Ingen forbindelse til ' . implode(', ', $down) : null];
    }

    private function record(object $component, array $result): void
    {
        $bad = in_array($result['status'], ['partial_outage', 'major_outage'], true);
        $fails = $bad ? (int) $component->fail_count + 1 : 0;
        // Only show an outage once it is confirmed; recover straight away.
        $shown = $bad && $fails < self::CONFIRM_AFTER ? $component->status : $result['status'];
        if ($shown === 'maintenance' && $result['status'] !== 'maintenance') {
            $shown = $result['status'];
        }
        DB::table('nodexa_status_components')->where('id', $component->id)->update([
            'status' => $shown, 'fail_count' => min($fails, 65000), 'response_ms' => $result['ms'],
            'last_error' => $result['error'], 'last_checked_at' => now(), 'updated_at' => now(),
        ]);

        $day = now()->toDateString();
        DB::table('nodexa_status_daily')->insertOrIgnore(['component_id' => $component->id, 'day' => $day]);
        DB::table('nodexa_status_daily')->where('component_id', $component->id)->where('day', $day)->update([
            'checks' => DB::raw('checks + 1'),
            'ok_checks' => DB::raw('ok_checks + ' . ($result['status'] === 'operational' || $result['status'] === 'maintenance' ? 1 : 0)),
            'degraded_checks' => DB::raw('degraded_checks + ' . ($result['status'] === 'degraded' ? 1 : 0)),
            'down_checks' => DB::raw('down_checks + ' . ($bad ? 1 : 0)),
            'response_ms_total' => DB::raw('response_ms_total + ' . (int) ($result['ms'] ?? 0)),
        ]);
        DB::table('nodexa_status_samples')->insert(['component_id' => $component->id, 'status' => $result['status'], 'response_ms' => $result['ms'], 'checked_at' => now()]);

        if ($shown !== $component->status) {
            $this->events->audit(null, 'status', 'status.changed', $component->name . ': ' . (self::LABELS[$component->status] ?? $component->status) . ' → ' . (self::LABELS[$shown] ?? $shown), 'status_component', (int) $component->id, ['error' => $result['error']]);
        }
        $this->incident($component, $bad, $fails, $result);
    }

    private function incident(object $component, bool $bad, int $fails, array $result): void
    {
        $open = DB::table('nodexa_incidents')->where('component_id', $component->id)->where('auto', true)->whereNull('resolved_at')->first();
        if ($bad && !$open && $fails >= self::INCIDENT_AFTER && self::autoIncidents()) {
            $major = $result['status'] === 'major_outage';
            $id = DB::table('nodexa_incidents')->insertGetId([
                'title' => $component->name . ($major ? ' er nede' : ' er delvist nede'),
                'status' => 'investigating', 'severity' => $major ? 'major' : 'minor',
                'message' => 'Vores overvågning har opdaget et problem med ' . $component->name . '. Vi undersøger det.',
                'published' => true, 'started_at' => now()->subMinutes($fails), 'component_id' => $component->id, 'auto' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('nodexa_incident_updates')->insert(['incident_id' => $id, 'status' => 'investigating', 'message' => 'Problemet er opdaget automatisk. Vi undersøger det.', 'created_at' => now(), 'updated_at' => now()]);
            $this->events->audit(null, 'status', 'incident.auto_opened', $component->name . ': hændelse oprettet automatisk', 'incident', $id, ['error' => $result['error']]);
            StatusSubscriptions::dispatch($id, 'investigating', 'Vores overvågning har opdaget et problem med ' . $component->name . '. Vi undersøger det.');
        } elseif (!$bad && $open) {
            DB::table('nodexa_incidents')->where('id', $open->id)->update(['status' => 'resolved', 'resolved_at' => now(), 'updated_at' => now()]);
            DB::table('nodexa_incident_updates')->insert(['incident_id' => $open->id, 'status' => 'resolved', 'message' => $component->name . ' kører normalt igen.', 'created_at' => now(), 'updated_at' => now()]);
            $this->events->audit(null, 'status', 'incident.auto_resolved', $component->name . ': hændelse løst automatisk', 'incident', (int) $open->id);
            StatusSubscriptions::dispatch((int) $open->id, 'resolved', $component->name . ' kører normalt igen.');
        }
    }

    private function prune(): void
    {
        if (random_int(1, 30) !== 1) {
            return;
        }
        DB::table('nodexa_status_samples')->where('checked_at', '<', now()->subDays(2))->delete();
        DB::table('nodexa_status_daily')->where('day', '<', now()->subDays(120)->toDateString())->delete();
        DB::table('nodexa_status_node_daily')->where('day', '<', now()->subDays(120)->toDateString())->delete();
    }

    /** Uptime in percent over the last $days days, or null without data. */
    public static function uptime(int $componentId, int $days = 90): ?float
    {
        $row = DB::table('nodexa_status_daily')->where('component_id', $componentId)->where('day', '>=', now()->subDays($days - 1)->toDateString())
            ->selectRaw('SUM(checks) as checks, SUM(ok_checks + degraded_checks) as up')->first();

        return $row && (int) $row->checks > 0 ? round((int) $row->up / (int) $row->checks * 100, 2) : null;
    }
}
