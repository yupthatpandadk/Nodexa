<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Services\Nodexa\Discord\DiscordGiveaways;
use Pterodactyl\Services\Nodexa\Discord\DiscordSettings;

class EndDiscordGiveawaysCommand extends Command
{
    protected $signature = 'nodexa:discord:giveaways';
    protected $description = 'Draw winners for Discord giveaways whose time has run out.';

    public function handle(DiscordSettings $settings, DiscordGiveaways $giveaways): int
    {
        if (!$settings->ready() || !Schema::hasTable('nodexa_discord_giveaways')) {
            return self::SUCCESS;
        }
        $ended = $giveaways->endDue();
        if ($ended > 0) {
            $this->info("Ended $ended giveaway(s).");
        }

        return self::SUCCESS;
    }
}
