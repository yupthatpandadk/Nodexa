<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use RuntimeException;

/**
 * An opaque, node-bound, expiring credential. The shared cache must support
 * atomic locks; a process-local array or null store is not suitable in production.
 */
final class NodeEnrollment
{
    public const TTL_SECONDS = 900;

    public function __construct(private Repository $cache)
    {
    }

    public function issue(int $nodeId): string
    {
        $store = $this->cache->getStore();
        if (!$store instanceof LockProvider || $store instanceof \Illuminate\Cache\NullStore || $store instanceof \Illuminate\Cache\ArrayStore) {
            throw new RuntimeException('Node enrollment requires a shared cache with locks.');
        }

        $token = bin2hex(random_bytes(32));
        $key = self::key($token);
        if (!$this->cache->add($key, 'node:' . $nodeId, self::TTL_SECONDS)) {
            throw new RuntimeException('Could not create node enrollment.');
        }

        return $token;
    }

    /** Consume exactly once, only for the node for which it was issued. */
    public function consume(int $nodeId, string $token): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return false;
        }

        $key = self::key($token);
        $store = $this->cache->getStore();
        if (!$store instanceof LockProvider || $store instanceof \Illuminate\Cache\NullStore || $store instanceof \Illuminate\Cache\ArrayStore) {
            return false;
        }
        $lock = $store->lock($key . ':lock', 10);
        if (!$lock->get()) {
            return false;
        }
        try {
            if ($this->cache->get($key) !== 'node:' . $nodeId) {
                return false;
            }

            return $this->cache->forget($key);
        } finally {
            $lock->release();
        }
    }

    private static function key(string $token): string
    {
        return 'nodexa:node-enroll:' . hash('sha256', $token);
    }
}
