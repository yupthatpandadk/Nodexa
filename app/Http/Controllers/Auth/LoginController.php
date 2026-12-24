<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Pterodactyl\Facades\Activity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class LoginController extends AbstractLoginController
{
    /**
     * Handle all incoming requests for the authentication routes and render the
     * base authentication view component. React will take over at this point and
     * turn the login area into an SPA.
     */
    public function index(): View
    {
        return view('templates/auth.core');
    }

    /**
     * Entry point used by Countdown/Maintenance pages.
     *
     * If an administrator is already authenticated, go straight to Admin Area
     * instead of letting the guest middleware bounce them back to the gated
     * website. Guests are shown the normal login UI and marked so a successful
     * login returns them to /admin.
     */
    public function adminLogin(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->hasAdminAccess()) {
            return redirect()->route('admin.index');
        }

        if ($user) {
            return redirect()->route('index');
        }

        $request->session()->put('nodexa_admin_login', true);

        return view('templates/auth.core');
    }

    /**
     * Handle a login request to the application.
     *
     * @throws \Pterodactyl\Exceptions\DisplayException
     * @throws \Illuminate\Validation\ValidationException
     */
    /** Failed logins on one account (from any IP) before it is locked for a while. */
    public const ACCOUNT_MAX_FAILURES = 10;
    public const ACCOUNT_LOCK_SECONDS = 900;
    private const DUMMY_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public static function accountLockKey(string $user): string
    {
        return 'login-account:' . sha1(mb_strtolower(trim($user)));
    }

    public function login(Request $request): JsonResponse
    {
        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);
            $this->sendLockoutResponse($request);
        }

        // Per account, from any IP: stops password guessing spread over many addresses.
        $accountKey = self::accountLockKey((string) $request->input('user'));
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($accountKey, self::ACCOUNT_MAX_FAILURES)) {
            throw new \Pterodactyl\Exceptions\DisplayException(sprintf(
                'For mange forkerte forsøg på denne konto. Prøv igen om %d minutter, eller nulstil din adgangskode.',
                (int) ceil(\Illuminate\Support\Facades\RateLimiter::availableIn($accountKey) / 60)
            ));
        }

        try {
            $username = $request->input('user');

            /** @var User $user */
            $user = User::query()->where($this->getField($username), $username)->firstOrFail();
        } catch (ModelNotFoundException) {
            // Same work as a real check, so the response time doesn't reveal which accounts exist.
            password_verify((string) $request->input('password'), self::DUMMY_HASH);
            \Illuminate\Support\Facades\RateLimiter::hit($accountKey, self::ACCOUNT_LOCK_SECONDS);
            $this->sendFailedLoginResponse($request);
        }

        // Ensure that the account is using a valid username and password before trying to
        // continue. Previously this was handled in the 2FA checkpoint, however that has
        // a flaw in which you can discover if an account exists simply by seeing if you
        // can proceed to the next step in the login process.
        if (!password_verify($request->input('password'), $user->password)) {
            \Illuminate\Support\Facades\RateLimiter::hit($accountKey, self::ACCOUNT_LOCK_SECONDS);
            $this->sendFailedLoginResponse($request, $user);
        }
        \Illuminate\Support\Facades\RateLimiter::clear($accountKey);

        if (!$user->use_totp) {
            return $this->sendLoginResponse($user, $request);
        }

        Activity::event('auth:checkpoint')->withRequestMetadata()->subject($user)->log();

        $request->session()->put('auth_confirmation_token', [
            'user_id' => $user->id,
            'token_value' => $token = Str::random(64),
            'expires_at' => CarbonImmutable::now()->addMinutes(5),
        ]);

        return new JsonResponse([
            'data' => [
                'complete' => false,
                'confirmation_token' => $token,
            ],
        ]);
    }
}
