<?php

namespace Pterodactyl\Services\Nodexa\Ai;

use Pterodactyl\Models\User;

/** Static navigation guidance only; never forwards account data or page contents. */
final class AiPlatformContext
{
    private const CUSTOMER = [
        'storefront' => 'The user is browsing the storefront. Help locate hosting products; never invent prices.',
        'services' => 'The user is in the services workspace. Direct them to Mine services or the relevant game-server or VPS page.',
        'billing' => 'The user is in billing. Explain invoices, subscriptions, wallet and orders. Direct users to /client/invoices or /client/billing. Do not claim to know payment state or request card information.',
        'support' => 'The user is in support. Explain how to open and follow a ticket and use the knowledge base.',
        'game-panel' => 'The user is in the game panel. Explain console, files, databases, backups and schedules. Live reads and power commands remain permission-checked.',
    ];

    private const STAFF = [
        'admin-billing' => ['store.view', 'The user is in Storefront & Billing. Explain products, payment configuration and test-mode checkout. Do not request Stripe keys or claim access to orders.'],
        'admin-nodes' => ['nodes.view', 'The user is in Node Management. Explain node health, allocations, HTTPS and the owner-only enrollment procedure; never request or return credentials.'],
        'admin-database' => ['databases.view', 'The user is in Database Management. Explain database hosts, access permissions and backups; never request passwords or show credentials.'],
        'admin-updates' => [null, 'The owner is in Update Center. Explain backup-first updates, installation checks, maintenance mode and pre-migration rollback. Never execute updates or destructive recovery from AI.'],
    ];

    public static function guidance(User $user, ?string $topic): ?string
    {
        if ($topic === null) {
            return null;
        }
        if (isset(self::CUSTOMER[$topic])) {
            return self::CUSTOMER[$topic];
        }
        if (!isset(self::STAFF[$topic]) || !$user->hasAdminAccess()) {
            return null;
        }
        [$permission, $guidance] = self::STAFF[$topic];

        return $user->root_admin || ($permission !== null && $user->hasPermission($permission)) ? $guidance : null;
    }
}
