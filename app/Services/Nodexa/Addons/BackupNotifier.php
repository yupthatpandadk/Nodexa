<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use Pterodactyl\Models\Backup;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\Nodexa\EmailTemplates;
use Pterodactyl\Services\Nodexa\NodexaEventService;

/**
 * Tells the customer when a backup is finished, called when the node reports it.
 *
 * - Website bell, app push and Discord DM (if linked): always when a backup fails;
 *   when it succeeds, only for a backup a person started (not the nightly
 *   automatic ones, which would be a message every day).
 * - E-mail to the owner when a backup fails (template "backup_failed").
 * - The server's Discord webhook (Discord-advarsler addon), if "Backup færdig"
 *   or "Backup fejlede" is picked there.
 */
class BackupNotifier
{
    public function __construct(private NodexaEventService $events, private ServerAlertService $alerts)
    {
    }

    public function completed(Backup $backup, bool $successful): void
    {
        $server = $backup->server;
        if (!$server) {
            return;
        }
        $starter = $this->startedBy($backup);
        $url = '/server/' . $server->uuidShort . '/backups';
        $size = self::size((int) $backup->bytes);

        if ($successful) {
            if ($starter) {
                $this->events->notify($starter, 'Backup færdig', sprintf('%s på %s er færdig (%s).', $backup->name, $server->name, $size), 'success', $url, ['backup' => $backup->uuid]);
            }
            $this->alerts->event($server, 'backup_done', 'Backup færdig', sprintf('**%s** er færdig (%s).', $backup->name, $size), 0x22C55E);

            return;
        }

        $recipients = array_unique(array_filter([(int) $server->owner_id, $starter]));
        foreach ($recipients as $userId) {
            $this->events->notify($userId, 'Backup fejlede', sprintf('%s på %s kunne ikke laves. Prøv igen, eller kontakt support.', $backup->name, $server->name), 'danger', $url, ['backup' => $backup->uuid]);
        }
        try {
            EmailTemplates::sendMessage('backup_failed', (int) $server->owner_id, EmailTemplates::serverVars($server) + [
                'backup' => $backup->name,
                'link' => url($url),
            ], 'general');
        } catch (\Throwable $e) {
            report($e);
        }
        $this->alerts->event($server, 'backup_failed', 'Backup fejlede', sprintf('**%s** kunne ikke laves. Tjek pladsen på serveren, eller prøv igen.', $backup->name), 0xEF4444);
    }

    /** The user who started the backup from the panel, or null for scheduled backups. */
    private function startedBy(Backup $backup): ?int
    {
        $id = DB::table('activity_logs as a')
            ->join('activity_log_subjects as s', 's.activity_log_id', '=', 'a.id')
            ->where('a.event', 'server:backup.start')
            ->where('s.subject_type', 'backup')->where('s.subject_id', $backup->id)
            ->where('a.actor_type', 'user')
            ->value('a.actor_id');

        return $id ? (int) $id : null;
    }

    public static function size(int $bytes): string
    {
        foreach (['GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024] as $unit => $n) {
            if ($bytes >= $n) {
                return number_format($bytes / $n, 1, ',', '.') . ' ' . $unit;
            }
        }

        return $bytes . ' B';
    }
}
