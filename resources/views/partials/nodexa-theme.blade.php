@php
    $nodexaThemeState = app(\Pterodactyl\Services\Nodexa\ThemeService::class)->current();
    $nodexaThemeColors = $nodexaThemeState['colors'];
    $panelRgb = static fn (string $hex): array => sscanf($hex, '#%02x%02x%02x');
    $panelMix = static function (string $first, string $second, float $weight) use ($panelRgb): array {
        return array_map(
            static fn (int $a, int $b): int => (int) round($a + ($b - $a) * $weight),
            $panelRgb($first),
            $panelRgb($second),
        );
    };
@endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-themes.css') }}?v=3b">
<style>
:root {
    --blue: {{ $nodexaThemeColors['accent'] }};
    --purple: {{ $nodexaThemeColors['secondary'] }};
    --green: {{ $nodexaThemeColors['success'] }};
    --bg: {{ $nodexaThemeColors['bg'] }};
    --surface: {{ $nodexaThemeColors['surface'] }};
    --card: {{ $nodexaThemeColors['card'] }};
    --card2: {{ $nodexaThemeColors['card'] }};
    --line: {{ $nodexaThemeColors['border'] }};
    --line2: {{ $nodexaThemeColors['adminBorder'] }};
    --nx-bg: {{ $nodexaThemeColors['adminBg'] }};
    --nx-panel: {{ $nodexaThemeColors['adminCard'] }};
    --nx-panel2: {{ $nodexaThemeColors['card'] }};
    --nx-border: {{ $nodexaThemeColors['adminBorder'] }};
    --nx-accent: {{ $nodexaThemeColors['accent'] }};
    --nx-accent2: {{ $nodexaThemeColors['success'] }};
    --nodexa-theme-accent: {{ $nodexaThemeColors['accent'] }};
    --nodexa-theme-secondary: {{ $nodexaThemeColors['secondary'] }};
    --nx-on-accent: {{ $nodexaThemeColors['onAccent'] ?? '#0B0B0D' }};
    @if($nodexaThemeState['active'] !== 'classic')
    --nodexa-panel-bg: {{ $nodexaThemeColors['bg'] }};
    --nodexa-panel-surface: {{ $nodexaThemeColors['surface'] }};
    --nodexa-panel-card: {{ $nodexaThemeColors['card'] }};
    --nodexa-panel-border: {{ $nodexaThemeColors['border'] }};
    --nodexa-panel-accent: {{ $nodexaThemeColors['accent'] }};
    --nodexa-panel-secondary: {{ $nodexaThemeColors['secondary'] }};
    --nodexa-react-neutral-50: 250 250 250;
    --nodexa-react-neutral-100: 240 240 244;
    --nodexa-react-neutral-200: 222 222 228;
    --nodexa-react-neutral-300: 182 182 192;
    --nodexa-react-neutral-400: 161 161 170;
    --nodexa-react-neutral-500: {{ implode(' ', $panelMix($nodexaThemeColors['border'], '#a1a1aa', .28)) }};
    --nodexa-react-neutral-600: {{ implode(' ', $panelMix($nodexaThemeColors['card'], $nodexaThemeColors['border'], .7)) }};
    --nodexa-react-neutral-700: {{ implode(' ', $panelRgb($nodexaThemeColors['card'])) }};
    --nodexa-react-neutral-800: {{ implode(' ', $panelRgb($nodexaThemeColors['surface'])) }};
    --nodexa-react-neutral-900: {{ implode(' ', $panelRgb($nodexaThemeColors['bg'])) }};
    --nodexa-react-accent: {{ implode(' ', $panelRgb($nodexaThemeColors['accent'])) }};
    --nodexa-react-accent-soft: {{ implode(' ', $panelMix($nodexaThemeColors['accent'], '#ffffff', .32)) }};
    --nodexa-react-accent-hover: {{ implode(' ', $panelMix($nodexaThemeColors['accent'], $nodexaThemeColors['onAccent'] === '#FFFFFF' ? '#000000' : '#ffffff', .12)) }};
    --nodexa-react-accent-dark: {{ implode(' ', $panelMix($nodexaThemeColors['accent'], $nodexaThemeColors['bg'], .2)) }};
    --nodexa-react-on-accent: {{ implode(' ', $panelRgb($nodexaThemeColors['onAccent'] ?? '#0B0B0D')) }};
    @endif
}
</style>
<script>
    document.documentElement.setAttribute('data-nodexa-theme', @json($nodexaThemeState['active']));
    document.documentElement.setAttribute('data-nodexa-site-managed', @json($nodexaThemeState['active'] !== 'classic' ? '1' : '0'));
    document.documentElement.setAttribute('data-nodexa-snowfall', @json($nodexaThemeState['snowfall'] ? 'on' : 'off'));
</script>
