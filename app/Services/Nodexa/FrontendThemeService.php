<?php

namespace Pterodactyl\Services\Nodexa;

use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

/**
 * Public storefront design presets, separate from Nodexa's site-wide
 * seasonal/color palette and from the Pterodactyl React/Admin interfaces.
 *
 * No user-supplied HTML/CSS and no third-party template assets are loaded.
 * These are original Nodexa layouts inspired by familiar hosting styles.
 */
class FrontendThemeService
{
    private const SETTING_KEY = 'nodexa::frontend.theme';
    // Safety fallback when the saved value is unknown or settings cannot be read.
    private const DEFAULT_THEME = 'classic';
    // Used when no storefront design has been saved yet (new installs).
    public const FIRST_RUN_THEME = 'ember';

    private ?string $resolved = null;

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public static function presets(): array
    {
        return [
            'classic' => [
                'name' => 'Nodexa Original',
                'description' => 'Det nuværende Nodexa-design. Samme layout og udseende som før.',
                'subtitle' => 'Original · nuværende design',
                'accent' => '#3D8DFF',
                'secondary' => '#7657FF',
                'background' => '#050B14',
                'surface' => '#0B1828',
            ],
            'ember' => [
                'name' => 'Nodexa V3 (Ember)',
                'description' => 'Det nye standarddesign: næsten sort med orange accent, split-hero med panelpreview, spilvælger og kortbaseret katalog.',
                'subtitle' => 'V3 · sort og orange',
                'accent' => '#F97316',
                'secondary' => '#FB923C',
                'background' => '#09090B',
                'surface' => '#111114',
            ],
            'latch' => [
                'name' => 'Latch-stil',
                'description' => 'Mørk game-hostingforside med stor hero, lilla handlinger, spilvælger og produktafsnit.',
                'subtitle' => 'Dark gaming · lilla',
                'accent' => '#A855F7',
                'secondary' => '#7C3AED',
                'background' => '#08080B',
                'surface' => '#141419',
            ],
            'xlumia' => [
                'name' => 'Xlumia-stil',
                'description' => 'Selvstændigt premium-layout med flydende navigation, centreret hero, dashboard-preview og kortbaseret hostingkatalog.',
                'subtitle' => 'Premium · aurora',
                'accent' => '#A990FF',
                'secondary' => '#5BD9EA',
                'background' => '#090817',
                'surface' => '#17132B',
            ],
            'horizon' => [
                'name' => 'Horizon-stil',
                'description' => 'Selvstændigt virksomhedsdesign med statuslinje, struktureret navigation, todelt hero og katalog i tabelform.',
                'subtitle' => 'Klassisk hosting · moderne',
                'accent' => '#7EB7FF',
                'secondary' => '#5D8CF6',
                'background' => '#0A111B',
                'surface' => '#152334',
            ],
            'dinonode' => [
                'name' => 'DinoNode-stil',
                'description' => 'Gamingorienteret hostingdesign med spilnavigation, blå profil, spilvælger og forskellige pakkesektioner.',
                'subtitle' => 'Gaming · blå',
                'accent' => '#289BEE',
                'secondary' => '#5F6BF2',
                'background' => '#131426',
                'surface' => '#1B2035',
            ],
        ];
    }

    public function current(): string
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        try {
            $value = (string) $this->settings->get(self::SETTING_KEY, self::FIRST_RUN_THEME);
        } catch (\Throwable $exception) {
            report($exception);
            $value = self::DEFAULT_THEME;
        }

        return $this->resolved = array_key_exists($value, self::presets()) ? $value : self::DEFAULT_THEME;
    }

    public function save(string $theme): void
    {
        if (!array_key_exists($theme, self::presets())) {
            throw new \InvalidArgumentException('Unknown frontend design preset.');
        }

        $this->settings->set(self::SETTING_KEY, $theme);
        $this->resolved = $theme;
    }

    /**
     * Only the root admin can preview a different layout by query string.
     * Visitors never see a draft preview; they always see the published theme.
     */
    /**
     * Each non-classic frontend has its own Blade page composition.
     * Switching themes changes DOM structure, not just CSS variables.
     * Unknown and missing templates fall back safely to the original page.
     */
    public function template(string $page): string
    {
        $defaults = [
            'home' => 'store.index',
            'hosting' => 'store.hosting',
            'vps' => 'store.vps.index',
        ];

        if (!isset($defaults[$page])) {
            throw new \InvalidArgumentException('Unknown storefront page.');
        }

        try {
            $theme = $this->activeForRequest();
            if ($theme !== 'classic') {
                $candidate = 'store.frontend.' . $theme . '.' . $page;
                if (\Illuminate\Support\Facades\View::exists($candidate)) {
                    return $candidate;
                }
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $defaults[$page];
    }

    public function activeForRequest(): string
    {
        $preview = request()->query('frontend_theme_preview');

        // The regular storefront never needs to resolve the current auth
        // user just to determine its visual layout. Only a valid preview
        // request should touch the auth guard.
        if (!is_string($preview) || !array_key_exists($preview, self::presets())) {
            return $this->current();
        }

        try {
            $user = auth()->user();
            if ($user !== null && (bool) $user->root_admin) {
                return $preview;
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $this->current();
    }
}
