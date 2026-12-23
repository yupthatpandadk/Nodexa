<?php

namespace Pterodactyl\Services\Nodexa;

use Carbon\CarbonImmutable;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One WHMCS-style list of everything a customer has: game servers, VPS and
 * CFX EUP keys, each with its billing (subscription) details. Used by the
 * "Mine services" list and the product details page.
 */
class ClientServiceCatalog
{
    public const TYPES = ['server', 'vps', 'eup'];

    /** Normalised status => Danish label. */
    public const STATUS_LABELS = [
        'active' => 'Aktiv',
        'pending' => 'Afventer',
        'suspended' => 'Suspenderet',
        'cancelled' => 'Opsagt',
        'terminated' => 'Afsluttet',
    ];

    public const INTERVAL_LABELS = [
        'monthly' => 'Månedlig',
        'quarterly' => 'Kvartalsvis',
        'semiannually' => 'Halvårlig',
        'yearly' => 'Årlig',
    ];

    /**
     * Every service the user owns or has access to, newest first.
     *
     * @return Collection<int, object>
     */
    public function forUser(User $user): Collection
    {
        return $this->servers($user)
            ->concat($this->vps($user))
            ->concat($this->eup($user))
            ->sortByDesc(fn ($service) => $service->registered_at?->getTimestamp() ?? 0)
            ->values();
    }

    /** A single service of the user, or null when it is not theirs. */
    public function find(User $user, string $type, int $id): ?object
    {
        if (!in_array($type, self::TYPES, true)) {
            return null;
        }

        $items = match ($type) {
            'server' => $this->servers($user, $id),
            'vps' => $this->vps($user, $id),
            'eup' => $this->eup($user, $id),
        };

        return $items->first();
    }

    /** Status counts for the sidebar filter, including "all". */
    public function counts(Collection $services): array
    {
        $counts = ['all' => $services->count()];
        foreach (array_keys(self::STATUS_LABELS) as $status) {
            $counts[$status] = $services->where('status', $status)->count();
        }

        return $counts;
    }

    /** Invoices for a service's subscription (and add-ons on a server). */
    public function invoices(object $service, int $userId): Collection
    {
        $query = DB::table('nodexa_invoices')
            ->where('user_id', $userId)
            ->where(fn ($q) => $q->whereNull('hidden_from_client')->orWhere('hidden_from_client', false));

        $subscriptionId = $service->subscription?->id;
        $addonInvoiceIds = $service->type === 'server'
            ? DB::table('nodexa_service_addons')->where('server_id', $service->id)->whereNotNull('invoice_id')->pluck('invoice_id')
            : collect();

        if (!$subscriptionId && $addonInvoiceIds->isEmpty()) {
            return collect();
        }

        return $query
            ->where(function ($q) use ($subscriptionId, $addonInvoiceIds) {
                if ($subscriptionId) {
                    $q->orWhere('subscription_id', $subscriptionId);
                }
                if ($addonInvoiceIds->isNotEmpty()) {
                    $q->orWhereIn('id', $addonInvoiceIds->all());
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get(['id', 'number', 'status', 'total', 'currency', 'due_at', 'paid_at', 'created_at']);
    }

    private function servers(User $user, ?int $id = null): Collection
    {
        $query = $user->accessibleServers()->with(['node', 'allocation'])->orderByDesc('servers.created_at');
        if ($id !== null) {
            $query->where('servers.id', $id);
        }
        $servers = $query->get();
        if ($servers->isEmpty()) {
            return collect();
        }

        $ids = $servers->pluck('id')->all();
        $subscriptions = DB::table('nodexa_subscriptions')
            ->whereIn('server_id', $ids)
            ->where(fn ($q) => $q->whereNull('service_type')->orWhere('service_type', 'game_server'))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'cancel_pending' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->get()
            ->unique('server_id')
            ->keyBy('server_id');
        $orders = DB::table('nodexa_store_orders as o')
            ->leftJoin('nodexa_store_products as p', 'p.id', '=', 'o.product_id')
            ->whereIn('o.server_id', $ids)
            ->orderByDesc('o.id')
            ->get(['o.server_id', 'o.created_at', 'o.payment_method', 'p.name as product_name'])
            ->unique('server_id')
            ->keyBy('server_id');

        $panel = rtrim((string) config('app.url'), '/');

        return $servers->map(function (Server $server) use ($user, $subscriptions, $orders, $panel) {
            $owned = (int) $server->owner_id === (int) $user->id;
            $subscription = $owned ? $subscriptions->get($server->id) : null;
            $order = $orders->get($server->id);
            $address = $server->allocation
                ? ($server->allocation->alias ?: $server->allocation->ip) . ':' . $server->allocation->port
                : null;

            $status = match (true) {
                $server->isSuspended() => 'suspended',
                in_array($server->status, [Server::STATUS_INSTALLING, Server::STATUS_INSTALL_FAILED, Server::STATUS_REINSTALL_FAILED], true) => 'pending',
                default => 'active',
            };

            return $this->make([
                'type' => 'server',
                'id' => (int) $server->id,
                'icon' => 'server',
                'name' => $server->name,
                'product' => CustomerBranding::label($order?->product_name, 'Gameserver'),
                'group' => 'Gameservere',
                'status' => $this->withSubscription($status, $subscription),
                'raw_status' => $server->status ?? 'active',
                'owned' => $owned,
                'address' => $address,
                'internal_address' => InternalNetwork::addressFor($server->allocation, (int) $server->node_id),
                'node_id' => (int) $server->node_id,
                'node' => $server->node?->name,
                'registered_at' => $this->date($order?->created_at ?? $server->created_at),
                'subscription' => $subscription,
                'payment_method' => $order?->payment_method,
                'manage_url' => $panel . '/server/' . $server->uuidShort,
                'manage_label' => 'Åbn i serverpanel',
                'limits' => [
                    'RAM' => $server->memory > 0 ? $this->mb($server->memory) : 'Ubegrænset',
                    'Disk' => $server->disk > 0 ? $this->mb($server->disk) : 'Ubegrænset',
                    'CPU' => $server->cpu > 0 ? $server->cpu . ' %' : 'Ubegrænset',
                    'Databaser' => (string) (int) $server->database_limit,
                    'Backups' => (string) (int) $server->backup_limit,
                ],
                'can_upgrade' => $owned && $status !== 'suspended',
            ]);
        });
    }

    private function vps(User $user, ?int $id = null): Collection
    {
        $query = DB::table('nodexa_flax_services as vps')
            ->leftJoin('nodexa_flax_products as product', 'product.id', '=', 'vps.product_id')
            ->where('vps.user_id', $user->id)
            ->whereNull('vps.admin_archived_at')
            ->whereIn('vps.status', ['awaiting_payment', 'provisioning', 'provisioning_failed', 'active', 'suspended', 'terminated'])
            ->orderByDesc('vps.created_at')
            ->select(['vps.*', 'product.name as product_name']);
        if ($id !== null) {
            $query->where('vps.id', $id);
        }
        $rows = $query->get();
        $subscriptions = $this->subscriptionsById($rows->pluck('subscription_id'));

        return $rows->map(function ($vps) use ($subscriptions) {
            $subscription = $subscriptions->get($vps->subscription_id);
            $info = json_decode((string) ($vps->server_info ?? ''), true) ?: [];
            $ip = $info['primary_ip'] ?? $info['ip'] ?? $info['ipv4'] ?? null;

            $status = match ($vps->status) {
                'active' => 'active',
                'suspended' => 'suspended',
                'terminated' => 'terminated',
                default => 'pending',
            };

            return $this->make([
                'type' => 'vps',
                'id' => (int) $vps->id,
                'icon' => 'cloud',
                'name' => $vps->hostname ?: 'VPS #' . $vps->id,
                'product' => CustomerBranding::label($vps->product_name, 'Nodexa VPS'),
                'group' => 'VPS',
                'status' => $this->withSubscription($status, $subscription),
                'raw_status' => $vps->status,
                'owned' => true,
                'address' => is_string($ip) ? $ip : null,
                'registered_at' => $this->date($vps->provisioned_at ?? $vps->created_at),
                'subscription' => $subscription,
                'manage_url' => route('store.client.vps.show', $vps->id),
                'manage_label' => 'Administrér VPS',
                'can_upgrade' => false,
            ]);
        });
    }

    private function eup(User $user, ?int $id = null): Collection
    {
        $query = DB::table('nodexa_cfx_eup_orders')
            ->where('user_id', $user->id)
            ->whereIn('status', ['awaiting_payment', 'active', 'suspended', 'cancelled'])
            ->orderByDesc('created_at');
        if ($id !== null) {
            $query->where('id', $id);
        }
        $rows = $query->get();
        $subscriptions = $this->subscriptionsById($rows->pluck('subscription_id'));

        return $rows->map(function ($eup) use ($subscriptions) {
            $subscription = $subscriptions->get($eup->subscription_id);
            $status = match ($eup->status) {
                'active' => 'active',
                'suspended' => 'suspended',
                'cancelled' => 'terminated',
                default => 'pending',
            };

            return $this->make([
                'type' => 'eup',
                'id' => (int) $eup->id,
                'icon' => 'key',
                'name' => $eup->description ?: 'CFX EUP Key',
                'product' => 'CFX EUP Key',
                'group' => 'CFX EUP Keys',
                'status' => $this->withSubscription($status, $subscription),
                'raw_status' => $eup->status,
                'owned' => true,
                'registered_at' => $this->date($eup->activated_at ?? $eup->created_at),
                'subscription' => $subscription,
                'fallback_amount' => $eup->monthly_price,
                'fallback_currency' => $eup->currency,
                'manage_url' => route('store.client.eup-keys'),
                'manage_label' => 'Se EUP-key',
                'can_upgrade' => false,
            ]);
        });
    }

    /** A service with a cancelled subscription shows as "Opsagt" until it ends. */
    private function withSubscription(string $status, ?object $subscription): string
    {
        if ($status === 'active' && $subscription && $subscription->status === 'cancel_pending') {
            return 'cancelled';
        }

        return $status;
    }

    private function make(array $data): object
    {
        $subscription = $data['subscription'] ?? null;
        $amount = $subscription->amount ?? $data['fallback_amount'] ?? null;
        $interval = $subscription->interval ?? ($amount !== null ? 'monthly' : null);

        return (object) array_merge([
            'address' => null,
            'internal_address' => null,
            'node_id' => null,
            'node' => null,
            'limits' => [],
            'payment_method' => null,
        ], $data, [
            'status_label' => self::STATUS_LABELS[$data['status']] ?? ucfirst($data['status']),
            'amount' => $amount !== null ? (float) $amount : null,
            'free' => !empty($subscription->free),
            'free_until' => !empty($subscription->free) && !empty($subscription->free_until) ? $this->date($subscription->free_until)?->locale('da')->isoFormat('D. MMM YYYY') : null,
            'currency' => $subscription->currency ?? $data['fallback_currency'] ?? 'DKK',
            'interval' => $interval,
            'interval_label' => $interval ? (self::INTERVAL_LABELS[$interval] ?? $interval) : null,
            'next_due_at' => $subscription && $subscription->status === 'active' && empty($subscription->free) ? $this->date($subscription->next_invoice_at) : null,
            'cancel_at' => $subscription && $subscription->status === 'cancel_pending' ? $this->date($subscription->cancel_at) : null,
            'detail_url' => route('store.client.services.show', [$data['type'], $data['id']]),
        ]);
    }

    private function subscriptionsById(Collection $ids): Collection
    {
        $ids = $ids->filter()->unique()->values();

        return $ids->isEmpty()
            ? collect()
            : DB::table('nodexa_subscriptions')->whereIn('id', $ids->all())->get()->keyBy('id');
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function mb(int $mb): string
    {
        return $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1, ',', '.'), '0'), ',') . ' GB' : $mb . ' MB';
    }
}
