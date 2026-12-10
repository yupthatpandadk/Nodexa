<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many plugins/mods the Plugin and Mod Manager may install per server,
 * as set by an admin on the add-on's page in Addon Manager.
 */
final class AddonInstallLimit
{
    public const DEFAULT_LIMIT = 60;
    public const DEFAULT_PERIOD = 10;

    public const ADDONS = [
        '/plugins' => 'minecraft-plugin-manager',
        '/mods' => 'minecraft-mod-manager',
    ];

    /**
     * @return array{limit: int, period: int} limit 0 means unlimited
     */
    public static function settings(string $addon): array
    {
        $stored = Cache::remember(self::cacheKey($addon), 300, function () use ($addon) {
            try {
                if (!Schema::hasColumn('nodexa_addons', 'install_limit')) {
                    return null;
                }

                $row = DB::table('nodexa_addons')->where('name', $addon)->first(['install_limit', 'install_period_minutes']);

                return $row ? ['limit' => $row->install_limit, 'period' => $row->install_period_minutes] : null;
            } catch (\Throwable $exception) {
                report($exception);

                return null;
            }
        });

        return [
            'limit' => isset($stored['limit']) ? max(0, (int) $stored['limit']) : self::DEFAULT_LIMIT,
            'period' => isset($stored['period']) ? max(1, (int) $stored['period']) : self::DEFAULT_PERIOD,
        ];
    }

    public static function forDirectory(?string $directory, string $serverKey): Limit
    {
        $directory = (string) $directory;
        $addon = self::ADDONS[$directory] ?? null;
        $settings = $addon ? self::settings($addon) : ['limit' => self::DEFAULT_LIMIT, 'period' => self::DEFAULT_PERIOD];

        if ($settings['limit'] === 0) {
            return Limit::none();
        }

        return Limit::perMinutes($settings['period'], $settings['limit'])->by($serverKey . ':' . $directory);
    }

    public static function forget(string $addon): void
    {
        Cache::forget(self::cacheKey($addon));
    }

    private static function cacheKey(string $addon): string
    {
        return 'nodexa.addon-install-limit.' . $addon;
    }
}
