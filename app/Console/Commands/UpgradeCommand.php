<?php

namespace Pterodactyl\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Upgrades Nodexa through the Nodexa updater (bin/nodexa-update), the same
 * path the Update Center uses. It never downloads upstream Pterodactyl
 * archives, which would overwrite Nodexa.
 */
class UpgradeCommand extends Command
{
    protected $signature = 'nodexa:upgrade
        {--force : Do not ask for confirmation.}';

    protected $aliases = ['p:upgrade'];

    protected $description = 'Updates Nodexa to the latest release with the Nodexa updater.';

    public function handle(): int
    {
        $updater = base_path('bin/nodexa-update');
        if (!is_file($updater)) {
            $this->error('The Nodexa updater (bin/nodexa-update) is missing. Re-run the Nodexa installer.');

            return self::FAILURE;
        }

        $this->info('Nodexa ' . config('app.version') . ' is installed.');

        if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
            $this->line('Run the update as root:');
            $this->line('  sudo bash ' . $updater);
            $this->line('or use Update Center in the admin panel.');

            return self::FAILURE;
        }

        if (!$this->option('force') && !$this->confirm('Update Nodexa to the latest release now?', true)) {
            return self::SUCCESS;
        }

        $this->line('Updating… progress is written to ' . storage_path('logs/nodexa-update.log'));
        $process = new Process(['bash', $updater], base_path(), null, null, null);
        $process->run();

        if (!$process->isSuccessful()) {
            $this->error('The update failed. See ' . storage_path('logs/nodexa-update.log'));

            return self::FAILURE;
        }

        $this->info('Nodexa is up to date (' . trim((string) @file_get_contents(base_path('NODEXA_VERSION'))) . ').');

        return self::SUCCESS;
    }
}
