<?php

namespace Pterodactyl\Services\Nodexa\Discord;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\SupportDepartment;
use Pterodactyl\Models\SupportSetting;
use Pterodactyl\Models\SupportTicket;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\Nodexa\NodexaEventService;
use Pterodactyl\Services\Nodexa\WalletService;
use Pterodactyl\Services\Support\SupportAccess;
use Pterodactyl\Services\Support\TicketWorkflow;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Handles every slash command, button and modal the bot receives.
 *
 * Identity: a Discord user only acts as the NordicNode account they linked on
 * the website (OAuth). Every action then runs through the panel's normal
 * permission checks — server policies, ticket access and support roles.
 */
class DiscordCommands
{
    private const EPHEMERAL = 64;

    private const POWER = ['start' => 'Start', 'restart' => 'Genstart', 'stop' => 'Stop', 'kill' => 'Tving stop'];

    public function __construct(
        private DiscordClient $client,
        private TicketWorkflow $tickets,
        private SupportAccess $support,
        private NodexaEventService $events,
    ) {
    }

    /** Slash command definitions sent to Discord by "Registrér kommandoer". */
    public static function definitions(): array
    {
        $server = ['type' => 3, 'name' => 'server', 'description' => 'Vælg en af dine servere', 'required' => true, 'autocomplete' => true];

        return [
            ['name' => 'link', 'type' => 1, 'description' => 'Forbind Discord med din konto på hjemmesiden'],
            ['name' => 'unlink', 'type' => 1, 'description' => 'Fjern forbindelsen mellem Discord og din konto'],
            ['name' => 'servers', 'type' => 1, 'description' => 'Se dine servere og VPS med live status'],
            ['name' => 'status', 'type' => 1, 'description' => 'Live status for en server', 'options' => [$server]],
            ['name' => 'power', 'type' => 1, 'description' => 'Start, stop eller genstart en server', 'options' => [
                $server,
                ['type' => 3, 'name' => 'handling', 'description' => 'Hvad skal der ske?', 'required' => true, 'choices' => [
                    ['name' => 'Start', 'value' => 'start'],
                    ['name' => 'Genstart', 'value' => 'restart'],
                    ['name' => 'Stop', 'value' => 'stop'],
                    ['name' => 'Tving stop', 'value' => 'kill'],
                ]],
            ]],
            ['name' => 'konto', 'type' => 1, 'description' => 'Saldo, ubetalte fakturaer, tjenester og tickets'],
            ['name' => 'ticket', 'type' => 1, 'description' => 'Opret en support-ticket', 'options' => [
                ['type' => 3, 'name' => 'afdeling', 'description' => 'Hvilken afdeling?', 'required' => false, 'autocomplete' => true],
            ]],
            ['name' => 'tickets', 'type' => 1, 'description' => 'Se og svar på dine åbne tickets'],
            ['name' => 'dm', 'type' => 1, 'description' => 'Få notifikationer fra hjemmesiden som Discord-DM', 'options' => [
                ['type' => 5, 'name' => 'til', 'description' => 'Til eller fra', 'required' => true],
            ]],
        ];
    }

    // ================================================================== responses

    private function reply(string|array $content, bool $ephemeral = true, array $components = []): array
    {
        $data = is_string($content) ? ['content' => $content] : $content;
        if ($components) {
            $data['components'] = $components;
        }
        if ($ephemeral) {
            $data['flags'] = self::EPHEMERAL;
        }
        $data['allowed_mentions'] = ['parse' => []];

        return ['type' => 4, 'data' => $data];
    }

    /** "Bot is thinking…" now, then the real answer once $work has run. */
    private function defer(array $interaction, \Closure $work): array
    {
        $token = (string) $interaction['token'];
        DiscordNotifier::later(function () use ($token, $work) {
            try {
                $result = $work();
            } catch (\Throwable $e) {
                $result = $this->failure($e);
            }
            $message = is_string($result) ? ['content' => $result] : $result;
            $message += ['components' => [], 'embeds' => []];
            $this->client->editOriginal($token, $message);
        });

        return ['type' => 5, 'data' => ['flags' => self::EPHEMERAL]];
    }

    private function failure(\Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return '⚠️ ' . collect($e->errors())->flatten()->first();
        }
        if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
            return '🔍 Det blev ikke fundet.';
        }
        if ($e instanceof HttpExceptionInterface) {
            return match ($e->getStatusCode()) {
                403 => '⛔ Det har du ikke adgang til.',
                404 => '🔍 Det blev ikke fundet.',
                409 => '⏳ Serveren er suspenderet, installeres eller flyttes lige nu. Prøv igen senere.',
                default => '⚠️ ' . ($e->getMessage() ?: 'Det kunne ikke lade sig gøre.'),
            };
        }
        report($e);

        return '⚠️ Noget gik galt. Prøv igen, eller brug hjemmesiden.';
    }

    private function modal(string $customId, string $title, array $inputs): array
    {
        return ['type' => 9, 'data' => [
            'custom_id' => $customId,
            'title' => mb_substr($title, 0, 45),
            'components' => array_map(fn ($input) => ['type' => 1, 'components' => [$input + ['type' => 4]]], $inputs),
        ]];
    }

    // ================================================================== identity

    private function discordUser(array $i): array
    {
        return $i['member']['user'] ?? $i['user'] ?? [];
    }

    private function account(array $i): ?User
    {
        $id = (string) ($this->discordUser($i)['id'] ?? '');
        if ($id === '' || !DiscordNotifier::linksReady()) {
            return null;
        }
        $userId = DB::table('nodexa_discord_links')->where('discord_id', $id)->value('user_id');

        return $userId ? User::query()->find($userId) : null;
    }

    private function notLinked(): array
    {
        return $this->reply(
            '🔗 Din Discord er ikke forbundet med en konto endnu. Tryk på knappen, log ind, og prøv igen.',
            components: [DiscordNotifier::row(DiscordNotifier::linkButton('Forbind konto', route('store.client.discord.link')))],
        );
    }

    private static function options(array $i): array
    {
        $out = [];
        foreach ($i['data']['options'] ?? [] as $option) {
            $out[$option['name']] = $option['value'] ?? null;
        }

        return $out;
    }

    private function server(User $user, string $identifier): Server
    {
        $server = $user->accessibleServers()->where(function ($q) use ($identifier) {
            $q->where('servers.uuidShort', $identifier)->orWhere('servers.uuid', $identifier);
        })->first();
        abort_unless($server, 404);

        return $server;
    }

    // ================================================================== dispatch

    public function command(array $i): array
    {
        $name = $i['data']['name'] ?? '';
        if ($name === 'link') {
            return $this->link($i);
        }
        $user = $this->account($i);
        if (!$user) {
            return $this->notLinked();
        }
        $o = self::options($i);

        return match ($name) {
            'unlink' => $this->unlink($i, $user),
            'servers' => $this->defer($i, fn () => $this->servers($user)),
            'status' => $this->defer($i, fn () => $this->status($user, (string) ($o['server'] ?? ''))),
            'power' => $this->defer($i, fn () => $this->power($user, (string) ($o['server'] ?? ''), (string) ($o['handling'] ?? ''))),
            'konto' => $this->reply($this->overview($user)),
            'ticket' => $this->newTicketModal((string) ($o['afdeling'] ?? '')),
            'tickets' => $this->reply($this->ticketList($user)),
            'dm' => $this->dm($user, (bool) ($o['til'] ?? true)),
            default => $this->reply('Ukendt kommando. Kør "Registrér kommandoer" i admin-panelet igen.'),
        };
    }

    public function component(array $i): array
    {
        // Giveaways decide for themselves whether a linked account is needed.
        if (preg_match('/^giveaway:(join|leave):(\d+)$/', (string) ($i['data']['custom_id'] ?? ''), $g)) {
            $giveaways = app(DiscordGiveaways::class);

            return $g[1] === 'join' ? $giveaways->join($i, (int) $g[2]) : $giveaways->leave($i, (int) $g[2]);
        }

        $user = $this->account($i);
        if (!$user) {
            return $this->notLinked();
        }
        $parts = explode(':', (string) ($i['data']['custom_id'] ?? ''));

        return match ($parts[0] . ':' . ($parts[1] ?? '')) {
            'ticket:reply' => $this->replyModal((int) ($parts[2] ?? 0), $user),
            'ticket:close' => $this->defer($i, fn () => $this->closeTicket($user, (int) ($parts[2] ?? 0))),
            'power:start', 'power:restart', 'power:stop', 'power:kill' => $this->defer($i, fn () => $this->power($user, (string) ($parts[2] ?? ''), $parts[1])),
            'status:refresh' => $this->defer($i, fn () => $this->status($user, (string) ($parts[2] ?? ''))),
            default => $this->reply('Knappen er udløbet.'),
        };
    }

    public function modalSubmit(array $i): array
    {
        $user = $this->account($i);
        if (!$user) {
            return $this->notLinked();
        }
        $values = [];
        foreach ($i['data']['components'] ?? [] as $row) {
            foreach ($row['components'] ?? [] as $input) {
                $values[$input['custom_id']] = trim((string) ($input['value'] ?? ''));
            }
        }
        $parts = explode(':', (string) ($i['data']['custom_id'] ?? ''));

        return match ($parts[0] . ':' . ($parts[1] ?? '')) {
            'ticket:new' => $this->defer($i, fn () => $this->createTicket($user, $parts[2] ?? '', $values)),
            'ticket:reply' => $this->defer($i, fn () => $this->replyTicket($user, (int) ($parts[2] ?? 0), $values['message'] ?? '')),
            default => $this->reply('Formularen er udløbet.'),
        };
    }

    public function autocomplete(array $i): array
    {
        $focused = collect($i['data']['options'] ?? [])->firstWhere('focused', true) ?? [];
        $query = mb_strtolower(trim((string) ($focused['value'] ?? '')));
        $choices = [];

        if (($focused['name'] ?? '') === 'afdeling') {
            $choices = SupportDepartment::query()->where('enabled', true)->where('hidden', false)->orderBy('name')->get(['key', 'name'])
                ->filter(fn ($d) => $query === '' || str_contains(mb_strtolower($d->name), $query))
                ->map(fn ($d) => ['name' => mb_substr($d->name, 0, 100), 'value' => $d->key]);
        } elseif ($user = $this->account($i)) {
            $choices = $user->accessibleServers()
                ->when($query !== '', fn ($q) => $q->where(fn ($w) => $w->where('servers.name', 'like', '%' . addcslashes($query, '%_\\') . '%')->orWhere('servers.uuidShort', 'like', addcslashes($query, '%_\\') . '%')))
                ->orderBy('servers.name')->limit(25)->get(['servers.name', 'servers.uuidShort'])
                ->map(fn ($s) => ['name' => mb_substr($s->name . ' (' . $s->uuidShort . ')', 0, 100), 'value' => $s->uuidShort]);
        }

        return ['type' => 8, 'data' => ['choices' => collect($choices)->take(25)->values()->all()]];
    }

    // ================================================================== account

    private function link(array $i): array
    {
        $user = $this->account($i);
        if ($user) {
            return $this->reply("✅ Din Discord er forbundet med **{$user->username}** ({$user->email}).\nBrug `/unlink` for at fjerne forbindelsen.");
        }

        return $this->notLinked();
    }

    private function unlink(array $i, User $user): array
    {
        $discordId = (string) $this->discordUser($i)['id'];
        DB::table('nodexa_discord_links')->where('user_id', $user->id)->delete();
        DiscordNotifier::removeRole($discordId);
        $this->events->audit($user->id, 'discord', 'discord.unlinked', 'Discord unlinked from Discord');

        return $this->reply('🔓 Forbindelsen er fjernet. Du kan forbinde igen med `/link`.');
    }

    private function dm(User $user, bool $on): array
    {
        DB::table('nodexa_discord_links')->where('user_id', $user->id)->update(['dm_enabled' => $on, 'updated_at' => now()]);

        return $this->reply($on
            ? '🔔 Du får nu notifikationer fra hjemmesiden som DM. Botten skal dele en Discord-server med dig, og DM fra servermedlemmer skal være slået til.'
            : '🔕 DM-notifikationer er slået fra.');
    }

    private function money(float $amount, string $currency = 'DKK'): string
    {
        return number_format($amount, 2, ',', '.') . ' ' . ($currency === 'DKK' ? 'kr' : $currency);
    }

    private function overview(User $user): array
    {
        $fields = [];
        if (Schema::hasTable('nodexa_wallets')) {
            $fields['💰 Wallet'] = $this->money(app(WalletService::class)->balanceCents($user->id) / 100);
        }
        if (Schema::hasTable('nodexa_invoices')) {
            $unpaid = DB::table('nodexa_invoices')->where('user_id', $user->id)->whereIn('status', ['unpaid', 'overdue']);
            $count = (clone $unpaid)->count();
            $fields['🧾 Ubetalt'] = $count ? $count . ' faktura(er) · ' . $this->money((float) (clone $unpaid)->sum('total')) : 'Intet';
        }
        $fields['🎮 Servere'] = (string) $user->accessibleServers()->count();
        if (Schema::hasTable('nodexa_flax_services')) {
            $fields['☁️ VPS'] = (string) DB::table('nodexa_flax_services')->where('user_id', $user->id)->whereNotIn('status', ['cancelled', 'terminated'])->count();
        }
        $fields['🎫 Åbne tickets'] = (string) SupportTicket::query()->where('user_id', $user->id)->where('status', '!=', 'closed')->count();
        $fields['🔐 2FA'] = $user->use_totp ? 'Slået til' : 'Slået fra – slå det til på hjemmesiden';

        return [
            'embeds' => [DiscordNotifier::embed('Hej ' . (trim($user->name_first) ?: $user->username), 'Her er et overblik over din konto.', null, $fields)],
            'components' => [DiscordNotifier::row(
                DiscordNotifier::linkButton('Kundeområde', url('/client')),
                DiscordNotifier::linkButton('Fakturaer', url('/client/billing')),
            )],
        ];
    }

    // ================================================================== servers

    private static function bytes(float|int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 1, ',', '.') . ' GB';
        }

        return number_format($bytes / 1048576, 0, ',', '.') . ' MB';
    }

    private static function limit(int $mb): string
    {
        return $mb > 0 ? self::bytes($mb * 1048576) : '∞';
    }

    private static function state(string $state): string
    {
        return match ($state) {
            'running' => '🟢 Kører',
            'starting' => '🟡 Starter',
            'stopping' => '🟡 Stopper',
            'suspended' => '⛔ Suspenderet',
            'installing' => '🔧 Installerer',
            'unknown' => '⚪ Ukendt',
            default => '🔴 Stoppet',
        };
    }

    private function details(Server $server): ?array
    {
        if ($server->isSuspended()) {
            return ['state' => 'suspended'];
        }
        if (!$server->isInstalled()) {
            return ['state' => 'installing'];
        }
        try {
            return Cache::remember("resources:$server->uuid", now()->addSeconds(20), fn () => app(DaemonServerRepository::class)->setServer($server)->getDetails());
        } catch (\Throwable) {
            return null;
        }
    }

    private function servers(User $user): array
    {
        $servers = $user->accessibleServers()->orderBy('servers.name')->limit(15)->get();
        $lines = $servers->map(function (Server $s) {
            $d = $this->details($s);
            $state = self::state($d['state'] ?? 'unknown');
            $ram = isset($d['utilization']) ? self::bytes((float) Arr::get($d, 'utilization.memory_bytes', 0)) . ' / ' . self::limit((int) $s->memory) : self::limit((int) $s->memory);

            return "**{$s->name}** `{$s->uuidShort}`\n{$state} · RAM {$ram}";
        });

        $vps = Schema::hasTable('nodexa_flax_services')
            ? DB::table('nodexa_flax_services as v')->leftJoin('nodexa_flax_products as p', 'p.id', '=', 'v.product_id')
                ->where('v.user_id', $user->id)->whereNotIn('v.status', ['cancelled', 'terminated', 'expired', 'failed'])
                ->orderBy('v.hostname')->limit(10)->get(['v.hostname', 'v.status', 'p.vcpu', 'p.memory_mb'])
            : collect();
        $vpsLines = $vps->map(fn ($v) => "**{$v->hostname}**\n" . ($v->status === 'active' ? '🟢 Aktiv' : '🟡 ' . ucfirst((string) $v->status))
            . ($v->vcpu ? " · {$v->vcpu} vCPU" : '') . ($v->memory_mb ? ' · ' . self::limit((int) $v->memory_mb) . ' RAM' : ''));

        $description = ($lines->isEmpty() ? '_Ingen gameservere._' : $lines->implode("\n\n"))
            . "\n\n__**VPS**__\n" . ($vpsLines->isEmpty() ? '_Ingen aktive VPS._' : $vpsLines->implode("\n\n"));

        return [
            'embeds' => [DiscordNotifier::embed('🎮 Dine servere', $description)],
            'components' => [DiscordNotifier::row(DiscordNotifier::linkButton('Åbn panelet', url('/')))],
        ];
    }

    private function status(User $user, string $identifier): array
    {
        $server = $this->server($user, $identifier);
        $d = $this->details($server);
        $state = $d['state'] ?? 'unknown';
        $fields = [
            'Status' => self::state($state),
            'CPU' => isset($d['utilization']) ? number_format((float) Arr::get($d, 'utilization.cpu_absolute', 0), 1, ',', '.') . ' %' . ($server->cpu > 0 ? ' / ' . $server->cpu . ' %' : '') : null,
            'RAM' => isset($d['utilization']) ? self::bytes((float) Arr::get($d, 'utilization.memory_bytes', 0)) . ' / ' . self::limit((int) $server->memory) : self::limit((int) $server->memory),
            'Disk' => isset($d['utilization']) ? self::bytes((float) Arr::get($d, 'utilization.disk_bytes', 0)) . ' / ' . self::limit((int) $server->disk) : self::limit((int) $server->disk),
            'Oppetid' => ($state === 'running' && ($ms = (int) Arr::get($d ?? [], 'utilization.uptime', 0)) > 0) ? \Carbon\CarbonInterval::milliseconds($ms)->cascade()->forHumans(['short' => true, 'parts' => 2]) : null,
            'Adresse' => $server->allocation ? $server->allocation->alias . ':' . $server->allocation->port : null,
        ];
        if ($d === null) {
            $fields['Status'] = '⚪ Noden svarer ikke lige nu';
        }

        $id = $server->uuidShort;
        $buttons = [];
        if (in_array($state, ['offline', 'unknown'], true) || $d === null) {
            $buttons[] = DiscordNotifier::button('Start', "power:start:$id", 3);
        }
        if (in_array($state, ['running', 'starting'], true)) {
            $buttons[] = DiscordNotifier::button('Genstart', "power:restart:$id", 1);
            $buttons[] = DiscordNotifier::button('Stop', "power:stop:$id", 4);
        }
        $buttons[] = DiscordNotifier::button('Opdatér', "status:refresh:$id");
        $buttons[] = DiscordNotifier::linkButton('Konsol', url('/server/' . $id));

        return [
            'embeds' => [DiscordNotifier::embed($server->name, null, $state === 'running' ? DiscordNotifier::GOOD : null, $fields)],
            'components' => [DiscordNotifier::row(...$buttons)],
        ];
    }

    private function power(User $user, string $identifier, string $signal): string
    {
        abort_unless(isset(self::POWER[$signal]), 422, 'Ukendt handling.');
        $server = $this->server($user, $identifier);
        $permission = Task::permissionForAction(Task::ACTION_POWER, $signal);
        abort_unless($permission && $user->can($permission, $server), 403);
        $server->validateCurrentState();

        app(DaemonPowerRepository::class)->setServer($server)->send($signal);
        Cache::forget("resources:$server->uuid");

        Activity::event('server:power.' . $signal)->subject($server)->actor($user)->property('source', 'discord')->log();

        return match ($signal) {
            'start' => "▶️ **{$server->name}** starter.",
            'restart' => "🔄 **{$server->name}** genstarter.",
            'stop' => "⏹️ **{$server->name}** stopper.",
            default => "⛔ **{$server->name}** er tvunget til at stoppe.",
        } . ' Brug `/status` for at følge med.';
    }

    // ================================================================== tickets

    private function newTicketModal(string $department): array
    {
        $dept = SupportDepartment::query()->where('enabled', true)->where('hidden', false)
            ->when($department !== '', fn ($q) => $q->where('key', $department))
            ->orderBy('name')->first();
        if (!$dept) {
            return $this->reply('Der er ingen åbne support-afdelinger lige nu.');
        }

        return $this->modal('ticket:new:' . $dept->key, 'Ny ticket · ' . $dept->name, [
            ['custom_id' => 'subject', 'style' => 1, 'label' => 'Emne', 'min_length' => 3, 'max_length' => 160, 'required' => true],
            ['custom_id' => 'message', 'style' => 2, 'label' => 'Beskriv problemet', 'min_length' => 10, 'max_length' => 4000, 'required' => true,
                'placeholder' => 'Hvad sker der, hvilken server drejer det sig om, og hvad har du prøvet?'],
        ]);
    }

    private function createTicket(User $user, string $department, array $values): array
    {
        $ticket = $this->tickets->create($user, [
            'subject' => mb_substr($values['subject'] ?? '', 0, 160),
            'department' => $department,
            'priority' => 'normal',
            'message' => $values['message'] ?? '',
        ]);

        return [
            'content' => "✅ Ticket **{$ticket->ticket_number}** er oprettet. Du får svaret som DM og på hjemmesiden.",
            'components' => [DiscordNotifier::row(DiscordNotifier::linkButton('Åbn ticket', url('/client/tickets/' . $ticket->id)))],
        ];
    }

    private function ticketList(User $user): array
    {
        $open = SupportTicket::query()->where('user_id', $user->id)->where('status', '!=', 'closed')->latest('last_reply_at')->limit(10)->get();
        if ($open->isEmpty()) {
            return ['content' => 'Du har ingen åbne tickets. Opret en med `/ticket`.'];
        }
        $label = fn (string $s) => match ($s) {
            'answered', 'waiting_customer' => '💬 Afventer dit svar',
            'customer_reply' => '⏳ Afventer support',
            default => '🆕 Åben',
        };

        return [
            'embeds' => [DiscordNotifier::embed('🎫 Dine åbne tickets', $open->map(fn ($t) => "**{$t->ticket_number}** · {$t->subject}\n" . $label($t->status))->implode("\n\n"))],
            'components' => [DiscordNotifier::row(...$open->take(5)->map(fn ($t) => DiscordNotifier::button('Svar ' . $t->ticket_number, 'ticket:reply:' . $t->id, 1))->all())],
        ];
    }

    /** "customer" if it is the user's own ticket, "staff" if they may answer it, else 403. */
    private function role(User $user, SupportTicket $ticket): string
    {
        if ($ticket->user_id === $user->id) {
            return 'customer';
        }
        $this->support->authorize($user, $ticket, true);

        return 'staff';
    }

    private function replyModal(int $id, User $user): array
    {
        $ticket = SupportTicket::query()->find($id);
        if (!$ticket) {
            return $this->reply('Ticketen findes ikke længere.');
        }
        try {
            $this->role($user, $ticket);
        } catch (\Throwable $e) {
            return $this->reply($this->failure($e));
        }

        return $this->modal('ticket:reply:' . $ticket->id, 'Svar · ' . $ticket->ticket_number, [
            ['custom_id' => 'message', 'style' => 2, 'label' => mb_substr($ticket->subject, 0, 45), 'min_length' => 2, 'max_length' => 4000, 'required' => true],
        ]);
    }

    private function replyTicket(User $user, int $id, string $message): string
    {
        $ticket = SupportTicket::query()->findOrFail($id);
        abort_if($ticket->merged_into_id, 422, 'Ticketen er slået sammen med en anden.');
        if ($this->role($user, $ticket) === 'staff') {
            if ($ticket->status === 'closed') {
                $this->tickets->changeStatus($ticket, $user, 'open', 'Reopened from Discord');
                $ticket->refresh();
            }
            $this->tickets->reply($ticket, $user, $message, staff: true, status: 'answered');

            return "✅ Dit svar er sendt til kunden på **{$ticket->ticket_number}**.";
        }

        if ($ticket->status === 'closed') {
            abort_unless(SupportSetting::value('allow_reopen', '1') === '1', 422, 'Ticketen er lukket.');
            $this->tickets->changeStatus($ticket, $user, 'open', 'Reopened by customer from Discord', customer: true);
            $ticket->refresh();
        }
        $this->tickets->reply($ticket, $user, $message);

        return "✅ Dit svar er sendt på **{$ticket->ticket_number}**. Support får besked.";
    }

    private function closeTicket(User $user, int $id): string
    {
        $ticket = SupportTicket::query()->findOrFail($id);
        if ($ticket->status === 'closed') {
            return "Ticket **{$ticket->ticket_number}** er allerede lukket.";
        }
        if ($this->role($user, $ticket) === 'staff') {
            $this->tickets->changeStatus($ticket, $user, 'closed', 'Closed from Discord');
        } else {
            abort_if($ticket->departmentConfig?->prevent_client_close, 403);
            $this->tickets->changeStatus($ticket, $user, 'closed', 'Closed by customer from Discord', customer: true);
        }

        return "🔒 Ticket **{$ticket->ticket_number}** er lukket.";
    }
}
