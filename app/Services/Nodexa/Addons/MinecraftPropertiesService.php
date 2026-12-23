<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

/**
 * server.properties editor with a form for the common settings, the rest as
 * raw key/value rows, and the 64x64 server icon. Ports and the bind address
 * are locked: they must match the server's allocation.
 */
class MinecraftPropertiesService
{
    public const PATH = '/server.properties';
    public const ICON = '/server-icon.png';
    public const LOCKED = ['server-port', 'server-ip', 'query.port', 'rcon.port'];

    /** key => [label, type, options] */
    public const FIELDS = [
        'motd' => ['MOTD (beskrivelse i serverlisten)', 'motd', null],
        'max-players' => ['Maks. spillere', 'number', null],
        'difficulty' => ['Sværhedsgrad', 'select', ['peaceful' => 'Fredelig', 'easy' => 'Let', 'normal' => 'Normal', 'hard' => 'Svær']],
        'gamemode' => ['Spiltilstand', 'select', ['survival' => 'Survival', 'creative' => 'Creative', 'adventure' => 'Adventure', 'spectator' => 'Spectator']],
        'pvp' => ['PvP', 'bool', null],
        'hardcore' => ['Hardcore', 'bool', null],
        'white-list' => ['Whitelist', 'bool', null],
        'enforce-whitelist' => ['Smid spillere ud, der ikke er på whitelist', 'bool', null],
        'online-mode' => ['Online mode (kun ægte Minecraft-konti)', 'bool', null],
        'allow-flight' => ['Tillad flyvning', 'bool', null],
        'spawn-protection' => ['Spawn-beskyttelse (blokke)', 'number', null],
        'view-distance' => ['Sigtbarhed (chunks)', 'number', null],
        'simulation-distance' => ['Simuleringsafstand (chunks)', 'number', null],
        'level-name' => ['Verdensmappe', 'text', null],
        'level-seed' => ['Seed', 'text', null],
        'level-type' => ['Verdenstype', 'select', ['minecraft:normal' => 'Normal', 'minecraft:flat' => 'Flad', 'minecraft:large_biomes' => 'Store biomer', 'minecraft:amplified' => 'Amplified']],
        'allow-nether' => ['Nether', 'bool', null],
        'spawn-monsters' => ['Monstre', 'bool', null],
        'spawn-animals' => ['Dyr', 'bool', null],
        'enable-command-block' => ['Command blocks', 'bool', null],
        'resource-pack' => ['Resource pack (link)', 'text', null],
        'require-resource-pack' => ['Kræv resource pack', 'bool', null],
    ];

    public function __construct(private DaemonFileRepository $files)
    {
    }

    public function get(Server $server): array
    {
        $repo = $this->files->setServer($server);
        try {
            $content = $repo->getContent(self::PATH, 256 * 1024);
        } catch (\Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException $e) {
            if ($e->getStatusCode() !== 404) {
                throw $e;
            }
            throw new RuntimeException('server.properties findes ikke endnu. Start serveren én gang, så bliver den lavet.');
        }
        $values = self::parse($content);
        $icon = null;
        try {
            $png = $repo->getContent(self::ICON, 512 * 1024);
            $icon = 'data:image/png;base64,' . base64_encode($png);
        } catch (\Throwable) {
        }
        $fields = [];
        foreach (self::FIELDS as $key => [$label, $type, $options]) {
            $fields[] = ['key' => $key, 'label' => $label, 'type' => $type, 'options' => $options, 'value' => $values[$key] ?? null];
        }
        $other = [];
        foreach ($values as $key => $value) {
            if (!isset(self::FIELDS[$key])) {
                $other[] = ['key' => $key, 'value' => $value, 'locked' => in_array($key, self::LOCKED, true) || str_contains($key, 'password') || $key === 'rcon.password'];
            }
        }

        return ['fields' => $fields, 'other' => $other, 'icon' => $icon];
    }

    /** @param array<string, string> $values */
    public function save(Server $server, array $values): array
    {
        $repo = $this->files->setServer($server);
        $content = $repo->getContent(self::PATH, 256 * 1024);
        $current = self::parse($content);
        foreach ($values as $key => $value) {
            $key = (string) $key;
            if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/i', $key) || in_array($key, self::LOCKED, true) || str_contains($key, 'password')) {
                continue;
            }
            if (!array_key_exists($key, $current) && !isset(self::FIELDS[$key])) {
                continue;
            }
            $value = str_replace(["\r", "\n"], '', (string) $value);
            [, $type, $options] = self::FIELDS[$key] ?? [null, 'text', null];
            if ($type === 'bool' && !in_array($value, ['true', 'false'], true)) {
                throw new RuntimeException('Ugyldig værdi for ' . $key . '.');
            }
            if ($type === 'number' && !preg_match('/^\d{1,6}$/', $value)) {
                throw new RuntimeException(self::FIELDS[$key][0] . ' skal være et tal.');
            }
            if ($type === 'select' && !array_key_exists($value, $options) && $value !== ($current[$key] ?? null)) {
                throw new RuntimeException('Ugyldig værdi for ' . self::FIELDS[$key][0] . '.');
            }
            if ($key === 'motd' && mb_strlen($value) > 300) {
                throw new RuntimeException('MOTD er for lang.');
            }
            $content = self::set($content, $key, $value);
        }
        $repo->putContent(self::PATH, $content);

        return $this->get($server);
    }

    public function setIcon(Server $server, ?string $dataUrl): void
    {
        $repo = $this->files->setServer($server);
        if ($dataUrl === null || $dataUrl === '') {
            try {
                $repo->deleteFiles('/', ['server-icon.png']);
            } catch (\Throwable) {
            }

            return;
        }
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new RuntimeException('Ikonet skal være et PNG-billede.');
        }
        $png = base64_decode($m[1], true);
        $size = $png ? @getimagesizefromstring($png) : false;
        if (!$size || $size[2] !== IMAGETYPE_PNG || $size[0] !== 64 || $size[1] !== 64 || strlen($png) > 256 * 1024) {
            throw new RuntimeException('Ikonet skal være et PNG-billede på 64×64 pixels.');
        }
        $repo->putContent(self::ICON, $png);
    }

    /** @return array<string, string> */
    public static function parse(string $content): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $content) as $line) {
            if ($line === '' || $line[0] === '#' || $line[0] === '!' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $out[trim($key)] = self::unescape($value);
        }

        return $out;
    }

    public static function set(string $content, string $key, string $value): string
    {
        $line = $key . '=' . self::escape($value);
        $pattern = '/^' . preg_quote($key, '/') . '\s*=.*$/m';
        if (preg_match($pattern, $content)) {
            return preg_replace_callback($pattern, fn () => $line, $content, 1);
        }

        return rtrim($content, "\r\n") . "\n" . $line . "\n";
    }

    /** Java properties use \uXXXX for non-ASCII; Minecraft writes § as \u00A7. */
    private static function escape(string $value): string
    {
        $out = '';
        foreach (mb_str_split($value) as $ch) {
            $code = mb_ord($ch);
            $out .= match (true) {
                $ch === '\\' => '\\\\',
                $code > 126 && $code <= 0xFFFF => sprintf('\\u%04X', $code),
                default => $ch,
            };
        }

        return $out;
    }

    private static function unescape(string $value): string
    {
        $value = preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', fn ($m) => mb_chr(hexdec($m[1])), $value);

        return preg_replace('/\\\\(.)/', '$1', $value);
    }
}
