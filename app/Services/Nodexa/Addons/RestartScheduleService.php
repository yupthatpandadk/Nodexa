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
 * The Planlagte genstarter addon: a normal panel schedule named
 * "Nodexa: daglig genstart HH:MM" with chat warnings before the restart.
 *
 * The customer picks a Danish time. Schedules run in the panel's time zone,
 * so the cron hour is worked out from it and fixed again after a change to
 * or from summer time (realign(), run by the automation).
 */
class RestartScheduleService
{
    public const PREFIX = 'Nodexa: daglig genstart ';
    public const LOCAL_TZ = 'Europe/Copenhagen';
    public const WARNINGS = [15, 10, 5, 1];
    public const DEFAULT_COMMAND = 'say';
    public const DEFAULT_MESSAGE = 'Serveren genstarter om {minutter} min.';

    public function get(Server $server): ?array
    {
        $schedule = $this->find($server);
        if (!$schedule) {
            return null;
        }
        $meta = json_decode((string) DB::table('settings')->where('key', $this->metaKey($server))->value('value'), true) ?: [];

        return [
            'time' => substr($schedule->name, strlen(self::PREFIX), 5),
            'warnings' => $meta['warnings'] ?? [],
            'command' => $meta['command'] ?? self::DEFAULT_COMMAND,
            'message' => $meta['message'] ?? self::DEFAULT_MESSAGE,
            'active' => (bool) $schedule->is_active,
            'next_run_at' => $schedule->next_run_at?->copy()->setTimezone(self::LOCAL_TZ)->format('d.m.Y H:i'),
        ];
    }

    /**
     * @param list<int> $warnings minutes before the restart, from WARNINGS
     */
    public function save(Server $server, string $time, array $warnings, string $command, string $message, bool $active = true): array
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time)) {
            throw new RuntimeException('Skriv tidspunktet som TT:MM, fx 05:00.');
        }
        $warnings = array_values(array_unique(array_filter(array_map('intval', $warnings), fn ($w) => in_array($w, self::WARNINGS, true))));
        rsort($warnings);
        $command = trim($command) === '' ? self::DEFAULT_COMMAND : trim($command);
        if (!preg_match('/^[A-Za-z0-9_.:\/-]{1,40}$/', ltrim($command, '/'))) {
            throw new RuntimeException('Kommandoen må kun være ét ord, fx say.');
        }
        $message = trim(preg_replace('/[\r\n]+/', ' ', $message)) ?: self::DEFAULT_MESSAGE;
        $message = mb_substr($message, 0, 200);

        // The schedule starts at the first warning; the tasks wait in between.
        $lead = $warnings[0] ?? 0;
        $start = CarbonImmutable::createFromFormat('H:i', $time, self::LOCAL_TZ)->subMinutes($lead);
        [$hour, $minute] = $this->panelHourMinute($start->format('H:i'));

        return DB::transaction(function () use ($server, $time, $warnings, $command, $message, $active, $hour, $minute) {
            $schedule = $this->find($server) ?? new Schedule(['server_id' => $server->id]);
            $schedule->fill([
                'name' => self::PREFIX . $time,
                'cron_day_of_week' => '*', 'cron_month' => '*', 'cron_day_of_month' => '*',
                'cron_hour' => (string) $hour, 'cron_minute' => (string) $minute,
                'is_active' => $active, 'is_processing' => false, 'only_when_online' => true,
                'next_run_at' => Utilities::getScheduleNextRunDate((string) $minute, (string) $hour, '*', '*', '*'),
            ])->save();
            Task::query()->where('schedule_id', $schedule->id)->delete();

            $sequence = 1;
            $previous = $warnings[0] ?? 0;
            foreach ($warnings as $minutes) {
                Task::query()->create([
                    'schedule_id' => $schedule->id, 'sequence_id' => $sequence++, 'action' => Task::ACTION_COMMAND,
                    'payload' => $command . ' ' . str_replace('{minutter}', (string) $minutes, $message),
                    'time_offset' => ($previous - $minutes) * 60, 'is_queued' => false, 'continue_on_failure' => true,
                ]);
                $previous = $minutes;
            }
            Task::query()->create([
                'schedule_id' => $schedule->id, 'sequence_id' => $sequence, 'action' => Task::ACTION_POWER, 'payload' => 'restart',
                'time_offset' => $previous * 60, 'is_queued' => false, 'continue_on_failure' => false,
            ]);
            DB::table('settings')->updateOrInsert(['key' => $this->metaKey($server)], ['value' => json_encode(compact('warnings', 'command', 'message'))]);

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
        DB::table('settings')->where('key', $this->metaKey($server))->delete();
    }

    /** Fix the cron hour of every restart schedule after a summer time change. */
    public function realign(): int
    {
        $fixed = 0;
        foreach (Schedule::query()->where('name', 'like', self::PREFIX . '%')->get() as $schedule) {
            $time = substr($schedule->name, strlen(self::PREFIX), 5);
            if (!preg_match('/^\d\d:\d\d$/', $time)) {
                continue;
            }
            $meta = json_decode((string) DB::table('settings')->where('key', 'nodexa:restart:' . $schedule->server_id)->value('value'), true) ?: [];
            $lead = (int) (($meta['warnings'] ?? [0])[0] ?? 0);
            [$hour, $minute] = $this->panelHourMinute(CarbonImmutable::createFromFormat('H:i', $time, self::LOCAL_TZ)->subMinutes($lead)->format('H:i'));
            if ((string) $schedule->cron_hour !== (string) $hour || (string) $schedule->cron_minute !== (string) $minute) {
                $schedule->update(['cron_hour' => (string) $hour, 'cron_minute' => (string) $minute, 'next_run_at' => Utilities::getScheduleNextRunDate((string) $minute, (string) $hour, '*', '*', '*')]);
                $fixed++;
            }
        }

        return $fixed;
    }

    private function find(Server $server): ?Schedule
    {
        return Schedule::query()->where('server_id', $server->id)->where('name', 'like', self::PREFIX . '%')->first();
    }

    private function metaKey(Server $server): string
    {
        return 'nodexa:restart:' . $server->id;
    }

    /** @return array{0: int, 1: int} the Danish time today in the panel's time zone */
    private function panelHourMinute(string $localTime): array
    {
        $local = CarbonImmutable::now(self::LOCAL_TZ)->setTimeFromTimeString($localTime);
        $panel = $local->setTimezone(config('app.timezone', 'UTC'));

        return [(int) $panel->format('G'), (int) $panel->format('i')];
    }
}
