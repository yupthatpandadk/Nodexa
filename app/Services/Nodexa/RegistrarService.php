<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Client\Response;

/**
 * Registers, transfers and renews domains at Openprovider.
 *
 * Off until an admin enters the Openprovider login under Admin → Domæner.
 * While it is off, or when a call fails, the domain stays under "Skal gøres
 * hos registraren" so it can be done by hand. Each domain is tried at most
 * MAX_ATTEMPTS times automatically; "Prøv igen" in admin starts over.
 *
 * Contacts: every domain uses the default handle for admin, tech and billing.
 * The owner is the domain's own owner handle when set, otherwise the default.
 */
final class RegistrarService
{
    public const KEYS = ['enabled', 'mode', 'username', 'password', 'handle', 'nameservers'];
    public const MAX_ATTEMPTS = 3;
    private const PREFIX = 'nodexa:registrar:';
    private const URLS = [
        'live' => 'https://api.openprovider.eu/v1beta',
        'sandbox' => 'http://api.sandbox.openprovider.nl:8480/v1beta',
    ];

    public function __construct(private NodexaEventService $events)
    {
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $stored = DB::table('settings')->where('key', 'like', self::PREFIX . '%')->pluck('value', 'key')->all();
        $get = fn (string $k, mixed $default = '') => $stored[self::PREFIX . $k] ?? $default;
        try {
            $password = $get('password') !== '' ? Crypt::decryptString((string) $get('password')) : '';
        } catch (\Throwable) {
            $password = '';
        }

        return [
            'enabled' => filter_var($get('enabled', '0'), FILTER_VALIDATE_BOOLEAN),
            'mode' => $get('mode', 'live') === 'sandbox' ? 'sandbox' : 'live',
            'username' => (string) $get('username'),
            'password' => $password,
            'handle' => strtoupper(trim((string) $get('handle'))),
            'nameservers' => (string) $get('nameservers', ''),
        ];
    }

    /** @param array<string, mixed> $values empty password keeps the stored one */
    public function saveSettings(array $values): void
    {
        foreach ($values as $key => $value) {
            if (!in_array($key, self::KEYS, true)) {
                continue;
            }
            if ($key === 'password') {
                if ((string) $value === '') {
                    continue;
                }
                $value = Crypt::encryptString((string) $value);
            }
            DB::table('settings')->updateOrInsert(['key' => self::PREFIX . $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? '')]);
        }
        Cache::forget($this->tokenKey());
    }

    public function configured(?array $s = null): bool
    {
        $s = $s ?? $this->settings();

        return $s['username'] !== '' && $s['password'] !== '' && $s['handle'] !== '';
    }

    public function enabled(): bool
    {
        try {
            $s = $this->settings();

            return $s['enabled'] && $this->configured($s) && Schema::hasColumn('nodexa_domains', 'registrar_id');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Log in and read the default handle. Returns null when it works, otherwise the error. */
    public function test(): ?string
    {
        try {
            Cache::forget($this->tokenKey());
            $s = $this->settings();
            if (!$this->configured($s)) {
                return 'Udfyld brugernavn, adgangskode og handle.';
            }
            $this->call('GET', '/customers/' . rawurlencode($s['handle']));

            return null;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * Do the registrar work for every domain that waits for it.
     *
     * @return int domains finished
     */
    public function processPending(): int
    {
        if (!$this->enabled()) {
            return 0;
        }
        $done = 0;
        $rows = DB::table('nodexa_domains')->whereNotNull('action_required')->whereNotIn('status', ['cancelled'])
            ->where('registrar_attempts', '<', self::MAX_ATTEMPTS)
            ->where(fn ($q) => $q->whereNull('registrar_last_at')->orWhere('registrar_last_at', '<=', now()->subMinutes(30)))
            ->orderBy('id')->limit(20)->get();
        foreach ($rows as $d) {
            $done += $this->process((int) $d->id) ? 1 : 0;
        }

        return $done;
    }

    /** True when the domain's registrar work is finished. */
    public function process(int $domainId, ?int $adminId = null): bool
    {
        $d = DB::table('nodexa_domains')->where('id', $domainId)->first();
        if (!$d || !$d->action_required) {
            return false;
        }
        DB::table('nodexa_domains')->where('id', $domainId)->update(['registrar_attempts' => (int) $d->registrar_attempts + 1, 'registrar_last_at' => now()]);

        try {
            $expires = match ($d->action_required) {
                'register' => $this->register($d),
                'transfer' => $this->transfer($d),
                'renew' => $this->renew($d),
                default => throw new RuntimeException('Ukendt opgave.'),
            };
        } catch (\Throwable $e) {
            DB::table('nodexa_domains')->where('id', $domainId)->update(['registrar_error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
            $this->events->audit($adminId, 'domains', 'domain.registrar_failed', $d->domain . ': ' . mb_substr($e->getMessage(), 0, 200), 'domain', $domainId);

            return false;
        }

        if ($expires === null) {
            // A transfer waiting for approval; checked again on the next run.
            DB::table('nodexa_domains')->where('id', $domainId)->update(['registrar_error' => null, 'registrar_attempts' => 0, 'updated_at' => now()]);

            return false;
        }
        DB::table('nodexa_domains')->where('id', $domainId)->update(['registrar_error' => null, 'registrar_attempts' => 0]);
        app(DomainService::class)->markDone($domainId, $expires, $adminId);

        return true;
    }

    private function register(object $d): string
    {
        [$name, $ext] = $this->split($d->domain);
        // Already registered by us (an earlier attempt that timed out)?
        if ($d->registrar_id || ($existing = $this->find($d->domain))) {
            $info = $d->registrar_id ? $this->call('GET', '/domains/' . (int) $d->registrar_id) : $existing;

            return $this->expiry($d, $info);
        }
        $data = $this->call('POST', '/domains', $this->contacts($d) + [
            'domain' => ['name' => $name, 'extension' => $ext],
            'period' => max(1, (int) $d->years),
            'name_servers' => $this->nameservers($d),
            'autorenew' => 'off',
        ]);
        $this->saveId($d, $data);

        return $this->expiry($d, $data, max(1, (int) $d->years));
    }

    /** @return string|null expiry date, or null while the transfer is pending */
    private function transfer(object $d): ?string
    {
        [$name, $ext] = $this->split($d->domain);
        if (!$d->registrar_id) {
            $code = '';
            if ($d->epp_code) {
                try {
                    $code = Crypt::decryptString((string) $d->epp_code);
                } catch (\Throwable) {
                }
            }
            $data = $this->call('POST', '/domains/transfer', $this->contacts($d) + array_filter([
                'domain' => ['name' => $name, 'extension' => $ext],
                'period' => 1,
                'auth_code' => $code !== '' ? $code : null,
                'name_servers' => $this->nameservers($d),
                'autorenew' => 'off',
            ], fn ($v) => $v !== null));
            $this->saveId($d, $data);
            $d->registrar_id = (string) ($data['id'] ?? '');
        }
        $info = $this->call('GET', '/domains/' . (int) $d->registrar_id);
        $status = strtoupper((string) ($info['status'] ?? ''));
        DB::table('nodexa_domains')->where('id', $d->id)->update(['registrar_status' => mb_substr($status, 0, 20)]);
        if ($status !== 'ACT') {
            return null;
        }

        return $this->expiry($d, $info);
    }

    private function renew(object $d): string
    {
        $id = $d->registrar_id ?: ($this->find($d->domain)['id'] ?? null);
        if (!$id) {
            throw new RuntimeException('Domænet findes ikke hos Openprovider.');
        }
        $before = $this->call('GET', '/domains/' . (int) $id);
        $this->call('POST', '/domains/' . (int) $id . '/renew', ['period' => 1]);
        $after = $this->call('GET', '/domains/' . (int) $id);
        DB::table('nodexa_domains')->where('id', $d->id)->update(['registrar_id' => (string) $id]);
        // Some registries update the date later; then count one year on.
        $old = (string) ($before['expiration_date'] ?? '');
        $new = (string) ($after['expiration_date'] ?? '');

        return $new !== '' && $new !== $old ? substr($new, 0, 10) : ($old !== '' ? \Carbon\Carbon::parse($old)->addYear()->toDateString() : now()->addYear()->toDateString());
    }

    private function find(string $domain): ?array
    {
        [$name, $ext] = $this->split($domain);
        $data = $this->call('GET', '/domains', ['domain_name_pattern' => $name, 'extension' => $ext, 'limit' => 5]);
        foreach ($data['results'] ?? [] as $row) {
            if (($row['domain']['name'] ?? '') === $name && ($row['domain']['extension'] ?? '') === $ext) {
                return $row;
            }
        }

        return null;
    }

    private function contacts(object $d): array
    {
        $handle = $this->settings()['handle'];

        return [
            'owner_handle' => $d->owner_handle ?: $handle,
            'admin_handle' => $handle,
            'tech_handle' => $handle,
            'billing_handle' => $handle,
        ];
    }

    private function nameservers(object $d): array
    {
        $list = array_values(array_filter((array) json_decode((string) $d->nameservers, true)));
        if ($list === []) {
            $list = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $this->settings()['nameservers']) ?: [])));
        }
        if (count($list) < 2) {
            throw new RuntimeException('Domænet skal have mindst to navneservere. Skriv standard-navneservere under registrar-indstillingerne.');
        }

        return array_map(fn ($n) => ['name' => strtolower($n)], array_slice($list, 0, 6));
    }

    private function expiry(object $d, array $data, int $years = 1): string
    {
        $date = (string) ($data['expiration_date'] ?? '');

        return $date !== '' ? substr($date, 0, 10) : now()->addYears($years)->toDateString();
    }

    private function saveId(object $d, array $data): void
    {
        if (!empty($data['id'])) {
            DB::table('nodexa_domains')->where('id', $d->id)->update(['registrar_id' => (string) $data['id'], 'registrar_status' => mb_substr((string) ($data['status'] ?? ''), 0, 20)]);
        }
    }

    /** @return array{0: string, 1: string} name and extension in ASCII */
    private function split(string $domain): array
    {
        [$label, $ascii, $tld] = DomainService::parse($domain);

        return [$ascii, (string) $tld];
    }

    private function tokenKey(): string
    {
        return 'nodexa:registrar:token';
    }

    private function token(bool $fresh = false): string
    {
        $s = $this->settings();
        if ($fresh) {
            Cache::forget($this->tokenKey());
        }

        return Cache::remember($this->tokenKey(), now()->addHours(20), function () use ($s) {
            $response = Http::timeout(20)->acceptJson()->post(self::URLS[$s['mode']] . '/auth/login', ['username' => $s['username'], 'password' => $s['password'], 'ip' => '0.0.0.0']);
            $token = (string) $response->json('data.token');
            if (!$response->successful() || $token === '') {
                throw new RuntimeException('Openprovider-login fejlede: ' . $this->error($response));
            }

            return $token;
        });
    }

    /** @return array the "data" part of the answer */
    private function call(string $method, string $path, array $body = []): array
    {
        $url = self::URLS[$this->settings()['mode']] . $path;
        $send = function (string $token) use ($method, $url, $body): Response {
            $client = Http::timeout(60)->acceptJson()->withToken($token);

            return $method === 'GET' ? $client->get($url, $body) : $client->send($method, $url, ['json' => $body]);
        };
        $response = $send($this->token());
        if ($response->status() === 401) {
            $response = $send($this->token(true));
        }
        if (!$response->successful() || (int) $response->json('code', 0) !== 0) {
            throw new RuntimeException('Openprovider: ' . $this->error($response));
        }

        return (array) $response->json('data', []);
    }

    private function error(Response $response): string
    {
        $desc = (string) ($response->json('desc') ?? $response->json('message') ?? '');

        return mb_substr($desc !== '' ? $desc : 'HTTP ' . $response->status(), 0, 300);
    }
}
