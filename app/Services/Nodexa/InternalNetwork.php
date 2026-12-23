<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;

/**
 * Internal addresses for a proxy (BungeeCord, Velocity, Waterfall) and its
 * backend servers on the same node.
 *
 * A server's internal address is, in order:
 *  - the allocation's own IP when it is private (10.x, 172.16–31.x, 192.168.x);
 *  - the node's internal IP set by an admin under Admin → Interne IP'er;
 *  - the Wings Docker gateway (172.18.0.1) when the allocation listens on 0.0.0.0.
 * Otherwise there is none (a public IP bound directly is already the address).
 *
 * Admins can hide internal addresses for everyone, or per node.
 */
final class InternalNetwork
{
    public const DOCKER_GATEWAY = '172.18.0.1';
    private const KEY = 'nodexa:network:internal';

    /** @var array{enabled: bool, nodes: array<int, array{ip: string, show: bool}>}|null */
    private static ?array $cache = null;

    /** @return array{enabled: bool, nodes: array<int, array{ip: string, show: bool}>} */
    public static function settings(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $raw = json_decode((string) DB::table('settings')->where('key', self::KEY)->value('value'), true);
        } catch (\Throwable) {
            $raw = null;
        }
        $nodes = [];
        foreach ((array) ($raw['nodes'] ?? []) as $id => $node) {
            $nodes[(int) $id] = ['ip' => (string) ($node['ip'] ?? ''), 'show' => (bool) ($node['show'] ?? true)];
        }

        return self::$cache = ['enabled' => (bool) ($raw['enabled'] ?? true), 'nodes' => $nodes];
    }

    /** @param array<int, array{ip?: string, show?: bool}> $nodes */
    public static function save(bool $enabled, array $nodes): void
    {
        $clean = [];
        foreach ($nodes as $id => $node) {
            $ip = trim((string) ($node['ip'] ?? ''));
            if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                throw new \InvalidArgumentException('"' . $ip . '" er ikke en gyldig IPv4-adresse.');
            }
            $clean[(int) $id] = ['ip' => $ip, 'show' => (bool) ($node['show'] ?? false)];
        }
        DB::table('settings')->updateOrInsert(['key' => self::KEY], ['value' => json_encode(['enabled' => $enabled, 'nodes' => $clean])]);
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function visibleOn(int $nodeId): bool
    {
        $s = self::settings();

        return $s['enabled'] && ($s['nodes'][$nodeId]['show'] ?? true);
    }

    public static function isPrivate(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE) === false
            && !str_starts_with($ip, '0.');
    }

    /** The internal IP for an allocation IP on a node, whether or not customers may see it. */
    public static function ipFor(string $allocationIp, int $nodeId): ?string
    {
        if (self::isPrivate($allocationIp)) {
            return $allocationIp;
        }
        $override = self::settings()['nodes'][$nodeId]['ip'] ?? '';
        if ($override !== '') {
            return $override;
        }

        return in_array($allocationIp, ['0.0.0.0', '::', ''], true) ? self::DOCKER_GATEWAY : null;
    }

    /** "ip:port" to show a customer, or null when there is none or it is hidden. */
    public static function addressFor(?object $allocation, int $nodeId): ?string
    {
        if (!$allocation || !self::visibleOn($nodeId)) {
            return null;
        }
        $ip = self::ipFor((string) $allocation->ip, $nodeId);

        return $ip !== null ? $ip . ':' . $allocation->port : null;
    }

    /** Allocations on a node bound straight to a public IP (these have no internal address). */
    public static function publicAllocations(int $nodeId): \Illuminate\Support\Collection
    {
        return DB::table('allocations')->where('node_id', $nodeId)->get()
            ->filter(fn ($a) => !in_array($a->ip, ['0.0.0.0', '::', ''], true) && !self::isPrivate((string) $a->ip))
            ->values();
    }

    /**
     * Move a node's public allocations to 0.0.0.0 and keep the public IP as the
     * alias, so customers see the same address and also get 172.18.0.1:port
     * as their internal address. A server uses it from its next start.
     *
     * @return array{changed: int, servers: list<string>}
     */
    public static function convertNode(int $nodeId): array
    {
        $public = self::publicAllocations($nodeId);
        if ($public->isEmpty()) {
            throw new \RuntimeException('Noden har ingen porte på en offentlig IP.');
        }
        $taken = DB::table('allocations')->where('node_id', $nodeId)->where('ip', '0.0.0.0')->pluck('port')->map(fn ($p) => (int) $p)->all();
        $clash = $public->groupBy('port')->filter(fn ($g, $port) => $g->count() > 1 || in_array((int) $port, $taken, true))->keys()->sort()->values();
        if ($clash->isNotEmpty()) {
            throw new \RuntimeException('Disse porte findes på mere end én IP og kan ikke flyttes til 0.0.0.0: ' . $clash->take(15)->implode(', ') . ($clash->count() > 15 ? ' …' : '') . '. Slet eller flyt dem først.');
        }
        DB::transaction(function () use ($public) {
            foreach ($public as $a) {
                DB::table('allocations')->where('id', $a->id)->update([
                    'ip' => '0.0.0.0',
                    'ip_alias' => $a->ip_alias ?: $a->ip,
                    'updated_at' => now(),
                ]);
            }
        });
        $servers = DB::table('servers')->whereIn('id', $public->pluck('server_id')->filter()->unique())->orderBy('name')->pluck('name')->all();

        return ['changed' => $public->count(), 'servers' => $servers];
    }
}
