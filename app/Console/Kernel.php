<?php

namespace Pterodactyl\Console;

use Ramsey\Uuid\Uuid;
use Pterodactyl\Models\ActivityLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Console\PruneCommand;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Pterodactyl\Console\Commands\Schedule\ProcessRunnableCommand;
use Pterodactyl\Console\Commands\Maintenance\PruneOrphanedBackupsCommand;
use Pterodactyl\Console\Commands\Maintenance\CleanServiceBackupFilesCommand;

class Kernel extends ConsoleKernel
{
    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');
    }

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // https://laravel.com/docs/10.x/upgrade#redis-cache-tags
        $schedule->command('cache:prune-stale-tags')->hourly();

        // Execute scheduled commands for servers every minute, as if there was a normal cron running.
        $schedule->command(ProcessRunnableCommand::class)->everyMinute()->withoutOverlapping();
        $schedule->command(CleanServiceBackupFilesCommand::class)->daily();

        // Nodexa operations automation: node health, scheduled backups, recurring
        // invoices and overdue service handling.
        $schedule->command('nodexa:automation')->everyFiveMinutes()->withoutOverlapping();
        // Automatic status page checks.
        // Nightly panel database backup; the command checks the chosen hour itself.
        $schedule->command('nodexa:panel-backup --nightly')->hourlyAt(7)->withoutOverlapping(60)->runInBackground();
        $schedule->command('nodexa:status:check')->everyMinute()->withoutOverlapping(5)->runInBackground();
        $schedule->command('nodexa:server-alerts')->everyMinute()->withoutOverlapping(5)->runInBackground();
        $schedule->command('nodexa:rust-wipes')->everyMinute()->withoutOverlapping(10)->runInBackground();

        // Proxmox VM clones are asynchronous. Poll completion and start only
        // after the clone task reports success; never replay ambiguous POSTs.
        $schedule->command('nodexa:proxmox:process')->everyMinute()->withoutOverlapping();

        $schedule->command('nodexa:support:automation')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('nodexa:support:mail')->everyMinute()->withoutOverlapping();
        // Discord: keep the Customer role in step with active services.
        $schedule->command('nodexa:discord:sync-roles')->hourly()->withoutOverlapping();
        $schedule->command('nodexa:discord:giveaways')->everyMinute()->withoutOverlapping();

        if (config('backups.prune_age')) {
            // Every 30 minutes, run the backup pruning command so that any abandoned backups can be deleted.
            $schedule->command(PruneOrphanedBackupsCommand::class)->everyThirtyMinutes();
        }

        if (config('activity.prune_days')) {
            $schedule->command(PruneCommand::class, ['--model' => [ActivityLog::class]])->daily();
        }
    }
}
