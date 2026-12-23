<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Addon;
use Pterodactyl\Models\Server;
use Illuminate\Support\Collection;

/**
 * Every server addon in Admin → Addon Manager.
 *
 * Each addon is a tab in the server panel. It shows only on servers whose
 * egg is ticked for it. New addons start ticked for the eggs of their game
 * (matched on the nest and egg name), so they work right after an update.
 */
final class AddonRegistry
{
    public const GAMES = [
        'minecraft' => ['label' => 'Minecraft', 'keywords' => ['minecraft', 'paper', 'purpur', 'spigot', 'bukkit', 'folia', 'fabric', 'forge', 'neoforge', 'quilt', 'velocity', 'bungee', 'waterfall', 'vanilla']],
        'minecraft-java' => ['label' => 'Minecraft', 'keywords' => ['minecraft', 'paper', 'purpur', 'spigot', 'bukkit', 'folia', 'fabric', 'forge', 'neoforge', 'quilt', 'vanilla'], 'exclude' => ['bedrock', 'velocity', 'bungee', 'waterfall', 'pocketmine', 'nukkit']],
        'rust' => ['label' => 'Rust', 'keywords' => ['rust'], 'exclude' => ['rustdesk']],
        'fivem' => ['label' => 'FiveM', 'keywords' => ['fivem', 'five m', 'fxserver', 'gta']],
        'all' => ['label' => 'Alle spil', 'keywords' => []],
    ];

    public const DEFINITIONS = [
        'minecraft-plugin-manager' => [
            'title' => 'Minecraft Plugin Manager', 'category' => 'Plugin Manager', 'game' => 'minecraft', 'route' => '/plugins', 'auto' => false,
            'description' => 'Installer og administrer Minecraft plugins direkte fra Modrinth.',
            'compatible_versions' => 'Paper, Purpur, Spigot, Folia, Bukkit', 'provider' => 'Modrinth',
            'download_url' => 'https://modrinth.com', 'install_path' => '/plugins/',
            'icon' => 'fa-puzzle-piece', 'color' => '#9b7cff', 'background' => 'rgba(124,58,237,.16)', 'tab' => 'Plugins',
        ],
        'minecraft-mod-manager' => [
            'title' => 'Minecraft Mod Manager', 'category' => 'Mod Manager', 'game' => 'minecraft', 'route' => '/mods', 'auto' => false,
            'description' => 'Mods fra Modrinth med automatisk Forge, NeoForge, Fabric og Quilt filtrering.',
            'compatible_versions' => 'Forge, NeoForge, Fabric, Quilt', 'provider' => 'Modrinth',
            'download_url' => 'https://modrinth.com', 'install_path' => '/mods/',
            'icon' => 'fa-cubes', 'color' => '#22d3ee', 'background' => 'rgba(6,182,212,.14)', 'tab' => 'Mods',
        ],
        'minecraft-player-list' => [
            'title' => 'Minecraft Player List', 'category' => 'Player List', 'game' => 'minecraft', 'route' => '/players', 'auto' => true,
            'description' => 'Vis online spillere, player count og max slots live direkte fra Minecraft-serveren.',
            'compatible_versions' => 'Java Edition & Bedrock console-compatible servers', 'provider' => 'Nodexa / Wings',
            'download_url' => 'internal://nodexa/wings', 'install_path' => '/',
            'icon' => 'fa-users', 'color' => '#34d399', 'background' => 'rgba(16,185,129,.14)', 'tab' => 'Player List',
        ],
        'minecraft-server-chat' => [
            'title' => 'MC Server Chat', 'category' => 'Server Chat', 'game' => 'minecraft', 'route' => '/chat', 'auto' => true,
            'description' => 'Live Minecraft-chat i Nodexa med join/leave events og mulighed for at sende beskeder til spillerne.',
            'compatible_versions' => 'Java Edition & console-compatible Minecraft servers', 'provider' => 'Nodexa / Wings',
            'download_url' => 'internal://nodexa/wings', 'install_path' => '/',
            'icon' => 'fa-comments', 'color' => '#60a5fa', 'background' => 'rgba(59,130,246,.14)', 'tab' => 'Server Chat',
        ],
        'subdomains' => [
            'title' => 'Subdomæner', 'category' => 'Netværk', 'game' => 'all', 'route' => '/subdomain', 'auto' => true,
            'description' => 'Kunden vælger et navn som survival.nordicnode.org. Panelet opretter DNS-posterne hos Cloudflare, også SRV til Minecraft.',
            'compatible_versions' => 'Alle spil. Kræver Cloudflare.', 'provider' => 'Cloudflare',
            'download_url' => 'https://api.cloudflare.com', 'install_path' => '/',
            'icon' => 'fa-globe', 'color' => '#f59e0b', 'background' => 'rgba(245,158,11,.14)', 'tab' => 'Subdomæne',
        ],
        'version-switcher' => [
            'title' => 'Versionsskifter', 'category' => 'Versioner', 'game' => 'all', 'route' => '/versions', 'auto' => true, 'games' => ['minecraft-java', 'rust'],
            'description' => 'Skift Minecraft mellem Paper, Purpur, Fabric og Vanilla og vælg version, eller installer Oxide eller Carbon på Rust. Verdenen beholdes.',
            'compatible_versions' => 'Minecraft Java, Rust', 'provider' => 'PaperMC, Purpur, Fabric, Mojang, uMod, Carbon',
            'download_url' => 'https://api.papermc.io', 'install_path' => '/',
            'icon' => 'fa-code-fork', 'color' => '#a78bfa', 'background' => 'rgba(167,139,250,.14)', 'tab' => 'Versioner',
        ],
        'scheduled-restarts' => [
            'title' => 'Planlagte genstarter', 'category' => 'Drift', 'game' => 'all', 'route' => '/restarts', 'auto' => true,
            'description' => 'Genstart serveren hver dag på et fast tidspunkt med nedtælling i spillets chat.',
            'compatible_versions' => 'Alle spil med en konsol', 'provider' => 'Nodexa / Schedules',
            'download_url' => 'internal://nodexa/schedules', 'install_path' => '/',
            'icon' => 'fa-clock-o', 'color' => '#38bdf8', 'background' => 'rgba(56,189,248,.14)', 'tab' => 'Genstarter',
        ],
        'fivem-resource-manager' => [
            'title' => 'FiveM Resource Manager', 'category' => 'Resources', 'game' => 'fivem', 'route' => '/resource-manager', 'auto' => true,
            'description' => 'Installer og opdater resources fra GitHub, slå dem til og fra i server.cfg og se, når en er forældet.',
            'compatible_versions' => 'FXServer', 'provider' => 'GitHub',
            'download_url' => 'https://github.com', 'install_path' => '/resources/[nodexa]/',
            'icon' => 'fa-archive', 'color' => '#fb923c', 'background' => 'rgba(251,146,60,.14)', 'tab' => 'Resource Manager',
        ],
        'fivem-server-cfg' => [
            'title' => 'server.cfg-editor', 'category' => 'Konfiguration', 'game' => 'fivem', 'route' => '/server-cfg', 'auto' => true,
            'description' => 'Licensnøgle, pladser, OneSync, navn og tags i en formular, med tjek for typiske fejl.',
            'compatible_versions' => 'FXServer', 'provider' => 'Nodexa',
            'download_url' => 'internal://nodexa/files', 'install_path' => '/server.cfg',
            'icon' => 'fa-sliders', 'color' => '#f472b6', 'background' => 'rgba(244,114,182,.14)', 'tab' => 'server.cfg',
        ],
        'minecraft-player-tools' => [
            'title' => 'Spillerværktøjer', 'category' => 'Spillere', 'game' => 'minecraft-java', 'route' => '/player-tools', 'auto' => true,
            'description' => 'Whitelist, operatører og bans med knapper i stedet for kommandoer.',
            'compatible_versions' => 'Minecraft Java', 'provider' => 'Nodexa / Wings',
            'download_url' => 'internal://nodexa/wings', 'install_path' => '/',
            'icon' => 'fa-user-plus', 'color' => '#4ade80', 'background' => 'rgba(74,222,128,.14)', 'tab' => 'Spillerværktøjer',
        ],
        'minecraft-geyser' => [
            'title' => 'Geyser + Floodgate', 'category' => 'Crossplay', 'game' => 'minecraft-java', 'route' => '/geyser', 'auto' => true,
            'description' => 'Ét klik, så Bedrock-spillere (mobil og konsol) kan spille på Java-serveren.',
            'compatible_versions' => 'Paper, Purpur, Spigot, Fabric, Velocity, BungeeCord', 'provider' => 'GeyserMC',
            'download_url' => 'https://download.geysermc.org', 'install_path' => '/plugins/',
            'icon' => 'fa-mobile', 'color' => '#2dd4bf', 'background' => 'rgba(45,212,191,.14)', 'tab' => 'Geyser',
        ],
        'minecraft-worlds' => [
            'title' => 'Verdensstyring', 'category' => 'Verdener', 'game' => 'minecraft-java', 'route' => '/worlds', 'auto' => true,
            'description' => 'Se verdener, skift aktiv verden, nulstil Nether og End, og hent en verden som zip.',
            'compatible_versions' => 'Minecraft Java', 'provider' => 'Nodexa / Wings',
            'download_url' => 'internal://nodexa/files', 'install_path' => '/',
            'icon' => 'fa-map', 'color' => '#86efac', 'background' => 'rgba(134,239,172,.14)', 'tab' => 'Verdener',
        ],
        'rust-plugin-manager' => [
            'title' => 'Rust Plugin Manager', 'category' => 'Plugin Manager', 'game' => 'rust', 'route' => '/rust-plugins', 'auto' => true,
            'description' => 'Søg og installer Oxide/uMod-plugins direkte fra uMod, og fjern dem igen.',
            'compatible_versions' => 'Rust med Oxide eller Carbon', 'provider' => 'uMod',
            'download_url' => 'https://umod.org', 'install_path' => '/oxide/plugins/',
            'icon' => 'fa-plug', 'color' => '#ef4444', 'background' => 'rgba(239,68,68,.14)', 'tab' => 'Plugins',
        ],
        'minecraft-modpacks' => [
            'title' => 'Modpacks', 'category' => 'Modpacks', 'game' => 'minecraft-java', 'route' => '/modpacks', 'auto' => true,
            'description' => 'Installer en hel modpack fra Modrinth med ét klik, med den rigtige Fabric-version.',
            'compatible_versions' => 'Minecraft Java (Fabric og Quilt fuldt, Forge og NeoForge filer)', 'provider' => 'Modrinth',
            'download_url' => 'https://modrinth.com', 'install_path' => '/mods/',
            'icon' => 'fa-dropbox', 'color' => '#1bd96a', 'background' => 'rgba(27,217,106,.14)', 'tab' => 'Modpacks',
        ],
        'fivem-script-store' => [
            'title' => 'Script Store', 'category' => 'Butik', 'game' => 'fivem', 'route' => '/scripts', 'auto' => true,
            'description' => 'Dine egne FiveM-scripts: kunder installerer dem, de har købt, direkte på serveren og får opdateringer.',
            'compatible_versions' => 'FXServer', 'provider' => 'Nodexa',
            'download_url' => 'internal://nodexa/scripts', 'install_path' => '/resources/[scripts]/',
            'icon' => 'fa-shopping-bag', 'color' => '#c084fc', 'background' => 'rgba(192,132,252,.14)', 'tab' => 'Scripts',
        ],
        'discord-alerts' => [
            'title' => 'Discord-advarsler', 'category' => 'Drift', 'game' => 'all', 'route' => '/alerts', 'auto' => true,
            'description' => 'Besked i kundens Discord, når serveren crasher, går ned, kommer op igen eller er ved at løbe tør for RAM.',
            'compatible_versions' => 'Alle spil', 'provider' => 'Discord',
            'download_url' => 'internal://nodexa/alerts', 'install_path' => '/',
            'icon' => 'fa-bell', 'color' => '#818cf8', 'background' => 'rgba(129,140,248,.14)', 'tab' => 'Advarsler',
        ],
        'fivem-database' => [
            'title' => 'Database til FiveM', 'category' => 'Database', 'game' => 'fivem', 'route' => '/fivem-database', 'auto' => true,
            'description' => 'Ét klik laver en database og skriver mysql_connection_string til oxmysql i server.cfg.',
            'compatible_versions' => 'FXServer med oxmysql eller mysql-async', 'provider' => 'Nodexa',
            'download_url' => 'internal://nodexa/databases', 'install_path' => '/server.cfg',
            'icon' => 'fa-database', 'color' => '#fbbf24', 'background' => 'rgba(251,191,36,.14)', 'tab' => 'Database',
        ],
        'minecraft-properties' => [
            'title' => 'Serverindstillinger', 'category' => 'Konfiguration', 'game' => 'minecraft-java', 'route' => '/properties', 'auto' => true,
            'description' => 'server.properties som formular: sværhedsgrad, spiltilstand, PvP, pladser og MOTD med farver, og upload af serverikon.',
            'compatible_versions' => 'Minecraft Java', 'provider' => 'Nodexa',
            'download_url' => 'internal://nodexa/files', 'install_path' => '/server.properties',
            'icon' => 'fa-sliders', 'color' => '#a3e635', 'background' => 'rgba(163,230,53,.14)', 'tab' => 'Indstillinger',
        ],
        'rust-wipes' => [
            'title' => 'Wipe-planlægger', 'category' => 'Drift', 'game' => 'rust', 'route' => '/wipes', 'auto' => true,
            'description' => 'Planlagte map- og blueprint-wipes med nyt seed, også force wipe den første torsdag.',
            'compatible_versions' => 'Rust', 'provider' => 'Nodexa',
            'download_url' => 'internal://nodexa/wipes', 'install_path' => '/server/',
            'icon' => 'fa-eraser', 'color' => '#f87171', 'background' => 'rgba(248,113,113,.14)', 'tab' => 'Wipes',
        ],
        'fivem-artifacts' => [
            'title' => 'FXServer-opdatering', 'category' => 'Versioner', 'game' => 'fivem', 'route' => '/artifacts', 'auto' => true,
            'description' => 'Se FXServer-versionen og opdatér til anbefalet eller nyeste build med ét klik.',
            'compatible_versions' => 'FXServer (Linux)', 'provider' => 'Cfx.re',
            'download_url' => 'https://runtime.fivem.net', 'install_path' => '/alpine/',
            'icon' => 'fa-refresh', 'color' => '#fb7185', 'background' => 'rgba(251,113,133,.14)', 'tab' => 'FXServer',
        ],
        'minecraft-map-voice' => [
            'title' => 'Kort og stemmechat', 'category' => 'Plugins', 'game' => 'minecraft-java', 'route' => '/map-voice', 'auto' => true,
            'description' => 'BlueMap (3D-kort i browseren) og Simple Voice Chat med ét klik, inklusive den ekstra port.',
            'compatible_versions' => 'Paper, Purpur, Spigot, Fabric', 'provider' => 'Modrinth',
            'download_url' => 'https://modrinth.com', 'install_path' => '/plugins/',
            'icon' => 'fa-map-o', 'color' => '#38bdf8', 'background' => 'rgba(56,189,248,.14)', 'tab' => 'Kort og stemme',
        ],
        'log-share' => [
            'title' => 'Del log', 'category' => 'Support', 'game' => 'all', 'route' => '/log-share', 'auto' => true,
            'description' => 'Upload serverens log til mclo.gs og få et link, kunden kan sende til support. IP-adresser skjules.',
            'compatible_versions' => 'Alle spil med en logfil', 'provider' => 'mclo.gs',
            'download_url' => 'https://mclo.gs', 'install_path' => '/logs/',
            'icon' => 'fa-share-alt', 'color' => '#94a3b8', 'background' => 'rgba(148,163,184,.14)', 'tab' => 'Del log',
        ],
        'daily-backups' => [
            'title' => 'Daglige backups', 'category' => 'Drift', 'game' => 'all', 'route' => '/auto-backups', 'auto' => true,
            'description' => 'Automatisk backup hver dag. De ældste slettes, når serverens backupgrænse er nået.',
            'compatible_versions' => 'Alle spil med backups', 'provider' => 'Nodexa / Schedules',
            'download_url' => 'internal://nodexa/schedules', 'install_path' => '/',
            'icon' => 'fa-archive', 'color' => '#2dd4bf', 'background' => 'rgba(45,212,191,.14)', 'tab' => 'Auto-backup',
        ],
    ];

    public static function definition(string $key): ?array
    {
        return self::DEFINITIONS[$key] ?? null;
    }

    public static function gameLabel(string $key): string
    {
        $d = self::DEFINITIONS[$key] ?? [];
        $games = $d['games'] ?? [$d['game'] ?? 'all'];

        return implode(', ', array_unique(array_map(fn ($g) => self::GAMES[$g]['label'] ?? $g, $games)));
    }

    /** Does an egg belong to one of the addon's games? */
    public static function eggMatches(string $key, Egg $egg): bool
    {
        $d = self::DEFINITIONS[$key];
        $haystack = mb_strtolower(trim((string) optional($egg->nest)->name . ' ' . $egg->name));
        foreach ($d['games'] ?? [$d['game']] as $game) {
            if ($game === 'all') {
                return true;
            }
            $g = self::GAMES[$game];
            $hit = collect($g['keywords'])->contains(fn ($k) => str_contains($haystack, $k));
            $excluded = collect($g['exclude'] ?? [])->contains(fn ($k) => str_contains($haystack, $k));
            if ($hit && !$excluded) {
                return true;
            }
        }

        return false;
    }

    /**
     * Load (and create on first use) every addon row.
     *
     * @return Collection<string, Addon>
     */
    public static function all(?Collection $eggs = null): Collection
    {
        $rows = Addon::query()->get()->keyBy('name');
        $missing = array_diff(array_keys(self::DEFINITIONS), $rows->keys()->all());
        if ($missing !== []) {
            $eggs = $eggs ?? Egg::query()->with('nest')->get();
            foreach ($missing as $key) {
                $d = self::DEFINITIONS[$key];
                $ids = $d['auto'] ? $eggs->filter(fn (Egg $egg) => self::eggMatches($key, $egg))->pluck('id')->implode(',') : '';
                $rows[$key] = Addon::query()->create([
                    'name' => $key,
                    'game' => self::gameLabel($key),
                    'category' => $d['category'],
                    'description' => $d['description'],
                    'version' => '1.0',
                    'compatible_versions' => $d['compatible_versions'],
                    'download_url' => $d['download_url'],
                    'install_path' => $d['install_path'],
                    'egg_ids' => $ids ?: null,
                    'enabled' => true,
                ]);
            }
        }

        return collect(self::DEFINITIONS)->map(fn ($d, $key) => $rows[$key]);
    }

    /** @return array<string, bool> addon key => shown on this server */
    public static function enabledFor(Server $server): array
    {
        try {
            $rows = self::all();
        } catch (\Throwable) {
            return array_fill_keys(array_keys(self::DEFINITIONS), false);
        }

        return $rows->map(function (Addon $addon) use ($server) {
            if (!$addon->enabled || !$addon->egg_ids) {
                return false;
            }

            return in_array((int) $server->egg_id, array_map('intval', explode(',', $addon->egg_ids)), true);
        })->all();
    }

    public static function assertEnabled(Server $server, string $key): void
    {
        if (!(self::enabledFor($server)[$key] ?? false)) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Denne funktion er ikke slået til for serveren.');
        }
    }
}
