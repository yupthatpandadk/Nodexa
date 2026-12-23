<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Services\Nodexa\InvoiceSettings;
use Pterodactyl\Services\Nodexa\StatusSubscriptions;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

/**
 * Discord alerts for one server: crash, down, back online and memory.
 *
 * Checked every minute (nodexa:server-alerts) for servers that have a webhook.
 * A stop or restart someone started from the panel, or a planned restart, is
 * not reported as a crash.
 */
class ServerAlertService
{
    public const EVENTS = ['crash' => 'Crash og automatisk genstart', 'offline' => 'Serveren gik ned', 'online' => 'Serveren er oppe igen', 'memory' => 'Over 90 % RAM', 'backup_done' => 'Backup færdig', 'backup_failed' => 'Backup fejlede'];

    public function __construct(private DaemonServerRepository $daemon)
    {
    }

    public function get(Server $server): ?array
    {
        $row = DB::table('nodexa_server_alerts')->where('server_id', $server->id)->first();

        return $row ? ['events' => array_values(array_filter(explode(',', $row->events))), 'configured' => true, 'last_state' => $row->last_state] : null;
    }

    /** @param list<string> $events */
    public function save(Server $server, ?string $webhook, array $events): void
    {
        $events = array_values(array_intersect(array_keys(self::EVENTS), $events));
        $row = DB::table('nodexa_server_alerts')->where('server_id', $server->id)->first();
        $webhook = trim((string) $webhook);
        if ($webhook !== '') {
            if (!StatusSubscriptions::validWebhook($webhook)) {
                throw new RuntimeException('Det ligner ikke en Discord-webhook. Den starter med https://discord.com/api/webhooks/');
            }
            if (!$this->post($webhook, $server, 'Advarsler er slået til', 'Denne kanal får nu besked om ' . $server->name . '.', 0x22C55E)) {
                throw new RuntimeException('Kunne ikke sende til webhooken. Tjek, at den er kopieret korrekt.');
            }
        } elseif (!$row) {
            throw new RuntimeException('Indsæt en Discord-webhook.');
        }
        $values = ['events' => implode(',', $events), 'updated_at' => now(), 'failures' => 0];
        if ($webhook !== '') {
            $values['webhook'] = Crypt::encryptString($webhook);
        }
        DB::table('nodexa_server_alerts')->updateOrInsert(['server_id' => $server->id], $values + ($row ? [] : ['created_at' => now()]));
    }

    public function delete(Server $server): void
    {
        DB::table('nodexa_server_alerts')->where('server_id', $server->id)->delete();
    }

    public function test(Server $server): bool
    {
        $row = DB::table('nodexa_server_alerts')->where('server_id', $server->id)->first();

        return $row && $this->post($this->webhook($row), $server, 'Test', 'Sådan ser en advarsel ud.', 0x3B82F6);
    }

    /** Send one alert now, if the server has the event picked. */
    public function event(Server $server, string $event, string $title, string $text, int $color): bool
    {
        $row = DB::table('nodexa_server_alerts')->where('server_id', $server->id)->first();
        if (!$row || !in_array($event, explode(',', (string) $row->events), true)) {
            return false;
        }

        return $this->alert($row, $server, $title, $text, $color) === 1;
    }

    /** Check every server with alerts. Returns how many alerts were sent. */
    public function run(): int
    {
        $sent = 0;
        foreach (DB::table('nodexa_server_alerts')->get() as $row) {
            $server = Server::query()->find($row->server_id);
            if (!$server) {
                DB::table('nodexa_server_alerts')->where('id', $row->id)->delete();
                continue;
            }
            try {
                $details = $this->daemon->setServer($server)->getDetails();
            } catch (\Throwable) {
                continue; // Node unreachable: the status page covers that.
            }
            $sent += $this->handle($server, $row, $details);
        }

        return $sent;
    }

    /** One check for one server. */
    public function handle(Server $server, object $row, array $details): int
    {
        $events = array_filter(explode(',', (string) $row->events));
        $state = (string) ($details['state'] ?? 'offline');
        $previous = $row->last_state;
        $sent = 0;
        $intended = $this->recentPowerAction($server);
        $update = ['last_state' => $state, 'updated_at' => now()];
        if ($state !== $previous) {
            $update['last_state_at'] = now();
        }

        if ($previous === 'running' && !$intended) {
            if ($state === 'starting' && in_array('crash', $events, true)) {
                $sent += $this->alert($row, $server, 'Serveren crashede', 'Serveren stoppede uventet og genstarter nu af sig selv.', 0xF97316);
            } elseif ($state === 'offline' && in_array('offline', $events, true)) {
                $sent += $this->alert($row, $server, 'Serveren er nede', 'Serveren stoppede uden at nogen stoppede den fra panelet. Tjek konsollen.', 0xEF4444);
            }
        }
        if ($state === 'running' && in_array($previous, ['offline', 'starting'], true) && in_array('online', $events, true)
            && $row->last_state_at && \Carbon\Carbon::parse($row->last_state_at)->lt(now()->subMinutes(2)) && !$intended) {
            $sent += $this->alert($row, $server, 'Serveren er oppe igen', 'Serveren kører igen.', 0x22C55E);
        }

        $used = (int) ($details['utilization']['memory_bytes'] ?? 0);
        $limit = (int) ($details['utilization']['memory_limit_bytes'] ?? 0);
        if ($state === 'running' && $limit > 0 && $used / $limit >= 0.9 && in_array('memory', $events, true)
            && (!$row->memory_alerted_at || \Carbon\Carbon::parse($row->memory_alerted_at)->lt(now()->subMinutes(30)))) {
            $sent += $this->alert($row, $server, 'Næsten ingen RAM tilbage', sprintf('Serveren bruger %d %% af sin RAM (%s af %s). Den kan blive langsom eller crashe.', round($used / $limit * 100), $this->gb($used), $this->gb($limit)), 0xF59E0B);
            $update['memory_alerted_at'] = now();
        }
        DB::table('nodexa_server_alerts')->where('id', $row->id)->update($update);

        return $sent;
    }

    private function recentPowerAction(Server $server): bool
    {
        $byUser = DB::table('activity_logs as a')
            ->join('activity_log_subjects as s', 's.activity_log_id', '=', 'a.id')
            ->where('s.subject_type', 'server')->where('s.subject_id', $server->id)
            ->where('a.event', 'like', 'server:power.%')
            ->where('a.timestamp', '>=', now()->subMinutes(5))
            ->exists();

        $bySchedule = DB::table('schedules')->where('server_id', $server->id)->whereNotNull('last_run_at')
            ->where('last_run_at', '>=', now()->subMinutes(20))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('tasks')->whereColumn('tasks.schedule_id', 'schedules.id')->where('tasks.action', 'power'))
            ->exists();

        return $byUser || $bySchedule;
    }

    private function alert(object $row, Server $server, string $title, string $text, int $color): int
    {
        $ok = $this->post($this->webhook($row), $server, $title, $text, $color);
        $failures = $ok ? 0 : (int) $row->failures + 1;
        if ($failures >= 10) {
            // The webhook was deleted in Discord.
            DB::table('nodexa_server_alerts')->where('id', $row->id)->delete();
        } else {
            DB::table('nodexa_server_alerts')->where('id', $row->id)->update(['failures' => $failures]);
        }

        return $ok ? 1 : 0;
    }

    private function webhook(object $row): string
    {
        try {
            return Crypt::decryptString((string) $row->webhook);
        } catch (\Throwable) {
            return '';
        }
    }

    private function post(string $url, Server $server, string $title, string $text, int $color): bool
    {
        if (!StatusSubscriptions::validWebhook($url)) {
            return false;
        }
        try {
            return Http::timeout(8)->acceptJson()->post($url, [
                'username' => mb_substr(InvoiceSettings::get('company') . ' Server', 0, 80),
                'allowed_mentions' => ['parse' => []],
                'embeds' => [[
                    'title' => $title,
                    'description' => '**' . mb_substr($server->name, 0, 100) . "**\n" . $text,
                    'url' => rtrim((string) config('app.url'), '/') . '/server/' . $server->uuidShort,
                    'color' => $color,
                    'timestamp' => now()->toIso8601String(),
                ]],
            ])->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function gb(int $bytes): string
    {
        return number_format($bytes / 1073741824, 1, ',', '.') . ' GB';
    }
}
