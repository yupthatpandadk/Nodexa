<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

/**
 * Rust Plugin Manager (uMod) and Geyser + Floodgate for Minecraft.
 *
 * Downloads only come from umod.org and download.geysermc.org, with the
 * address built here.
 */
class GamePluginService
{
    public const GEYSER_PLATFORMS = [
        'spigot' => ['label' => 'Paper / Spigot / Purpur', 'dir' => '/plugins', 'geyser' => 'spigot', 'floodgate' => 'spigot', 'config' => '/plugins/Geyser-Spigot/config.yml'],
        'fabric' => ['label' => 'Fabric', 'dir' => '/mods', 'geyser' => 'fabric', 'floodgate' => 'fabric', 'config' => '/config/Geyser-Fabric/config.yml'],
        'velocity' => ['label' => 'Velocity', 'dir' => '/plugins', 'geyser' => 'velocity', 'floodgate' => 'velocity', 'config' => '/plugins/Geyser-Velocity/config.yml'],
        'bungeecord' => ['label' => 'BungeeCord / Waterfall', 'dir' => '/plugins', 'geyser' => 'bungeecord', 'floodgate' => 'bungee', 'config' => '/plugins/Geyser-BungeeCord/config.yml'],
    ];

    public function __construct(private DaemonFileRepository $files)
    {
    }

    // ------------------------------------------------------------ Rust / uMod

    public function rustPluginDir(Server $server): string
    {
        $repo = $this->files->setServer($server);
        foreach (['/carbon/plugins', '/oxide/plugins'] as $dir) {
            try {
                $repo->getDirectory($dir);

                return $dir;
            } catch (\Throwable) {
            }
        }

        return '/oxide/plugins';
    }

    public function searchUmod(string $query, int $page = 1): array
    {
        $query = mb_substr(trim($query), 0, 60);
        $page = max(1, min(50, $page));

        return Cache::remember('nodexa:umod:' . md5($query . '|' . $page), now()->addMinutes(20), function () use ($query, $page) {
            $response = Http::timeout(15)->acceptJson()->withHeaders(['User-Agent' => 'Nodexa'])->get('https://umod.org/plugins/search.json', [
                'query' => $query, 'page' => $page, 'sort' => $query === '' ? 'downloads' : 'title', 'sortdir' => $query === '' ? 'desc' : 'asc', 'categories' => ['rust'],
            ]);
            if (!$response->successful()) {
                throw new RuntimeException('uMod svarede ikke. Prøv igen.');
            }

            return [
                'page' => (int) $response->json('current_page', $page),
                'last_page' => (int) $response->json('last_page', 1),
                'plugins' => collect($response->json('data', []))->map(fn ($p) => [
                    'name' => (string) ($p['name'] ?? ''),
                    'title' => (string) ($p['title'] ?? $p['name'] ?? ''),
                    'description' => (string) ($p['description'] ?? ''),
                    'author' => (string) ($p['author'] ?? ''),
                    'downloads' => (int) ($p['downloads'] ?? 0),
                    'version' => (string) ($p['latest_release_version'] ?? ''),
                    'url' => (string) ($p['url'] ?? ''),
                ])->filter(fn ($p) => preg_match('/^[A-Za-z0-9_]{1,80}$/', $p['name']))->values()->all(),
            ];
        });
    }

    public function installedRust(Server $server): array
    {
        $dir = $this->rustPluginDir($server);
        try {
            $entries = $this->files->setServer($server)->getDirectory($dir);
        } catch (\Throwable) {
            $entries = [];
        }

        return [
            'dir' => $dir,
            'plugins' => collect($entries)->filter(fn ($e) => ($e['file'] ?? false) && str_ends_with(strtolower($e['name']), '.cs'))
                ->map(fn ($e) => ['name' => substr($e['name'], 0, -3), 'file' => $e['name'], 'size' => (int) ($e['size'] ?? 0), 'modified' => $e['modified'] ?? null])
                ->sortBy('name')->values()->all(),
        ];
    }

    public function installRust(Server $server, string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,80}$/', $name)) {
            throw new RuntimeException('Ugyldigt pluginnavn.');
        }
        $dir = $this->rustPluginDir($server);
        $repo = $this->files->setServer($server);
        try {
            $repo->getDirectory($dir);
        } catch (\Throwable) {
            throw new RuntimeException('Serveren har ikke Oxide eller Carbon. Installér det under Versioner først.');
        }
        $repo->pull('https://umod.org/plugins/' . $name . '.cs', $dir, ['filename' => $name . '.cs', 'foreground' => true]);

        return $name . ' er installeret i ' . $dir . '. Oxide indlæser det automatisk.';
    }

    public function removeRust(Server $server, string $name): void
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,80}$/', $name)) {
            throw new RuntimeException('Ugyldigt pluginnavn.');
        }
        $this->files->setServer($server)->deleteFiles($this->rustPluginDir($server), [$name . '.cs']);
    }

    // ------------------------------------------------------------ Geyser

    public function geyserStatus(Server $server): array
    {
        $repo = $this->files->setServer($server);
        $out = [];
        foreach (self::GEYSER_PLATFORMS as $key => $p) {
            try {
                $names = array_map(fn ($e) => strtolower($e['name']), $repo->getDirectory($p['dir']));
            } catch (\Throwable) {
                $names = [];
            }
            $out[$key] = [
                'geyser' => in_array('geyser-' . $key . '.jar', $names, true) || (bool) preg_grep('/^geyser-' . $key . '/', $names),
                'floodgate' => (bool) preg_grep('/^floodgate-' . $p['floodgate'] . '/', $names),
            ];
        }
        $installed = collect($out)->filter(fn ($s) => $s['geyser'])->keys()->first();

        return [
            'platforms' => array_map(fn ($p) => $p['label'], self::GEYSER_PLATFORMS),
            'status' => $out,
            'installed' => $installed,
            'port' => $server->allocation?->port,
        ];
    }

    public function installGeyser(Server $server, string $platform, bool $floodgate = true): string
    {
        $p = self::GEYSER_PLATFORMS[$platform] ?? null;
        if (!$p) {
            throw new RuntimeException('Vælg en servertype.');
        }
        $repo = $this->files->setServer($server);
        try {
            $repo->createDirectory(ltrim($p['dir'], '/'), '/');
        } catch (\Throwable) {
        }
        $base = 'https://download.geysermc.org/v2/projects/%s/versions/latest/builds/latest/downloads/%s';
        $repo->pull(sprintf($base, 'geyser', $p['geyser']), $p['dir'], ['filename' => 'Geyser-' . ucfirst($platform) . '.jar', 'foreground' => true]);
        if ($floodgate) {
            $repo->pull(sprintf($base, 'floodgate', $p['floodgate']), $p['dir'], ['filename' => 'floodgate-' . $p['floodgate'] . '.jar', 'foreground' => true]);
        }

        return 'Geyser' . ($floodgate ? ' og Floodgate' : '') . ' er installeret. Genstart serveren, og klik så "Brug serverens port", så Bedrock-spillere kan forbinde.';
    }

    /** After the first start: Bedrock on the server's own port (UDP), and Floodgate login. */
    public function configureGeyser(Server $server, string $platform): string
    {
        $p = self::GEYSER_PLATFORMS[$platform] ?? null;
        if (!$p) {
            throw new RuntimeException('Vælg en servertype.');
        }
        $repo = $this->files->setServer($server);
        try {
            $yaml = $repo->getContent($p['config'], 256 * 1024);
        } catch (\Throwable) {
            throw new RuntimeException('Geysers config findes ikke endnu. Start serveren én gang først.');
        }
        $port = (int) $server->allocation?->port;
        // Only the port under "bedrock:", not the Java "remote:" port.
        $yaml = preg_replace_callback('/(^bedrock:\R(?:[ \t]+.*\R|\R)*?[ \t]+port:\s*)\d+/m', fn ($m) => $m[1] . $port, $yaml, 1);
        $yaml = preg_replace('/^([ \t]*auth-type:\s*)\S+/m', '${1}floodgate', $yaml, 1);
        $repo->putContent($p['config'], $yaml);

        return 'Bedrock bruger nu port ' . $port . '. Genstart serveren. Bedrock-spillere forbinder til samme adresse og port som Java.';
    }
}
