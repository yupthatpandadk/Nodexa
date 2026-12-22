<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Nodexa\Ai\AiServerTools;

class AiServerToolsTest extends TestCase
{
    public function testPowerOnlyRecognizesExplicitCurrentCommands(): void
    {
        self::assertSame(['restart', '/'], AiServerTools::command('Genstart min server'));
        self::assertSame(['stop', '/'], AiServerTools::command('/stop'));
        self::assertNull(AiServerTools::command('Hvordan stopper jeg min server?'));
        self::assertNull(AiServerTools::command("Do not restart\n/restart"));
        self::assertNull(AiServerTools::command('/restart other-server'));
        self::assertFalse(AiServerTools::isPower('kill'));
    }

    public function testReadCommandsAndPaths(): void
    {
        self::assertSame(['read', '/logs/latest.log'], AiServerTools::command('/read /logs/latest.log'));
        self::assertSame('/logs/latest.log', AiServerTools::path('logs/latest.log'));
        self::assertSame(['search', 'plugin'], AiServerTools::command('/search plugin'));
    }

    public function testMotdQuestionSelectsReadOnlyInspection(): void
    {
        self::assertSame(['motd', '/'], AiServerTools::command('Kna du tjekke hvilket plugin der laver motd?'));
        self::assertSame(['motd', '/'], AiServerTools::command('Hvilket plugin laver modt?'));
        self::assertSame(['motd', '/'], AiServerTools::command('/motd'));
        self::assertFalse(AiServerTools::isPower('motd'));
    }

    public function testRestrictedPaths(): void
    {
        foreach (['/../etc/passwd', '/.env', '/a/%2e%2e/b', '/a\\b', '/credentials.json', '/private.key', '/backup.sql'] as $path) {
            try {
                AiServerTools::path($path);
                self::fail('Accepted restricted path: ' . $path);
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRedactionRemovesCommonSecrets(): void
    {
        $text = AiServerTools::redact("error: out of memory\npassword=example\napi_key=abc\n");
        self::assertStringContainsString('out of memory', $text);
        self::assertStringNotContainsString('example', $text);
        self::assertStringNotContainsString('abc', $text);
    }
}
