<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Pterodactyl\Services\Nodexa\Discord\DiscordClient;
use Pterodactyl\Services\Nodexa\Discord\DiscordNotifier;
use Pterodactyl\Services\Nodexa\Discord\DiscordSettings;
use Pterodactyl\Services\Nodexa\NodexaEventService;

/**
 * Links a website account to a Discord account with Discord OAuth2.
 * Only the Discord user id/name is stored; the access token is used once
 * (to join the community server, if enabled) and then discarded.
 */
class DiscordLinkController extends Controller
{
    public function __construct(
        private DiscordSettings $settings,
        private DiscordClient $client,
        private NodexaEventService $events,
    ) {
    }

    private function back(string $message, bool $ok = true): RedirectResponse
    {
        return redirect()->to(route('store.client.hub') . '#discord')->with($ok ? 'success' : 'error', $message);
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (!$this->settings->linkReady() || !DiscordNotifier::linksReady()) {
            return $this->back('Discord er ikke sat op på hjemmesiden endnu.', false);
        }

        $state = Str::random(40);
        $request->session()->put('discord_link_state', $state);
        $scopes = ['identify'];
        if ($this->settings->get('auto_join') === '1' && $this->settings->get('guild_id')) {
            $scopes[] = 'guilds.join';
        }

        return redirect()->away('https://discord.com/oauth2/authorize?' . http_build_query([
            'client_id' => $this->settings->get('application_id'),
            'response_type' => 'code',
            'redirect_uri' => route('store.client.discord.callback'),
            'scope' => implode(' ', $scopes),
            'state' => $state,
            'prompt' => 'none',
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        $expected = (string) $request->session()->pull('discord_link_state', '');
        if ($expected === '' || !hash_equals($expected, (string) $request->query('state'))) {
            return $this->back('Linket er udløbet. Prøv igen.', false);
        }
        if ($request->query('error')) {
            return $this->back('Du afbrød forbindelsen til Discord.', false);
        }
        if (!$this->settings->linkReady() || !is_string($request->query('code'))) {
            return $this->back('Discord er ikke sat op på hjemmesiden endnu.', false);
        }

        try {
            $token = Http::asForm()->acceptJson()->timeout(8)->post(DiscordClient::API . '/oauth2/token', [
                'grant_type' => 'authorization_code',
                'code' => $request->query('code'),
                'redirect_uri' => route('store.client.discord.callback'),
                'client_id' => $this->settings->get('application_id'),
                'client_secret' => $this->settings->secret('client_secret'),
            ]);
            $access = (string) $token->json('access_token');
            $me = $access !== '' ? Http::withToken($access)->acceptJson()->timeout(8)->get(DiscordClient::API . '/users/@me') : null;
        } catch (\Throwable $e) {
            report($e);

            return $this->back('Kunne ikke kontakte Discord. Prøv igen om lidt.', false);
        }
        if (!$me || !$me->successful() || !ctype_digit((string) $me->json('id'))) {
            return $this->back('Discord godkendte ikke forbindelsen. Prøv igen.', false);
        }

        $user = $request->user();
        $discordId = (string) $me->json('id');
        $username = mb_substr((string) ($me->json('global_name') ?: $me->json('username')), 0, 100);

        $taken = DB::table('nodexa_discord_links')->where('discord_id', $discordId)->where('user_id', '!=', $user->id)->exists();
        if ($taken) {
            return $this->back('Den Discord-konto er allerede forbundet med en anden bruger.', false);
        }

        $previous = DB::table('nodexa_discord_links')->where('user_id', $user->id)->value('discord_id');
        if ($previous && $previous !== $discordId) {
            DiscordNotifier::removeRole($previous);
        }

        DB::table('nodexa_discord_links')->updateOrInsert(['user_id' => $user->id], [
            'discord_id' => $discordId,
            'username' => $username,
            'linked_at' => now(),
            'updated_at' => now(),
            'created_at' => now(),
        ]);
        $this->events->audit($user->id, 'discord', 'discord.linked', 'Discord linked: ' . $username, 'user', $user->id, [], $request);

        $guild = $this->settings->get('guild_id');
        if ($guild && $this->settings->get('auto_join') === '1') {
            $this->client->addMember($guild, $discordId, $access);
        }
        DiscordNotifier::syncRole($user->id, now: true);

        return $this->back('Din Discord (' . $username . ') er forbundet. Prøv /konto i Discord.');
    }

    public function unlink(Request $request): RedirectResponse
    {
        $user = $request->user();
        $discordId = DB::table('nodexa_discord_links')->where('user_id', $user->id)->value('discord_id');
        if ($discordId) {
            DB::table('nodexa_discord_links')->where('user_id', $user->id)->delete();
            DiscordNotifier::removeRole($discordId);
            $this->events->audit($user->id, 'discord', 'discord.unlinked', 'Discord unlinked', 'user', $user->id, [], $request);
        }

        return $this->back('Forbindelsen til Discord er fjernet.');
    }

    public function dm(Request $request): RedirectResponse
    {
        $on = $request->boolean('dm_enabled');
        DB::table('nodexa_discord_links')->where('user_id', $request->user()->id)->update(['dm_enabled' => $on, 'updated_at' => now()]);

        return $this->back($on ? 'Du får notifikationer som Discord-DM.' : 'Discord-DM er slået fra.');
    }
}
