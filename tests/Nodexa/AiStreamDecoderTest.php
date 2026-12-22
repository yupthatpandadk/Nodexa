<?php

namespace Pterodactyl\Tests\Nodexa;

use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Nodexa\Ai\AiProviderException;
use Pterodactyl\Services\Nodexa\Ai\AiStreamDecoder;

class AiStreamDecoderTest extends TestCase
{
    public function testOllamaEmitsTextBeforeEndOfStream(): void
    {
        $body = Utils::streamFor("{\"message\":{\"content\":\"Hej \"},\"done\":false}\n{\"message\":{\"content\":\"med dig\"},\"done\":false}\n{\"done\":true}");
        $parts = [];
        AiStreamDecoder::consume($body, 'ollama', function ($text) use (&$parts, $body) {
            self::assertFalse($body->eof());
            $parts[] = $text;
        }, microtime(true) + 10);
        self::assertSame(['Hej ', 'med dig'], $parts);
    }

    public function testCompatibleStreamSupportsSseAndUtf8(): void
    {
        $body = Utils::streamFor(": heartbeat\r\n\r\ndata: {\"choices\":[{\"delta\":{\"content\":\"Rød \"}}]}\r\n\r\ndata: {\"choices\":[{\"delta\":{\"content\":\"grød\"},\"finish_reason\":\"stop\"}]}\r\n\r\n");
        $parts = [];
        AiStreamDecoder::consume($body, 'compatible', function ($text) use (&$parts) {
            $parts[] = $text;
        }, microtime(true) + 10);
        self::assertSame(['Rød ', 'grød'], $parts);
    }

    public function testIncompleteStreamPreservesPreviouslyEmittedText(): void
    {
        $body = Utils::streamFor("{\"message\":{\"content\":\"Delvist svar\"},\"done\":false}\n");
        $parts = [];
        try {
            AiStreamDecoder::consume($body, 'ollama', function ($text) use (&$parts) { $parts[] = $text; }, microtime(true) + 10);
            self::fail('Incomplete stream must not be accepted.');
        } catch (AiProviderException $exception) {
            self::assertSame('response', $exception->reason);
        }
        self::assertSame(['Delvist svar'], $parts);
    }

    public function testExpiredDeadlineStopsGeneration(): void
    {
        $this->expectException(AiProviderException::class);
        AiStreamDecoder::consume(Utils::streamFor("{\"done\":true}"), 'ollama', fn () => self::fail('Should not emit'), microtime(true) - 1);
    }
}
