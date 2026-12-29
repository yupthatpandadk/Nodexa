<?php

namespace Pterodactyl\Services\Nodexa;

use Pterodactyl\Models\User;

/**
 * The common module directory. Links are conveniences, not authorization:
 * the target routes continue to enforce their own middleware and policies.
 */
final class PlatformNavigation
{
    private const CUSTOMER = [
        ['store.home', 'Webshop', 'Se og bestil hostingprodukter.'],
        ['store.client', 'Kundeområde', 'Overblik over din konto.'],
        ['store.client.services', 'Mine services', 'Gameservere, VPS og serviceadministration.'],
        ['store.client.servers', 'Game Panel', 'Konsol, filer, databaser og backups på dine servere.'],
        ['store.client.vps', 'VPS', 'Administrér dine virtuelle servere.'],
        ['store.client.invoices', 'Fakturaer', 'Se og betal fakturaer.'],
        ['store.client.billing', 'Billing', 'Abonnementer, ordrer og betalinger.'],
        ['store.client.hub', 'Services Hub', 'Notifikationer, organisationer og integrationer.'],
        ['store.client.tickets', 'Support', 'Opret og følg dine tickets.'],
        ['store.client.ai', 'Nodexa AI', 'Assistance med hosting og serverdrift.'],
        ['store.client.profile', 'Profil', 'Konto og sikkerhed.'],
        ['store.status', 'Driftsstatus', 'Publiceret status for platformen.'],
    ];

    // null means owner only; '*' means any authenticated staff member.
    private const ADMIN = [
        ['admin.index', 'Adminpanel', 'Overblik og administration.', '*'],
        ['admin.store', 'Storefront & Billing', 'Produkter, betalinger og ordrer.', 'store.view'],
        ['admin.operations', 'Operations Center', 'Driftsstatus og automatisering.', 'operations.view'],
        ['admin.servers', 'Gameservere', 'Administrér servere og installationer.', 'servers.view'],
        ['admin.nodes', 'Node Management', 'Kapacitet, noder og deployment.', 'nodes.view'],
        ['admin.databases', 'Databasehåndtering', 'Databasehosts og serverdatabaser.', 'databases.view'],
        ['admin.users', 'Kunder', 'Konti og kundeadministration.', 'users.view'],
        ['admin.tickets', 'Support', 'Kundesupport og tickets.', 'tickets.view'],
        ['admin.proxmox', 'Proxmox / VPS', 'Virtualisering og VM-templates.', null],
        ['admin.flax-reseller', 'VPS Reseller', 'Eksterne VPS-services.', 'flax_reseller.view'],
        ['admin.ai', 'AI Control Center', 'Provider, model og AI-rettigheder.', null],
        ['admin.updates', 'Installer & Updater', 'Versioner, opdateringer og logs.', null],
        ['admin.backups', 'Panel-backups', 'Databasebackups og offsite-kopier.', null],
        ['admin.settings', 'Indstillinger', 'Fælles platformskonfiguration.', null],
        ['admin.roles', 'Roller & rettigheder', 'Administrativ adgang.', 'roles.view'],
        ['admin.docs', 'Dokumentation', 'Installation og driftsvejledning.', '*'],
    ];

    public static function customer(bool $aiAvailable): array
    {
        return array_values(array_filter(self::CUSTOMER, fn (array $module) => $module[0] !== 'store.client.ai' || $aiAvailable));
    }

    public static function admin(User $user): array
    {
        if (!$user->hasAdminAccess()) {
            return [];
        }

        return array_values(array_filter(self::ADMIN, fn (array $module) => $user->root_admin
            || $module[3] === '*'
            || ($module[3] !== null && $user->hasPermission($module[3]))));
    }
}
