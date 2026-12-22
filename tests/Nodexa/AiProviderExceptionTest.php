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

    public function testStreamingIsOptIn(): void
    {
        $config = file_get_contents(dirname(__DIR__, 2) . '/config/nodexa-ai.php');
        self::assertStringContainsString("env('NODEXA_AI_STREAMING', false)", $config);
    }
}
