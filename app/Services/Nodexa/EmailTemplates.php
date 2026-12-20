<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;

/**
 * Customer mails the admin can rewrite under Admin → Mailskabeloner.
 *
 * Each template has default texts with {placeholders}. An admin override is
 * stored per field in the settings table (key nodexa:mail:<template>); empty
 * fields fall back to the default, so a template can never end up blank.
 * Placeholders a mail cannot work without (like an activation link) are
 * added back at the end if an override leaves them out.
 */
final class EmailTemplates
{
    private const PREFIX = 'nodexa:mail:';

    /** Fields of the two layouts: billing mails (card with details) and plain text mails. */
    public const FIELDS = [
        'billing' => ['subject' => 'Emne', 'heading' => 'Overskrift', 'intro' => 'Indledning', 'outro' => 'Afslutning', 'button' => 'Knaptekst'],
        'message' => ['subject' => 'Emne', 'body' => 'Tekst'],
    ];

    private const BILLING_VARS = ['navn' => 'Kundens navn', 'firma' => 'Dit firmanavn', 'fakturanummer' => 'Fakturanummer', 'beløb' => 'Beløb med valuta', 'forfaldsdato' => 'Forfaldsdato', 'link' => 'Link til fakturaen'];

    /** @return array<string, array{label: string, group: string, layout: string, description: string, vars: array<string, string>, required?: list<string>, defaults: array<string, string>}> */
    public static function all(): array
    {
        return [
            'invoice_created' => [
                'label' => 'Ny faktura', 'group' => 'Fakturaer', 'layout' => 'billing',
                'description' => 'Sendes, når der oprettes en faktura, fx ved fornyelse af et abonnement.',
                'vars' => self::BILLING_VARS,
                'defaults' => [
                    'subject' => 'Ny faktura {fakturanummer}',
                    'heading' => 'Ny faktura {fakturanummer}',
                    'intro' => 'Der er oprettet en ny faktura til dig. Du kan betale den med kort eller kredit i kundeområdet.',
                    'outro' => 'Betal inden forfaldsdatoen, så dine services kører videre uden afbrydelse.',
                    'button' => 'Se og betal fakturaen',
                ],
            ],
            'invoice_reminder' => [
                'label' => 'Betalingspåmindelse', 'group' => 'Fakturaer', 'layout' => 'billing',
                'description' => 'Sendes 3 dage før forfald.',
                'vars' => self::BILLING_VARS,
                'defaults' => [
                    'subject' => 'Påmindelse: faktura {fakturanummer} forfalder snart',
                    'heading' => 'Din faktura forfalder snart',
                    'intro' => 'Dette er en venlig påmindelse om, at faktura {fakturanummer} forfalder {forfaldsdato}.',
                    'outro' => 'Har du allerede betalt, kan du se bort fra denne mail.',
                    'button' => 'Betal fakturaen',
                ],
            ],
            'invoice_overdue' => [
                'label' => 'Forfalden faktura / rykker', 'group' => 'Fakturaer', 'layout' => 'billing',
                'description' => 'Sendes, når fakturaen forfalder, og igen hvis der lægges rykkergebyr på.',
                'vars' => self::BILLING_VARS,
                'defaults' => [
                    'subject' => 'Faktura {fakturanummer} er forfalden',
                    'heading' => 'Din faktura er forfalden',
                    'intro' => 'Faktura {fakturanummer} forfaldt {forfaldsdato} og er endnu ikke betalt. Tilknyttede services kan blive suspenderet, indtil betalingen er registreret.',
                    'outro' => 'Kontakt os, hvis du har spørgsmål til fakturaen.',
                    'button' => 'Betal nu',
                ],
            ],
            'invoice_paid' => [
                'label' => 'Kvittering', 'group' => 'Fakturaer', 'layout' => 'billing',
                'description' => 'Sendes, når en faktura er betalt.',
                'vars' => self::BILLING_VARS + ['betalt_dato' => 'Betalingsdato'],
                'defaults' => [
                    'subject' => 'Kvittering for faktura {fakturanummer}',
                    'heading' => 'Tak for din betaling',
                    'intro' => 'Vi har modtaget din betaling. Her er din kvittering.',
                    'outro' => 'Fakturaen kan altid hentes som PDF i kundeområdet.',
                    'button' => 'Se og download fakturaen',
                ],
            ],
            'quote' => [
                'label' => 'Nyt tilbud', 'group' => 'Tilbud', 'layout' => 'billing',
                'description' => 'Sendes, når du sender et tilbud. Tom indledning og afslutning bruger den automatiske tekst, der forklarer opgraderinger og fornyelse.',
                'vars' => ['navn' => 'Kundens navn', 'firma' => 'Dit firmanavn', 'tilbudsnummer' => 'Tilbudsnummer', 'emne' => 'Tilbuddets emne', 'beløb' => 'Pris med valuta', 'gyldig_til' => 'Gælder til', 'link' => 'Link til tilbuddet'],
                'defaults' => [
                    'subject' => 'Tilbud {tilbudsnummer}: {emne}',
                    'heading' => '{emne}',
                    'intro' => '',
                    'outro' => '',
                    'button' => 'Se tilbuddet',
                ],
            ],
            'welcome' => [
                'label' => 'Velkomstmail', 'group' => 'Konto', 'layout' => 'message',
                'description' => 'Sendes, når en konto oprettes. {link_tekst} er linket til at aktivere kontoen og kommer altid med.',
                'vars' => ['navn' => 'Kundens navn', 'firma' => 'Dit firmanavn', 'brugernavn' => 'Brugernavn', 'email' => 'E-mail', 'link_tekst' => 'Aktiverings- eller login-link med tekst'],
                'required' => ['link_tekst'],
                'locked' => true,
                'defaults' => [
                    'subject' => 'Velkommen til {firma}',
                    'body' => "Hej {navn},\n\nVelkommen til {firma}. Din konto er nu oprettet og klar til brug.\n\nBrugernavn: {brugernavn}\nE-mail: {email}\n\n{link_tekst}\n\nHar du spørgsmål eller brug for hjælp, er du altid velkommen til at kontakte os.\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'server_ready' => [
                'label' => 'Server klar', 'group' => 'Services', 'layout' => 'message',
                'description' => 'Sendes, når en gameserver er oprettet.',
                'vars' => ['navn' => 'Kundens navn', 'firma' => 'Dit firmanavn', 'server' => 'Servernavn', 'adresse' => 'IP og port', 'node' => 'Node', 'ram' => 'RAM', 'disk' => 'Disk', 'cpu' => 'CPU', 'link' => 'Link til serveren'],
                'defaults' => [
                    'subject' => 'Din server er klar: {server}',
                    'body' => "Hej {navn},\n\nDin gameserver er klar.\n\nServer: {server}\nAdresse: {adresse}\nNode: {node}\nRAM: {ram}\nDisk: {disk}\nCPU: {cpu}\n\nÅbn serveren: {link}\n\nGod fornøjelse!\n{firma}",
                ],
            ],
        ];
    }

    /** @return array<string, mixed> stored override: enabled + fields */
    public static function stored(string $key): array
    {
        try {
            $raw = DB::table('settings')->where('key', self::PREFIX . $key)->value('value');
        } catch (\Throwable) {
            return [];
        }
        $data = $raw ? json_decode((string) $raw, true) : null;

        return is_array($data) ? $data : [];
    }

    public static function enabled(string $key): bool
    {
        if (!empty(self::all()[$key]['locked'])) {
            return true;
        }

        return (bool) (self::stored($key)['enabled'] ?? true);
    }

    /** @param array<string, mixed> $data */
    public static function save(string $key, array $data): void
    {
        $template = self::all()[$key] ?? null;
        if (!$template) {
            return;
        }
        $clean = ['enabled' => (bool) ($data['enabled'] ?? false)];
        foreach (array_keys(self::FIELDS[$template['layout']]) as $field) {
            $value = trim(str_replace("\r\n", "\n", (string) ($data[$field] ?? '')));
            // Saving the default text unchanged stores nothing, so later default improvements reach it.
            if ($value !== '' && $value !== $template['defaults'][$field]) {
                $clean[$field] = mb_substr($value, 0, $field === 'body' ? 5000 : 1000);
            }
        }
        DB::table('settings')->updateOrInsert(['key' => self::PREFIX . $key], ['value' => json_encode($clean, JSON_UNESCAPED_UNICODE)]);
    }

    public static function reset(string $key): void
    {
        DB::table('settings')->where('key', self::PREFIX . $key)->delete();
    }

    /**
     * Texts for a mail with the placeholders filled in. Fields the code has no
     * default for (empty default) stay null unless the admin wrote one.
     *
     * @param array<string, scalar|null> $vars
     * @return array<string, string|null>
     */
    public static function render(string $key, array $vars): array
    {
        $template = self::all()[$key];
        $stored = self::stored($key);
        $vars += ['firma' => InvoiceSettings::get('company')];
        $map = [];
        foreach ($vars as $name => $value) {
            $map['{' . $name . '}'] = (string) $value;
        }
        $out = [];
        foreach (array_keys(self::FIELDS[$template['layout']]) as $field) {
            $text = trim((string) ($stored[$field] ?? '')) !== '' ? (string) $stored[$field] : $template['defaults'][$field];
            if ($text === '') {
                $out[$field] = null;
                continue;
            }
            if ($field === 'body') {
                foreach ($template['required'] ?? [] as $name) {
                    if (!str_contains($text, '{' . $name . '}')) {
                        $text .= "\n\n{" . $name . '}';
                    }
                }
            }
            $out[$field] = trim(strtr($text, $map));
            if ($field === 'subject') {
                $out[$field] = mb_substr(preg_replace('/\s+/', ' ', $out[$field]), 0, 200);
            }
        }

        return $out;
    }

    /** Example values for the preview in admin. */
    public static function sample(string $key): array
    {
        return [
            'navn' => 'Mikkel Hansen', 'fakturanummer' => 'NX-202612-ABC123', 'beløb' => '149,00 DKK', 'forfaldsdato' => '27. december 2026',
            'betalt_dato' => '20. december 2026', 'link' => url('/client'), 'tilbudsnummer' => 'NX-Q-1042', 'emne' => 'Opgradering til 16 GB RAM',
            'gyldig_til' => '3. januar 2027', 'brugernavn' => 'mikkel', 'email' => 'mikkel@example.com',
            'link_tekst' => "Aktivér din konto og opret din adgangskode her:\n" . url('/auth/password/reset/…'),
            'server' => 'Survival SMP', 'adresse' => '185.0.0.10:25565', 'node' => 'DK-01', 'ram' => '8 GB', 'disk' => '40 GB', 'cpu' => '300 %',
        ];
    }
}
