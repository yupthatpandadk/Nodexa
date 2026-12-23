<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

/**
 * FXServer (artifact) updater for FiveM servers.
 *
 * Shows the recommended, optional and latest Linux builds from Cfx.re and
 * replaces the server's alpine/ folder with the chosen build. The old folder
 * is kept until the new one is unpacked, so a failed download changes nothing.
 */
class FiveMArtifactService
{
    public const CHANNELS = ['recommended' => 'Anbefalet', 'optional' => 'Valgfri', 'latest' => 'Nyeste', 'critical' => 'Kritisk'];
    private const API = 'https://changelogs-live.fivem.net/api/changelog/versions/linux/server';

    public function __construct(private DaemonFileRepository $files, private DaemonServerRepository $daemon)
    {
    }

    public function overview(Server $server): array
    {
        $builds = $this->builds();
        $current = $this->current($server);

        return [
            'current' => $current,
            'builds' => $builds,
            'outdated' => $current && isset($builds['recommended']) && (int) $current < (int) $builds['recommended']['build'],
        ];
    }

    /** @return array<string, array{build: string, url: string, label: string}> */
    public function builds(): array
    {
        return Cache::remember('nodexa:fxserver:builds', now()->addMinutes(30), function () {
            try {
                $response = Http::timeout(15)->acceptJson()->get(self::API);
            } catch (\Throwable) {
                throw new RuntimeException('Kunne ikke hente FXServer-versioner fra Cfx.re lige nu.');
            }
            if (!$response->successful()) {
                throw new RuntimeException('Cfx.re svarede ikke (' . $response->status() . '). Prøv igen om lidt.');
            }
            $out = [];
            foreach (self::CHANNELS as $key => $label) {
                $build = (string) $response->json($key, '');
                $url = (string) $response->json($key . '_download', '');
                if ($build !== '' && $this->allowed($url)) {
                    $out[$key] = ['build' => $build, 'url' => $url, 'label' => $label];
                }
            }

            return $out;
        });
    }

    public function allowed(string $url): bool
    {
        return str_starts_with($url, 'https://') && strtolower((string) parse_url($url, PHP_URL_HOST)) === 'runtime.fivem.net' && str_ends_with((string) parse_url($url, PHP_URL_PATH), '/fx.tar.xz');
    }

    public function current(Server $server): ?string
    {
        $saved = DB::table('settings')->where('key', 'nodexa:fxserver:' . $server->id)->value('value');
        if ($saved) {
            return (string) $saved;
        }
        try {
            $text = $this->files->setServer($server)->getContent('/alpine/opt/cfx-server/citizen/version.txt', 4096);
            if (preg_match('/(\d{4,6})/', $text, $m)) {
                return $m[1];
            }
        } catch (\Throwable) {
        }

        return null;
    }

    public function install(Server $server, string $channel): string
    {
        $builds = $this->builds();
        if (!isset($builds[$channel])) {
            throw new RuntimeException('Den valgte version findes ikke.');
        }
        $state = (string) ($this->daemon->setServer($server)->getDetails()['state'] ?? 'offline');
        if ($state !== 'offline') {
            throw new RuntimeException('Stop serveren, før du skifter FXServer-version.');
        }
        $build = $builds[$channel];
        $repo = $this->files->setServer($server);
        $hasOld = false;
        try {
            $repo->getDirectory('/alpine');
            $hasOld = true;
        } catch (\Throwable) {
        }
        try {
            $repo->deleteFiles('/', ['.alpine-old', 'fx.tar.xz']);
        } catch (\Throwable) {
        }
        if ($hasOld) {
            $repo->renameFiles('/', [['from' => 'alpine', 'to' => '.alpine-old']]);
        }
        try {
            $repo->pull($build['url'], '/', ['filename' => 'fx.tar.xz', 'foreground' => true]);
            $repo->decompressFile('/', 'fx.tar.xz');
            $repo->getDirectory('/alpine');
        } catch (\Throwable $e) {
            try {
                $repo->deleteFiles('/', ['alpine']);
            } catch (\Throwable) {
            }
            if ($hasOld) {
                $repo->renameFiles('/', [['from' => '.alpine-old', 'to' => 'alpine']]);
            }
            throw $e instanceof RuntimeException ? $e : new RuntimeException('FXServer kunne ikke hentes eller pakkes ud. Den gamle version er beholdt.');
        } finally {
            try {
                $repo->deleteFiles('/', ['fx.tar.xz']);
            } catch (\Throwable) {
            }
        }
        if ($hasOld) {
            try {
                $repo->deleteFiles('/', ['.alpine-old']);
            } catch (\Throwable) {
            }
        }
        DB::table('settings')->updateOrInsert(['key' => 'nodexa:fxserver:' . $server->id], ['value' => $build['build']]);

        return $build['build'];
    }
}
