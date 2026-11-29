<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Services\Nodexa\ThemeService;

class ThemeServiceEmberTest extends TestCase
{
    private function settings(array $stored): SettingsRepositoryInterface
    {
        $settings = $this->createMock(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(
            fn (string $key, $default = null) => $stored[$key] ?? $default
        );

        return $settings;
    }

    public function test_ember_preset_exists_with_valid_colours(): void
    {
        $presets = ThemeService::presets();

        $this->assertArrayHasKey('ember', $presets);
        $this->assertArrayHasKey('classic', $presets);
        foreach (['accent', 'secondary', 'success', 'bg', 'surface', 'card', 'border', 'adminBg', 'adminCard', 'adminBorder'] as $key) {
            $this->assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', $presets['ember'][$key], $key);
        }
    }

    public function test_new_installation_uses_ember(): void
    {
        $state = (new ThemeService($this->settings([])))->current();

        $this->assertSame('ember', $state['selected']);
        $this->assertSame('ember', $state['active']);
        $this->assertSame('#F97316', $state['colors']['accent']);
    }

    public function test_saved_classic_choice_is_kept(): void
    {
        $state = (new ThemeService($this->settings(['nodexa::theme.selected' => 'classic'])))->current();

        $this->assertSame('classic', $state['active']);
    }

    public function test_unknown_saved_theme_falls_back_to_ember(): void
    {
        $state = (new ThemeService($this->settings(['nodexa::theme.selected' => '<script>'])))->current();

        $this->assertSame('ember', $state['active']);
    }
}
