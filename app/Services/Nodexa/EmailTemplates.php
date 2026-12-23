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
        'vps' => ['subject' => 'Emne', 'heading' => 'Overskrift', 'intro' => 'Indledning', 'button' => 'Knaptekst'],
    ];

    /** Placeholders every mail has. */
    public const COMMON_VARS = ['navn' => 'Kundens fulde navn', 'fornavn' => 'Kundens fornavn', 'email' => 'Kundens e-mail', 'firma' => 'Dit firmanavn', 'kundeområde' => 'Link til kundeområdet', 'support' => 'Link til at oprette en ticket'];

    private const BILLING_VARS = ['fakturanummer' => 'Fakturanummer', 'beløb' => 'Beløb med valuta', 'fakturadato' => 'Fakturadato', 'forfaldsdato' => 'Forfaldsdato', 'betalingsmetode' => 'Betalingsmetode (når den er betalt)', 'rykkergebyr' => 'Rykkergebyr på fakturaen', 'dage_forfalden' => 'Antal dage over forfald', 'services' => 'De services fakturaen dækker', 'link' => 'Link til fakturaen'];

    /** Templates with the common placeholders added. */
    public static function all(): array
    {
        return array_map(fn ($t) => ['vars' => self::COMMON_VARS + $t['vars']] + $t, self::templates());
    }

    /** @return array<string, array{label: string, group: string, layout: string, description: string, vars: array<string, string>, required?: list<string>, defaults: array<string, string>}> */
    private static function templates(): array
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
                'vars' => ['tilbudsnummer' => 'Tilbudsnummer', 'emne' => 'Tilbuddets emne', 'beløb' => 'Pris med valuta', 'betales_nu' => 'Beløbet der betales nu (forholdsmæssigt ved opgraderinger)', 'derefter' => 'Den faste pris bagefter, fx 149,00 DKK/md.', 'gyldig_til' => 'Gælder til', 'link' => 'Link til tilbuddet'],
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
                'vars' => ['brugernavn' => 'Brugernavn', 'link_tekst' => 'Aktiverings- eller login-link med tekst'],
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
                'vars' => ['server' => 'Servernavn', 'spil' => 'Spil / servertype', 'pakke' => 'Pakken, fx Stone', 'adresse' => 'IP og port', 'ip' => 'IP-adresse', 'port' => 'Port', 'node' => 'Node', 'ram' => 'RAM', 'disk' => 'Disk', 'cpu' => 'CPU', 'sftp' => 'SFTP-adresse og brugernavn', 'link' => 'Link til serveren'],
                'defaults' => [
                    'subject' => 'Din server er klar: {server}',
                    'body' => "Hej {navn},\n\nDin gameserver er klar.\n\nServer: {server}\nAdresse: {adresse}\nNode: {node}\nRAM: {ram}\nDisk: {disk}\nCPU: {cpu}\n\nÅbn serveren: {link}\n\nGod fornøjelse!\n{firma}",
                ],
            ],
            'vps_ready' => [
                'label' => 'VPS klar', 'group' => 'Services', 'layout' => 'vps',
                'description' => 'Sendes, når en VPS er leveret. Serveroplysninger og eventuelt login står altid i mailen.',
                'vars' => ['vps_id' => 'VPS-nummer', 'hostname' => 'Hostname', 'os' => 'Styresystem', 'link' => 'Link til VPS-panelet'],
                'defaults' => [
                    'subject' => 'Din VPS #{vps_id} er klar',
                    'heading' => 'Din VPS #{vps_id} er klar',
                    'intro' => 'Din VPS er oprettet. Her finder du dine server- og loginoplysninger.',
                    'button' => 'Åbn VPS Control Panel',
                ],
            ],
            'service_suspended' => [
                'label' => 'Service suspenderet', 'group' => 'Services', 'layout' => 'message',
                'description' => 'Sendes, når en service suspenderes på grund af en ubetalt faktura.',
                'vars' => ['service' => 'Servicens navn', 'fakturanummer' => 'Fakturanummer', 'beløb' => 'Beløb', 'link' => 'Link til fakturaen'],
                'defaults' => [
                    'subject' => '{service} er suspenderet',
                    'body' => "Hej {navn},\n\n{service} er suspenderet, fordi faktura {fakturanummer} på {beløb} ikke er betalt.\n\nBetal fakturaen her, så starter vi servicen igen med det samme:\n{link}\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'service_closed' => [
                'label' => 'Service lukket', 'group' => 'Services', 'layout' => 'message',
                'description' => 'Sendes, når en service lukkes automatisk for manglende betaling (se Rykkere og lukning).',
                'vars' => ['service' => 'Servicens navn', 'fakturanummer' => 'Fakturanummer'],
                'defaults' => [
                    'subject' => '{service} er lukket',
                    'body' => "Hej {navn},\n\n{service} er lukket, fordi faktura {fakturanummer} ikke blev betalt.\n\nVil du have den tilbage, så skriv til os:\n{support}\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'credit_note' => [
                'label' => 'Kreditnota', 'group' => 'Fakturaer', 'layout' => 'message',
                'description' => 'Sendes, når du udsteder en kreditnota.',
                'vars' => ['kreditnota' => 'Kreditnotanummer', 'fakturanummer' => 'Den krediterede faktura', 'beløb' => 'Beløb', 'refundering' => 'Hvordan pengene kommer tilbage', 'årsag' => 'Årsag', 'link' => 'Link til fakturaen'],
                'defaults' => [
                    'subject' => 'Kreditnota {kreditnota}',
                    'body' => "Hej {navn},\n\nDu har fået en kreditnota på {beløb} for faktura {fakturanummer}.\n\nRefundering: {refundering}\n\nDu kan se og hente kreditnotaen her:\n{link}\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'domain_registered' => [
                'label' => 'Domæne klar', 'group' => 'Domæner', 'layout' => 'message',
                'description' => 'Sendes, når et domæne er registreret eller flyttet.',
                'vars' => ['domæne' => 'Domænet', 'udløber' => 'Udløbsdato', 'handling' => '"registreret" eller "flyttet til os"', 'link' => 'Link til domæner'],
                'defaults' => [
                    'subject' => '{domæne} er klar',
                    'body' => "Hej {navn},\n\n{domæne} er nu {handling}. Det udløber {udløber}, og vi sender en faktura på fornyelsen 30 dage før.\n\nSe dine domæner her:\n{link}\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'domain_expired' => [
                'label' => 'Domæne udløbet', 'group' => 'Domæner', 'layout' => 'message',
                'description' => 'Sendes, når et domæne udløber uden at være fornyet.',
                'vars' => ['domæne' => 'Domænet', 'udløber' => 'Udløbsdato', 'link' => 'Link til domæner'],
                'defaults' => [
                    'subject' => '{domæne} er udløbet',
                    'body' => "Hej {navn},\n\n{domæne} udløb {udløber} og er ikke fornyet.\n\nVil du beholde domænet, så skriv til os hurtigst muligt:\n{support}\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'backup_failed' => [
                'label' => 'Backup fejlede', 'group' => 'Services', 'layout' => 'message',
                'description' => 'Sendes til serverens ejer, når en backup ikke kunne laves, også de automatiske.',
                'vars' => ['server' => 'Serverens navn', 'backup' => 'Backuppens navn', 'link' => 'Link til serverens backups'],
                'defaults' => [
                    'subject' => 'Backup af {server} fejlede',
                    'body' => "Hej {fornavn},\n\nBackuppen \"{backup}\" af {server} kunne ikke laves. Det skyldes oftest, at der ikke er plads nok på serveren.\n\nSe dine backups og prøv igen her:\n{link}\n\nSkriv til os, hvis det bliver ved med at fejle.\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'autopay_failed' => [
                'label' => 'Automatisk betaling fejlede', 'group' => 'Fakturaer', 'layout' => 'message',
                'description' => 'Sendes, når en faktura ikke kunne trækkes på kundens gemte kort.',
                'vars' => ['fakturanummer' => 'Fakturanummer', 'beløb' => 'Beløb', 'kort' => 'Kortet, fx Visa •••• 4242', 'fejl' => 'Hvorfor det fejlede', 'næste_forsøg' => 'Om vi prøver igen', 'link' => 'Link til fakturaen'],
                'defaults' => [
                    'subject' => 'Vi kunne ikke trække betalingen for {fakturanummer}',
                    'body' => "Hej {fornavn},\n\nVi prøvede at trække {beløb} for faktura {fakturanummer} på dit {kort}, men det lykkedes ikke.\n\n{fejl}\n{næste_forsøg}\n\nDu kan betale fakturaen eller skifte kort her:\n{link}\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'status_confirm' => [
                'label' => 'Bekræft statusabonnement', 'group' => 'Driftsstatus', 'layout' => 'message',
                'description' => 'Sendes, når nogen abonnerer på statussiden med sin e-mail. {link} bekræfter abonnementet og kommer altid med.',
                'vars' => ['link' => 'Link til at bekræfte', 'statusside' => 'Link til statussiden'],
                'required' => ['link'],
                'defaults' => [
                    'subject' => 'Bekræft dit abonnement på driftsstatus',
                    'body' => "Hej,\n\nKlik på linket for at få en mail, når der er driftsforstyrrelser hos {firma}:\n{link}\n\nHar du ikke bedt om det, kan du se bort fra denne mail.\n\nMed venlig hilsen\n{firma}",
                ],
            ],
            'status_update' => [
                'label' => 'Driftsopdatering', 'group' => 'Driftsstatus', 'layout' => 'message',
                'description' => 'Sendes til abonnenter, når en hændelse oprettes eller opdateres. {besked} og {afmeld} kommer altid med.',
                'vars' => ['hændelse' => 'Hændelsens titel', 'status' => 'Status, fx Undersøges eller Løst', 'besked' => 'Opdateringen', 'link' => 'Link til hændelsen', 'afmeld' => 'Link til at afmelde'],
                'required' => ['besked', 'afmeld'],
                'defaults' => [
                    'subject' => '[{status}] {hændelse}',
                    'body' => "{hændelse}\nStatus: {status}\n\n{besked}\n\nFølg med her:\n{link}\n\nAfmeld driftsmails: {afmeld}",
                ],
            ],
            'ticket_created' => [
                'label' => 'Ticket modtaget', 'group' => 'Support', 'layout' => 'message',
                'description' => 'Sendes, når kunden opretter en ticket. "Hej {fornavn}", link og svarlinje sættes automatisk på.',
                'vars' => ['ticketnummer' => 'Ticketnummer', 'emne' => 'Ticketens emne'],
                'defaults' => [
                    'subject' => '[{ticketnummer}] Vi har modtaget din ticket',
                    'body' => "Tak for din henvendelse. Vi har modtaget din ticket og svarer så hurtigt som muligt.\n\nTicket: {ticketnummer}\nEmne: {emne}",
                ],
            ],
            'ticket_reply' => [
                'label' => 'Svar på ticket', 'group' => 'Support', 'layout' => 'message',
                'description' => 'Sendes, når I svarer på en ticket. {besked} er jeres svar og kommer altid med.',
                'vars' => ['ticketnummer' => 'Ticketnummer', 'emne' => 'Ticketens emne', 'besked' => 'Jeres svar'],
                'required' => ['besked'],
                'defaults' => [
                    'subject' => '[{ticketnummer}] Nyt svar fra {firma} Support',
                    'body' => "Der er et nyt svar på din ticket \"{emne}\":\n\n{besked}",
                ],
            ],
            'ticket_closed' => [
                'label' => 'Ticket lukket', 'group' => 'Support', 'layout' => 'message',
                'description' => 'Sendes, når en ticket lukkes.',
                'vars' => ['ticketnummer' => 'Ticketnummer', 'emne' => 'Ticketens emne'],
                'defaults' => [
                    'subject' => '[{ticketnummer}] Din ticket er lukket',
                    'body' => "Din ticket {ticketnummer} · {emne} er nu lukket.\n\nHvordan var din oplevelse? Åbn ticketen, og giv os en bedømmelse fra 1 til 5.",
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
    public static function render(string $key, array $vars, ?int $userId = null): array
    {
        $template = self::all()[$key];
        $stored = self::stored($key);
        $vars += self::userVars($userId) + ['firma' => InvoiceSettings::get('company'), 'kundeområde' => url('/client'), 'support' => url('/client/tickets/create')];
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

    /** {navn}, {fornavn} and {email} for a customer. */
    public static function userVars(?int $userId): array
    {
        if (!$userId) {
            return [];
        }
        $u = DB::table('users')->where('id', $userId)->first(['username', 'email', 'name_first', 'name_last']);
        if (!$u) {
            return [];
        }

        return [
            'navn' => trim(($u->name_first ?? '') . ' ' . ($u->name_last ?? '')) ?: (string) $u->username,
            'fornavn' => trim((string) ($u->name_first ?? '')) ?: (string) $u->username,
            'email' => (string) $u->email,
        ];
    }

    /** Placeholders for a game server (server ready mails). */
    public static function serverVars(\Pterodactyl\Models\Server $server): array
    {
        $server->loadMissing(['allocation', 'node', 'egg', 'user']);
        $ip = $server->allocation ? ($server->allocation->ip_alias ?: $server->allocation->ip) : '';
        $port = $server->allocation ? (string) $server->allocation->port : '';
        $product = null;
        try {
            $productId = DB::table('nodexa_store_orders')->where('server_id', $server->id)->orderByDesc('id')->value('product_id');
            $product = $productId ? DB::table('nodexa_store_products')->where('id', $productId)->value('name') : null;
        } catch (\Throwable) {
        }
        $sftp = $server->node && $server->user
            ? 'sftp://' . $server->node->fqdn . ':' . $server->node->daemonSFTP . ' · brugernavn ' . $server->user->username . '.' . $server->uuidShort
            : '';

        return [
            'server' => $server->name,
            'spil' => $server->egg->name ?? '',
            'pakke' => (string) ($product ?? ''),
            'adresse' => $ip !== '' ? $ip . ':' . $port : 'Ikke tildelt',
            'ip' => $ip, 'port' => $port,
            'node' => $server->node ? $server->node->name : 'Ukendt',
            'ram' => $server->memory ? round($server->memory / 1024, 1) . ' GB' : 'Ubegrænset',
            'disk' => $server->disk ? round($server->disk / 1024, 1) . ' GB' : 'Ubegrænset',
            'cpu' => $server->cpu ? $server->cpu . ' %' : 'Ubegrænset',
            'sftp' => $sftp,
            'link' => url('/server/' . $server->uuidShort),
        ];
    }

    /**
     * Sends a plain-text template mail to a customer. Returns false when the
     * mail is switched off or the customer has no valid address.
     */
    public static function sendMessage(string $key, int $userId, array $vars, string $category = 'billing'): bool
    {
        if (!self::enabled($key)) {
            return false;
        }
        $user = DB::table('users')->where('id', $userId)->first(['email', 'username', 'name_first', 'name_last']);
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $texts = self::render($key, $vars, $userId);
        try {
            \Illuminate\Support\Facades\Mail::send('emails.nodexa-message', ['recipient' => self::userVars($userId)['navn'] ?? $user->username, 'body' => $texts['body']], function ($mail) use ($user, $texts, $category) {
                $mail->to($user->email)->subject($texts['subject']);
                CustomerMail::tag($mail, $category);
            });

            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Template mail failed', ['template' => $key, 'user_id' => $userId, 'exception' => get_class($e)]);

            return false;
        }
    }

    /**
     * Send a template mail to an address that may not belong to a customer
     * (status page subscribers). No customer placeholders are filled.
     */
    public static function sendTo(string $key, string $email, array $vars, string $category = 'general'): bool
    {
        if (!self::enabled($key) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $texts = self::render($key, $vars + ['navn' => '', 'fornavn' => '', 'email' => $email]);
        try {
            \Illuminate\Support\Facades\Mail::send('emails.nodexa-message', ['recipient' => null, 'body' => $texts['body']], function ($mail) use ($email, $texts, $category) {
                $mail->to($email)->subject($texts['subject']);
                CustomerMail::tag($mail, $category);
            });

            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Template mail failed', ['template' => $key, 'exception' => get_class($e)]);

            return false;
        }
    }

    /** Example values for the preview in admin. */
    public static function sample(string $key): array
    {
        return [
            'navn' => 'Mikkel Hansen', 'fornavn' => 'Mikkel', 'kundeområde' => url('/client'), 'support' => url('/client/tickets/create'),
            'fakturadato' => '20. december 2026', 'betalingsmetode' => 'Kort', 'rykkergebyr' => '100,00 DKK', 'dage_forfalden' => '12', 'services' => 'Survival SMP',
            'betales_nu' => '62,10 DKK', 'derefter' => '149,00 DKK/md.', 'spil' => 'Paper', 'pakke' => 'Stone', 'ip' => '185.0.0.10', 'port' => '25565',
            'sftp' => 'sftp://dk-01.nordicnode.org:2022 · brugernavn mikkel.1a2b3c4d', 'vps_id' => '42', 'hostname' => 'vps42.nordicnode.org', 'os' => 'Ubuntu 24.04',
            'service' => 'Survival SMP', 'kreditnota' => 'CN-202612-AB12CD34', 'refundering' => 'Kredit på kontoen', 'årsag' => 'Nedetid',
            'domæne' => 'mitfirma.dk', 'udløber' => '20. december 2027', 'handling' => 'registreret', 'ticketnummer' => 'NX-4IAA0I', 'besked' => "Hej Mikkel,\n\nServeren er genstartet og kører igen.",
            'fakturanummer' => 'NX-202612-ABC123', 'beløb' => '149,00 DKK', 'forfaldsdato' => '27. december 2026',
            'betalt_dato' => '20. december 2026', 'hændelse' => 'Kontrolpanel er nede', 'kort' => 'Visa •••• 4242', 'fejl' => 'Der var ikke dækning på kortet.', 'næste_forsøg' => 'Vi prøver igen om 3 dage.', 'status' => 'Undersøges', 'afmeld' => url('/status/unsubscribe/…'), 'statusside' => url('/status'), 'link' => url('/client'), 'tilbudsnummer' => 'NX-Q-1042', 'emne' => 'Opgradering til 16 GB RAM',
            'gyldig_til' => '3. januar 2027', 'brugernavn' => 'mikkel', 'email' => 'mikkel@example.com',
            'link_tekst' => "Aktivér din konto og opret din adgangskode her:\n" . url('/auth/password/reset/…'),
            'backup' => 'Backup 23.12.2026 04:00', 'server' => 'Survival SMP', 'adresse' => '185.0.0.10:25565', 'node' => 'DK-01', 'ram' => '8 GB', 'disk' => '40 GB', 'cpu' => '300 %',
        ];
    }
}
