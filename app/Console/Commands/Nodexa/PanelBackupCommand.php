<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Illuminate\Console\Command;
use Pterodactyl\Services\Nodexa\PanelBackupService;

/**
 * nodexa:panel-backup            make a backup now
 * nodexa:panel-backup --nightly  the scheduled run; only acts at the chosen hour, once a day
 * nodexa:panel-backup --reason=update  used by bin/nodexa-update before migrations
 */
class PanelBackupCommand extends Command
{
    protected $signature = 'nodexa:panel-backup {--nightly : Run only when the nightly backup is due} {--reason=manual : manual, nightly or update} {--name-only : Print only the completed backup filename}';

    protected $description = 'Back up the panel database to storage/app/panel-backups (and offsite when set up).';

    public function handle(PanelBackupService $backups): int
    {
        if ($this->option('nightly') && !$backups->nightlyDue()) {
            return self::SUCCESS;
        }
        $reason = $this->option('nightly') ? 'nightly' : (string) $this->option('reason');

        try {
            $result = $backups->create($reason);
        } catch (\Throwable $e) {
            $this->error('Backup failed: ' . $e->getMessage());
            report($e);

            return self::FAILURE;
        }

        if ($this->option('name-only')) {
            $this->line($result['name']);

            return self::SUCCESS;
        }
        $this->info(sprintf('Backup %s (%s KB)', $result['name'], number_format($result['size'] / 1024, 0, ',', '.')));
        if ($result['offsite'] !== null) {
            $result['offsite'] === 'ok' ? $this->info('Uploaded offsite.') : $this->warn('Offsite upload failed: ' . $result['offsite']);
        }

        return self::SUCCESS;
    }
}
