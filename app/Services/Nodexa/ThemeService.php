<?php

namespace Pterodactyl\Services\Nodexa;

use Carbon\Carbon;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

/**
 * Global Nodexa website theme settings.
 *
 * Only hard-coded palette values are rendered into CSS. The database stores
 * a preset ID and, optionally, one custom accent colour that must be a
 * strict #RRGGBB hex value; never arbitrary CSS or user-provided markup.
 */
class ThemeService
{
    private const PREFIX = 'nodexa::theme.';
    public const DEFAULT_THEME = 'ember';
    public const SEASONAL = ['halloween', 'christmas'];

    private ?array $resolved = null;

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public static function presets(): array
    {
        return [
            'classic' => ['name' => 'Nodexa Classic', 'description' => 'Det originale mørke blå/violette design.', 'accent' => '#3D8DFF', 'secondary' => '#7657FF', 'success' => '#47D99C', 'bg' => '#050B14', 'surface' => '#081321', 'card' => '#0B1828', 'border' => '#172B43', 'adminBg' => '#080D18', 'adminCard' => '#101827', 'adminBorder' => '#22304A'],
            'ember' => ['name' => 'Ember (V3)', 'description' => 'Det nye standarddesign: næsten sort med orange accent.', 'accent' => '#F97316', 'secondary' => '#FB923C', 'success' => '#4ADE80', 'bg' => '#09090B', 'surface' => '#0C0C0F', 'card' => '#111114', 'border' => '#23232A', 'adminBg' => '#09090B', 'adminCard' => '#111114', 'adminBorder' => '#27272F'],
            'midnight' => ['name' => 'Midnight', 'description' => 'Dyb navy med kølig blå accent.', 'accent' => '#599BFF', 'secondary' => '#8692E9', 'success' => '#51CEA9', 'bg' => '#070D1B', 'surface' => '#0C1627', 'card' => '#101D31', 'border' => '#253651', 'adminBg' => '#090F1C', 'adminCard' => '#132035', 'adminBorder' => '#2C3B55'],
            'violet' => ['name' => 'Violet', 'description' => 'Lilla og indigo med rolige kontraster.', 'accent' => '#9A77FF', 'secondary' => '#6278FF', 'success' => '#55D9A9', 'bg' => '#0B0918', 'surface' => '#141028', 'card' => '#1A1532', 'border' => '#372C59', 'adminBg' => '#0E0B1C', 'adminCard' => '#1D1732', 'adminBorder' => '#382D54'],
            'emerald' => ['name' => 'Emerald', 'description' => 'Grønne og turkise detaljer.', 'accent' => '#31C79A', 'secondary' => '#40AFAE', 'success' => '#67D7AC', 'bg' => '#061310', 'surface' => '#0B211B', 'card' => '#102B22', 'border' => '#235041', 'adminBg' => '#071610', 'adminCard' => '#10271F', 'adminBorder' => '#285244'],
            'rose' => ['name' => 'Rose', 'description' => 'Dæmpet pink og rosatoner.', 'accent' => '#E86EA8', 'secondary' => '#AF78E5', 'success' => '#53C9A7', 'bg' => '#150B17', 'surface' => '#241327', 'card' => '#2B192E', 'border' => '#55324E', 'adminBg' => '#160D1B', 'adminCard' => '#29172E', 'adminBorder' => '#563351'],
            'sunset' => ['name' => 'Sunset', 'description' => 'Varm orange med koral og guld.', 'accent' => '#F2A354', 'secondary' => '#EF6D78', 'success' => '#7AD9A9', 'bg' => '#16100E', 'surface' => '#261914', 'card' => '#302019', 'border' => '#5C3B30', 'adminBg' => '#19110F', 'adminCard' => '#2F211A', 'adminBorder' => '#624237'],
            'red' => ['name' => 'Crimson', 'description' => 'Mørkerød og diskret rød accent.', 'accent' => '#E75E6A', 'secondary' => '#CF8499', 'success' => '#50CFA4', 'bg' => '#130B10', 'surface' => '#23131B', 'card' => '#2A1821', 'border' => '#523141', 'adminBg' => '#170D12', 'adminCard' => '#291A22', 'adminBorder' => '#583441'],
            'halloween' => ['name' => 'Halloween', 'description' => 'Græskarorange, dyb lilla og diskrete dekorationer.', 'accent' => '#F18C35', 'secondary' => '#A96BF5', 'success' => '#DBB26B', 'bg' => '#100B15', 'surface' => '#1C1124', 'card' => '#25182C', 'border' => '#483052', 'adminBg' => '#120D18', 'adminCard' => '#27182E', 'adminBorder' => '#52345A'],
            'christmas' => ['name' => 'Jul', 'description' => 'Julerød, gran-grøn og blid sne.', 'accent' => '#DE5D65', 'secondary' => '#35B98A', 'success' => '#65C99B', 'bg' => '#07140F', 'surface' => '#0E211B', 'card' => '#142C22', 'border' => '#305244', 'adminBg' => '#091710', 'adminCard' => '#142A20', 'adminBorder' => '#365445'],
        ];
    }

    public function current(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $presets = self::presets();
        $selected = self::DEFAULT_THEME;
        $automatic = false;
        $snowfall = false;
        $accent = null;

        try {
            $accent = self::normalizeAccent($this->settings->get(self::PREFIX . 'accent', ''));
            $selected = (string) $this->settings->get(self::PREFIX . 'selected', self::DEFAULT_THEME);
            $automatic = filter_var($this->settings->get(self::PREFIX . 'automatic', '0'), FILTER_VALIDATE_BOOLEAN);
            $snowfall = filter_var($this->settings->get(self::PREFIX . 'snowfall', '0'), FILTER_VALIDATE_BOOLEAN);
        } catch (\Throwable $exception) {
            // Do not break the public website during installation or DB recovery.
            report($exception);
        }

        if (!array_key_exists($selected, $presets)) {
            $selected = self::DEFAULT_THEME;
        }

        $active = $selected;
        if ($automatic) {
            $today = Carbon::now(config('app.timezone', 'Europe/Copenhagen'));
            if ($today->month === 10) {
                $active = 'halloween';
            } elseif ($today->month === 12) {
                $active = 'christmas';
            }
        }

        $colors = $presets[$active];
        // A custom accent recolours the chosen palette; seasonal themes keep their own colours.
        if ($accent !== null && !in_array($active, self::SEASONAL, true)) {
            $colors = self::withAccent($colors, $accent);
        }
        $colors['onAccent'] = self::onColor($colors['accent']);

        return $this->resolved = [
            'selected' => $selected,
            'active' => $active,
            'automatic' => $automatic,
            'snowfall' => $snowfall,
            'accent' => $accent,
            'colors' => $colors,
        ];
    }

    public function save(string $selected, bool $automatic, bool $snowfall, ?string $accent = null): void
    {
        if (!array_key_exists($selected, self::presets())) {
            throw new \InvalidArgumentException('Unknown theme preset.');
        }

        $accent = $accent === null || $accent === '' ? '' : self::normalizeAccent($accent);
        if ($accent === null) {
            throw new \InvalidArgumentException('Invalid accent colour.');
        }
        $this->settings->set(self::PREFIX . 'accent', $accent);

        $this->settings->set(self::PREFIX . 'selected', $selected);
        $this->settings->set(self::PREFIX . 'automatic', $automatic ? '1' : '0');
        $this->settings->set(self::PREFIX . 'snowfall', $snowfall ? '1' : '0');
        $this->resolved = null;
    }

    /** Returns an upper-case #RRGGBB value, or null when the input is not a strict hex colour. */
    public static function normalizeAccent(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return null;
        }

        return strtoupper($value);
    }

    /** Applies a custom accent: secondary becomes a lighter tint of it. */
    public static function withAccent(array $colors, string $accent): array
    {
        $colors['accent'] = $accent;
        $colors['secondary'] = self::mix($accent, '#FFFFFF', 0.25);

        return $colors;
    }

    /** Dark text on light accents, white text on dark accents (WCAG relative luminance). */
    public static function onColor(string $hex): string
    {
        [$r, $g, $b] = array_map(function ($c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));
        $luminance = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;

        // Contrast vs. white (1.05/(L+0.05)) beats contrast vs. near-black once L is low.
        return $luminance > 0.18 ? '#0B0B0D' : '#FFFFFF';
    }

    private static function mix(string $a, string $b, float $weight): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);

        return sprintf('#%02X%02X%02X', ...array_map(fn ($i) => (int) round($x[$i] * (1 - $weight) + $y[$i] * $weight), [0, 1, 2]));
    }

    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }
}
