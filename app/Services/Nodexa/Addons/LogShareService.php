<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

/**
 * Share a log as a link on mclo.gs, for support or a plugin developer.
 * Keys, passwords and tokens are removed first; mclo.gs hides IP addresses.
 */
class LogShareService
{
    public const FILES = [
        '/logs/latest.log' => 'Minecraft (logs/latest.log)',
        '/logs/proxy.log.0' => 'BungeeCord (proxy.log.0)',
        '/server-data/txData/default/logs/fxserver.log' => 'FiveM (fxserver.log)',
        '/txData/default/logs/fxserver.log' => 'FiveM (fxserver.log)',
        '/RustDedicated_Data/output_log.txt' => 'Rust (output_log.txt)',
    ];
    private const MAX = 4 * 1024 * 1024;

    public function __construct(private DaemonFileRepository $files)
    {
    }

    /** Log files that exist on this server. */
    public function available(Server $server): array
    {
        $repo = $this->files->setServer($server);
        $out = [];
        $dirs = [];
        foreach (self::FILES as $path => $label) {
            $dir = dirname($path);
            if (!array_key_exists($dir, $dirs)) {
                try {
                    $dirs[$dir] = array_column($repo->getDirectory($dir), 'size', 'name');
                } catch (\Throwable) {
                    $dirs[$dir] = [];
                }
            }
            if (isset($dirs[$dir][basename($path)])) {
                $out[] = ['path' => $path, 'label' => $label, 'size' => (int) $dirs[$dir][basename($path)]];
            }
        }

        return $out;
    }

    /** Upload a log file, or the console text the browser sends. */
    public function share(Server $server, ?string $path, ?string $console = null): array
    {
        if ($path !== null && $path !== '') {
            if (!array_key_exists($path, self::FILES)) {
                throw new RuntimeException('Den fil kan ikke deles.');
            }
            try {
                $content = $this->files->setServer($server)->getContent($path, 32 * 1024 * 1024);
            } catch (\Throwable) {
                throw new RuntimeException('Logfilen blev ikke fundet.');
            }
        } else {
            $content = (string) $console;
        }
        $content = self::clean($content);
        if (trim($content) === '') {
            throw new RuntimeException('Loggen er tom.');
        }
        if (strlen($content) > self::MAX) {
            // Keep the end: the error is usually there.
            $content = substr($content, -self::MAX);
            $content = substr($content, (int) strpos($content, "\n") + 1);
        }
        try {
            $response = Http::timeout(20)->asForm()->acceptJson()->post('https://api.mclo.gs/1/log', ['content' => $content]);
        } catch (\Throwable) {
            throw new RuntimeException('mclo.gs svarede ikke. Prøv igen om lidt.');
        }
        if (!$response->successful() || !$response->json('success')) {
            throw new RuntimeException('mclo.gs afviste loggen: ' . mb_substr((string) ($response->json('error') ?: $response->status()), 0, 120));
        }
        $url = (string) $response->json('url');
        if (!str_starts_with($url, 'https://mclo.gs/')) {
            throw new RuntimeException('mclo.gs sendte et ugyldigt svar.');
        }

        return ['url' => $url, 'lines' => substr_count($content, "\n") + 1];
    }

    public static function clean(string $content): string
    {
        $content = preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $content);
        $patterns = [
            '/(sv_licenseKey\s+"?)[^"\s]+/i' => '$1[skjult]',
            '/(steam_webApiKey\s+"?)[^"\s]+/i' => '$1[skjult]',
            '/(rcon[._ ]?password\s*[=:\s]\s*"?)[^"\s]+/i' => '$1[skjult]',
            '/(mysql_connection_string\s+"?)[^"\r\n]+/i' => '$1[skjult]',
            '/(mysql:\/\/[^:\s]+:)[^@\s]+@/i' => '$1[skjult]@',
            '/(password\s*[=:]\s*"?)[^"\s]+/i' => '$1[skjult]',
            '/(token\s*[=:]\s*"?)[A-Za-z0-9._\-]{16,}/i' => '$1[skjult]',
            '/https:\/\/(?:ptb\.|canary\.)?discord(?:app)?\.com\/api\/webhooks\/\S+/i' => '[discord-webhook skjult]',
        ];

        return preg_replace(array_keys($patterns), array_values($patterns), $content);
    }
}
