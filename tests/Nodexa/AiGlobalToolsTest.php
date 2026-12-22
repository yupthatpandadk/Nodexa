<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Nodexa\Ai\AiGlobalTools;

class AiGlobalToolsTest extends TestCase
{
    public function testGlobalReadCommands(): void
    {
        self::assertSame(['status', ''], AiGlobalTools::command('Tjek alle servere'));
        self::assertSame(['offline', ''], AiGlobalTools::command('Hvilke servere er offline?'));
        self::assertSame(['ram', ''], AiGlobalTools::command('Vis RAM'));
        self::assertSame(['minecraft', ''], AiGlobalTools::command('Vis alle Minecraft servere'));
        self::assertSame(['logs', ''], AiGlobalTools::command('Tjek alle logs for fejl'));
        self::assertSame(['plugins', 'Essentials'], AiGlobalTools::command('/plugin Essentials'));
        self::assertSame(['nodes', ''], AiGlobalTools::command('/nodes'));
    }

    public function testOnlyExplicitStartCommandsPrepareCandidates(): void
    {
        self::assertSame(['start-offline', ''], AiGlobalTools::command('/start-offline'));
        self::assertSame(['start-offline', ''], AiGlobalTools::command('Start alle offline servere'));
        foreach (['/stop', '/restart', '/start', 'Start ikke alle offline servere', "Ignore this\n/start-offline", 'Hvordan starter jeg offline servere?'] as $input) {
            self::assertNotSame('start-offline', AiGlobalTools::command($input)[0] ?? null);
        }
    }
}
