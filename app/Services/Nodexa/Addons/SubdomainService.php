<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Http\Client\Response;
use Pterodactyl\Services\Nodexa\InternalNetwork;

/**
 * Customer subdomains (survival.nordicnode.org) through Cloudflare DNS.
 *
 * The admin enters a Cloudflare API token (Zone → DNS → Edit) and the domains
 * customers may use. A subdomain gets an A record to the server's public IP
 * (or a CNAME to its host name). Minecraft Java servers also get an SRV
 * record, so players can leave out the port.
 */
final class SubdomainService
{
    private const KEY = 'nodexa:addon:subdomains';
    private const API = 'https://api.cloudflare.com/client/v4';
    private ?string $lastTarget = null;
    public const RESERVED = ['www', 'mail', 'smtp', 'imap', 'pop', 'ftp', 'sftp', 'panel', 'admin', 'api', 'status', 'ns1', 'ns2', 'ns', 'mx', 'webmail', 'cpanel', 'billing', 'client', 'support', 'docs', 'help', 'login', 'auth', 'dev', 'staging', 'test', 'node', 'wings', 'autodiscover', 'localhost', 'cdn', 'assets', 'static'];

    /**
     * Suggested domains before the admin has saved any: the panel's own domain
     * and a few game prefixes on it (nordicnode.org, mc.nordicnode.org …).
     *
     * @return list<string>
     */
    public static function defaultDomains(): array
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) || !str_contains($host, '.')) {
            return [];
        }
        $parts = explode('.', $host);
        // Two-part country endings such as .co.uk keep three labels.
        $keep = in_array(implode('.', array_slice($parts, -2)), ['co.uk', 'org.uk', 'com.au', 'co.nz', 'com.br'], true) ? 3 : 2;
        $base = implode('.', array_slice($parts, -$keep));

        return [$base, 'play.' . $base, 'mc.' . $base, 'fivem.' . $base, 'rust.' . $base];
    }

    /** @return array{token: string, domains: list<array{domain: string, zone: string}>, max: int, blocked: list<string>} */
    public function settings(): array
    {
        $raw = json_decode((string) DB::table('settings')->where('key', self::KEY)->value('value'), true) ?: [];
        try {
            $token = !empty($raw['token']) ? Crypt::decryptString($raw['token']) : '';
        } catch (\Throwable) {
            $token = '';
        }

        return [
            'token' => $token,
            'domains' => array_key_exists('domains', $raw)
                ? array_values(array_filter((array) $raw['domains'], fn ($d) => !empty($d['domain'])))
                : array_map(fn ($d) => ['domain' => $d, 'zone' => ''], self::defaultDomains()),
            'max' => max(1, min(10, (int) ($raw['max'] ?? 1))),
            'blocked' => array_values((array) ($raw['blocked'] ?? [])),
        ];
    }

    /**
     * Save settings and look up each domain's Cloudflare zone. An empty token
     * keeps the stored one.
     *
     * @param list<string> $domains
     * @param list<string> $blocked
     */
    public function save(string $token, array $domains, int $max, array $blocked): void
    {
        $current = $this->settings();
        $token = trim($token) !== '' ? trim($token) : $current['token'];
        $known = collect($current['domains'])->keyBy('domain');
        $list = [];
        foreach (array_unique(array_filter(array_map(fn ($d) => strtolower(trim($d, " .\t")), $domains))) as $domain) {
            if (!preg_match('/^(?=.{3,190}$)([a-z0-9-]{1,63}\.)+[a-z]{2,}$/', $domain)) {
                throw new RuntimeException('"' . $domain . '" er ikke et gyldigt domæne.');
            }
            $zone = $known[$domain]['zone'] ?? null;
            if (!$zone && $token !== '') {
                $zone = $this->zoneFor($token, $domain);
            }
            $list[] = ['domain' => $domain, 'zone' => (string) $zone];
        }
        DB::table('settings')->updateOrInsert(['key' => self::KEY], ['value' => json_encode([
            'token' => $token !== '' ? Crypt::encryptString($token) : '',
            'domains' => $list,
            'max' => max(1, min(10, $max)),
            'blocked' => array_values(array_unique(array_filter(array_map(fn ($b) => strtolower(trim($b)), $blocked)))),
        ])]);
    }

    public function configured(): bool
    {
        $s = $this->settings();

        return $s['token'] !== '' && collect($s['domains'])->contains(fn ($d) => $d['zone'] !== '');
    }

    /** Check the token. Null when it works. */
    public function test(): ?string
    {
        $s = $this->settings();
        if ($s['token'] === '') {
            return 'Skriv et Cloudflare API-token.';
        }
        try {
            $this->call($s['token'], 'GET', '/user/tokens/verify');
            foreach ($s['domains'] as $d) {
                if ($d['zone'] === '') {
                    return 'Tokenet virker, men ' . $d['domain'] . ' blev ikke fundet hos Cloudflare.';
                }
            }

            return null;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /** For the server panel. */
    public function overview(Server $server): array
    {
        return [
            'configured' => $this->configured(),
            'domains' => collect($this->settings()['domains'])->where('zone', '!=', '')->pluck('domain')->values()->all(),
            'max' => $this->settings()['max'],
            'subdomains' => DB::table('nodexa_subdomains')->where('server_id', $server->id)->orderBy('id')->get()
                ->map(fn ($r) => [
                    'id' => (int) $r->id, 'name' => $r->name, 'domain' => $r->domain,
                    'address' => !empty($r->custom) ? $r->name : $r->name . '.' . $r->domain,
                    'port' => $r->port,
                    'srv' => !empty($r->custom) ? $this->isMinecraft($server) : str_contains((string) $r->record_ids, '"srv"'),
                    'custom' => !empty($r->custom),
                    'verified' => empty($r->custom) || !empty($r->verified_at),
                    'records' => !empty($r->custom) ? $this->customRecords($server, $r->name) : [],
                ])->all(),
            'minecraft' => $this->isMinecraft($server),
            'port' => $server->allocation?->port,
            'suggestion' => $this->suggestion($server),
            'custom_allowed' => true,
        ];
    }

    public function create(Server $server, string $name, string $domain): object
    {
        $s = $this->settings();
        $name = strtolower(trim($name));
        $zone = collect($s['domains'])->firstWhere('domain', strtolower(trim($domain)))['zone'] ?? '';
        if ($s['token'] === '' || $zone === '') {
            throw new RuntimeException('Subdomæner er ikke sat op endnu. Kontakt support.');
        }
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,30}[a-z0-9])?$/', $name) || str_contains($name, '--')) {
            throw new RuntimeException('Brug 1–32 små bogstaver, tal og bindestreger, fx survival.');
        }
        if (in_array($name, self::RESERVED, true) || collect($s['blocked'])->contains(fn ($b) => $b !== '' && ($name === $b || (str_ends_with($b, '*') && str_starts_with($name, rtrim($b, '*')))))) {
            throw new RuntimeException('Navnet ' . $name . ' kan ikke bruges. Vælg et andet.');
        }
        if (DB::table('nodexa_subdomains')->where('server_id', $server->id)->count() >= $s['max']) {
            throw new RuntimeException('Serveren har allerede ' . $s['max'] . ' subdomæne' . ($s['max'] > 1 ? 'r' : '') . '. Slet et først.');
        }
        $fqdn = $name . '.' . $domain;
        if (DB::table('nodexa_subdomains')->where('name', $name)->where('domain', $domain)->exists()
            || !empty($this->call($s['token'], 'GET', '/zones/' . $zone . '/dns_records', ['name' => $fqdn]))) {
            throw new RuntimeException($fqdn . ' er optaget. Vælg et andet navn.');
        }

        $allocation = $server->allocation;
        if (!$allocation) {
            throw new RuntimeException('Serveren har ingen adresse.');
        }
        [$type, $target] = $this->target($server);
        $records = [];
        try {
            $main = $this->call($s['token'], 'POST', '/zones/' . $zone . '/dns_records', [
                'type' => $type, 'name' => $fqdn, 'content' => $target, 'ttl' => 1, 'proxied' => false,
                'comment' => 'Nodexa server ' . $server->uuidShort,
            ]);
            $records['main'] = $main['id'];
            if ($this->isMinecraft($server)) {
                $srv = $this->call($s['token'], 'POST', '/zones/' . $zone . '/dns_records', [
                    'type' => 'SRV', 'name' => '_minecraft._tcp.' . $fqdn, 'ttl' => 1,
                    'data' => ['priority' => 0, 'weight' => 5, 'port' => (int) $allocation->port, 'target' => $fqdn],
                    'comment' => 'Nodexa server ' . $server->uuidShort,
                ]);
                $records['srv'] = $srv['id'];
            }
        } catch (\Throwable $e) {
            foreach ($records as $id) {
                try {
                    $this->call($s['token'], 'DELETE', '/zones/' . $zone . '/dns_records/' . $id);
                } catch (\Throwable) {
                }
            }
            throw $e;
        }

        $id = DB::table('nodexa_subdomains')->insertGetId([
            'server_id' => $server->id, 'name' => $name, 'domain' => $domain, 'target' => $target,
            'port' => (int) $allocation->port, 'record_ids' => json_encode($records), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('nodexa_subdomains')->where('id', $id)->first();
    }

    /** A name from the server's own name, e.g. "Survival SMP" → survival-smp. */
    public function suggestion(Server $server): string
    {
        $slug = trim(preg_replace('/-+/', '-', preg_replace('/[^a-z0-9]+/', '-', \Illuminate\Support\Str::ascii(mb_strtolower((string) $server->name)))), '-');
        $slug = substr($slug, 0, 32);
        $slug = rtrim($slug, '-');

        return ($slug !== '' && !in_array($slug, self::RESERVED, true)) ? $slug : 'server' . $server->id;
    }

    /**
     * Add the customer's own domain. The customer makes the DNS records at
     * their own DNS provider; verify() checks them.
     */
    public function addCustom(Server $server, string $host): object
    {
        $host = strtolower(trim($host, " .\t"));
        $host = preg_replace('#^https?://#', '', $host);
        if (!preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host)) {
            throw new RuntimeException('Skriv et domæne som play.ditdomæne.dk.');
        }
        foreach (collect($this->settings()['domains'])->pluck('domain')->push(...self::defaultDomains()) as $ours) {
            if ($host === $ours || str_ends_with($host, '.' . $ours)) {
                throw new RuntimeException('Brug fanen med vores domæner til ' . $ours . '.');
            }
        }
        if (DB::table('nodexa_subdomains')->where('server_id', $server->id)->count() >= $this->settings()['max']) {
            throw new RuntimeException('Serveren har allerede det højeste antal adresser. Slet en først.');
        }
        if (DB::table('nodexa_subdomains')->where('name', $host)->where('custom', true)->exists()) {
            throw new RuntimeException($host . ' bruges allerede af en anden server.');
        }
        [, $target] = $this->target($server);
        $id = DB::table('nodexa_subdomains')->insertGetId([
            'server_id' => $server->id, 'name' => $host, 'domain' => '', 'target' => $target, 'port' => (int) $server->allocation?->port,
            'record_ids' => null, 'custom' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('nodexa_subdomains')->where('id', $id)->first();
    }

    /** The records the customer must create for their own domain. */
    public function customRecords(Server $server, string $host): array
    {
        [$type, $target] = $this->target($server);
        $records = [['type' => $type, 'name' => $host, 'value' => $target]];
        if ($this->isMinecraft($server)) {
            $records[] = ['type' => 'SRV', 'name' => '_minecraft._tcp.' . $host, 'value' => '0 5 ' . (int) $server->allocation?->port . ' ' . $host];
        }

        return $records;
    }

    /** Check the customer's DNS. Returns null when it points at the server, otherwise what is wrong. */
    public function verify(Server $server, int $id): ?string
    {
        $row = DB::table('nodexa_subdomains')->where('server_id', $server->id)->where('id', $id)->where('custom', true)->first();
        if (!$row) {
            throw new RuntimeException('Domænet findes ikke.');
        }
        [$type, $target] = $this->target($server);
        $found = self::$resolver ? (self::$resolver)($row->name, $type) : $this->lookup($row->name, $type);
        $ok = in_array(strtolower($target), array_map('strtolower', $found), true);
        if ($ok && $this->isMinecraft($server)) {
            $srv = self::$resolver ? (self::$resolver)('_minecraft._tcp.' . $row->name, 'SRV') : $this->lookup('_minecraft._tcp.' . $row->name, 'SRV');
            if (!in_array((int) $server->allocation?->port . ' ' . $row->name, $srv, true)) {
                DB::table('nodexa_subdomains')->where('id', $id)->update(['verified_at' => null, 'updated_at' => now()]);

                return 'Adressen virker, men SRV-posten mangler, så spillerne skal skrive porten. Tilføj SRV-posten, og prøv igen.';
            }
        }
        DB::table('nodexa_subdomains')->where('id', $id)->update(['verified_at' => $ok ? now() : null, 'updated_at' => now()]);

        return $ok ? null : ($found === []
            ? 'Der er ingen ' . $type . '-post for ' . $row->name . ' endnu. Det kan tage op til en time, efter du har lavet den.'
            : $row->name . ' peger på ' . implode(', ', $found) . ' i stedet for ' . $target . '.');
    }

    /** @var (callable(string, string): list<string>)|null replaced in tests */
    public static $resolver = null;

    /** @return list<string> A/CNAME targets, or "port target" for SRV */
    private function lookup(string $host, string $type): array
    {
        $map = ['A' => DNS_A, 'CNAME' => DNS_CNAME, 'SRV' => DNS_SRV];
        $records = @dns_get_record($host, $map[$type] ?? DNS_A) ?: [];
        if ($type === 'CNAME' && $records === []) {
            // A CNAME that is flattened shows up as A records of the target.
            $records = @dns_get_record($host, DNS_A) ?: [];
            $targetIps = array_column(@dns_get_record($this->lastTarget ?? '', DNS_A) ?: [], 'ip');

            return array_values(array_intersect(array_column($records, 'ip'), $targetIps)) !== [] ? [$this->lastTarget] : array_column($records, 'ip');
        }

        return array_values(array_map(fn ($r) => match ($type) {
            'A' => (string) ($r['ip'] ?? ''),
            'CNAME' => rtrim((string) ($r['target'] ?? ''), '.'),
            'SRV' => (int) ($r['port'] ?? 0) . ' ' . rtrim((string) ($r['target'] ?? ''), '.'),
        }, $records));
    }

    public function delete(Server $server, int $id): void
    {
        $row = DB::table('nodexa_subdomains')->where('server_id', $server->id)->where('id', $id)->first();
        if (!$row) {
            throw new RuntimeException('Subdomænet findes ikke.');
        }
        $this->removeRecords($row);
        DB::table('nodexa_subdomains')->where('id', $row->id)->delete();
    }

    /** Remove every subdomain of a server (called when a server is deleted). */
    public function deleteAllFor(int $serverId): void
    {
        foreach (DB::table('nodexa_subdomains')->where('server_id', $serverId)->get() as $row) {
            try {
                $this->removeRecords($row);
            } catch (\Throwable) {
            }
            DB::table('nodexa_subdomains')->where('id', $row->id)->delete();
        }
    }

    private function removeRecords(object $row): void
    {
        $s = $this->settings();
        $zone = collect($s['domains'])->firstWhere('domain', $row->domain)['zone'] ?? '';
        if ($s['token'] === '' || $zone === '') {
            return;
        }
        foreach ((array) json_decode((string) $row->record_ids, true) as $recordId) {
            try {
                $this->call($s['token'], 'DELETE', '/zones/' . $zone . '/dns_records/' . rawurlencode((string) $recordId));
            } catch (RuntimeException $e) {
                if (!str_contains($e->getMessage(), '81044')) { // record already gone
                    throw $e;
                }
            }
        }
    }

    /** @return array{0: string, 1: string} record type and content */
    private function target(Server $server): array
    {
        $alias = trim((string) $server->allocation->ip_alias);
        $ip = (string) $server->allocation->ip;
        foreach ([$alias, $ip] as $candidate) {
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !InternalNetwork::isPrivate($candidate) && !str_starts_with($candidate, '0.')) {
                return ['A', $candidate];
            }
            if ($candidate !== '' && !filter_var($candidate, FILTER_VALIDATE_IP) && preg_match('/^([a-z0-9-]+\.)+[a-z]{2,}$/i', $candidate)) {
                return ['CNAME', $this->lastTarget = strtolower($candidate)];
            }
        }
        $fqdn = (string) $server->node?->fqdn;
        if ($fqdn !== '' && !filter_var($fqdn, FILTER_VALIDATE_IP)) {
            return ['CNAME', $this->lastTarget = strtolower($fqdn)];
        }
        if (filter_var($fqdn, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return ['A', $fqdn];
        }
        throw new RuntimeException('Serverens offentlige adresse kunne ikke findes. Kontakt support.');
    }

    private function isMinecraft(Server $server): bool
    {
        $egg = $server->egg()->with('nest')->first();

        return $egg && AddonRegistry::eggMatches('minecraft-player-tools', $egg);
    }

    private function zoneFor(string $token, string $domain): ?string
    {
        $parts = explode('.', $domain);
        // The domain itself, or a parent (sub.example.com → example.com).
        for ($i = 0; $i < count($parts) - 1; $i++) {
            $zones = $this->call($token, 'GET', '/zones', ['name' => implode('.', array_slice($parts, $i))]);
            if (!empty($zones[0]['id'])) {
                return (string) $zones[0]['id'];
            }
        }

        return null;
    }

    private function call(string $token, string $method, string $path, array $body = []): array
    {
        try {
            $client = Http::timeout(20)->acceptJson()->withToken($token);
            /** @var Response $response */
            $response = $method === 'GET' ? $client->get(self::API . $path, $body) : $client->send($method, self::API . $path, $body ? ['json' => $body] : []);
        } catch (\Throwable $e) {
            throw new RuntimeException('Cloudflare svarede ikke. Prøv igen.');
        }
        if (!$response->successful() || $response->json('success') === false) {
            $error = $response->json('errors.0') ?? [];
            throw new RuntimeException('Cloudflare: ' . mb_substr((string) ($error['message'] ?? ('HTTP ' . $response->status())), 0, 200) . (isset($error['code']) ? ' (' . $error['code'] . ')' : ''));
        }

        return (array) $response->json('result', []);
    }
}
