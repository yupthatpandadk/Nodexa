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
 * The Versionsskifter addon.
 *
 * Minecraft: downloads the server jar for Paper, Purpur, Fabric or Vanilla in
 * the chosen version over the current jar. Worlds, plugins and settings stay.
 * Rust: switches the framework (Vanilla, Oxide, Carbon) through the egg's
 * FRAMEWORK variable when it has one, otherwise installs Oxide or Carbon
 * over the server files.
 *
 * Download addresses are built here from fixed hosts, never taken from the
 * customer.
 */
class ServerVersionService
{
    public const MINECRAFT = ['paper' => 'Paper', 'purpur' => 'Purpur', 'fabric' => 'Fabric', 'vanilla' => 'Vanilla'];
    public const RUST = ['vanilla' => 'Vanilla', 'oxide' => 'Oxide (uMod)', 'carbon' => 'Carbon'];
    private const RUST_DOWNLOADS = [
        'oxide' => ['https://github.com/OxideMod/Oxide.Rust/releases/latest/download/Oxide.Rust-linux.zip', 'Oxide.Rust-linux.zip'],
        'carbon' => ['https://github.com/CarbonCommunity/Carbon/releases/download/production_build/Carbon.Linux.Release.tar.gz', 'Carbon.Linux.Release.tar.gz'],
    ];

    public function __construct(private DaemonFileRepository $files)
    {
    }

    public function game(Server $server): string
    {
        $egg = $server->egg()->with('nest')->first();
        if ($egg && AddonRegistry::eggMatches('minecraft-player-tools', $egg)) {
            return 'minecraft';
        }
        if ($egg && AddonRegistry::eggMatches('rust-plugin-manager', $egg)) {
            return 'rust';
        }

        return 'other';
    }

    public function overview(Server $server): array
    {
        $game = $this->game($server);
        if ($game === 'minecraft') {
            $jar = $this->jarName($server);
            $current = $this->variable($server, ['MINECRAFT_VERSION', 'MC_VERSION', 'VERSION']);

            return ['game' => 'minecraft', 'types' => self::MINECRAFT, 'jar' => $jar, 'current_type' => $this->guessType($server), 'current_version' => $current];
        }
        if ($game === 'rust') {
            $framework = $this->variable($server, ['FRAMEWORK']);

            return ['game' => 'rust', 'types' => self::RUST, 'current_type' => $framework ?: null, 'framework_variable' => $framework !== null];
        }

        return ['game' => 'other', 'types' => []];
    }

    /** @return list<string> newest first */
    public function versions(string $type): array
    {
        return Cache::remember('nodexa:versions:' . $type, now()->addHours(3), function () use ($type) {
            return match ($type) {
                'paper' => $this->paperVersions(),
                'purpur' => array_reverse((array) ($this->json('https://api.purpurmc.org/v2/purpur')['versions'] ?? [])),
                'fabric' => collect($this->json('https://meta.fabricmc.net/v2/versions/game'))->where('stable', true)->pluck('version')->values()->all(),
                'vanilla' => collect($this->json('https://piston-meta.mojang.com/mc/game/version_manifest_v2.json')['versions'] ?? [])->where('type', 'release')->pluck('id')->values()->all(),
                default => throw new RuntimeException('Ukendt servertype.'),
            };
        });
    }

    /** Install a Minecraft jar or a Rust framework. Returns a message for the customer. */
    public function install(Server $server, string $type, ?string $version): string
    {
        $game = $this->game($server);
        if ($game === 'minecraft') {
            if (!array_key_exists($type, self::MINECRAFT)) {
                throw new RuntimeException('Vælg Paper, Purpur, Fabric eller Vanilla.');
            }
            if (!$version || !in_array($version, $this->versions($type), true)) {
                throw new RuntimeException('Vælg en version fra listen.');
            }
            $url = $this->minecraftUrl($type, $version);
            $jar = $this->jarName($server);
            $this->files->setServer($server)->pull($url, '/', ['filename' => $jar, 'foreground' => true]);
            foreach (['MINECRAFT_VERSION', 'MC_VERSION'] as $env) {
                $this->setVariable($server, $env, $version);
            }

            return self::MINECRAFT[$type] . ' ' . $version . ' er hentet som ' . $jar . '. Genstart serveren.' . ($type === 'fabric' ? ' Plugins virker ikke på Fabric; brug mods.' : '');
        }
        if ($game === 'rust') {
            if (!array_key_exists($type, self::RUST)) {
                throw new RuntimeException('Vælg Vanilla, Oxide eller Carbon.');
            }
            if ($this->setVariable($server, 'FRAMEWORK', $type)) {
                return self::RUST[$type] . ' er valgt. Det installeres, næste gang serveren starter.';
            }
            if ($type === 'vanilla') {
                throw new RuntimeException('Serveren kan ikke skiftes tilbage til Vanilla her. Geninstallér den under Indstillinger.');
            }
            [$url, $file] = self::RUST_DOWNLOADS[$type];
            $repo = $this->files->setServer($server);
            $repo->pull($url, '/', ['filename' => $file, 'foreground' => true]);
            $repo->decompressFile('/', $file);
            $repo->deleteFiles('/', [$file]);

            return self::RUST[$type] . ' er installeret. Genstart serveren.';
        }
        throw new RuntimeException('Versionsskifteren understøtter Minecraft og Rust.');
    }

    public function jarName(Server $server): string
    {
        $jar = (string) ($this->variable($server, ['SERVER_JARFILE']) ?: 'server.jar');

        return preg_match('/^[A-Za-z0-9._-]{1,80}\.jar$/', $jar) ? $jar : 'server.jar';
    }

    private function guessType(Server $server): ?string
    {
        $haystack = mb_strtolower((string) $server->egg?->name . ' ' . $server->image . ' ' . $this->variable($server, ['SERVER_TYPE']));
        foreach (array_keys(self::MINECRAFT) as $type) {
            if (str_contains($haystack, $type)) {
                return $type;
            }
        }

        return null;
    }

    private function minecraftUrl(string $type, string $version): string
    {
        switch ($type) {
            case 'paper':
                try {
                    $build = $this->json('https://fill.papermc.io/v3/projects/paper/versions/' . rawurlencode($version) . '/builds/latest');
                    $url = (string) ($build['downloads']['server:default']['url'] ?? '');
                    if (str_starts_with($url, 'https://')) {
                        return $url;
                    }
                } catch (\Throwable) {
                }
                $builds = $this->json('https://api.papermc.io/v2/projects/paper/versions/' . rawurlencode($version) . '/builds')['builds'] ?? [];
                $last = end($builds);
                if (!$last) {
                    throw new RuntimeException('Paper har ingen build til ' . $version . '.');
                }

                return 'https://api.papermc.io/v2/projects/paper/versions/' . rawurlencode($version) . '/builds/' . (int) $last['build'] . '/downloads/' . rawurlencode($last['downloads']['application']['name']);
            case 'purpur':
                return 'https://api.purpurmc.org/v2/purpur/' . rawurlencode($version) . '/latest/download';
            case 'fabric':
                $loader = collect($this->json('https://meta.fabricmc.net/v2/versions/loader'))->firstWhere('stable', true)['version'] ?? null;
                $installer = collect($this->json('https://meta.fabricmc.net/v2/versions/installer'))->firstWhere('stable', true)['version'] ?? null;
                if (!$loader || !$installer) {
                    throw new RuntimeException('Fabric svarede ikke. Prøv igen.');
                }

                return 'https://meta.fabricmc.net/v2/versions/loader/' . rawurlencode($version) . '/' . rawurlencode($loader) . '/' . rawurlencode($installer) . '/server/jar';
            case 'vanilla':
                $entry = collect($this->json('https://piston-meta.mojang.com/mc/game/version_manifest_v2.json')['versions'] ?? [])->firstWhere('id', $version);
                $meta = $entry && str_starts_with((string) $entry['url'], 'https://piston-meta.mojang.com/') ? $this->json($entry['url']) : [];
                $url = (string) ($meta['downloads']['server']['url'] ?? '');
                if (!str_starts_with($url, 'https://piston-data.mojang.com/')) {
                    throw new RuntimeException('Mojang har ingen server til ' . $version . '.');
                }

                return $url;
        }
        throw new RuntimeException('Ukendt servertype.');
    }

    private function paperVersions(): array
    {
        try {
            $groups = (array) ($this->json('https://fill.papermc.io/v3/projects/paper')['versions'] ?? []);
            $list = collect($groups)->flatten()->filter(fn ($v) => is_string($v) && !preg_match('/pre|rc|snapshot/i', $v))->values()->all();
            if ($list !== []) {
                usort($list, fn ($a, $b) => version_compare($b, $a));

                return $list;
            }
        } catch (\Throwable) {
        }

        return array_reverse((array) ($this->json('https://api.papermc.io/v2/projects/paper')['versions'] ?? []));
    }

    protected function json(string $url): array
    {
        try {
            $response = Http::timeout(15)->acceptJson()->withHeaders(['User-Agent' => 'Nodexa/' . config('app.version') . ' (+' . config('app.url') . ')'])->get($url);
        } catch (\Throwable) {
            $response = null;
        }
        if (!$response || !$response->successful()) {
            throw new RuntimeException('Kunne ikke hente versioner (' . parse_url($url, PHP_URL_HOST) . '). Prøv igen.');
        }

        return (array) $response->json();
    }

    private function variable(Server $server, array $names): ?string
    {
        $row = DB::table('egg_variables as v')
            ->leftJoin('server_variables as s', fn ($j) => $j->on('s.variable_id', '=', 'v.id')->where('s.server_id', '=', $server->id))
            ->where('v.egg_id', $server->egg_id)->whereIn('v.env_variable', $names)
            ->first(['v.default_value', 's.variable_value']);
        if (!$row) {
            return null;
        }
        $value = $row->variable_value ?? $row->default_value;

        return $value === null ? '' : (string) $value;
    }

    public function setVariablePublic(Server $server, string $env, string $value): bool
    {
        return $this->setVariable($server, $env, $value);
    }

    public function variablePublic(Server $server, array $names): ?string
    {
        return $this->variable($server, $names);
    }

    /** Set a startup variable the customer may edit anyway. False when the egg has none. */
    private function setVariable(Server $server, string $env, string $value): bool
    {
        $variable = DB::table('egg_variables')->where('egg_id', $server->egg_id)->where('env_variable', $env)->where('user_editable', true)->first();
        if (!$variable) {
            return false;
        }
        DB::table('server_variables')->updateOrInsert(['server_id' => $server->id, 'variable_id' => $variable->id], ['variable_value' => $value, 'updated_at' => now()]);

        return true;
    }
}
