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

    public function test_custom_accent_overrides_palette(): void
    {
        $state = (new ThemeService($this->settings(['nodexa::theme.accent' => '#3b82f6'])))->current();

        $this->assertSame('#3B82F6', $state['accent']);
        $this->assertSame('#3B82F6', $state['colors']['accent']);
        $this->assertSame('#09090B', $state['colors']['bg']);
        $this->assertSame('#0B0B0D', $state['colors']['onAccent']);
    }

    public function test_dark_custom_accent_gets_white_text(): void
    {
        $state = (new ThemeService($this->settings(['nodexa::theme.accent' => '#1E3A8A'])))->current();

        $this->assertSame('#FFFFFF', $state['colors']['onAccent']);
    }

    public function test_invalid_custom_accent_is_ignored(): void
    {
        foreach (['red', '#fff', '#12345g', '#123456;}body{', ''] as $bad) {
            $state = (new ThemeService($this->settings(['nodexa::theme.accent' => $bad])))->current();
            $this->assertNull($state['accent'], $bad);
            $this->assertSame('#F97316', $state['colors']['accent'], $bad);
        }
    }

    public function test_seasonal_theme_keeps_its_own_accent(): void
    {
        $state = (new ThemeService($this->settings(['nodexa::theme.selected' => 'halloween', 'nodexa::theme.accent' => '#3B82F6'])))->current();

        $this->assertSame('#F18C35', $state['colors']['accent']);
    }

    public function test_save_rejects_invalid_accent(): void
    {
        $settings = $this->createMock(SettingsRepositoryInterface::class);
        $this->expectException(\InvalidArgumentException::class);
        (new ThemeService($settings))->save('ember', false, false, 'url(x)');
    }
}
