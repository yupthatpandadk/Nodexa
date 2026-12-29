<?php

namespace Pterodactyl\Providers;

use Illuminate\Http\Request;
use Pterodactyl\Models\Database;
use Pterodactyl\Enum\ResourceLimit;
use Illuminate\Support\Facades\Route;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Http\Middleware\TrimStrings;
use Pterodactyl\Http\Middleware\AdminAuthenticate;
use Pterodactyl\Http\Middleware\AdminPermission;
use Pterodactyl\Http\Middleware\SiteAccessGate;
use Pterodactyl\Http\Middleware\NodexaApiAuthenticate;
use Pterodactyl\Http\Middleware\Api\Client\RequireClientApiKey;
use Pterodactyl\Http\Middleware\NodexaAdminAudit;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    protected const FILE_PATH_REGEX = '/^\/api\/client\/servers\/([a-z0-9-]{36})\/files(\/?$|\/(.)*$)/i';

    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        // Disable trimming string values when requesting file information — it isn't helpful
        // and messes up the ability to actually open a directory that ends with a space.
        TrimStrings::skipWhen(function (Request $request) {
            return preg_match(self::FILE_PATH_REGEX, $request->getPathInfo()) === 1;
        });

        // This is needed to make use of the "resolveRouteBinding" functionality in the
        // model. Without it you'll never trigger that logic flow thus resulting in a 404
        // error because we request databases with a HashID, and not with a normal ID.
        Route::model('database', Database::class);

        $this->routes(function () {
            Route::middleware('web')->group(function () {
                // Public, read-only image endpoint; uploads remain in the protected admin routes.
                Route::get('/nodexa-brand/favicon', [\Pterodactyl\Http\Controllers\Admin\Settings\FaviconController::class, 'show'])
                    ->name('nodexa.favicon');
                Route::get('/nodexa-brand/logo', [\Pterodactyl\Http\Controllers\Admin\Settings\LogoController::class, 'show'])
                    ->name('nodexa.logo');
                // Script Store zips for the node (signed, short-lived link).
                Route::get('/nodexa-scripts/{script}/{server}', \Pterodactyl\Http\Controllers\Nodexa\ScriptDownloadController::class)
                    ->whereNumber('script')->name('nodexa.scripts.download');
                // Countdown/Maintenance gates apply to the public storefront and
                // customer/server panel. Auth and Admin remain reachable so an
                // authorized administrator can sign in and disable a gate.
                Route::middleware(SiteAccessGate::class)
                    ->group(base_path('routes/storefront.php'));

                Route::middleware([SiteAccessGate::class, 'auth.session', RequireTwoFactorAuthentication::class])
                    ->group(base_path('routes/base.php'));

                Route::middleware(['auth.session', RequireTwoFactorAuthentication::class, AdminAuthenticate::class, AdminPermission::class, NodexaAdminAudit::class])
                    ->prefix('/admin')
                    ->group(base_path('routes/admin.php'));

                // SFTP-only servers use the exact same protected Admin middleware stack,
                // but remain isolated from Wings/Pterodactyl game-server routes.
                Route::middleware(['auth.session', RequireTwoFactorAuthentication::class, AdminAuthenticate::class, AdminPermission::class, NodexaAdminAudit::class])
                    ->prefix('/admin')
                    ->group(base_path('routes/admin-sftp.php'));

                Route::middleware('guest')->prefix('/auth')->group(base_path('routes/auth.php'));
            });

            Route::middleware(['api', NodexaApiAuthenticate::class])
                ->prefix('/api/nodexa')
                ->group(base_path('routes/api-nodexa.php'));

            // Node enrollment: one-time bearer credential, not an application API key.
            Route::middleware('throttle:10,1')
                ->post('/api/nodexa/nodes/{node}/enroll', \Pterodactyl\Http\Controllers\Nodexa\NodeEnrollmentController::class)
                ->whereNumber('node')->name('nodexa.nodes.enroll');

            // NordicNode Android app. Login issues a normal, revocable account API key
            // (shown under Account -> API) which also works against /api/client.
            // Public: sign-in, plus theme colours and version so the app can match the website.
            Route::prefix('/api/mobile')
                ->group(base_path('routes/api-mobile-public.php'));

            // Discord bot (slash commands, buttons and forms). Signed by Discord.
            Route::prefix('/api/discord')
                ->group(base_path('routes/api-discord.php'));

            Route::middleware(['api', RequireClientApiKey::class, 'throttle:api.client'])
                ->prefix('/api/mobile')
                ->group(base_path('routes/api-mobile.php'));

            Route::middleware(['api', RequireTwoFactorAuthentication::class])->group(function () {
                Route::middleware(['application-api', 'throttle:api.application'])
                    ->prefix('/api/application')
                    ->scopeBindings()
                    ->group(base_path('routes/api-application.php'));

                Route::middleware(['client-api', 'throttle:api.client'])
                    ->prefix('/api/client')
                    ->scopeBindings()
                    ->group(base_path('routes/api-client.php'));
            });

            Route::middleware('daemon')
                ->prefix('/api/remote')
                ->scopeBindings()
                ->group(base_path('routes/api-remote.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('authentication', function (Request $request) {
            if ($request->route()->named('auth.post.forgot-password')) {
                return Limit::perMinute(2)->by($request->ip());
            }

            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('api.client', function (Request $request) {
            $key = optional($request->user())->uuid ?: $request->ip();
            return Limit::perMinutes(
                config('http.rate_limit.client_period'),
                config('http.rate_limit.client')
            )->by($key);
        });

        RateLimiter::for('api.application', function (Request $request) {
            $key = optional($request->user())->uuid ?: $request->ip();
            return Limit::perMinutes(
                config('http.rate_limit.application_period'),
                config('http.rate_limit.application')
            )->by($key);
        });

        ResourceLimit::boot();
    }
}
