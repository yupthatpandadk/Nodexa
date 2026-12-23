<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

/**
 * FiveM Resource Manager and server.cfg editor.
 *
 * Resources from GitHub go to resources/[nodexa]/<name>. The installed
 * release tag is stored, so the list can show when a newer release exists.
 * Turning a resource on or off adds, uncomments or comments out its
 * "ensure" line in server.cfg.
 */
class FiveMService
{
    public const CFG_PATHS = ['/server.cfg', '/server-data/server.cfg'];
    public const RESOURCE_ROOTS = ['/resources', '/server-data/resources'];
    public const FOLDER = '[nodexa]';
    public const SETTINGS = [
        'sv_hostname' => ['label' => 'Servernavn', 'kind' => 'set'],
        'sv_projectName' => ['label' => 'Projektnavn', 'kind' => 'sets'],
        'sv_projectDesc' => ['label' => 'Beskrivelse', 'kind' => 'sets'],
        'sv_maxclients' => ['label' => 'Maks. spillere', 'kind' => 'set'],
        'sv_licenseKey' => ['label' => 'Licensnøgle', 'kind' => 'set'],
        'onesync' => ['label' => 'OneSync', 'kind' => 'set'],
        'tags' => ['label' => 'Tags', 'kind' => 'sets'],
        'locale' => ['label' => 'Sprog', 'kind' => 'sets'],
        'steam_webApiKey' => ['label' => 'Steam Web API-nøgle', 'kind' => 'set'],
        'sv_enforceGameBuild' => ['label' => 'Game build', 'kind' => 'set'],
    ];

    public function __construct(private DaemonFileRepository $files)
    {
    }

    // ------------------------------------------------------------ server.cfg

    /** @return array{path: string, content: string} */
    public function readCfg(Server $server): array
    {
        $repo = $this->files->setServer($server);
        foreach (self::CFG_PATHS as $path) {
            try {
                return ['path' => $path, 'content' => $repo->getContent($path, 512 * 1024)];
            } catch (\Throwable) {
            }
        }
        throw new RuntimeException('server.cfg blev ikke fundet i serverens rodmappe eller server-data.');
    }

    /** The settings form, the resources ensured, and the problems found. */
    public function config(Server $server): array
    {
        $cfg = $this->readCfg($server);
        $values = self::parseSettings($cfg['content']);
        $startup = $this->startupOverrides($server);

        return [
            'path' => $cfg['path'],
            'values' => $values,
            'startup' => $startup,
            'labels' => array_map(fn ($s) => $s['label'], self::SETTINGS),
            'problems' => $this->problems($server, $cfg['content'], $values, $startup),
        ];
    }

    /** @param array<string, string|null> $values */
    public function saveConfig(Server $server, array $values): array
    {
        $cfg = $this->readCfg($server);
        $content = $cfg['content'];
        foreach (self::SETTINGS as $key => $meta) {
            if (!array_key_exists($key, $values)) {
                continue;
            }
            $value = trim(str_replace(["\r", "\n", '"'], ['', '', "'"], (string) $values[$key]));
            if ($key === 'sv_maxclients' && $value !== '' && (!ctype_digit($value) || (int) $value < 1 || (int) $value > 2048)) {
                throw new RuntimeException('Maks. spillere skal være et tal mellem 1 og 2048.');
            }
            if ($key === 'onesync' && $value !== '' && !in_array($value, ['on', 'legacy', 'off'], true)) {
                throw new RuntimeException('OneSync skal være on, legacy eller off.');
            }
            $content = self::setSetting($content, $key, $value, $meta['kind']);
        }
        $this->files->setServer($server)->putContent($cfg['path'], $content);

        return $this->config($server);
    }

    /** @return array<string, string|null> */
    public static function parseSettings(string $content): array
    {
        $out = array_fill_keys(array_keys(self::SETTINGS), null);
        foreach (preg_split('/\R/', $content) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '//')) {
                continue;
            }
            if (preg_match('/^(?:(?:set|sets|setr)\s+)?(\w+)\s+(.*)$/i', $line, $m)) {
                foreach (array_keys(self::SETTINGS) as $key) {
                    if (strcasecmp($m[1], $key) === 0) {
                        $out[$key] = trim(preg_replace('/\s+#.*$/', '', $m[2]), " \t\"'");
                    }
                }
            }
        }

        return $out;
    }

    public static function setSetting(string $content, string $key, string $value, string $kind): string
    {
        $lines = preg_split('/\R/', $content);
        $plain = in_array($key, ['sv_maxclients', 'onesync', 'sv_enforceGameBuild'], true);
        $quoted = $plain ? $value : '"' . $value . '"';
        $line = $kind === 'sets' ? 'sets ' . $key . ' ' . $quoted
            : (in_array($key, ['sv_hostname', 'sv_licenseKey', 'sv_maxclients', 'sv_enforceGameBuild'], true) ? $key . ' ' . $quoted : 'set ' . $key . ' ' . $quoted);
        $found = false;
        foreach ($lines as $i => $existing) {
            if (preg_match('/^\s*(?:(?:set|sets|setr)\s+)?' . preg_quote($key, '/') . '\s+/i', $existing)) {
                if ($found || $value === '') {
                    unset($lines[$i]);
                } else {
                    $lines[$i] = $line;
                    $found = true;
                }
            }
        }
        if (!$found && $value !== '') {
            array_unshift($lines, $line);
        }

        return implode("\n", $lines);
    }

    /** Startup variables that set the same thing (they win over server.cfg). */
    private function startupOverrides(Server $server): array
    {
        $vars = DB::table('egg_variables as v')
            ->leftJoin('server_variables as s', fn ($j) => $j->on('s.variable_id', '=', 'v.id')->where('s.server_id', '=', $server->id))
            ->where('v.egg_id', $server->egg_id)->get(['v.env_variable', 'v.default_value', 's.variable_value']);
        $startup = (string) $server->startup;
        $out = [];
        foreach (['sv_licenseKey' => ['FIVEM_LICENSE', 'LICENSE_KEY', 'LICENSE'], 'sv_maxclients' => ['MAX_PLAYERS', 'MAXCLIENTS'], 'sv_hostname' => ['SERVER_HOSTNAME', 'HOSTNAME']] as $key => $envs) {
            foreach ($vars as $v) {
                if (in_array($v->env_variable, $envs, true) && str_contains($startup, '{{' . $v->env_variable . '}}')) {
                    $out[$key] = $v->env_variable;
                }
            }
        }

        return $out;
    }

    /** @return list<array{level: string, text: string}> */
    private function problems(Server $server, string $content, array $values, array $startup): array
    {
        $p = [];
        if (empty($values['sv_licenseKey']) && !isset($startup['sv_licenseKey'])) {
            $p[] = ['level' => 'bad', 'text' => 'Ingen licensnøgle (sv_licenseKey). Serveren starter ikke uden. Lav en gratis nøgle på portal.cfx.re.'];
        }
        if ((int) ($values['sv_maxclients'] ?? 0) > 48 && !in_array($values['onesync'] ?? '', ['on', 'legacy'], true)) {
            $p[] = ['level' => 'bad', 'text' => 'Over 48 spillere kræver OneSync. Sæt OneSync til on.'];
        }
        $ensured = array_keys(array_filter(self::ensures($content)));
        $dupes = array_keys(array_filter(array_count_values(array_map('strtolower', self::ensureLines($content))), fn ($n) => $n > 1));
        foreach ($dupes as $d) {
            $p[] = ['level' => 'warn', 'text' => $d . ' startes mere end én gang i server.cfg.'];
        }
        try {
            $folders = array_map('strtolower', array_column($this->resourceFolders($server), 'name'));
            $builtin = ['mapmanager', 'chat', 'spawnmanager', 'sessionmanager', 'basic-gamemode', 'hardcap', 'rconlog', 'baseevents', 'monitor', 'yarn', 'webpack', 'webadmin', 'runcode', 'fivem', 'scoreboard', 'chat-theme-gtao', 'playernames', 'fivem-map-skater', 'fivem-map-hipster', 'redm-map-one', 'money', 'money-fountain', 'ped-money-drops', 'example-loadscreen', 'player-data', 'system'];
            foreach ($ensured as $name) {
                $n = strtolower($name);
                if (!str_starts_with($n, '[') && !in_array($n, $folders, true) && !in_array($n, $builtin, true)) {
                    $p[] = ['level' => 'warn', 'text' => 'ensure ' . $name . ': mappen findes ikke under resources.'];
                }
            }
        } catch (\Throwable) {
        }
        if (!preg_match('/^\s*endpoint_add_(tcp|udp)/mi', $content)) {
            $p[] = ['level' => 'info', 'text' => 'Ingen endpoint_add_tcp/udp-linjer. Det er fint, hvis startkommandoen sætter porten.'];
        }

        return $p;
    }

    // ------------------------------------------------------------ ensure lines

    /** @return array<string, bool> resource => turned on (commented lines count as off) */
    public static function ensures(string $content): array
    {
        $out = [];
        foreach (preg_split('/\R/', $content) as $line) {
            if (preg_match('/^\s*(#|\/\/)?\s*(ensure|start)\s+([^\s#]+)/i', $line, $m)) {
                $name = $m[3];
                $on = $m[1] === '';
                $out[$name] = ($out[$name] ?? false) || $on;
            }
        }

        return $out;
    }

    /** @return list<string> active ensure targets, in order, with repeats */
    private static function ensureLines(string $content): array
    {
        preg_match_all('/^\s*(?:ensure|start)\s+([^\s#]+)/mi', $content, $m);

        return $m[1];
    }

    public static function toggleEnsure(string $content, string $name, bool $on): string
    {
        $lines = preg_split('/\R/', $content);
        $q = preg_quote($name, '/');
        $done = false;
        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*(#|\/\/)?\s*(ensure|start)\s+' . $q . '(\s|$)/i', $line, $m)) {
                $commented = ($m[1] ?? '') !== '';
                if ($on) {
                    if ($commented && !$done) {
                        $lines[$i] = preg_replace('/^\s*(#|\/\/)\s*/', '', $line);
                    }
                    if ($done && !$commented) {
                        unset($lines[$i]);
                    }
                    $done = true;
                } elseif (!$commented) {
                    $lines[$i] = '# ' . ltrim($line);
                }
            }
        }
        if ($on && !$done) {
            $lines[] = 'ensure ' . $name;
        }

        return implode("\n", $lines);
    }

    // ------------------------------------------------------------ resources

    /** Every resource folder, one level into [category] folders. */
    public function resourceFolders(Server $server): array
    {
        $repo = $this->files->setServer($server);
        foreach (self::RESOURCE_ROOTS as $root) {
            try {
                $top = $repo->getDirectory($root);
            } catch (\Throwable) {
                continue;
            }
            $out = [];
            foreach ($top as $entry) {
                if (($entry['file'] ?? true) || ($entry['symlink'] ?? false)) {
                    continue;
                }
                $name = (string) $entry['name'];
                if (str_starts_with($name, '[') && str_ends_with($name, ']')) {
                    try {
                        foreach ($repo->getDirectory($root . '/' . $name) as $child) {
                            if (!($child['file'] ?? true)) {
                                $out[] = ['name' => (string) $child['name'], 'category' => $name, 'path' => $root . '/' . $name . '/' . $child['name']];
                            }
                        }
                    } catch (\Throwable) {
                    }
                } else {
                    $out[] = ['name' => $name, 'category' => null, 'path' => $root . '/' . $name];
                }
            }

            return $out;
        }

        return [];
    }

    public function resources(Server $server): array
    {
        $cfg = $this->readCfg($server);
        $ensures = self::ensures($cfg['content']);
        $installed = DB::table('nodexa_fivem_resources')->where('server_id', $server->id)->get()->keyBy(fn ($r) => strtolower($r->name));
        $list = [];
        foreach ($this->resourceFolders($server) as $folder) {
            $row = $installed[strtolower($folder['name'])] ?? null;
            $latest = $row ? $this->latestTag($row->repo) : null;
            $list[] = $folder + [
                'enabled' => (bool) collect($ensures)->first(fn ($on, $n) => strcasecmp($n, $folder['name']) === 0 || ($folder['category'] && strcasecmp($n, $folder['category']) === 0 && $on)),
                'repo' => $row?->repo,
                'version' => $row?->version,
                'latest' => $latest,
                'outdated' => $row && $latest && $latest !== $row->version,
            ];
        }
        usort($list, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return ['cfg' => $cfg['path'], 'resources' => $list];
    }

    public function setEnabled(Server $server, string $name, bool $on): void
    {
        if (!preg_match('/^[A-Za-z0-9_.\-\[\]]{1,100}$/', $name)) {
            throw new RuntimeException('Ugyldigt resource-navn.');
        }
        $cfg = $this->readCfg($server);
        $this->files->setServer($server)->putContent($cfg['path'], self::toggleEnsure($cfg['content'], $name, $on));
    }

    /** Release info for owner/repo (or a github.com link). */
    public function release(string $repo): array
    {
        $repo = self::repo($repo);

        return Cache::remember('nodexa:gh:' . strtolower($repo), now()->addMinutes(30), function () use ($repo) {
            $response = Http::timeout(15)->acceptJson()->withHeaders(['User-Agent' => 'Nodexa'])->get('https://api.github.com/repos/' . $repo . '/releases/latest');
            if ($response->status() === 404) {
                // No releases: use the default branch.
                $info = Http::timeout(15)->acceptJson()->withHeaders(['User-Agent' => 'Nodexa'])->get('https://api.github.com/repos/' . $repo);
                if (!$info->successful()) {
                    throw new RuntimeException('Repository ' . $repo . ' blev ikke fundet på GitHub.');
                }
                $branch = (string) $info->json('default_branch', 'main');
                $sha = (string) Http::timeout(15)->acceptJson()->withHeaders(['User-Agent' => 'Nodexa'])->get('https://api.github.com/repos/' . $repo . '/commits/' . rawurlencode($branch))->json('sha', '');

                return ['repo' => $repo, 'tag' => $branch . '@' . substr($sha, 0, 7), 'name' => $info->json('name'), 'description' => $info->json('description'), 'url' => 'https://codeload.github.com/' . $repo . '/zip/refs/heads/' . rawurlencode($branch), 'file' => 'source.zip'];
            }
            if (!$response->successful()) {
                throw new RuntimeException('GitHub svarede ikke (' . $response->status() . '). Prøv igen om lidt.');
            }
            $asset = collect($response->json('assets', []))->first(fn ($a) => str_ends_with(strtolower($a['name'] ?? ''), '.zip'));
            $tag = (string) $response->json('tag_name');

            return [
                'repo' => $repo, 'tag' => $tag, 'name' => $response->json('name') ?: $tag, 'description' => null,
                'url' => $asset ? (string) $asset['browser_download_url'] : 'https://codeload.github.com/' . $repo . '/zip/refs/tags/' . rawurlencode($tag),
                'file' => $asset ? (string) $asset['name'] : 'source.zip',
            ];
        });
    }

    public function latestTag(string $repo): ?string
    {
        try {
            return $this->release($repo)['tag'];
        } catch (\Throwable) {
            return null;
        }
    }

    /** Install or update a resource from GitHub into resources/[nodexa]/<name>. */
    public function install(Server $server, string $repoInput, ?string $name = null, bool $ensure = true): array
    {
        $release = $this->release($repoInput);
        $name = $name ?: basename($release['repo']);
        $name = preg_replace('/[^A-Za-z0-9_.-]/', '-', $name);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/', $name)) {
            throw new RuntimeException('Ugyldigt resource-navn.');
        }
        $url = $release['url'];
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!in_array($host, ['github.com', 'codeload.github.com', 'objects.githubusercontent.com'], true)) {
            throw new RuntimeException('Kun filer fra GitHub kan installeres.');
        }

        $repo = $this->files->setServer($server);
        $root = $this->resourceRoot($server);
        $base = $root . '/' . self::FOLDER;
        try {
            $repo->createDirectory(self::FOLDER, $root);
        } catch (\Throwable) {
            // Exists already.
        }
        $tmp = '.nodexa-' . Str::lower(Str::random(8));
        $repo->createDirectory($tmp, $base);
        try {
            $repo->pull($url, $base . '/' . $tmp, ['filename' => 'resource.zip', 'foreground' => true]);
            $repo->decompressFile($base . '/' . $tmp, 'resource.zip');
            $repo->deleteFiles($base . '/' . $tmp, ['resource.zip']);
            $source = $this->findManifestDir($server, $base . '/' . $tmp);
            if ($source === null) {
                throw new RuntimeException('Zip-filen indeholder ingen fxmanifest.lua eller __resource.lua.');
            }
            // Replace an older copy.
            try {
                $repo->deleteFiles($base, [$name]);
            } catch (\Throwable) {
            }
            $from = ltrim(substr($source, strlen($base)), '/');
            $repo->renameFiles($base, [['from' => $from, 'to' => $name]]);
        } finally {
            try {
                $repo->deleteFiles($base, [$tmp]);
            } catch (\Throwable) {
            }
        }

        DB::table('nodexa_fivem_resources')->updateOrInsert(['server_id' => $server->id, 'name' => $name], [
            'repo' => $release['repo'], 'version' => $release['tag'], 'path' => $base . '/' . $name, 'updated_at' => now(), 'created_at' => now(),
        ]);
        if ($ensure) {
            $this->setEnabled($server, $name, true);
        }

        return ['name' => $name, 'version' => $release['tag']];
    }

    public function remove(Server $server, string $name): void
    {
        $row = DB::table('nodexa_fivem_resources')->where('server_id', $server->id)->where('name', $name)->first();
        if (!$row) {
            throw new RuntimeException('Kun resources installeret her kan fjernes her. Brug File Manager til de andre.');
        }
        $this->setEnabled($server, $name, false);
        $dir = dirname($row->path);
        $this->files->setServer($server)->deleteFiles($dir, [basename($row->path)]);
        DB::table('nodexa_fivem_resources')->where('id', $row->id)->delete();
    }

    public static function repo(string $input): string
    {
        $input = trim($input);
        if (preg_match('#^(?:https?://)?(?:www\.)?github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?(?:[/?\#].*)?$#', $input, $m)
            || preg_match('#^([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+)$#', $input, $m)) {
            return $m[1] . '/' . $m[2];
        }
        throw new RuntimeException('Skriv et GitHub-repository som ejer/navn eller et github.com-link.');
    }

    private function resourceRoot(Server $server): string
    {
        $repo = $this->files->setServer($server);
        foreach (self::RESOURCE_ROOTS as $root) {
            try {
                $repo->getDirectory($root);

                return $root;
            } catch (\Throwable) {
            }
        }
        throw new RuntimeException('Mappen resources blev ikke fundet.');
    }

    /** The folder that holds fxmanifest.lua, up to two levels down. */
    private function findManifestDir(Server $server, string $dir, int $depth = 0): ?string
    {
        $entries = $this->files->setServer($server)->getDirectory($dir);
        foreach ($entries as $e) {
            if (($e['file'] ?? false) && in_array(strtolower($e['name']), ['fxmanifest.lua', '__resource.lua'], true)) {
                return $dir;
            }
        }
        if ($depth < 2) {
            foreach ($entries as $e) {
                if (!($e['file'] ?? true)) {
                    $found = $this->findManifestDir($server, $dir . '/' . $e['name'], $depth + 1);
                    if ($found) {
                        return $found;
                    }
                }
            }
        }

        return null;
    }
}
