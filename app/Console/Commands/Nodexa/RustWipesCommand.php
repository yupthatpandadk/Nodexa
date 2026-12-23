<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Illuminate\Console\Command;
use Pterodactyl\Services\Nodexa\Addons\RustWipeService;

class RustWipesCommand extends Command
{
    protected $signature = 'nodexa:rust-wipes';
    protected $description = 'Run planned Rust wipes that are due.';

    public function handle(RustWipeService $wipes): int
    {
        $this->info('Wipes finished: ' . $wipes->run());

        return self::SUCCESS;
    }
}
