<?php

namespace Pterodactyl\Services\Nodexa\Ai;

use Psr\Http\Message\StreamInterface;

final class AiStreamDecoder
{
    // Do not wait for a 1 KiB block to fill on a slow CPU model. Read up to
    // the next newline and emit immediately; PHP's stream wrapper buffers I/O.
    public static function consume(StreamInterface $body, string $provider, callable $chunk, float $deadline): void
    {
        $line = '';
        $total = 0;
        $finished = false;
        $process = static function (string $line) use ($provider, $chunk, &$total, &$finished): void {
            $line = trim($line);
            if ($line === '') {
                return;
            }
            if ($provider === 'compatible') {
                if (!str_starts_with($line, 'data:')) {
                    return;
                }
                $line = trim(substr($line, 5));
                if ($line === '[DONE]') {
                    $finished = true;
                    return;
                }
            }
            $data = json_decode($line, true);
            if (!is_array($data) || isset($data['error'])) {
                throw new AiProviderException('response');
            }
            $text = $provider === 'compatible' ? ($data['choices'][0]['delta']['content'] ?? '') : ($data['message']['content'] ?? '');
            if (is_string($text) && $text !== '') {
                $total += strlen($text);
                if ($total > 40000) {
                    throw new AiProviderException('response');
                }
                $chunk($text);
            }
            if ($provider === 'ollama' && ($data['done'] ?? false) === true) {
                $finished = true;
            }
            if ($provider === 'compatible' && is_string($data['choices'][0]['finish_reason'] ?? null)) {
                $finished = true;
            }
        };

        while (!$finished && !$body->eof()) {
            if (microtime(true) >= $deadline) {
                throw new AiProviderException('timeout');
            }
            $part = $body->read(1);
            if ($part === '') {
                if (!$body->eof()) {
                    throw new AiProviderException('timeout');
                }
                break;
            }
            if ($part === "\n") {
                $process($line);
                $line = '';
            } else {
                $line .= $part;
                if (strlen($line) > 65536) {
                    throw new AiProviderException('response');
                }
            }
        }
        // Some providers omit the final LF when closing the connection.
        if (!$finished && $line !== '') {
            $process($line);
        }
        if (!$finished || !$total) {
            throw new AiProviderException('response');
        }
    }
}
