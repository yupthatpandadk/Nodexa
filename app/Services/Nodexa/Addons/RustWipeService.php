<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Carbon\CarbonImmutable;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Repositories\Wings\DaemonCommandRepository;

/**
 * Rust wipe planner. At the chosen time the server is stopped, the map and
 * save files (and blueprints if picked) are deleted, a new WORLD_SEED is set
 * if picked, and the server is started again. Checked every minute.
 *
 * Modes: weekly, every second week, or force wipe (first Thursday of the month).
 */
class RustWipeService
{
    public const MODES = ['weekly' => 'Hver uge', 'biweekly' => 'Hver anden uge', 'force' => 'Force wipe (første torsdag i måneden)'];
    public const DAYS = [1 => 'Mandag', 2 => 'Tirsdag', 3 => 'Onsdag', 4 => 'Torsdag', 5 => 'Fredag', 6 => 'Lørdag', 0 => 'Søndag'];

    public function __construct(
        private DaemonFileRepository $files,
        private DaemonPowerRepository $power,
        private DaemonServerRepository $daemon,
        private DaemonCommandRepository $command,
        private ServerVersionService $versions,
    ) {
    }

    public function get(Server $server): ?array
    {
        $row = DB::table('nodexa_rust_wipes')->where('server_id', $server->id)->first();

        return $row ? $this->format($row) : null;
    }

    public function save(Server $server, array $data): array
    {
        $mode = array_key_exists($data['mode'] ?? '', self::MODES) ? $data['mode'] : 'weekly';
        $weekday = (int) ($data['weekday'] ?? 4);
        if (!array_key_exists($weekday, self::DAYS)) {
            $weekday = 4;
        }
        $time = (string) ($data['time'] ?? '');
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time)) {
            throw new RuntimeException('Skriv tidspunktet som TT:MM, fx 20:00.');
        }
        $values = [
            'mode' => $mode, 'weekday' => $mode === 'force' ? 4 : $weekday, 'time' => $time,
            'blueprints' => (bool) ($data['blueprints'] ?? false), 'new_seed' => (bool) ($data['new_seed'] ?? true),
            'enabled' => (bool) ($data['enabled'] ?? true), 'updated_at' => now(),
        ];
        $values['next_at'] = $this->nextRun($values['mode'], $values['weekday'], $time, null);
        $exists = DB::table('nodexa_rust_wipes')->where('server_id', $server->id)->exists();
        DB::table('nodexa_rust_wipes')->updateOrInsert(['server_id' => $server->id], $values + ($exists ? [] : ['created_at' => now(), 'state' => 'idle']));

        return $this->get($server);
    }

    public function delete(Server $server): void
    {
        DB::table('nodexa_rust_wipes')->where('server_id', $server->id)->delete();
    }

    /** Wipe now, from the panel. */
    public function wipeNow(Server $server, bool $blueprints, bool $newSeed): void
    {
        $row = DB::table('nodexa_rust_wipes')->where('server_id', $server->id)->first();
        if ($row && $row->state !== 'idle') {
            throw new RuntimeException('Der kører allerede et wipe.');
        }
        if (!$row) {
            DB::table('nodexa_rust_wipes')->insert([
                'server_id' => $server->id, 'mode' => 'weekly', 'weekday' => 4, 'time' => '20:00', 'enabled' => false,
                'blueprints' => $blueprints, 'new_seed' => $newSeed, 'state' => 'idle', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = DB::table('nodexa_rust_wipes')->where('server_id', $server->id)->first();
        }
        $row->blueprints = $blueprints;
        $row->new_seed = $newSeed;
        DB::table('nodexa_rust_wipes')->where('id', $row->id)->update(['blueprints' => $blueprints, 'new_seed' => $newSeed]);
        $this->begin($server, $row);
    }

    /** Called every minute. */
    public function run(): int
    {
        $done = 0;
        $rows = DB::table('nodexa_rust_wipes')
            ->where(fn ($q) => $q->where('state', 'stopping')->orWhere(fn ($q) => $q->where('enabled', true)->where('state', 'idle')->where('next_at', '<=', now())))
            ->get();
        foreach ($rows as $row) {
            $server = Server::query()->find($row->server_id);
            if (!$server) {
                DB::table('nodexa_rust_wipes')->where('id', $row->id)->delete();
                continue;
            }
            try {
                if ($row->state === 'idle') {
                    $this->begin($server, $row);
                } else {
                    $done += $this->continue($server, $row) ? 1 : 0;
                }
            } catch (\Throwable $e) {
                report($e);
                DB::table('nodexa_rust_wipes')->where('id', $row->id)->update([
                    'state' => 'idle', 'last_at' => now(), 'last_result' => 'Fejlede: ' . mb_substr($e->getMessage(), 0, 180),
                    'next_at' => $this->nextRun($row->mode, (int) $row->weekday, $row->time, now()),
                ]);
            }
        }

        return $done;
    }

    private function begin(Server $server, object $row): void
    {
        try {
            $this->command->setServer($server)->send('say Serveren wiper nu. Vi er tilbage om få minutter.');
        } catch (\Throwable) {
        }
        try {
            $this->power->setServer($server)->send('stop');
        } catch (\Throwable) {
        }
        DB::table('nodexa_rust_wipes')->where('id', $row->id)->update(['state' => 'stopping', 'state_at' => now()]);
    }

    /** True when the wipe finished. */
    private function continue(Server $server, object $row): bool
    {
        $state = (string) ($this->daemon->setServer($server)->getDetails()['state'] ?? 'offline');
        if ($state !== 'offline') {
            if ($row->state_at && CarbonImmutable::parse($row->state_at)->lt(now()->subMinutes(4))) {
                $this->power->setServer($server)->send('kill');
            }

            return false;
        }
        $deleted = $this->deleteFiles($server, (bool) $row->blueprints);
        $seed = null;
        if ($row->new_seed) {
            $seed = (string) random_int(1, 2147483647);
            if (!$this->versions->setVariablePublic($server, 'WORLD_SEED', $seed)) {
                $seed = null;
            }
        }
        $this->power->setServer($server)->send('start');
        $result = 'Wipet ' . $deleted . ' filer' . ($row->blueprints ? ' inkl. blueprints' : '') . ($seed ? ', nyt seed ' . $seed : '') . '.';
        DB::table('nodexa_rust_wipes')->where('id', $row->id)->update([
            'state' => 'idle', 'state_at' => now(), 'last_at' => now(), 'last_result' => $result,
            'next_at' => $this->nextRun($row->mode, (int) $row->weekday, $row->time, now()),
        ]);

        return true;
    }

    public function deleteFiles(Server $server, bool $blueprints): int
    {
        $identity = $this->versions->variablePublic($server, ['SERVER_IDENTITY', 'IDENTITY']) ?: 'rust';
        $identity = preg_replace('/[^A-Za-z0-9_.-]/', '', $identity) ?: 'rust';
        $dir = '/server/' . $identity;
        $repo = $this->files->setServer($server);
        try {
            $entries = $repo->getDirectory($dir);
        } catch (\Throwable) {
            return 0;
        }
        $names = collect($entries)->filter(fn ($e) => $e['file'] ?? false)->pluck('name')->filter(function ($name) use ($blueprints) {
            if (preg_match('/\.(map|sav)(\.\d+)?$/i', $name) || preg_match('/^proceduralmap\..*\.(map|sav)/i', $name)) {
                return true;
            }

            return $blueprints && preg_match('/^player\.blueprints\.\d+\.db(-journal|-wal)?$/i', $name);
        })->values()->all();
        if ($names) {
            $repo->deleteFiles($dir, $names);
        }

        return count($names);
    }

    public function nextRun(string $mode, int $weekday, string $time, $after): CarbonImmutable
    {
        $tz = RestartScheduleService::LOCAL_TZ;
        $from = ($after ? CarbonImmutable::parse($after) : CarbonImmutable::now())->setTimezone($tz);
        [$h, $m] = array_map('intval', explode(':', $time));
        if ($mode === 'force') {
            $candidate = $this->firstThursday($from->year, $from->month, $h, $m);
            if ($candidate->lte($from)) {
                $next = $from->startOfMonth()->addMonth();
                $candidate = $this->firstThursday($next->year, $next->month, $h, $m);
            }

            return $candidate->setTimezone(config('app.timezone', 'UTC'));
        }
        $candidate = $from->setTime($h, $m);
        while ((int) $candidate->format('w') !== $weekday || $candidate->lte($from)) {
            $candidate = $candidate->addDay();
        }
        if ($mode === 'biweekly' && $after) {
            $candidate = $candidate->addWeek();
        }

        return $candidate->setTimezone(config('app.timezone', 'UTC'));
    }

    private function firstThursday(int $year, int $month, int $h, int $m): CarbonImmutable
    {
        $day = CarbonImmutable::create($year, $month, 1, $h, $m, 0, RestartScheduleService::LOCAL_TZ);
        while ((int) $day->format('w') !== 4) {
            $day = $day->addDay();
        }

        return $day;
    }

    private function format(object $row): array
    {
        $tz = RestartScheduleService::LOCAL_TZ;

        return [
            'mode' => $row->mode, 'weekday' => (int) $row->weekday, 'time' => $row->time,
            'blueprints' => (bool) $row->blueprints, 'new_seed' => (bool) $row->new_seed, 'enabled' => (bool) $row->enabled,
            'state' => $row->state,
            'next_at' => $row->enabled && $row->next_at ? CarbonImmutable::parse($row->next_at)->setTimezone($tz)->format('d.m.Y H:i') : null,
            'last_at' => $row->last_at ? CarbonImmutable::parse($row->last_at)->setTimezone($tz)->format('d.m.Y H:i') : null,
            'last_result' => $row->last_result,
        ];
    }
}
