<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\Discord\DiscordClient;
use Pterodactyl\Services\Nodexa\Discord\DiscordCommands;
use Pterodactyl\Services\Nodexa\Discord\DiscordNotifier;
use Pterodactyl\Services\Nodexa\Discord\DiscordSettings;
use Pterodactyl\Services\Nodexa\NodexaEventService;

/**
 * Owner-only Discord bot setup. The bot token can act as the bot everywhere
 * it is invited, so delegated admin roles never see or change it.
 */
class DiscordController extends Controller
{
    public function __construct(
        private DiscordSettings $settings,
        private DiscordClient $client,
        private NodexaEventService $events,
    ) {
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless((bool) $request->user()?->root_admin, 403);
    }

    public function index(Request $request): View
    {
        $this->ownerOnly($request);
        $ready = DiscordNotifier::linksReady();

        return view('admin.discord.index', [
            'settings' => $this->settings,
            'ready' => $ready,
            'hasToken' => $this->settings->secret('bot_token') !== null,
            'hasSecret' => $this->settings->secret('client_secret') !== null,
            'sodium' => function_exists('sodium_crypto_sign_verify_detached'),
            'interactionsUrl' => route('api.discord.interactions'),
            'redirectUrl' => route('store.client.discord.callback'),
            'inviteUrl' => $this->client->inviteUrl(),
            'linked' => $ready ? DB::table('nodexa_discord_links as d')->join('users as u', 'u.id', '=', 'd.user_id')
                ->orderByDesc('d.linked_at')->limit(25)->get(['d.username', 'd.discord_id', 'd.dm_enabled', 'd.has_role', 'd.linked_at', 'u.email', 'u.id as user_id']) : collect(),
            'linkedCount' => $ready ? DB::table('nodexa_discord_links')->count() : 0,
            'commands' => DiscordCommands::definitions(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);
        $snowflake = ['nullable', 'regex:/^\d{15,22}$/'];
        $data = $request->validate([
            'application_id' => $snowflake,
            'public_key' => ['nullable', 'regex:/^[0-9a-fA-F]{64}$/'],
            'bot_token' => 'nullable|string|max:200',
            'client_secret' => 'nullable|string|max:200',
            'guild_id' => $snowflake,
            'staff_channel_id' => $snowflake,
            'customer_role_id' => $snowflake,
            'alerts' => 'nullable|array',
            'alerts.*' => 'in:' . implode(',', array_keys(DiscordSettings::ALERTS)),
        ], [
            '*.regex' => 'Feltet :attribute skal være et Discord-id (kun tal). Slå Udviklertilstand til i Discord og højreklik for at kopiere id.',
            'public_key.regex' => 'Public key skal være 64 tegn (0-9, a-f) fra Discord Developer Portal.',
        ]);

        $this->settings->save([
            'enabled' => $request->boolean('enabled') ? '1' : '0',
            'auto_join' => $request->boolean('auto_join') ? '1' : '0',
            'application_id' => $data['application_id'] ?? null,
            'public_key' => isset($data['public_key']) ? strtolower($data['public_key']) : null,
            'bot_token' => trim((string) ($data['bot_token'] ?? '')),
            'client_secret' => trim((string) ($data['client_secret'] ?? '')),
            'guild_id' => $data['guild_id'] ?? null,
            'staff_channel_id' => $data['staff_channel_id'] ?? null,
            'customer_role_id' => $data['customer_role_id'] ?? null,
            'alerts' => $data['alerts'] ?? [],
        ]);
        $this->events->audit($request->user()->id, 'discord', 'discord.settings', 'Discord bot settings saved', null, null, [], $request);

        return back()->with('success', 'Discord-indstillingerne er gemt.');
    }

    public function register(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);
        if (!$this->settings->ready()) {
            return back()->withErrors(['discord' => 'Udfyld Application ID, Public key og Bot token, og slå botten til først.']);
        }
        $result = $this->client->registerCommands(DiscordCommands::definitions());

        return $result['ok'] ? back()->with('success', $result['message']) : back()->withErrors(['discord' => $result['message']]);
    }

    public function test(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);
        $channel = $this->settings->get('staff_channel_id');
        if (!$this->settings->ready() || !$channel) {
            return back()->withErrors(['discord' => 'Slå botten til og angiv en staff-kanal først.']);
        }
        $bot = $this->client->botUser();
        if (!$bot) {
            return back()->withErrors(['discord' => 'Bot token blev afvist af Discord. Nulstil det i Developer Portal og indsæt det igen.']);
        }
        $sent = $this->client->send($channel, ['embeds' => [DiscordNotifier::embed('✅ Nodexa er forbundet', 'Her kommer staff-beskeder om tickets, ordrer og noder.', DiscordNotifier::GOOD)]]);

        return $sent
            ? back()->with('success', 'Testbesked sendt som ' . ($bot['username'] ?? 'botten') . '.')
            : back()->withErrors(['discord' => 'Botten kunne ikke skrive i kanalen. Tjek at den er inviteret og har "Send Messages" og "Embed Links" i kanalen.']);
    }

    public function syncRoles(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);
        if (!$this->settings->ready() || !$this->settings->get('guild_id') || !$this->settings->get('customer_role_id')) {
            return back()->withErrors(['discord' => 'Angiv Discord-server og Kunde-rolle først.']);
        }
        \Illuminate\Support\Facades\Artisan::call('nodexa:discord:sync-roles');

        return back()->with('success', trim(\Illuminate\Support\Facades\Artisan::output()) ?: 'Roller synkroniseret.');
    }
}
