<?php

namespace Pterodactyl\Services\Nodexa\Discord;

use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

/**
 * Discord bot configuration, stored in the panel's settings table.
 * The bot token and OAuth client secret are encrypted with the app key.
 */
class DiscordSettings
{
    public const PREFIX = 'nodexa::discord:';

    public const SECRETS = ['bot_token', 'client_secret'];

    public const FIELDS = [
        'enabled', 'application_id', 'public_key', 'bot_token', 'client_secret',
        'guild_id', 'staff_channel_id', 'customer_role_id', 'auto_join', 'alerts', 'giveaway_channel_id',
    ];

    /** Staff-channel alert groups an owner can switch on or off. */
    public const ALERTS = [
        'tickets' => 'Nye tickets og kundesvar (med Svar/Luk-knapper)',
        'orders' => 'Betalte ordrer, fakturaer og add-ons',
        'provisioning' => 'Nye servere, VPS og CFX-nøgler leveret',
        'nodes' => 'Noder går offline eller kommer online igen',
        'incidents' => 'Driftshændelser på statussiden',
    ];

    private ?array $cache = null;

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $values = [];
        foreach (self::FIELDS as $field) {
            try {
                $values[$field] = $this->settings->get(self::PREFIX . $field);
            } catch (\Throwable) {
                $values[$field] = null;
            }
        }

        return $this->cache = $values;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->all()[$key] ?? null;

        return ($value === null || $value === '') ? $default : (string) $value;
    }

    public function secret(string $key): ?string
    {
        $value = $this->get($key);
        if ($value === null) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Saves non-empty values; blank secrets keep the stored one. */
    public function save(array $values): void
    {
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $values)) {
                continue;
            }
            $value = $values[$field];
            if (in_array($field, self::SECRETS, true)) {
                if ($value === null || $value === '') {
                    continue;
                }
                $value = Crypt::encryptString((string) $value);
            }
            if (is_array($value)) {
                $value = json_encode(array_values($value));
            }
            $this->settings->set(self::PREFIX . $field, $value === null ? null : (string) $value);
        }
        $this->cache = null;
    }

    public function enabled(): bool
    {
        return $this->get('enabled') === '1';
    }

    /** Can answer slash commands and post messages. */
    public function ready(): bool
    {
        return $this->enabled()
            && $this->get('application_id') !== null
            && $this->get('public_key') !== null
            && $this->secret('bot_token') !== null;
    }

    /** Customers can link their Discord account on the website. */
    public function linkReady(): bool
    {
        return $this->ready() && $this->secret('client_secret') !== null;
    }

    public function alert(string $group): bool
    {
        $alerts = json_decode((string) $this->get('alerts', '[]'), true);

        return $this->ready() && $this->get('staff_channel_id') !== null && is_array($alerts) && in_array($group, $alerts, true);
    }

    public function alerts(): array
    {
        $alerts = json_decode((string) $this->get('alerts', '[]'), true);

        return is_array($alerts) ? $alerts : [];
    }
}
