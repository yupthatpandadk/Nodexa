<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Illuminate\Console\Command;
use Pterodactyl\Services\Nodexa\StatusMonitor;

class StatusCheckCommand extends Command
{
    protected $signature = 'nodexa:status:check';
    protected $description = 'Check the website, panel, database, nodes and SFTP for the status page.';

    public function handle(StatusMonitor $monitor): int
    {
        $this->info('Status checked: ' . $monitor->run() . ' check types.');

        return self::SUCCESS;
    }
}
