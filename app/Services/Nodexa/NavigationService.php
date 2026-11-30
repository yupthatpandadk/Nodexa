<?php

namespace Pterodactyl\Services\Nodexa;

use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

/**
 * Storefront navigation links, editable from Admin → Settings → Navigation.
 *
 * Only plain labels and validated URLs are stored (JSON in the settings
 * table). Labels are escaped when rendered, so no HTML can be injected.
 */
class NavigationService
{
    public const SETTING_KEY = 'nodexa::frontend.navigation';
    public const MAX_ITEMS = 12;
    public const MAX_LABEL = 40;
    public const MAX_URL = 255;

    private ?array $resolved = null;

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    /**
     * The links shown before an admin has saved anything.
     */
    public static function defaults(): array
    {
        return [
            ['label' => 'Game servere', 'url' => '/hosting', 'new_tab' => false, 'enabled' => true],
            ['label' => 'VPS', 'url' => '/vps', 'new_tab' => false, 'enabled' => true],
            ['label' => 'Docs', 'url' => '/docs', 'new_tab' => false, 'enabled' => true],
            ['label' => 'Vidensbase', 'url' => '/knowledgebase', 'new_tab' => false, 'enabled' => true],
            ['label' => 'Support', 'url' => '/support', 'new_tab' => false, 'enabled' => true],
            ['label' => 'Status', 'url' => '/status', 'new_tab' => false, 'enabled' => true],
        ];
    }

    /**
     * All saved items (including hidden ones), for the admin editor.
     */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        try {
            $raw = $this->settings->get(self::SETTING_KEY, null);
        } catch (\Throwable $exception) {
            // The public website must never fail because of the menu.
            if (function_exists('report')) {
                report($exception);
            }
            $raw = null;
        }

        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $items = is_array($decoded) ? self::sanitize($decoded) : null;

        return $this->resolved = $items ?? self::defaults();
    }

    /**
     * Only the enabled items, for the public header.
     */
    public function visible(): array
    {
        return array_values(array_filter($this->all(), fn (array $item) => $item['enabled']));
    }

    public function save(array $items): void
    {
        $clean = self::sanitize($items);
        $this->settings->set(self::SETTING_KEY, json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->resolved = $clean;
    }

    public function reset(): void
    {
        $this->settings->forget(self::SETTING_KEY);
        $this->resolved = null;
    }

    /**
     * Normalise a list of items and drop anything that is not a safe link.
     */
    public static function sanitize(array $items): array
    {
        $clean = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($item['label'] ?? ''))));
            $url = trim((string) ($item['url'] ?? ''));
            if ($label === '' || !self::isSafeUrl($url)) {
                continue;
            }
            $clean[] = [
                'label' => mb_substr($label, 0, self::MAX_LABEL),
                'url' => $url,
                'new_tab' => filter_var($item['new_tab'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'enabled' => filter_var($item['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
            if (count($clean) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $clean;
    }

    /**
     * Allow site-relative paths ("/hosting", "/docs#sftp") and absolute
     * http(s) URLs. Rejects javascript:, data:, protocol-relative "//" and
     * anything with whitespace or control characters.
     */
    public static function isSafeUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > self::MAX_URL || preg_match('/[\s\x00-\x1F\x7F<>"\'`]/', $url)) {
            return false;
        }
        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//') && !str_starts_with($url, '/\\');
        }
        if (str_starts_with($url, '#')) {
            return strlen($url) > 1;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && (string) parse_url($url, PHP_URL_HOST) !== '';
    }

    /**
     * True when the item points at the page being viewed.
     */
    public static function isActive(array $item, string $currentPath): bool
    {
        if (!str_starts_with($item['url'], '/')) {
            return false;
        }
        $path = '/' . trim((string) parse_url($item['url'], PHP_URL_PATH), '/');
        $current = '/' . trim($currentPath, '/');

        return $path === '/' ? $current === '/' : ($current === $path || str_starts_with($current, $path . '/'));
    }
}
