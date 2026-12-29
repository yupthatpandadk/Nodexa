<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Illuminate\Console\Command;
use Pterodactyl\Services\Nodexa\PlatformReadiness;

final class PlatformCheckCommand extends Command
{
    protected $signature = 'nodexa:platform-check';
    protected $description = 'Run read-only local Nodexa installation readiness checks';

    public function handle(PlatformReadiness $readiness): int
    {
        $checks = $readiness->checks();
        $this->table(['Check', 'Status', 'Detail'], array_map(fn ($check) => array_values($check), $checks));

        return count(array_filter($checks, fn ($check) => in_array($check['status'], ['action', 'unknown'], true))) ? self::FAILURE : self::SUCCESS;
    }
}
