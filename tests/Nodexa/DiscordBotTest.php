<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Http\Controllers\Api\Discord\InteractionController;
use Pterodactyl\Services\Nodexa\Discord\DiscordCommands;

/**
 * Guards for the Discord bot: request signatures, owner-only setup,
 * linked-account identity and safe outgoing messages.
 */
class DiscordBotTest extends TestCase
{
    private function source(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    }

    public function testOnlyCorrectlySignedFreshRequestsAreAccepted(): void
    {
        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->markTestSkipped('sodium is not available');
        }
        $pair = sodium_crypto_sign_keypair();
        $public = bin2hex(sodium_crypto_sign_publickey($pair));
        $secret = sodium_crypto_sign_secretkey($pair);
        $body = '{"type":1}';
        $ts = '1764600000';
        $sig = bin2hex(sodium_crypto_sign_detached($ts . $body, $secret));

        $this->assertTrue(InteractionController::signatureValid($public, $sig, $ts, $body, 1764600010));
        $this->assertFalse(InteractionController::signatureValid($public, $sig, $ts, '{"type":2}', 1764600010), 'tampered body');
        $this->assertFalse(InteractionController::signatureValid($public, $sig, $ts, $body, 1764601000), 'replayed after 5 minutes');
        $this->assertFalse(InteractionController::signatureValid($public, str_repeat('0', 128), $ts, $body, 1764600010), 'wrong signature');
        $this->assertFalse(InteractionController::signatureValid('', $sig, $ts, $body, 1764600010), 'no key configured');
        $other = bin2hex(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        $this->assertFalse(InteractionController::signatureValid($other, $sig, $ts, $body, 1764600010), 'other application');
    }

    public function testEveryAdminActionIsOwnerOnly(): void
    {
        $src = $this->source('app/Http/Controllers/Admin/DiscordController.php');
        preg_match_all('/public function (\w+)\(Request \$request[^)]*\): \w+\s*\{\s*([^\n]+)/', $src, $m, PREG_SET_ORDER);
        $this->assertCount(10, $m);
        foreach ($m as [, $method, $firstLine]) {
            $this->assertSame('$this->ownerOnly($request);', trim($firstLine), "DiscordController::$method must be owner-only.");
        }
    }

    public function testCommandsRequireALinkedAccountExceptLink(): void
    {
        $src = $this->source('app/Services/Nodexa/Discord/DiscordCommands.php');
        foreach (['command', 'component', 'modalSubmit'] as $entry) {
            $this->assertMatchesRegularExpression('/public function ' . $entry . '\(array \$i\): array\s*\{[\s\S]{0,600}\$user = \$this->account\(\$i\);\s*if \(!\$user\) \{\s*return \$this->notLinked\(\);/', $src, "$entry must resolve the linked account first");
        }
        // Server lookups are limited to servers the account can access, and power is permission-checked.
        $this->assertStringContainsString('$user->accessibleServers()->where(', $src);
        $this->assertStringContainsString('$user->can($permission, $server)', $src);
        $this->assertStringContainsString('$this->support->authorize($user, $ticket, true)', $src);
    }

    public function testCommandDefinitionsAreValidForDiscord(): void
    {
        $commands = DiscordCommands::definitions();
        $this->assertNotEmpty($commands);
        $names = [];
        foreach ($commands as $command) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_-]{1,32}$/', $command['name']);
            $this->assertLessThanOrEqual(100, mb_strlen($command['description']));
            foreach ($command['options'] ?? [] as $option) {
                $this->assertMatchesRegularExpression('/^[a-z0-9_-]{1,32}$/', $option['name']);
                $this->assertLessThanOrEqual(100, mb_strlen($option['description']));
            }
            $names[] = $command['name'];
        }
        $this->assertSame(count($names), count(array_unique($names)));
    }

    public function testOutgoingMessagesNeverPing(): void
    {
        $src = $this->source('app/Services/Nodexa/Discord/DiscordClient.php');
        $this->assertStringContainsString("\$message['allowed_mentions'] = ['parse' => []];", $src);
        $this->assertSame(3, substr_count($src, 'self::safe($message'), 'send, edit and editOriginal must strip mentions');
        $this->assertStringNotContainsString("'parse' => ['users'", $src);
    }

    public function testSecretsAreEncryptedAndSetupIsNotADelegatedArea(): void
    {
        $settings = $this->source('app/Services/Nodexa/Discord/DiscordSettings.php');
        $this->assertStringContainsString("public const SECRETS = ['bot_token', 'client_secret'];", $settings);
        $this->assertStringContainsString('Crypt::encryptString', $settings);
        $this->assertStringNotContainsString("'discord'", $this->source('app/Http/Middleware/AdminPermission.php'));
    }

    public function testOauthStateIsCheckedBeforeLinking(): void
    {
        $src = $this->source('app/Http/Controllers/DiscordLinkController.php');
        $this->assertMatchesRegularExpression('/session\(\)->pull\(\'discord_link_state\'[\s\S]{0,200}hash_equals/', $src);
        $this->assertStringContainsString("->where('user_id', '!=', \$user->id)->exists()", $src, 'one Discord account cannot be linked to two users');
    }

    public function testGiveawaysDrawFairlyOnceAndNeverPingRoles(): void
    {
        $src = $this->source('app/Services/Nodexa/Discord/DiscordGiveaways.php');
        // Ending claims the giveaway atomically, so the scheduler and a manual "end" can't both draw.
        $this->assertMatchesRegularExpression("/where\\('status', 'running'\\)\\s*->update\\(\\['status' => 'ended'/", $src);
        $this->assertStringContainsString('random_int(0, count($pool) - 1)', $src);
        // Wallet credit is idempotent per giveaway and user.
        $this->assertStringContainsString("'discord-giveaway:' . \$g->id . ':' . \$userId", $src);
        // Only the winners are pinged.
        $this->assertStringContainsString("collect(\$winners)->pluck('discord_id')->all()", $src);
    }
}
