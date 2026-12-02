<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\Discord\DiscordClient;
use Pterodactyl\Services\Nodexa\Discord\DiscordCommands;
use Pterodactyl\Services\Nodexa\Discord\DiscordGiveaways;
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

    // ------------------------------------------------------------------ giveaways

    public function giveaways(Request $request): View
    {
        $this->ownerOnly($request);
        $ready = \Illuminate\Support\Facades\Schema::hasTable('nodexa_discord_giveaways');

        return view('admin.discord.giveaways', [
            'ready' => $ready,
            'botReady' => $this->settings->ready(),
            'defaultChannel' => $this->settings->get('giveaway_channel_id') ?: $this->settings->get('staff_channel_id'),
            'giveaways' => $ready ? DB::table('nodexa_discord_giveaways as g')
                ->select('g.*')
                ->selectSub(fn ($q) => $q->from('nodexa_discord_giveaway_entries')->whereColumn('giveaway_id', 'g.id')->selectRaw('count(*)'), 'entries')
                ->orderByRaw("g.status = 'running' desc")->orderByDesc('g.id')->limit(50)->get() : collect(),
            'winners' => $ready ? DB::table('nodexa_discord_giveaway_entries as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->where('e.won', true)->get(['e.giveaway_id', 'e.username', 'e.discord_id', 'e.credited_at', 'u.email'])->groupBy('giveaway_id') : collect(),
        ]);
    }

    public function giveawayStore(Request $request, DiscordGiveaways $giveaways): RedirectResponse
    {
        $this->ownerOnly($request);
        if (!$this->settings->ready()) {
            return back()->withErrors(['discord' => 'Sæt botten op og slå den til først.'])->withInput();
        }
        $data = $request->validate([
            'prize' => 'required|string|max:200',
            'description' => 'nullable|string|max:1500',
            'winners' => 'required|integer|min:1|max:50',
            'credit' => 'nullable|numeric|min:0|max:100000',
            'requirement' => 'required|in:' . implode(',', array_keys(DiscordGiveaways::REQUIREMENTS)),
            'channel_id' => ['nullable', 'regex:/^\d{15,22}$/'],
            'duration' => 'required|integer|min:1|max:43200',
            'unit' => 'required|in:minutes,hours,days',
        ], ['channel_id.regex' => 'Kanal-id skal kun være tal.']);

        $minutes = (int) $data['duration'] * ['minutes' => 1, 'hours' => 60, 'days' => 1440][$data['unit']];
        if ($minutes > 60 * 24 * 30) {
            return back()->withErrors(['duration' => 'En giveaway kan højst vare 30 dage.'])->withInput();
        }
        $data['ends_at'] = now()->addMinutes($minutes);
        if (!empty($data['channel_id'])) {
            $this->settings->save(['giveaway_channel_id' => $data['channel_id']]);
        }
        $result = $giveaways->create($data + ['channel_id' => null], $request->user()->id);

        return $result['ok'] ? back()->with('success', $result['message']) : back()->withErrors(['discord' => $result['message']])->withInput();
    }

    public function giveawayEnd(Request $request, DiscordGiveaways $giveaways, int $id): RedirectResponse
    {
        $this->ownerOnly($request);
        $giveaways->end($id);

        return back()->with('success', 'Giveawayen er afsluttet, og vinderne er trukket.');
    }

    public function giveawayReroll(Request $request, DiscordGiveaways $giveaways, int $id): RedirectResponse
    {
        $this->ownerOnly($request);
        $result = $giveaways->reroll($id);

        return $result['ok'] ? back()->with('success', $result['message']) : back()->withErrors(['discord' => $result['message']]);
    }

    public function giveawayCancel(Request $request, DiscordGiveaways $giveaways, int $id): RedirectResponse
    {
        $this->ownerOnly($request);
        $giveaways->cancel($id, $request->user()->id);

        return back()->with('success', 'Giveawayen er aflyst.');
    }
}
