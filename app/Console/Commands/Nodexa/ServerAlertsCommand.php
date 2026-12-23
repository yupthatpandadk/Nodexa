<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Illuminate\Console\Command;
use Pterodactyl\Services\Nodexa\Addons\ServerAlertService;

class ServerAlertsCommand extends Command
{
    protected $signature = 'nodexa:server-alerts';
    protected $description = 'Send Discord alerts for servers that crashed, went down or are low on memory.';

    public function handle(ServerAlertService $alerts): int
    {
        $this->info('Alerts sent: ' . $alerts->run());

        return self::SUCCESS;
    }
}
