<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Services\Nodexa\NavigationService;

class NavigationServiceTest extends TestCase
{
    private function service(?string $stored): NavigationService
    {
        $settings = $this->createMock(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturn($stored);

        return new NavigationService($settings);
    }

    public function test_defaults_are_used_when_nothing_is_saved_and_platform_is_gone(): void
    {
        $items = $this->service(null)->all();

        $this->assertSame(NavigationService::defaults(), $items);
        $this->assertNotContains('/features', array_column($items, 'url'));
    }

    public function test_only_safe_urls_are_accepted(): void
    {
        foreach (['/hosting', '/docs#sftp', '#faq', 'https://discord.gg/abc', 'http://example.com/x'] as $url) {
            $this->assertTrue(NavigationService::isSafeUrl($url), $url);
        }
        foreach (['javascript:alert(1)', 'JavaScript:alert(1)', 'data:text/html,x', '//evil.com', '/\\evil.com', 'ftp://x.dk', 'https://', '/a b', '/"x', ''] as $url) {
            $this->assertFalse(NavigationService::isSafeUrl($url), $url);
        }
    }

    public function test_sanitize_drops_bad_rows_strips_html_and_limits_count(): void
    {
        $rows = [
            ['label' => '<b>Discord</b>', 'url' => 'https://discord.gg/x', 'new_tab' => '1', 'enabled' => '1'],
            ['label' => 'Bad', 'url' => 'javascript:alert(1)', 'enabled' => '1'],
            ['label' => '', 'url' => '/hosting', 'enabled' => '1'],
            ['label' => 'Skjult', 'url' => '/vps', 'enabled' => '0'],
        ];
        $clean = NavigationService::sanitize($rows);

        $this->assertCount(2, $clean);
        $this->assertSame('Discord', $clean[0]['label']);
        $this->assertTrue($clean[0]['new_tab']);
        $this->assertFalse($clean[1]['enabled']);

        $many = array_fill(0, 30, ['label' => 'X', 'url' => '/x', 'enabled' => '1']);
        $this->assertCount(NavigationService::MAX_ITEMS, NavigationService::sanitize($many));
    }

    public function test_visible_hides_disabled_items(): void
    {
        $stored = json_encode([
            ['label' => 'A', 'url' => '/a', 'new_tab' => false, 'enabled' => true],
            ['label' => 'B', 'url' => '/b', 'new_tab' => false, 'enabled' => false],
        ]);

        $this->assertSame(['A'], array_column($this->service($stored)->visible(), 'label'));
    }

    public function test_active_link_matching(): void
    {
        $item = ['label' => 'Docs', 'url' => '/docs', 'new_tab' => false, 'enabled' => true];

        $this->assertTrue(NavigationService::isActive($item, 'docs'));
        $this->assertTrue(NavigationService::isActive($item, 'docs/sftp'));
        $this->assertFalse(NavigationService::isActive($item, 'docsx'));
        $this->assertFalse(NavigationService::isActive(['url' => 'https://x.dk'] + $item, 'docs'));
    }
}
