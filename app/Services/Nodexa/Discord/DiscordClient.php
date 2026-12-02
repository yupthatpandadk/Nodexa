<?php

namespace Pterodactyl\Services\Nodexa\Discord;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper around the Discord REST API (v10), authenticated as the bot.
 * Every call fails soft: Discord being down must never break the panel.
 */
class DiscordClient
{
    public const API = 'https://discord.com/api/v10';

    /** View Channel + Send Messages + Embed Links + Manage Roles. */
    public const BOT_PERMISSIONS = '268454912';

    public function __construct(private DiscordSettings $settings)
    {
    }

    private function bot(): PendingRequest
    {
        return Http::baseUrl(self::API)
            ->withHeaders([
                'Authorization' => 'Bot ' . $this->settings->secret('bot_token'),
                'User-Agent' => 'DiscordBot (https://github.com/yupthatpandadk/Nodexa, 1.0)',
            ])
            ->acceptJson()
            ->timeout(6)
            ->withOptions(['allow_redirects' => false]);
    }

    private function log(string $what, Response|\Throwable $result): void
    {
        Log::warning('Discord ' . $what . ' failed', $result instanceof Response
            ? ['status' => $result->status(), 'body' => mb_substr($result->body(), 0, 300)]
            : ['exception' => get_class($result), 'message' => $result->getMessage()]);
    }

    private static function safe(array $message, array $pingUsers = []): array
    {
        // Never ping @everyone or roles. Users only when explicitly named (giveaway winners).
        $message['allowed_mentions'] = ['parse' => []];
        if ($pingUsers) {
            $message['allowed_mentions']['users'] = array_values(array_slice($pingUsers, 0, 100));
        }

        return $message;
    }

    public function send(string $channelId, array $message, array $pingUsers = []): ?array
    {
        try {
            $response = $this->bot()->post("/channels/$channelId/messages", self::safe($message, $pingUsers));
            if ($response->successful()) {
                return $response->json();
            }
            $this->log('message', $response);
        } catch (\Throwable $e) {
            $this->log('message', $e);
        }

        return null;
    }

    public function dm(string $userId, array $message): bool
    {
        try {
            $channel = $this->bot()->post('/users/@me/channels', ['recipient_id' => $userId]);
            if (!$channel->successful()) {
                // 403/400: the user shares no server with the bot or blocks DMs.
                return false;
            }

            return $this->send((string) $channel->json('id'), $message) !== null;
        } catch (\Throwable $e) {
            $this->log('DM', $e);

            return false;
        }
    }

    public function edit(string $channelId, string $messageId, array $message): bool
    {
        try {
            $response = $this->bot()->patch("/channels/$channelId/messages/$messageId", self::safe($message));
            if (!$response->successful()) {
                $this->log('message edit', $response);
            }

            return $response->successful();
        } catch (\Throwable $e) {
            $this->log('message edit', $e);

            return false;
        }
    }

    /** Replaces the "thinking…" placeholder of a deferred interaction. */
    public function editOriginal(string $token, array $message): void
    {
        $app = $this->settings->get('application_id');
        try {
            $response = Http::baseUrl(self::API)->timeout(8)->acceptJson()
                ->patch("/webhooks/$app/$token/messages/@original", self::safe($message));
            if (!$response->successful()) {
                $this->log('interaction edit', $response);
            }
        } catch (\Throwable $e) {
            $this->log('interaction edit', $e);
        }
    }

    /** @return array{ok: bool, message: string} */
    public function registerCommands(array $commands): array
    {
        $app = $this->settings->get('application_id');
        $guild = $this->settings->get('guild_id');
        $path = $guild ? "/applications/$app/guilds/$guild/commands" : "/applications/$app/commands";
        try {
            $response = $this->bot()->put($path, $commands);
            if ($response->successful()) {
                return ['ok' => true, 'message' => count($response->json() ?? []) . ' kommandoer er registreret' . ($guild ? ' på din Discord-server.' : ' globalt (kan tage op til en time).')];
            }
            $this->log('command registration', $response);

            return ['ok' => false, 'message' => 'Discord svarede ' . $response->status() . ': ' . mb_substr((string) ($response->json('message') ?? $response->body()), 0, 200)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Kunne ikke kontakte Discord: ' . $e->getMessage()];
        }
    }

    public function botUser(): ?array
    {
        try {
            $response = $this->bot()->get('/users/@me');

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function addMember(string $guildId, string $userId, string $accessToken): bool
    {
        try {
            $response = $this->bot()->put("/guilds/$guildId/members/$userId", ['access_token' => $accessToken]);

            return $response->successful();
        } catch (\Throwable $e) {
            $this->log('guild join', $e);

            return false;
        }
    }

    /** @return bool|null true/false = done, null = user is not in the guild */
    public function setRole(string $guildId, string $userId, string $roleId, bool $give): ?bool
    {
        try {
            $request = $this->bot()->withHeaders(['X-Audit-Log-Reason' => 'Nodexa customer role sync']);
            $path = "/guilds/$guildId/members/$userId/roles/$roleId";
            $response = $give ? $request->put($path) : $request->delete($path);
            if ($response->status() === 404) {
                return null;
            }
            if (!$response->successful()) {
                $this->log('role sync', $response);
            }

            return $response->successful();
        } catch (\Throwable $e) {
            $this->log('role sync', $e);

            return false;
        }
    }

    public function inviteUrl(): ?string
    {
        $app = $this->settings->get('application_id');

        return $app ? 'https://discord.com/oauth2/authorize?' . http_build_query([
            'client_id' => $app,
            'scope' => 'bot applications.commands',
            'permissions' => self::BOT_PERMISSIONS,
        ]) : null;
    }
}
