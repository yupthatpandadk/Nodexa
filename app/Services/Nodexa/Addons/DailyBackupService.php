<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Carbon\CarbonImmutable;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Helpers\Utilities;
use Illuminate\Support\Facades\DB;

/**
 * Daglig backup: a panel schedule "Nodexa: daglig backup HH:MM" with one
 * backup task. Schedule backups replace the oldest backup when the server's
 * backup limit is reached, so customers always keep the newest ones.
 */
class DailyBackupService
{
    public const PREFIX = 'Nodexa: daglig backup ';
    public const DAYS = ['*' => 'Hver dag', '1' => 'Hver mandag', '2' => 'Hver tirsdag', '3' => 'Hver onsdag', '4' => 'Hver torsdag', '5' => 'Hver fredag', '6' => 'Hver lørdag', '0' => 'Hver søndag'];

    public function get(Server $server): ?array
    {
        $schedule = $this->find($server);
        if (!$schedule) {
            return null;
        }
        $task = Task::query()->where('schedule_id', $schedule->id)->where('action', Task::ACTION_BACKUP)->first();

        return [
            'time' => substr($schedule->name, strlen(self::PREFIX), 5),
            'day' => $this->meta($server)['day'] ?? '*',
            'ignored' => (string) ($task->payload ?? ''),
            'active' => (bool) $schedule->is_active,
            'only_when_online' => (bool) $schedule->only_when_online,
            'next_run_at' => $schedule->next_run_at?->copy()->setTimezone(RestartScheduleService::LOCAL_TZ)->format('d.m.Y H:i'),
            'last_run_at' => $schedule->last_run_at?->copy()->setTimezone(RestartScheduleService::LOCAL_TZ)->format('d.m.Y H:i'),
        ];
    }

    public function save(Server $server, string $time, string $day, string $ignored, bool $active = true, bool $onlyWhenOnline = false): array
    {
        if ($server->backup_limit < 1) {
            throw new RuntimeException('Din server har ikke plads til backups. Opgrader pakken for at få backups.');
        }
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time)) {
            throw new RuntimeException('Skriv tidspunktet som TT:MM, fx 04:00.');
        }
        if (!array_key_exists($day, self::DAYS)) {
            $day = '*';
        }
        $ignored = implode("\n", array_slice(array_filter(array_map('trim', preg_split('/\r?\n/', $ignored))), 0, 50));
        [$hour, $minute, $dow] = $this->panelCron($time, $day);

        return DB::transaction(function () use ($server, $time, $day, $ignored, $active, $onlyWhenOnline, $hour, $minute, $dow) {
            $schedule = $this->find($server) ?? new Schedule(['server_id' => $server->id]);
            $schedule->fill([
                'name' => self::PREFIX . $time,
                'cron_day_of_week' => $dow, 'cron_month' => '*', 'cron_day_of_month' => '*',
                'cron_hour' => (string) $hour, 'cron_minute' => (string) $minute,
                'is_active' => $active, 'is_processing' => false, 'only_when_online' => $onlyWhenOnline,
                'next_run_at' => Utilities::getScheduleNextRunDate((string) $minute, (string) $hour, '*', '*', $dow),
            ])->save();
            Task::query()->where('schedule_id', $schedule->id)->delete();
            Task::query()->create([
                'schedule_id' => $schedule->id, 'sequence_id' => 1, 'action' => Task::ACTION_BACKUP, 'payload' => $ignored,
                'time_offset' => 0, 'is_queued' => false, 'continue_on_failure' => false,
            ]);
            DB::table('settings')->updateOrInsert(['key' => $this->metaKey($server->id)], ['value' => json_encode(['day' => $day])]);

            return $this->get($server);
        });
    }

    public function delete(Server $server): void
    {
        $schedule = $this->find($server);
        if ($schedule) {
            Task::query()->where('schedule_id', $schedule->id)->delete();
            $schedule->delete();
        }
        DB::table('settings')->where('key', $this->metaKey($server->id))->delete();
    }

    public function realign(): int
    {
        $fixed = 0;
        foreach (Schedule::query()->where('name', 'like', self::PREFIX . '%')->get() as $schedule) {
            $time = substr($schedule->name, strlen(self::PREFIX), 5);
            if (!preg_match('/^\d\d:\d\d$/', $time)) {
                continue;
            }
            $day = (json_decode((string) DB::table('settings')->where('key', $this->metaKey($schedule->server_id))->value('value'), true) ?: [])['day'] ?? '*';
            [$hour, $minute, $dow] = $this->panelCron($time, (string) $day);
            if ((string) $schedule->cron_hour !== (string) $hour || (string) $schedule->cron_minute !== (string) $minute || (string) $schedule->cron_day_of_week !== $dow) {
                $schedule->update(['cron_hour' => (string) $hour, 'cron_minute' => (string) $minute, 'cron_day_of_week' => $dow, 'next_run_at' => Utilities::getScheduleNextRunDate((string) $minute, (string) $hour, '*', '*', $dow)]);
                $fixed++;
            }
        }

        return $fixed;
    }

    private function find(Server $server): ?Schedule
    {
        return Schedule::query()->where('server_id', $server->id)->where('name', 'like', self::PREFIX . '%')->first();
    }

    private function meta(Server $server): array
    {
        return json_decode((string) DB::table('settings')->where('key', $this->metaKey($server->id))->value('value'), true) ?: [];
    }

    private function metaKey(int $serverId): string
    {
        return 'nodexa:backup:' . $serverId;
    }

    /** @return array{0: int, 1: int, 2: string} */
    private function panelCron(string $time, string $day): array
    {
        $local = CarbonImmutable::now(RestartScheduleService::LOCAL_TZ)->setTimeFromTimeString($time);
        $panel = $local->setTimezone(config('app.timezone', 'UTC'));
        $dow = '*';
        if ($day !== '*') {
            // Moving to the panel's zone can cross midnight.
            $shift = (int) $panel->format('w') - (int) $local->format('w');
            $shift = $shift > 1 ? -1 : ($shift < -1 ? 1 : $shift);
            $dow = (string) ((((int) $day + $shift) % 7 + 7) % 7);
        }

        return [(int) $panel->format('G'), (int) $panel->format('i'), $dow];
    }
}
