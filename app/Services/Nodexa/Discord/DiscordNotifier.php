<?php

namespace Pterodactyl\Services\Nodexa\Discord;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\SupportTicket;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodexa\ThemeService;

/**
 * Everything the panel pushes to Discord: staff-channel alerts, customer DMs
 * and the customer role. All entry points are static and fail-soft so they can
 * be called from any service without adding a dependency or a failure mode.
 */
class DiscordNotifier
{
    public const GOOD = 0x22C55E;
    public const WARN = 0xF59E0B;
    public const BAD = 0xEF4444;

    private static ?bool $tableReady = null;

    // ------------------------------------------------------------------ plumbing

    private static function settings(): DiscordSettings
    {
        return app(DiscordSettings::class);
    }

    private static function client(): DiscordClient
    {
        return app(DiscordClient::class);
    }

    public static function linksReady(): bool
    {
        return self::$tableReady ??= Schema::hasTable('nodexa_discord_links');
    }

    /**
     * Runs Discord work after the HTTP response has been sent (php-fpm), so a
     * slow Discord API never delays a page. CLI and queue workers run it now.
     */
    public static function later(\Closure $work): void
    {
        $run = static function () use ($work) {
            try {
                $work();
            } catch (\Throwable $e) {
                report($e);
            }
        };

        if (app()->runningInConsole()) {
            $run();
        } else {
            app()->terminating($run);
        }
    }

    public static function accent(): int
    {
        try {
            $hex = ltrim((string) (app(ThemeService::class)->current()['colors']['accent'] ?? ''), '#');

            return ctype_xdigit($hex) && strlen($hex) === 6 ? hexdec($hex) : 0x7C5CFF;
        } catch (\Throwable) {
            return 0x7C5CFF;
        }
    }

    public static function absolute(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        return str_starts_with($url, 'http') ? $url : url($url);
    }

    public static function embed(string $title, ?string $description = null, ?int $color = null, array $fields = [], ?string $url = null): array
    {
        $embed = [
            'title' => mb_substr($title, 0, 256),
            'color' => $color ?? self::accent(),
            'timestamp' => now()->toIso8601String(),
            'footer' => ['text' => config('app.name', 'Nodexa')],
        ];
        if ($description !== null && $description !== '') {
            $embed['description'] = mb_substr($description, 0, 4000);
        }
        if ($url) {
            $embed['url'] = $url;
        }
        $embed['fields'] = collect($fields)
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->map(fn ($v, $k) => ['name' => mb_substr((string) $k, 0, 256), 'value' => mb_substr((string) $v, 0, 1024), 'inline' => mb_strlen((string) $v) < 40])
            ->values()->take(25)->all();

        return $embed;
    }

    public static function linkButton(string $label, string $url): array
    {
        return ['type' => 2, 'style' => 5, 'label' => mb_substr($label, 0, 80), 'url' => $url];
    }

    public static function button(string $label, string $customId, int $style = 2): array
    {
        return ['type' => 2, 'style' => $style, 'label' => mb_substr($label, 0, 80), 'custom_id' => $customId];
    }

    public static function row(array ...$buttons): array
    {
        return ['type' => 1, 'components' => array_values(array_filter($buttons))];
    }

    private static function staff(string $group, array $message): void
    {
        $settings = self::settings();
        if (!$settings->alert($group)) {
            return;
        }
        $channel = $settings->get('staff_channel_id');
        self::later(fn () => self::client()->send($channel, $message));
    }

    private static function customer(?int $userId): string
    {
        if (!$userId) {
            return '–';
        }
        $user = User::query()->find($userId, ['id', 'username', 'email', 'name_first', 'name_last']);

        return $user ? trim($user->name_first . ' ' . $user->name_last) . ' (' . $user->email . ')' : '#' . $userId;
    }

    // ------------------------------------------------------------------ staff alerts

    /** Called from NodexaEventService::emit for every panel event. */
    public static function event(string $event, array $payload, ?int $userId): void
    {
        try {
            $group = match (true) {
                in_array($event, ['cart.checkout.paid', 'invoice.paid', 'addon.ordered'], true) => 'orders',
                in_array($event, ['server.provisioned', 'flax_vps.provisioned', 'cfx_eup.activated'], true) => 'provisioning',
                str_starts_with($event, 'status.incident.') => 'incidents',
                default => null,
            };

            // Anything that may start or end a service can change the customer role.
            if ($userId && in_array($event, ['cart.checkout.paid', 'server.provisioned', 'flax_vps.provisioned', 'invoice.paid'], true)) {
                self::syncRole($userId);
            }

            if ($group === null || !self::settings()->alert($group)) {
                return;
            }

            [$title, $color] = match ($event) {
                'cart.checkout.paid' => ['💳 Ordre betalt', self::GOOD],
                'invoice.paid' => ['💳 Faktura betalt', self::GOOD],
                'addon.ordered' => ['🧩 Add-on bestilt', null],
                'server.provisioned' => ['🎮 Ny server leveret', self::GOOD],
                'flax_vps.provisioned' => ['☁️ Ny VPS leveret', self::GOOD],
                'cfx_eup.activated' => ['🔑 CFX-nøgle aktiveret', self::GOOD],
                'status.incident.created' => ['⚠️ Ny driftshændelse', self::WARN],
                default => ['ℹ️ Driftshændelse opdateret', self::WARN],
            };

            $fields = ['Kunde' => $userId ? self::customer($userId) : null];
            foreach ($payload as $key => $value) {
                if (is_scalar($value) && !preg_match('/secret|token|password|key/i', (string) $key)) {
                    $fields[ucfirst(str_replace('_', ' ', (string) $key))] = is_bool($value) ? ($value ? 'Ja' : 'Nej') : (string) $value;
                }
            }

            self::staff($group, ['embeds' => [self::embed($title, null, $color, array_slice($fields, 0, 8, true))]]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function nodeStatus(string $name, string $status, ?string $message = null): void
    {
        $online = $status === 'online';
        self::staff('nodes', ['embeds' => [self::embed(
            $online ? "✅ Node $name er online igen" : "🔴 Node $name er offline",
            $online ? 'Wings svarer igen.' : ($message ? 'Fejl: ' . $message : 'Wings svarer ikke.'),
            $online ? self::GOOD : self::BAD,
        )]]);
    }

    public static function ticketButtons(SupportTicket $ticket, bool $staff): array
    {
        return self::row(
            self::button('Svar', 'ticket:reply:' . $ticket->id, 1),
            $ticket->status !== 'closed' ? self::button('Luk', 'ticket:close:' . $ticket->id, 4) : null,
            self::linkButton('Åbn', $staff ? route('admin.tickets.show', $ticket) : url('/client/tickets/' . $ticket->id)),
        );
    }

    public static function ticket(SupportTicket $ticket, string $kind): void
    {
        try {
            if (!self::settings()->alert('tickets')) {
                return;
            }
            $last = $ticket->messages()->where('internal', false)->latest('id')->value('message');
            [$title, $color] = match ($kind) {
                'created' => ['🎫 Ny ticket · ' . $ticket->ticket_number, self::WARN],
                'reply' => ['💬 Kundesvar · ' . $ticket->ticket_number, null],
                default => ['⏰ Ticket over tid · ' . $ticket->ticket_number, self::BAD],
            };
            self::staff('tickets', [
                'embeds' => [self::embed($title, mb_substr(strip_tags((string) $last), 0, 1500), $color, [
                    'Emne' => $ticket->subject,
                    'Kunde' => self::customer($ticket->user_id),
                    'Afdeling' => $ticket->department,
                    'Prioritet' => $ticket->priority,
                ], route('admin.tickets.show', $ticket))],
                'components' => [self::ticketButtons($ticket, true)],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ------------------------------------------------------------------ customer DMs

    /** Mirrors a website notification as a Discord DM, if the user linked Discord. */
    public static function notification(int $userId, string $title, string $message, string $type, ?string $url): void
    {
        try {
            if (!self::settings()->ready() || !self::linksReady()) {
                return;
            }
            $link = DB::table('nodexa_discord_links')->where('user_id', $userId)->where('dm_enabled', true)->first(['discord_id']);
            if (!$link) {
                return;
            }

            $buttons = [];
            if ($type === 'ticket' && $url && preg_match('~/(?:client|admin)/tickets/(\d+)~', $url, $m)) {
                $buttons[] = self::button('Svar', 'ticket:reply:' . $m[1], 1);
            }
            if ($absolute = self::absolute($url)) {
                $buttons[] = self::linkButton('Åbn', $absolute);
            }
            $color = match ($type) {
                'success' => self::GOOD,
                'warning' => self::WARN,
                'danger', 'error' => self::BAD,
                default => null,
            };
            $dm = ['embeds' => [self::embed($title, $message, $color)]];
            if ($buttons) {
                $dm['components'] = [self::row(...$buttons)];
            }

            $discordId = $link->discord_id;
            self::later(fn () => self::client()->dm($discordId, $dm));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ------------------------------------------------------------------ customer role

    public static function hasActiveService(int $userId): bool
    {
        if (DB::table('servers')->where('owner_id', $userId)->exists()) {
            return true;
        }
        if (Schema::hasTable('nodexa_flax_services')
            && DB::table('nodexa_flax_services')->where('user_id', $userId)->whereNotIn('status', ['cancelled', 'terminated', 'expired', 'failed'])->exists()) {
            return true;
        }

        return Schema::hasTable('nodexa_subscriptions')
            && DB::table('nodexa_subscriptions')->where('user_id', $userId)->where('status', 'active')->exists();
    }

    /** Gives or removes the configured Customer role. Safe to call often. */
    public static function syncRole(int $userId, bool $now = false): void
    {
        $settings = self::settings();
        $guild = $settings->get('guild_id');
        $role = $settings->get('customer_role_id');
        if (!$settings->ready() || !$guild || !$role || !self::linksReady()) {
            return;
        }
        $link = DB::table('nodexa_discord_links')->where('user_id', $userId)->first();
        if (!$link) {
            return;
        }

        $work = function () use ($link, $guild, $role, $userId) {
            $give = self::hasActiveService($userId);
            $result = self::client()->setRole($guild, $link->discord_id, $role, $give);
            if ($result !== false) {
                DB::table('nodexa_discord_links')->where('id', $link->id)->update(['has_role' => $give && $result === true, 'updated_at' => now()]);
            }
        };
        $now ? $work() : self::later($work);
    }

    public static function removeRole(string $discordId): void
    {
        $settings = self::settings();
        if ($settings->ready() && $settings->get('guild_id') && $settings->get('customer_role_id')) {
            self::later(fn () => self::client()->setRole($settings->get('guild_id'), $discordId, $settings->get('customer_role_id'), false));
        }
    }
}
