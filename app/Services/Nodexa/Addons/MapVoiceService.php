<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Services\Allocations\FindAssignableAllocationService;

/**
 * Live map (BlueMap) and proximity voice chat (Simple Voice Chat).
 *
 * Installs the right build from Modrinth for the server's type and Minecraft
 * version. BlueMap's web map gets its own port (a new allocation, within the
 * server's port limit). Voice chat uses the server's own port over UDP, or its
 * own port when Geyser already uses UDP on the server port. After the first
 * start, "Sæt op" writes the ports into the configs.
 */
class MapVoiceService
{
    private const API = 'https://api.modrinth.com/v2';
    public const ADDONS = ['bluemap' => 'BlueMap (live kort)', 'voicechat' => 'Simple Voice Chat'];
    private const SLUGS = ['bluemap' => 'bluemap', 'voicechat' => 'simple-voice-chat', 'fabric-api' => 'fabric-api'];

    public function __construct(
        private DaemonFileRepository $files,
        private ServerVersionService $versions,
        private FindAssignableAllocationService $allocations,
    ) {
    }

    /** @return array{loader: string, dir: string, config: string, loaders: list<string>} */
    public function platform(Server $server): array
    {
        $type = $this->versions->overview($server)['current_type'] ?? null;
        $repo = $this->files->setServer($server);
        $has = function (string $dir) use ($repo) {
            try {
                $repo->getDirectory($dir);

                return true;
            } catch (\Throwable) {
                return false;
            }
        };
        if ($type === 'fabric' || ($type === null && !$has('/plugins') && $has('/mods'))) {
            return ['loader' => 'fabric', 'dir' => '/mods', 'config' => '/config', 'loaders' => ['fabric']];
        }
        if ($type === 'vanilla') {
            throw new RuntimeException('Vanilla-servere kan ikke køre plugins. Skift til Paper eller Fabric under Serverversion.');
        }

        return ['loader' => 'paper', 'dir' => '/plugins', 'config' => '/plugins', 'loaders' => ['paper', 'spigot', 'bukkit']];
    }

    public function status(Server $server): array
    {
        $meta = $this->meta($server);
        $platform = null;
        $error = null;
        try {
            $platform = $this->platform($server);
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
        $installed = ['bluemap' => false, 'voicechat' => false];
        if ($platform) {
            try {
                $names = array_map(fn ($e) => strtolower($e['name']), $this->files->setServer($server)->getDirectory($platform['dir']));
                $installed['bluemap'] = (bool) preg_grep('/^bluemap.*\.jar$/', $names);
                $installed['voicechat'] = (bool) preg_grep('/^voicechat.*\.jar$/', $names);
            } catch (\Throwable) {
            }
        }
        $ip = $server->allocation?->alias ?: $server->allocation?->ip;
        $mapPort = isset($meta['map_port']) ? (int) $meta['map_port'] : null;

        return [
            'platform' => $platform['loader'] ?? null,
            'error' => $error,
            'version' => $this->versions->variablePublic($server, ['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']),
            'installed' => $installed,
            'map_port' => $mapPort,
            'map_url' => $mapPort && $ip ? 'http://' . $ip . ':' . $mapPort : null,
            'voice_port' => $meta['voice_port'] ?? null,
            'configured' => (bool) ($meta['configured'] ?? false),
            'free_ports' => max(0, (int) $server->allocation_limit - $server->allocations()->count()),
        ];
    }

    /** @param list<string> $addons */
    public function install(Server $server, array $addons, ?string $gameVersion = null): string
    {
        $addons = array_values(array_intersect(array_keys(self::ADDONS), $addons));
        if (!$addons) {
            throw new RuntimeException('Vælg mindst én.');
        }
        $platform = $this->platform($server);
        $version = $gameVersion ?: $this->versions->variablePublic($server, ['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']);
        if (!$version || in_array(strtolower($version), ['latest', 'snapshot'], true)) {
            $version = null;
        }
        $meta = $this->meta($server);
        $geyser = $this->geyserInstalled($server, $platform);
        $needPorts = (in_array('bluemap', $addons, true) && empty($meta['map_port']) ? 1 : 0)
            + (in_array('voicechat', $addons, true) && $geyser && empty($meta['voice_port']) ? 1 : 0);
        if ($needPorts > 0 && (int) $server->allocation_limit - $server->allocations()->count() < $needPorts) {
            throw new RuntimeException('Din server har ikke en ledig port mere. Fjern en port under Netværk, eller kontakt support for en ekstra port.');
        }

        $repo = $this->files->setServer($server);
        try {
            $repo->createDirectory(ltrim($platform['dir'], '/'), '/');
        } catch (\Throwable) {
        }
        $pulled = [];
        $list = $addons;
        if ($platform['loader'] === 'fabric') {
            $list[] = 'fabric-api';
        }
        foreach ($list as $addon) {
            $file = $this->latestFile(self::SLUGS[$addon], $platform['loaders'], $version);
            if ($addon === 'fabric-api' && $this->hasJar($server, $platform['dir'], 'fabric-api')) {
                continue;
            }
            $repo->pull($file['url'], $platform['dir'], ['filename' => $file['filename'], 'foreground' => true]);
            $pulled[] = $addon;
        }

        if (in_array('bluemap', $addons, true) && empty($meta['map_port'])) {
            $meta['map_port'] = $this->newPort($server);
        }
        if (in_array('voicechat', $addons, true) && empty($meta['voice_port'])) {
            $meta['voice_port'] = $geyser ? $this->newPort($server) : (int) $server->allocation?->port;
        }
        $meta['configured'] = false;
        $this->saveMeta($server, $meta);

        return 'Installeret. Genstart serveren én gang, og klik så "Sæt porte op".';
    }

    /** After the first start: write the ports into the configs. */
    public function configure(Server $server, bool $acceptBlueMapDownload): string
    {
        $platform = $this->platform($server);
        $meta = $this->meta($server);
        $repo = $this->files->setServer($server);
        $done = [];
        $base = $platform['loader'] === 'fabric' ? '/config/bluemap' : '/plugins/BlueMap';
        if (!empty($meta['map_port'])) {
            try {
                $web = $repo->getContent($base . '/webserver.conf', 128 * 1024);
                $web = preg_replace('/^(\s*port:\s*)\d+/m', '${1}' . (int) $meta['map_port'], $web, 1);
                $repo->putContent($base . '/webserver.conf', $web);
                if ($acceptBlueMapDownload) {
                    $core = $repo->getContent($base . '/core.conf', 128 * 1024);
                    $repo->putContent($base . '/core.conf', preg_replace('/^(\s*accept-download:\s*)false/m', '${1}true', $core, 1));
                }
                $done[] = 'BlueMap på port ' . $meta['map_port'];
            } catch (\Throwable) {
                throw new RuntimeException('BlueMaps config findes ikke endnu. Start serveren én gang først.');
            }
        }
        if (!empty($meta['voice_port'])) {
            $path = ($platform['loader'] === 'fabric' ? '/config/voicechat' : '/plugins/voicechat') . '/voicechat-server.properties';
            try {
                $props = $repo->getContent($path, 64 * 1024);
            } catch (\Throwable) {
                throw new RuntimeException('Voice chats config findes ikke endnu. Start serveren én gang først.');
            }
            $port = (int) $meta['voice_port'] === (int) $server->allocation?->port ? -1 : (int) $meta['voice_port'];
            $props = MinecraftPropertiesService::set($props, 'port', (string) $port);
            $repo->putContent($path, $props);
            $done[] = 'voice chat på port ' . $meta['voice_port'] . ' (UDP)';
        }
        if (!$done) {
            throw new RuntimeException('Installer BlueMap eller voice chat først.');
        }
        $meta['configured'] = true;
        $this->saveMeta($server, $meta);

        return 'Sat op: ' . implode(' og ', $done) . '. Genstart serveren.';
    }

    /** @return array{url: string, filename: string} */
    public function latestFile(string $slug, array $loaders, ?string $gameVersion): array
    {
        $query = ['loaders' => json_encode($loaders)];
        if ($gameVersion) {
            $query['game_versions'] = json_encode([$gameVersion]);
        }
        try {
            $response = Http::timeout(15)->acceptJson()->withHeaders(['User-Agent' => 'Nodexa/' . config('app.version') . ' (' . config('app.url') . ')'])
                ->get(self::API . '/project/' . $slug . '/version', $query);
        } catch (\Throwable) {
            throw new RuntimeException('Modrinth svarede ikke. Prøv igen.');
        }
        $version = collect($response->successful() ? (array) $response->json() : [])->first(fn ($v) => ($v['version_type'] ?? '') === 'release')
            ?? ($response->successful() ? ((array) $response->json())[0] ?? null : null);
        if (!$version) {
            throw new RuntimeException('Der findes ingen version af ' . $slug . ($gameVersion ? ' til Minecraft ' . $gameVersion : '') . ' endnu.');
        }
        $file = collect($version['files'] ?? [])->firstWhere('primary', true) ?? ($version['files'][0] ?? null);
        $url = (string) ($file['url'] ?? '');
        if (!str_starts_with($url, 'https://cdn.modrinth.com/') || !preg_match('/^[A-Za-z0-9._+-]{1,120}\.jar$/', (string) ($file['filename'] ?? ''))) {
            throw new RuntimeException('Modrinth sendte en ugyldig fil.');
        }

        return ['url' => $url, 'filename' => (string) $file['filename']];
    }

    private function newPort(Server $server): int
    {
        try {
            return (int) DB::transaction(fn () => $this->allocations->handle($server)->port);
        } catch (\Pterodactyl\Exceptions\DisplayException) {
            throw new RuntimeException('Der kunne ikke tildeles en ekstra port automatisk. Kontakt support, så tilføjer vi en.');
        }
    }

    private function hasJar(Server $server, string $dir, string $prefix): bool
    {
        try {
            return (bool) preg_grep('/^' . preg_quote($prefix, '/') . '.*\.jar$/i', array_column($this->files->setServer($server)->getDirectory($dir), 'name'));
        } catch (\Throwable) {
            return false;
        }
    }

    private function geyserInstalled(Server $server, array $platform): bool
    {
        return $this->hasJar($server, $platform['dir'], 'geyser');
    }

    private function meta(Server $server): array
    {
        return json_decode((string) DB::table('settings')->where('key', 'nodexa:mapvoice:' . $server->id)->value('value'), true) ?: [];
    }

    private function saveMeta(Server $server, array $meta): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'nodexa:mapvoice:' . $server->id], ['value' => json_encode($meta)]);
    }
}
