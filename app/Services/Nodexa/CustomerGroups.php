<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer groups (kundegrupper) like in WHMCS: a group can give its members
 * a percentage discount on new orders, send their orders to manual review,
 * or let them skip the fraud check (trusted customers).
 */
final class CustomerGroups
{
    public static function forUser(?int $userId): ?object
    {
        if (!$userId) {
            return null;
        }
        try {
            return Schema::hasTable('nodexa_customer_group_users')
                ? DB::table('nodexa_customer_group_users as m')->join('nodexa_customer_groups as g', 'g.id', '=', 'm.group_id')
                    ->where('m.user_id', $userId)->first(['g.*'])
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function discountPercent(?int $userId): float
    {
        return max(0.0, min(100.0, (float) (self::forUser($userId)->discount_percent ?? 0)));
    }

    public static function assign(int $userId, ?int $groupId): void
    {
        if ($groupId) {
            DB::table('nodexa_customer_group_users')->updateOrInsert(['user_id' => $userId], ['group_id' => $groupId, 'updated_at' => now(), 'created_at' => now()]);
        } else {
            DB::table('nodexa_customer_group_users')->where('user_id', $userId)->delete();
        }
    }

    /** Kept for callers; groups are no longer cached. */
    public static function flush(): void
    {
    }
}
