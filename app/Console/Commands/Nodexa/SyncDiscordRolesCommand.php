<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\Nodexa\Discord\DiscordNotifier;
use Pterodactyl\Services\Nodexa\Discord\DiscordSettings;

class SyncDiscordRolesCommand extends Command
{
    protected $signature = 'nodexa:discord:sync-roles';
    protected $description = 'Give or remove the Discord Customer role for every linked account.';

    public function handle(DiscordSettings $settings): int
    {
        if (!$settings->ready() || !$settings->get('customer_role_id') || !DiscordNotifier::linksReady()) {
            $this->info('Discord role sync is not configured.');

            return self::SUCCESS;
        }

        $count = 0;
        DB::table('nodexa_discord_links')->orderBy('id')->pluck('user_id')->each(function ($userId) use (&$count) {
            DiscordNotifier::syncRole((int) $userId, now: true);
            $count++;
            usleep(250000); // stay well under Discord's rate limits
        });
        $this->info("Synced the Discord role for $count linked account(s).");

        return self::SUCCESS;
    }
}
