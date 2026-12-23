<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use ZipArchive;
use RuntimeException;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

/**
 * Modpacks from Modrinth (.mrpack).
 *
 * The panel reads the pack's file list; the node downloads every server-side
 * file itself, then the pack's overrides (configs etc.) are unpacked over the
 * server. Fabric packs also get the matching Fabric server jar. Forge and
 * NeoForge packs get their files; the loader comes from the Forge egg.
 *
 * Runs after the response (it can take minutes); progress is stored in
 * nodexa_modpack_installs and polled by the panel.
 */
class ModpackService
{
    public const HOSTS = ['cdn.modrinth.com', 'github.com', 'raw.githubusercontent.com', 'gitlab.com'];
    private const API = 'https://api.modrinth.com/v2';
    private const MAX_PACK = 300 * 1024 * 1024;
    private const TMP = '.nodexa-modpack';

    public function __construct(private DaemonFileRepository $files)
    {
    }

    public function status(Server $server): ?object
    {
        return DB::table('nodexa_modpack_installs')->where('server_id', $server->id)->orderByDesc('id')->first();
    }

    /** Server-side modpacks on Modrinth. */
    public function search(string $query, int $page = 0): array
    {
        $facets = json_encode([['project_type:modpack'], ['server_side:required', 'server_side:optional']]);
        $key = 'nodexa:modpacks:' . md5($query . '|' . $page);

        return \Illuminate\Support\Facades\Cache::remember($key, now()->addMinutes(15), function () use ($query, $page, $facets) {
            $data = $this->api('/search?' . http_build_query(['query' => $query, 'facets' => $facets, 'limit' => 20, 'offset' => $page * 20, 'index' => $query === '' ? 'downloads' : 'relevance']));

            return [
                'total' => (int) ($data['total_hits'] ?? 0),
                'hits' => array_map(fn ($h) => [
                    'id' => (string) $h['project_id'], 'slug' => (string) ($h['slug'] ?? ''), 'title' => (string) $h['title'],
                    'description' => mb_substr((string) ($h['description'] ?? ''), 0, 200), 'icon' => $h['icon_url'] ?? null,
                    'downloads' => (int) ($h['downloads'] ?? 0), 'versions' => array_slice(array_reverse((array) ($h['versions'] ?? [])), 0, 3),
                    'loaders' => array_values(array_intersect((array) ($h['categories'] ?? []), ['fabric', 'quilt', 'forge', 'neoforge'])),
                ], (array) ($data['hits'] ?? [])),
            ];
        });
    }

    public function versions(string $project): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{2,64}$/', $project)) {
            throw new RuntimeException('Ugyldig modpack.');
        }

        return array_map(fn ($v) => [
            'id' => (string) $v['id'], 'name' => (string) ($v['version_number'] ?? $v['name'] ?? ''), 'type' => (string) ($v['version_type'] ?? 'release'),
            'game_versions' => array_values((array) ($v['game_versions'] ?? [])), 'loaders' => array_values((array) ($v['loaders'] ?? [])),
            'date' => isset($v['date_published']) ? substr((string) $v['date_published'], 0, 10) : null,
        ], array_slice($this->api('/project/' . $project . '/version'), 0, 30));
    }

    /** Queue an install. Returns the install row. */
    public function start(Server $server, string $versionId, bool $cleanMods): object
    {
        if (!preg_match('/^[A-Za-z0-9]{8}$/', $versionId)) {
            throw new RuntimeException('Ugyldig modpack-version.');
        }
        $running = $this->status($server);
        if ($running && in_array($running->status, ['queued', 'running'], true) && \Carbon\Carbon::parse($running->updated_at)->gt(now()->subMinutes(30))) {
            throw new RuntimeException('Der er allerede en modpack ved at blive installeret.');
        }
        $version = $this->api('/version/' . $versionId);
        $project = $this->api('/project/' . $version['project_id']);
        if (($project['project_type'] ?? '') !== 'modpack') {
            throw new RuntimeException('Det er ikke en modpack.');
        }
        if (($project['server_side'] ?? '') === 'unsupported') {
            throw new RuntimeException($project['title'] . ' kan ikke bruges på en server.');
        }
        $id = DB::table('nodexa_modpack_installs')->insertGetId([
            'server_id' => $server->id, 'project' => (string) $project['id'], 'title' => mb_substr((string) $project['title'], 0, 190),
            'version_id' => $versionId, 'version_name' => mb_substr((string) ($version['version_number'] ?? ''), 0, 120),
            'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
        ]);

        dispatch(function () use ($server, $id, $version, $cleanMods) {
            @set_time_limit(0);
            app(self::class)->run($server->fresh(), $id, $version, $cleanMods);
        })->afterResponse();

        return DB::table('nodexa_modpack_installs')->where('id', $id)->first();
    }

    public function run(Server $server, int $installId, array $version, bool $cleanMods): void
    {
        $update = fn (array $v) => DB::table('nodexa_modpack_installs')->where('id', $installId)->update($v + ['updated_at' => now()]);
        $update(['status' => 'running', 'message' => 'Læser modpacken…']);
        $repo = $this->files->setServer($server);
        $tmpFile = null;
        try {
            $file = collect($version['files'] ?? [])->first(fn ($f) => !empty($f['primary'])) ?? ($version['files'][0] ?? null);
            $url = (string) ($file['url'] ?? '');
            if (!$this->allowed($url) || !str_ends_with(strtolower((string) ($file['filename'] ?? '')), '.mrpack')) {
                throw new RuntimeException('Modpacken har ingen .mrpack-fil.');
            }
            if ((int) ($file['size'] ?? 0) > self::MAX_PACK) {
                throw new RuntimeException('Modpacken er for stor.');
            }
            $tmpFile = tempnam(sys_get_temp_dir(), 'nxmr');
            Http::timeout(300)->withOptions(['sink' => $tmpFile])->get($url)->throw();
            $index = $this->readIndex($tmpFile);
            $deps = (array) ($index['dependencies'] ?? []);
            $mc = (string) ($deps['minecraft'] ?? '');
            $files = array_values(array_filter((array) ($index['files'] ?? []), fn ($f) => ($f['env']['server'] ?? 'required') !== 'unsupported'));
            $update(['total' => count($files) + 2, 'done' => 0, 'message' => 'Henter ' . count($files) . ' filer…']);

            if ($cleanMods) {
                try {
                    $repo->deleteFiles('/', ['mods']);
                } catch (\Throwable) {
                }
            }
            $done = 0;
            $dirs = [];
            foreach ($files as $f) {
                $path = self::safePath((string) ($f['path'] ?? ''));
                $download = collect($f['downloads'] ?? [])->first(fn ($u) => $this->allowed((string) $u));
                if ($path === null || !$download) {
                    continue;
                }
                $dir = '/' . trim(dirname($path), '/.');
                if (!isset($dirs[$dir]) && $dir !== '/') {
                    $this->mkdirs($server, $dir);
                    $dirs[$dir] = true;
                }
                $repo->pull($download, $dir, ['filename' => basename($path), 'foreground' => true]);
                $update(['done' => ++$done]);
            }

            // Configs and other files bundled in the pack.
            $update(['message' => 'Pakker indstillinger ud…']);
            $this->applyOverrides($server, $url);
            $update(['done' => ++$done]);

            $loader = $this->installLoader($server, $deps);
            if ($mc !== '') {
                app(ServerVersionService::class)->setVariablePublic($server, 'MINECRAFT_VERSION', $mc);
            }
            $update(['status' => 'done', 'done' => $done + 1, 'message' => trim('Færdig. Genstart serveren. ' . $loader)]);
        } catch (\Throwable $e) {
            report($e);
            $update(['status' => 'failed', 'message' => mb_substr($e instanceof RuntimeException ? $e->getMessage() : 'Installationen fejlede: ' . $e->getMessage(), 0, 500)]);
        } finally {
            if ($tmpFile) {
                @unlink($tmpFile);
            }
            try {
                $repo->deleteFiles('/', [self::TMP]);
            } catch (\Throwable) {
            }
        }
    }

    public static function safePath(string $path): ?string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || str_contains($path, '..') || !preg_match('#^[A-Za-z0-9 _.+()\[\]/-]{1,240}$#', $path)) {
            return null;
        }

        return $path;
    }

    public function allowed(string $url): bool
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? '') === 'https' && in_array(strtolower($p['host'] ?? ''), self::HOSTS, true) && !isset($p['user']) && !isset($p['port']);
    }

    /** @return array the pack's modrinth.index.json */
    public function readIndex(string $file): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            throw new RuntimeException('Modpack-filen kunne ikke åbnes.');
        }
        $json = $zip->getFromName('modrinth.index.json');
        $zip->close();
        $index = $json ? json_decode($json, true) : null;
        if (!is_array($index) || ($index['game'] ?? '') !== 'minecraft') {
            throw new RuntimeException('Modpacken mangler modrinth.index.json.');
        }

        return $index;
    }

    /** Unpack overrides/ and server-overrides/ over the server root. */
    private function applyOverrides(Server $server, string $url): void
    {
        $repo = $this->files->setServer($server);
        try {
            $repo->deleteFiles('/', [self::TMP]);
        } catch (\Throwable) {
        }
        $repo->createDirectory(self::TMP, '/');
        $repo->pull($url, '/' . self::TMP, ['filename' => 'pack.zip', 'foreground' => true]);
        $repo->decompressFile('/' . self::TMP, 'pack.zip');
        foreach (['overrides', 'server-overrides'] as $folder) {
            try {
                $entries = $repo->getDirectory('/' . self::TMP . '/' . $folder);
            } catch (\Throwable) {
                continue;
            }
            foreach ($entries as $entry) {
                $name = (string) $entry['name'];
                if ($name === '' || str_contains($name, '/') || in_array($name, ['.', '..'], true)) {
                    continue;
                }
                if (!($entry['file'] ?? false)) {
                    // A folder: merge by moving each child, so existing worlds etc. stay.
                    $this->mkdirs($server, '/' . $name);
                    foreach ($repo->getDirectory('/' . self::TMP . '/' . $folder . '/' . $name) as $child) {
                        try {
                            $repo->deleteFiles('/' . $name, [$child['name']]);
                        } catch (\Throwable) {
                        }
                        $repo->renameFiles('/', [['from' => self::TMP . '/' . $folder . '/' . $name . '/' . $child['name'], 'to' => $name . '/' . $child['name']]]);
                    }
                } else {
                    try {
                        $repo->deleteFiles('/', [$name]);
                    } catch (\Throwable) {
                    }
                    $repo->renameFiles('/', [['from' => self::TMP . '/' . $folder . '/' . $name, 'to' => $name]]);
                }
            }
        }
    }

    private function installLoader(Server $server, array $deps): string
    {
        $mc = (string) ($deps['minecraft'] ?? '');
        if (!empty($deps['fabric-loader']) && $mc !== '') {
            $installer = collect(Http::timeout(15)->acceptJson()->get('https://meta.fabricmc.net/v2/versions/installer')->json() ?: [])->firstWhere('stable', true)['version'] ?? null;
            if ($installer) {
                $jar = app(ServerVersionService::class)->jarName($server);
                $url = 'https://meta.fabricmc.net/v2/versions/loader/' . rawurlencode($mc) . '/' . rawurlencode((string) $deps['fabric-loader']) . '/' . rawurlencode($installer) . '/server/jar';
                $this->files->setServer($server)->pull($url, '/', ['filename' => $jar, 'foreground' => true]);

                return 'Fabric ' . $deps['fabric-loader'] . ' til Minecraft ' . $mc . ' er installeret som ' . $jar . '.';
            }
        }
        foreach (['forge' => 'Forge', 'neoforge' => 'NeoForge', 'quilt-loader' => 'Quilt'] as $key => $label) {
            if (!empty($deps[$key])) {
                return 'Modpacken kræver ' . $label . ' ' . $deps[$key] . ' til Minecraft ' . $mc . '. Vælg ' . $label . ' under Indstillinger → Minecraft-type, hvis serveren ikke allerede kører det.';
            }
        }

        return '';
    }

    private function mkdirs(Server $server, string $dir): void
    {
        $repo = $this->files->setServer($server);
        $path = '';
        foreach (array_filter(explode('/', trim($dir, '/'))) as $part) {
            try {
                $repo->createDirectory($part, $path === '' ? '/' : $path);
            } catch (\Throwable) {
                // Exists.
            }
            $path .= '/' . $part;
        }
    }

    private function api(string $path): array
    {
        try {
            $response = Http::timeout(15)->acceptJson()->withHeaders(['User-Agent' => 'Nodexa/' . config('app.version') . ' (' . config('app.url') . ')'])->get(self::API . $path);
        } catch (\Throwable) {
            throw new RuntimeException('Modrinth svarede ikke. Prøv igen.');
        }
        if (!$response->successful()) {
            throw new RuntimeException('Modpacken blev ikke fundet på Modrinth.');
        }

        return (array) $response->json();
    }
}
