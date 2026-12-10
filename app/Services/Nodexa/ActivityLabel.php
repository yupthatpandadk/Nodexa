<?php

namespace Pterodactyl\Services\Nodexa;

/**
 * Turns raw audit-log keys (auth.login, subscription.cancel_requested,
 * admin.updates.install …) into short Danish labels for customers.
 */
final class ActivityLabel
{
    private const ACTIONS = [
        'auth.login' => 'Logget ind',
        'auth.logout' => 'Logget ud',
        'auth.failed' => 'Mislykket login',
        'invoice.paid' => 'Faktura betalt',
        'subscription.cancel_requested' => 'Opsigelse af abonnement anmodet',
        'subscription.cancel_completed' => 'Abonnement opsagt',
        'subscription.cancel_undone' => 'Opsigelse fortrudt',
        'subscriptions.synced' => 'Abonnementer synkroniseret',
        'order.created' => 'Ordre oprettet',
        'order.cancelled' => 'Ordre annulleret',
        'order.status' => 'Ordrestatus ændret',
        'key.created' => 'Nøgle oprettet',
        'key.assigned' => 'Nøgle tildelt',
        'discord.linked' => 'Discord forbundet',
        'discord.unlinked' => 'Discord afbrudt',
        'discord.settings' => 'Discord-indstillinger ændret',
        'payout.created' => 'Udbetaling oprettet',
        'policy.updated' => 'Backuppolitik opdateret',
        'server.attached' => 'Server tilknyttet team',
        'mobile.tickets.reply' => 'Svar på ticket fra appen',
        'admin.updates.install' => 'Opdatering installeret',
        'admin.unknown' => 'Handling i adminpanelet',
        'admin.cfx-eup.orders.cancel' => 'CFX EUP-ordre annulleret',
    ];

    private const AREAS = [
        'security' => 'Sikkerhed',
        'auth' => 'Sikkerhed',
        'billing' => 'Billing',
        'store' => 'Butik',
        'cfx_eup' => 'CFX EUP',
        'cfx-eup' => 'CFX EUP',
        'discord' => 'Discord',
        'updates' => 'Opdateringer',
        'servers' => 'Servere',
        'tickets' => 'Support',
        'team' => 'Team',
        'backup' => 'Backup',
        'affiliate' => 'Affiliate',
        'operations' => 'Drift',
        'proxmox' => 'Proxmox',
        'status' => 'Systemstatus',
        'unknown' => null,
    ];

    public static function action(?string $action): string
    {
        $action = trim((string) $action);
        if ($action === '') {
            return 'Kontohændelse';
        }
        if (isset(self::ACTIONS[$action])) {
            return self::ACTIONS[$action];
        }
        // Already a readable sentence (e.g. "Profilbillede opdateret").
        if (str_contains($action, ' ')) {
            return $action;
        }

        $isAdmin = str_starts_with($action, 'admin.');
        $words = str_replace(['.', '_', '-'], ' ', $isAdmin ? substr($action, 6) : $action);
        $words = ucfirst(trim(preg_replace('/\s+/', ' ', $words)));

        return $isAdmin ? 'Admin: ' . $words : $words;
    }

    public static function area(?string $area): ?string
    {
        $area = trim((string) $area);
        if ($area === '') {
            return null;
        }

        return array_key_exists($area, self::AREAS) ? self::AREAS[$area] : ucfirst(str_replace(['_', '-'], ' ', $area));
    }
}
