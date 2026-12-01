<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;

/**
 * Static guards for the Android app API (routes/api-mobile*.php).
 */
class MobileApiTest extends TestCase
{
    private function source(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    }

    public function testEveryAdminEndpointChecksPermissionsFirst(): void
    {
        $src = $this->source('app/Http/Controllers/Api/Mobile/AdminController.php');
        preg_match_all('/public function (\w+)\(Request \$request[^)]*\): JsonResponse\s*\{\s*([^\n]+)/', $src, $m, PREG_SET_ORDER);
        $this->assertNotEmpty($m);
        foreach ($m as [, $method, $firstLine]) {
            $this->assertStringStartsWith('$this->allow($request', trim($firstLine), "AdminController::$method must call allow() first.");
        }
    }

    public function testAdminChangesAreAudited(): void
    {
        $src = $this->source('app/Http/Controllers/Api/Mobile/AdminController.php');
        $this->assertSame(2, substr_count($src, '$this->audit($request'));
    }

    public function testClientAreaQueriesAreScopedToTheSignedInUser(): void
    {
        $src = $this->source('app/Http/Controllers/Api/Mobile/ClientAreaController.php');
        $this->assertStringNotContainsString("\$request->input('user_id')", $src);
        $this->assertStringNotContainsString("\$request->query('user_id')", $src);
        foreach (['nodexa_invoices', 'nodexa_notifications', 'nodexa_subscriptions as s', 'nodexa_flax_services as v'] as $table) {
            $this->assertMatchesRegularExpression('/' . preg_quote("DB::table('$table')", '/') . '[\s\S]{0,200}user_id/', $src, "$table query must be scoped by user_id");
        }
    }

    public function testTicketsAreOwnerChecked(): void
    {
        $src = $this->source('app/Http/Controllers/Api/Mobile/TicketController.php');
        $this->assertStringContainsString("abort_unless(\$ticket->user_id === \$request->user()->id, 404)", $src);
        foreach (['show', 'reply', 'close'] as $method) {
            $this->assertMatchesRegularExpression('/function ' . $method . '\([^)]*\): JsonResponse\s*\{\s*\$model = \$this->own\(/', $src);
        }
    }

    public function testLoginIsRateLimitedAndUsesAccountKeys(): void
    {
        $src = $this->source('app/Http/Controllers/Api/Mobile/AuthController.php');
        $this->assertStringContainsString('RateLimiter::tooManyAttempts', $src);
        $this->assertStringContainsString('->createToken($memo, [])', $src);
        // ApiKey::findToken() expects identifier + secret, like the website shows it.
        $this->assertStringContainsString("'token' => \$token->accessToken->identifier . \$token->plainTextToken", $src);
        $this->assertStringContainsString("Cache::put(\$this->ticketKey(", $src);
        $this->assertStringNotContainsString('totp_secret\' =>', $src);
    }

    public function testRoutesAreRegisteredWithClientKeyAuth(): void
    {
        $provider = $this->source('app/Providers/RouteServiceProvider.php');
        $this->assertMatchesRegularExpression("/'api', RequireClientApiKey::class, 'throttle:api.client'\]\)\s*->prefix\('\/api\/mobile'\)/", $provider);
        $public = $this->source('routes/api-mobile-public.php');
        $this->assertSame(2, substr_count($public, "->middleware('throttle:authentication')"));
        $this->assertStringContainsString("Route::prefix('/api/mobile')", $provider);
    }

    public function testNotificationFeedIsScopedAndDoesNotReplayOnFirstCall(): void
    {
        $src = $this->source('app/Http/Controllers/Api/Mobile/NotificationFeedController.php');
        $this->assertSame(3, substr_count($src, "->where('user_id', \$user->id)"));
        $this->assertStringContainsString('$initial ? $lastNotification', $src);
        $this->assertStringContainsString("\$user->hasPermission('store.view')", $src);
    }

    public function testPushTopicIsSecretAndPingsCarryNoData(): void
    {
        $src = $this->source('app/Services/Nodexa/PushService.php');
        $this->assertStringContainsString("hash_hmac('sha256', 'push:' . \$user->uuid, (string) config('app.key'))", $src);
        $this->assertStringContainsString("->withBody('sync', 'text/plain')", $src);
        $installer = $this->source('installers/ntfy.sh');
        $this->assertStringContainsString('auth-default-access: "deny-all"', $installer);
        $this->assertStringContainsString("ntfy access everyone 'nn-*' read-only", $installer);
    }
}
