<?php

namespace Pterodactyl\Services\Nodexa\Discord;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\Nodexa\NodexaEventService;
use Pterodactyl\Services\Nodexa\WalletService;

/**
 * Discord giveaways: a message with a "Deltag" button, entries per Discord
 * user, a fair random draw when time runs out, and optional wallet credit
 * paid straight to winners who have linked their account.
 */
class DiscordGiveaways
{
    public const REQUIREMENTS = [
        'none' => 'Alle på Discord-serveren',
        'linked' => 'Kun med forbundet konto',
        'customer' => 'Kun kunder med en aktiv tjeneste',
    ];

    public function __construct(
        private DiscordClient $client,
        private DiscordSettings $settings,
        private NodexaEventService $events,
    ) {
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' kr';
    }

    public function find(int $id): ?object
    {
        return DB::table('nodexa_discord_giveaways')->find($id);
    }

    private function entries(int $id): int
    {
        return DB::table('nodexa_discord_giveaway_entries')->where('giveaway_id', $id)->count();
    }

    // ------------------------------------------------------------------ message

    public function message(object $g): array
    {
        $ends = \Carbon\Carbon::parse($g->ends_at);
        $count = $this->entries($g->id);
        $prize = $g->prize . ($g->credit_cents > 0 ? ' + ' . self::money((int) $g->credit_cents) . ' i Wallet' : '');

        if ($g->status === 'running') {
            $lines = array_filter([
                $g->description,
                '**Præmie:** ' . $prize,
                '**Vindere:** ' . $g->winners,
                '**Slutter:** <t:' . $ends->timestamp . ':R> (<t:' . $ends->timestamp . ':f>)',
                '**Kan deltage:** ' . (self::REQUIREMENTS[$g->requirement] ?? '–'),
                '**Deltagere:** ' . $count,
            ]);

            return [
                'embeds' => [DiscordNotifier::embed('🎉 Giveaway: ' . $g->prize, implode("\n", $lines))],
                'components' => [DiscordNotifier::row(DiscordNotifier::button('🎉 Deltag', 'giveaway:join:' . $g->id, 1))],
            ];
        }

        $winners = DB::table('nodexa_discord_giveaway_entries')->where('giveaway_id', $g->id)->where('won', true)->pluck('discord_id');
        $text = $g->status === 'cancelled'
            ? '_Giveawayen er aflyst._'
            : ($winners->isEmpty() ? '_Ingen deltagere – ingen vinder._' : '**Vinder' . ($winners->count() > 1 ? 'e' : '') . ':** ' . $winners->map(fn ($id) => "<@$id>")->implode(', '));

        return [
            'embeds' => [DiscordNotifier::embed('🎉 Giveaway slut: ' . $g->prize, $text . "\n**Præmie:** $prize\n**Deltagere:** $count", 0x6B7280)],
            'components' => [],
        ];
    }

    private function refresh(object $g): void
    {
        if ($g->message_id) {
            $this->client->edit($g->channel_id, $g->message_id, $this->message($g));
        }
    }

    // ------------------------------------------------------------------ lifecycle

    public function create(array $data, int $actorId): array
    {
        $channel = $data['channel_id'] ?: $this->settings->get('giveaway_channel_id') ?: $this->settings->get('staff_channel_id');
        if (!$channel) {
            return ['ok' => false, 'message' => 'Angiv en kanal.'];
        }

        $id = DB::table('nodexa_discord_giveaways')->insertGetId([
            'prize' => $data['prize'],
            'description' => $data['description'] ?: null,
            'winners' => (int) $data['winners'],
            'credit_cents' => (int) round(((float) ($data['credit'] ?? 0)) * 100),
            'requirement' => $data['requirement'],
            'channel_id' => $channel,
            'ends_at' => $data['ends_at'],
            'status' => 'running',
            'created_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $g = $this->find($id);

        $sent = $this->client->send($channel, $this->message($g));
        if (!$sent) {
            DB::table('nodexa_discord_giveaways')->where('id', $id)->delete();

            return ['ok' => false, 'message' => 'Botten kunne ikke skrive i kanalen. Tjek kanal-id og at botten har adgang.'];
        }
        DB::table('nodexa_discord_giveaways')->where('id', $id)->update(['message_id' => (string) $sent['id']]);
        $this->events->audit($actorId, 'discord', 'discord.giveaway.created', 'Giveaway started: ' . $data['prize'], 'discord_giveaway', $id);

        return ['ok' => true, 'message' => 'Giveawayen er startet i Discord.'];
    }

    /** Draws winners. Safe to call twice: only a running giveaway is ended. */
    public function end(int $id): void
    {
        $claimed = DB::table('nodexa_discord_giveaways')->where('id', $id)->where('status', 'running')
            ->update(['status' => 'ended', 'ended_at' => now(), 'updated_at' => now()]);
        if (!$claimed) {
            return;
        }
        $g = $this->find($id);
        $winners = $this->draw($g, (int) $g->winners);
        $this->refresh($g);
        $this->announce($g, $winners, false);
    }

    public function reroll(int $id): array
    {
        $g = $this->find($id);
        if (!$g || $g->status !== 'ended') {
            return ['ok' => false, 'message' => 'Kun afsluttede giveaways kan trækkes om.'];
        }
        $winners = $this->draw($g, 1);
        if ($winners === []) {
            return ['ok' => false, 'message' => 'Der er ingen flere deltagere at trække blandt.'];
        }
        $this->refresh($g);
        $this->announce($g, $winners, true);

        return ['ok' => true, 'message' => 'Ny vinder trukket.'];
    }

    public function cancel(int $id, int $actorId): void
    {
        $done = DB::table('nodexa_discord_giveaways')->where('id', $id)->where('status', 'running')
            ->update(['status' => 'cancelled', 'ended_at' => now(), 'updated_at' => now()]);
        if ($done) {
            $this->refresh($this->find($id));
            $this->events->audit($actorId, 'discord', 'discord.giveaway.cancelled', 'Giveaway cancelled', 'discord_giveaway', $id);
        }
    }

    public function endDue(): int
    {
        $due = DB::table('nodexa_discord_giveaways')->where('status', 'running')->where('ends_at', '<=', now())->pluck('id');
        $due->each(fn ($id) => $this->end((int) $id));

        return $due->count();
    }

    /** @return array<int, object> newly drawn winner entries */
    private function draw(object $g, int $count): array
    {
        $pool = DB::table('nodexa_discord_giveaway_entries')->where('giveaway_id', $g->id)->where('won', false)->get()->all();
        // Customers must still qualify when the draw happens.
        if ($g->requirement === 'customer') {
            $pool = array_values(array_filter($pool, fn ($e) => $e->user_id && DiscordNotifier::hasActiveService((int) $e->user_id)));
        }

        $winners = [];
        while ($pool && count($winners) < $count) {
            $index = random_int(0, count($pool) - 1);
            $winners[] = $pool[$index];
            array_splice($pool, $index, 1);
        }

        foreach ($winners as $winner) {
            DB::table('nodexa_discord_giveaway_entries')->where('id', $winner->id)->update(['won' => true]);
            $this->payout($g, $winner);
        }

        return $winners;
    }

    private function payout(object $g, object $entry): void
    {
        $userId = $entry->user_id ?: DB::table('nodexa_discord_links')->where('discord_id', $entry->discord_id)->value('user_id');
        if (!$userId) {
            return;
        }
        if ($g->credit_cents > 0) {
            try {
                app(WalletService::class)->credit((int) $userId, (int) $g->credit_cents, 'admin_credit', 'discord-giveaway:' . $g->id . ':' . $userId,
                    'Giveaway-gevinst: ' . $g->prize, $g->created_by ? (int) $g->created_by : null, 'discord_giveaway', (int) $g->id);
                DB::table('nodexa_discord_giveaway_entries')->where('id', $entry->id)->update(['credited_at' => now()]);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->events->notify((int) $userId, 'Du har vundet en giveaway! 🎉',
            'Du har vundet: ' . $g->prize . ($g->credit_cents > 0 ? '. ' . self::money((int) $g->credit_cents) . ' er sat ind på din Wallet.' : '. Vi kontakter dig om præmien.'),
            'success', '/client/hub');
    }

    private function announce(object $g, array $winners, bool $reroll): void
    {
        if ($winners === []) {
            return;
        }
        $mentions = collect($winners)->map(fn ($w) => "<@{$w->discord_id}>")->implode(', ');
        $unlinked = collect($winners)->filter(fn ($w) => !$w->user_id && !DB::table('nodexa_discord_links')->where('discord_id', $w->discord_id)->exists());
        $text = ($reroll ? '🔁 Ny vinder: ' : '🎉 Tillykke ') . $mentions . '! Du har vundet **' . $g->prize . '**.'
            . ($g->credit_cents > 0 ? ' ' . self::money((int) $g->credit_cents) . ' er sat ind på din Wallet.' : '')
            . ($unlinked->isNotEmpty() && $g->credit_cents > 0 ? "\nForbind din konto med `/link`, og skriv til support for at få din præmie." : '');

        $message = ['content' => $text];
        if ($g->message_id) {
            $message['message_reference'] = ['message_id' => $g->message_id, 'fail_if_not_exists' => false];
        }
        $this->client->send($g->channel_id, $message, collect($winners)->pluck('discord_id')->all());
    }

    // ------------------------------------------------------------------ buttons

    public function join(array $i, int $id): array
    {
        $g = $this->find($id);
        if (!$g || $g->status !== 'running' || now()->greaterThanOrEqualTo($g->ends_at)) {
            return $this->ephemeral('Giveawayen er slut.');
        }
        $member = $i['member']['user'] ?? $i['user'] ?? [];
        $discordId = (string) ($member['id'] ?? '');
        if ($discordId === '') {
            return $this->ephemeral('Deltag fra Discord-serveren.');
        }
        $userId = DB::table('nodexa_discord_links')->where('discord_id', $discordId)->value('user_id');

        if ($g->requirement !== 'none' && !$userId) {
            return [
                'type' => 4,
                'data' => [
                    'content' => '🔗 Du skal forbinde din konto for at deltage. Tryk på knappen, log ind, og tryk så **Deltag** igen.',
                    'flags' => 64,
                    'components' => [DiscordNotifier::row(DiscordNotifier::linkButton('Forbind konto', route('store.client.discord.link')))],
                ],
            ];
        }
        if ($g->requirement === 'customer' && !DiscordNotifier::hasActiveService((int) $userId)) {
            return $this->ephemeral('Denne giveaway er kun for kunder med en aktiv server, VPS eller et aktivt abonnement.');
        }

        $exists = DB::table('nodexa_discord_giveaway_entries')->where('giveaway_id', $id)->where('discord_id', $discordId)->exists();
        if ($exists) {
            return [
                'type' => 4,
                'data' => [
                    'content' => '✅ Du deltager allerede. Held og lykke!',
                    'flags' => 64,
                    'components' => [DiscordNotifier::row(DiscordNotifier::button('Forlad giveaway', 'giveaway:leave:' . $id, 4))],
                ],
            ];
        }

        DB::table('nodexa_discord_giveaway_entries')->insertOrIgnore([
            'giveaway_id' => $id,
            'discord_id' => $discordId,
            'username' => mb_substr((string) ($member['global_name'] ?? $member['username'] ?? ''), 0, 100),
            'user_id' => $userId,
            'created_at' => now(),
        ]);
        $this->bumpCount($g);

        return $this->ephemeral('🎉 Du er med! Vinderen trækkes <t:' . \Carbon\Carbon::parse($g->ends_at)->timestamp . ':R>.');
    }

    public function leave(array $i, int $id): array
    {
        $discordId = (string) (($i['member']['user'] ?? $i['user'] ?? [])['id'] ?? '');
        $g = $this->find($id);
        if ($g && $g->status === 'running') {
            DB::table('nodexa_discord_giveaway_entries')->where('giveaway_id', $id)->where('discord_id', $discordId)->delete();
            $this->bumpCount($g);
        }

        return $this->ephemeral('Du er ikke længere med i giveawayen.');
    }

    /** Updates the participant count on the message, at most every 15 seconds. */
    private function bumpCount(object $g): void
    {
        if (Cache::add('discord-giveaway-edit:' . $g->id, 1, 15)) {
            DiscordNotifier::later(function () use ($g) {
                sleep(2);
                $this->refresh($this->find($g->id));
            });
        }
    }

    private function ephemeral(string $text): array
    {
        return ['type' => 4, 'data' => ['content' => $text, 'flags' => 64, 'allowed_mentions' => ['parse' => []]]];
    }
}
