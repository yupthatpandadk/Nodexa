<?php

namespace Pterodactyl\Http\Controllers\Api\Mobile;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodexa\PushService;

/**
 * Sign-in for the NordicNode Android app.
 *
 * A successful login creates a normal account API key (memo "NordicNode Android …"),
 * so the app can also use the regular /api/client endpoints for server control. The
 * key is listed and can be revoked under Account -> API, and /auth/logout deletes it.
 */
class AuthController extends Controller
{
    public const MAX_ATTEMPTS = 5;
    public const TICKET_TTL_MINUTES = 5;
    public const KEY_PREFIX = 'NordicNode Android';

    public function __construct(private Google2FA $google2FA, private Encrypter $encrypter)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => 'required|string|max:191',
            'password' => 'required|string|max:4096',
            'device' => 'nullable|string|max:60',
        ]);

        $limiter = 'mobile-login:' . sha1(Str::lower($data['login']) . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($limiter, self::MAX_ATTEMPTS)) {
            return $this->error('For mange forsøg. Prøv igen om ' . RateLimiter::availableIn($limiter) . ' sekunder.', 429);
        }

        // Shared with the website login: one lock per account, from any IP.
        $accountKey = \Pterodactyl\Http\Controllers\Auth\LoginController::accountLockKey($data['login']);
        if (RateLimiter::tooManyAttempts($accountKey, \Pterodactyl\Http\Controllers\Auth\LoginController::ACCOUNT_MAX_FAILURES)) {
            return $this->error('For mange forkerte forsøg på denne konto. Prøv igen om ' . (int) ceil(RateLimiter::availableIn($accountKey) / 60) . ' minutter.', 429);
        }

        $field = str_contains($data['login'], '@') ? 'email' : 'username';
        $user = User::query()->where($field, $data['login'])->first();
        if (!$user || !Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($limiter, 60);
            RateLimiter::hit($accountKey, \Pterodactyl\Http\Controllers\Auth\LoginController::ACCOUNT_LOCK_SECONDS);

            return $this->error('Forkert e-mail, brugernavn eller adgangskode.', 422);
        }
        RateLimiter::clear($limiter);
        RateLimiter::clear($accountKey);

        if ($user->use_totp) {
            $ticket = Str::random(64);
            Cache::put($this->ticketKey($ticket), ['user_id' => $user->id, 'device' => $data['device'] ?? null], now()->addMinutes(self::TICKET_TTL_MINUTES));

            return response()->json(['requires_2fa' => true, 'ticket' => $ticket]);
        }

        return $this->issue($user, $data['device'] ?? null);
    }

    public function checkpoint(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ticket' => 'required|string|size:64',
            'code' => 'nullable|string|max:12',
            'recovery_code' => 'nullable|string|max:64',
        ]);

        $key = $this->ticketKey($data['ticket']);
        $details = Cache::get($key);
        if (!is_array($details) || !($user = User::query()->find($details['user_id'] ?? 0))) {
            return $this->error('Login-sessionen er udløbet. Log ind igen.', 422);
        }

        $attempts = 'mobile-2fa:' . sha1($data['ticket']);
        if (RateLimiter::tooManyAttempts($attempts, self::MAX_ATTEMPTS)) {
            Cache::forget($key);

            return $this->error('For mange forkerte koder. Log ind igen.', 429);
        }

        if (!empty($data['recovery_code'])) {
            $ok = false;
            foreach ($user->recoveryTokens as $token) {
                if (password_verify($data['recovery_code'], $token->token)) {
                    $token->delete();
                    $ok = true;
                    break;
                }
            }
        } else {
            $old = $user->totp_authenticated_at
                ? (int) floor($user->totp_authenticated_at->unix() / $this->google2FA->getKeyRegeneration())
                : null;
            $ok = $this->google2FA->verifyKeyNewer(
                $this->encrypter->decrypt($user->totp_secret),
                (string) ($data['code'] ?? ''),
                $old,
                config('pterodactyl.auth.2fa.window') ?? 1,
            ) !== false;
            if ($ok) {
                $user->update(['totp_authenticated_at' => Carbon::now()]);
            }
        }

        if (!$ok) {
            RateLimiter::hit($attempts, self::TICKET_TTL_MINUTES * 60);

            return $this->error('Koden er forkert.', 422);
        }

        Cache::forget($key);
        RateLimiter::clear($attempts);

        return $this->issue($user, $details['device'] ?? null);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profile($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json([], 204);
    }

    /** Builds the user summary the app uses to decide which sections to show. */
    public static function profile(User $user): array
    {
        $areas = ['servers', 'users', 'nodes', 'tickets', 'operations', 'store'];
        $permissions = [];
        foreach ($areas as $area) {
            $permissions[$area] = [
                'view' => $user->hasAdminAccess() && $user->hasPermission($area . '.view'),
                'manage' => $user->hasAdminAccess() && $user->hasPermission($area . '.manage'),
            ];
        }

        return [
            'id' => $user->id,
            'uuid' => $user->uuid,
            'username' => $user->username,
            'email' => $user->email,
            'name' => trim($user->name_first . ' ' . $user->name_last),
            'two_factor' => (bool) $user->use_totp,
            'root_admin' => (bool) $user->root_admin,
            'admin' => $user->hasAdminAccess(),
            'admin_permissions' => $permissions,
            'avatar' => \Pterodactyl\Services\Nodexa\UserAvatar::url($user, 160),
            // Secret ntfy topic for instant notifications (null when push is not set up).
            'push' => PushService::enabled() ? ['url' => config('nodexa-push.url'), 'topic' => PushService::topic($user)] : null,
        ];
    }

    private function issue(User $user, ?string $device): JsonResponse
    {
        $level = (int) config('pterodactyl.auth.2fa_required');
        if (!$user->use_totp && ($level === RequireTwoFactorAuthentication::LEVEL_ALL
            || ($level === RequireTwoFactorAuthentication::LEVEL_ADMIN && $user->hasAdminAccess()))) {
            return $this->error('Din konto skal have totrinsbekræftelse (2FA) slået til. Slå det til på hjemmesiden, og log ind igen.', 403);
        }

        $memo = Str::limit(self::KEY_PREFIX . ($device ? ' – ' . strip_tags($device) : ''), 100, '');
        $token = DB::transaction(function () use ($user, $memo) {
            // Keep the 25-key account limit: replace the oldest app key if needed.
            if ($user->apiKeys()->lockForUpdate()->count() >= 25) {
                $user->apiKeys()->where('memo', 'like', self::KEY_PREFIX . '%')->oldest('last_used_at')->first()?->delete();
            }

            return $user->createToken($memo, []);
        });

        Activity::event('user:api-key.create')
            ->actor($user)
            ->subject($token->accessToken)
            ->property('identifier', $token->accessToken->identifier)
            ->log();

        // An account key is "<identifier><secret>"; plainTextToken is only the secret part.
        return response()->json([
            'token' => $token->accessToken->identifier . $token->plainTextToken,
            'user' => self::profile($user),
        ]);
    }

    private function ticketKey(string $ticket): string
    {
        return 'mobile:2fa:' . hash('sha256', $ticket);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['errors' => [['code' => 'MobileAuthError', 'status' => (string) $status, 'detail' => $message]]], $status);
    }
}
