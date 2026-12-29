<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Services\Nodexa\Ai\AiSettings;

/**
 * Local, read-only readiness checks. Never contact providers, expose secrets,
 * provision a service or equate configured integrations with live health.
 */
final class PlatformReadiness
{
    public function checks(): array
    {
        $checks = [
            $this->check('Database', fn () => DB::select('SELECT 1') !== [], 'Databaseforbindelse virker.', 'Kontrollér databaseforbindelsen.'),
            $this->check('Frontend', fn () => is_file(public_path('assets/manifest.json')) && filesize(public_path('assets/manifest.json')) > 0, 'Asset-manifest findes.', 'Frontend skal bygges.'),
            $this->check('Kunde & billing schema', fn () => !array_filter(['users', 'servers', 'nodexa_invoices', 'nodexa_cart_checkouts'], fn ($table) => !Schema::hasTable($table)), 'Centrale tabeller findes.', 'Kontrollér migrationer.'),
            $this->check('HTTPS', fn () => parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https', 'APP_URL bruger HTTPS.', 'Konfigurér HTTPS til produktion.'),
            $this->check('Kø', fn () => !in_array(config('queue.default'), [null, 'sync', 'null'], true), 'Asynkron kø er konfigureret; worker er ikke testet.', 'Konfigurér en vedvarende kø.'),
            $this->check('Noder', fn () => DB::table('nodes')->exists(), 'Mindst én node er registreret; forbindelsen er ikke testet.', 'Opret en node, og test forbindelsen.'),
            $this->check('Stripe', fn () => DB::table('nodexa_stripe_settings')->where('id', 1)->where('enabled', true)->whereNotNull('secret_key_encrypted')->where('secret_key_encrypted', '!=', '')->whereNotNull('webhook_secret_encrypted')->where('webhook_secret_encrypted', '!=', '')->exists(), 'Nøgler og webhook er konfigureret; betaling er ikke testet.', 'Stripe er ikke fuldt konfigureret (valgfrit).', false),
            $this->check('Nodexa AI', fn () => app(AiSettings::class)->enabled(), 'AI er slået til; provider er ikke testet.', 'AI er slået fra (valgfrit).', false),
            $this->check('Panel-backup', fn () => is_dir(storage_path('app/panel-backups')) && count(array_filter(app(PanelBackupService::class)->list(), fn ($backup) => $backup['size'] > 0 && $backup['created_at']->gte(now()->subDay()))) > 0, 'En databasebackup fra sidste døgn findes; restore er ikke testet.', 'Ingen nyere databasebackup fundet.'),
            $this->check('Debug', fn () => !config('app.debug'), 'Debug er deaktiveret.', 'Deaktivér APP_DEBUG i produktion.'),
        ];

        return $checks;
    }

    private function check(string $name, callable $probe, string $success, string $failure, bool $required = true): array
    {
        try {
            $ok = (bool) $probe();

            return ['name' => $name, 'status' => $ok ? 'ok' : ($required ? 'action' : 'optional'), 'detail' => $ok ? $success : $failure];
        } catch (\Throwable) {
            // Diagnostics must not render credentials, hosts or raw SQL errors.
            return ['name' => $name, 'status' => 'unknown', 'detail' => 'Kunne ikke kontrollere. Se den relevante administrationsside.'];
        }
    }
}
