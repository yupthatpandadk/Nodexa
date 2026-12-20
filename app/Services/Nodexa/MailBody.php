<?php

namespace Pterodactyl\Services\Nodexa;

/**
 * Turns the plain-text body of a platform mail into blocks the mail template
 * can lay out: paragraphs, "Label: value" detail boxes and link buttons.
 * Senders keep writing simple text; it just looks better.
 */
final class MailBody
{
    private const URL = '~^https?://\S+$~i';

    /**
     * @return list<array{type: 'text'|'details'|'button'|'marker', text?: string, rows?: array<int, array{0: string, 1: string}>, label?: string, url?: string}>
     */
    public static function blocks(string $body): array
    {
        $out = [];
        $body = str_replace(["\r\n", "\r"], "\n", trim($body));
        foreach (preg_split("/\n{2,}/", $body) ?: [] as $chunk) {
            $lines = array_values(array_filter(array_map('rtrim', explode("\n", trim($chunk))), fn ($l) => $l !== ''));
            if ($lines === []) {
                continue;
            }
            if (count($lines) === 1 && preg_match('/^-{2,}.*-{2,}$/', $lines[0])) {
                // Kept verbatim: the support mail importer cuts replies at this line.
                $out[] = ['type' => 'marker', 'text' => $lines[0]];
                continue;
            }

            // A block of "Label: value" lines becomes a details box (links become buttons below it).
            $rows = [];
            $buttons = [];
            $isDetails = count($lines) >= 2;
            foreach ($lines as $line) {
                if (preg_match('/^([^:]{1,40}):\s+(\S.*)$/u', $line, $m) && !preg_match('~^https?$~i', trim($m[1]))) {
                    if (preg_match(self::URL, trim($m[2]))) {
                        $buttons[] = ['type' => 'button', 'label' => self::label(trim($m[2]), $m[1]), 'url' => trim($m[2])];
                    } else {
                        $rows[] = [trim($m[1]), trim($m[2])];
                    }
                } else {
                    $isDetails = false;
                    break;
                }
            }
            if ($isDetails && $rows !== []) {
                $out[] = ['type' => 'details', 'rows' => $rows];
                array_push($out, ...$buttons);
                continue;
            }

            // Text, with any line that is only a link (or "Label: link") turned into a button.
            $text = [];
            foreach ($lines as $i => $line) {
                $url = null;
                $hint = null;
                if (preg_match(self::URL, $line)) {
                    $url = $line;
                    $hint = $text ? end($text) : null;
                } elseif (preg_match('/^(.{1,40}):\s+(https?:\/\/\S+)$/u', $line, $m)) {
                    $url = $m[2];
                    $hint = $m[1];
                }
                if ($url) {
                    if ($text) {
                        $out[] = ['type' => 'text', 'text' => implode("\n", $text)];
                        $text = [];
                    }
                    $out[] = ['type' => 'button', 'label' => self::label($url, $hint), 'url' => $url];
                    continue;
                }
                $text[] = $line;
            }
            if ($text) {
                $out[] = ['type' => 'text', 'text' => implode("\n", $text)];
            }
        }

        return $out;
    }

    /** Escaped text with line breaks and clickable links. */
    public static function html(string $text): string
    {
        $escaped = nl2br(e($text), false);

        return preg_replace('~(https?://[^\s<]+)~i', '<a href="$1" style="color:#93b4ff;word-break:break-all;">$1</a>', $escaped) ?? $escaped;
    }

    private static function label(string $url, ?string $hint): string
    {
        $path = mb_strtolower((string) parse_url($url, PHP_URL_PATH));

        return match (true) {
            str_contains($path, '/password/reset') => 'Opret adgangskode',
            str_contains($path, '/tickets/') => 'Se ticket',
            str_contains($path, '/server/') => 'Åbn serveren',
            str_contains($path, '/client/invoices') => 'Se fakturaen',
            str_contains($path, '/client/quotes') => 'Se tilbuddet',
            str_contains($path, '/client') => 'Gå til kundeområdet',
            $hint !== null && mb_strlen(rtrim($hint, ': ')) <= 32 => rtrim($hint, ': '),
            default => 'Åbn',
        };
    }
}
