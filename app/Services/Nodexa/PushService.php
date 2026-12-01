<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\User;

/**
 * Instant "wake up" pings to the Android app through a self-hosted ntfy server.
 *
 * Each user listens on a secret topic derived from APP_KEY. The ping contains no
 * data; the app reacts by fetching /api/mobile/notifications/feed with its own
 * API key, so message text never passes through the push server.
 */
class PushService
{
    /** @var array<int, true> */
    private static array $pending = [];
    private static bool $flushRegistered = false;

    public static function enabled(): bool
    {
        return config('nodexa-push.url') !== '' && config('nodexa-push.token') !== '';
    }

    public static function topic(User $user): string
    {
        return 'nn-' . substr(hash_hmac('sha256', 'push:' . $user->uuid, (string) config('app.key')), 0, 32);
    }

    public static function ping(int $userId): void
    {
        if (!self::enabled()) {
            return;
        }
        self::$pending[$userId] = true;

        // In web requests send after the response so pages stay fast.
        if (!app()->runningInConsole()) {
            if (!self::$flushRegistered) {
                self::$flushRegistered = true;
                app()->terminating(fn () => self::flush());
            }

            return;
        }
        self::flush();
    }

    /** Pings every admin who may see a given area, e.g. "store" for new orders. */
    public static function pingAdmins(string $area): void
    {
        if (!self::enabled()) {
            return;
        }
        try {
            User::query()->where('root_admin', true)->orWhereHas('roles')->get()
                ->filter(fn (User $u) => $u->hasPermission($area . '.view'))
                ->each(fn (User $u) => self::ping($u->id));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function flush(): void
    {
        $ids = array_keys(self::$pending);
        self::$pending = [];
        if ($ids === []) {
            return;
        }
        $base = config('nodexa-push.url');
        $token = config('nodexa-push.token');
        foreach (User::query()->whereIn('id', $ids)->get(['id', 'uuid']) as $user) {
            try {
                Http::timeout(3)->connectTimeout(2)->withToken($token)
                    ->withBody('sync', 'text/plain')
                    ->post($base . '/' . self::topic($user));
            } catch (\Throwable $e) {
                // Push is best effort; the app's 15-minute check still catches up.
            }
        }
    }
}
