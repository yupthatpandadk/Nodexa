<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Nodexa\Ai\AiProviderException;

class AiProviderExceptionTest extends TestCase
{
    public function testHttpFailuresHaveSafeDistinctReasons(): void
    {
        foreach ([401 => 'auth', 403 => 'auth', 404 => 'not_found', 429 => 'busy', 502 => 'upstream', 302 => 'redirect', 400 => 'request'] as $status => $reason) {
            self::assertSame($reason, AiProviderException::statusReason($status));
            self::assertNotEmpty((new AiProviderException($reason))->diagnostic());
        }
    }

    public function testStreamingDefaultsOnAndCanBeOverriddenByOwner(): void
    {
        $config = file_get_contents(dirname(__DIR__, 2) . '/config/nodexa-ai.php');
        self::assertStringContainsString("env('NODEXA_AI_STREAMING', true)", $config);
        $container = \Illuminate\Container\Container::getInstance();
        $previous = $container->bound('config') ? $container->make('config') : null;
        try {
            foreach ([ [true, null, true], [false, null, false], [false, '1', true], [true, '0', false] ] as [$environment, $saved, $expected]) {
                $container->instance('config', new \Illuminate\Config\Repository(['nodexa-ai' => ['streaming' => $environment]]));
                $repository = $this->createMock(\Pterodactyl\Contracts\Repository\SettingsRepositoryInterface::class);
                $repository->expects(self::once())->method('get')->with('nodexa::ai:streaming', $environment ? '1' : '0')
                    ->willReturnCallback(fn ($key, $default) => $saved ?? $default);
                self::assertSame($expected, (new \Pterodactyl\Services\Nodexa\Ai\AiSettings($repository))->streamingEnabled());
            }
        } finally {
            if ($previous === null) {
                $container->forgetInstance('config');
            } else {
                $container->instance('config', $previous);
            }
        }
    }
}
