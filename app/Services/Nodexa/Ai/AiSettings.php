<?php

namespace Pterodactyl\Services\Nodexa\Ai;

use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

class AiSettings
{
    private const PREFIX = 'nodexa::ai:';

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->get(self::PREFIX . 'enabled', '0') === '1';
    }

    public function availableFor(\Pterodactyl\Models\User $user): bool
    {
        return $this->enabled() && ($user->hasAdminAccess() || $this->customerEnabled());
    }

    public function provider(): string
    {
        return $this->settings->get(self::PREFIX . 'provider', 'ollama') === 'compatible' ? 'compatible' : 'ollama';
    }

    public function model(): string
    {
        return (string) $this->settings->get(self::PREFIX . 'model', 'llama3.2');
    }

    public function customerEnabled(): bool
    {
        return $this->settings->get(self::PREFIX . 'customers', '0') === '1';
    }

    public function powerEnabled(): bool
    {
        return $this->settings->get(self::PREFIX . 'power', '0') === '1';
    }

    public function inspectionEnabled(): bool
    {
        return $this->settings->get(self::PREFIX . 'inspection', '0') === '1';
    }

    public function streamingEnabled(): bool
    {
        // Owner setting takes precedence; existing .env values remain the initial default.
        return $this->settings->get(self::PREFIX . 'streaming', config('nodexa-ai.streaming', true) ? '1' : '0') === '1';
    }

    public function instructions(): string
    {
        return (string) $this->settings->get(self::PREFIX . 'instructions', '');
    }

    public function save(array $data): void
    {
        if (array_key_exists('streaming', $data)) {
            $this->settings->set(self::PREFIX . 'streaming', (string) $data['streaming']);
        }
        foreach (['enabled', 'provider', 'model', 'customers', 'power', 'inspection', 'instructions'] as $key) {
            $this->settings->set(self::PREFIX . $key, (string) $data[$key]);
        }
    }

    public function destination(): string
    {
        $url = trim((string) config('nodexa-ai.' . $this->provider() . '_url'));
        $parts = parse_url($url);
        // No redirects, embedded credentials, query strings or fragments.
        if (!is_array($parts) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || ($this->provider() === 'compatible' && $parts['scheme'] !== 'https')) {
            throw new \RuntimeException('AI endpoint is not configured correctly.');
        }

        return rtrim($url, '/');
    }
}
