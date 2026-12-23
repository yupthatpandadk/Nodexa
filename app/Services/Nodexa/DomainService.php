<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

/**
 * Domains: search, prices per TLD, orders, renewals.
 *
 * There is no registrar connection yet. When a registration, transfer or
 * renewal is paid, the domain gets an "action required" flag and shows up
 * in Admin → Domæner, where the admin does it at the registrar
 * (DK Hostmaster, Openprovider …) and marks it done.
 */
class DomainService
{
    public const MAX_YEARS = 5;

    public function __construct(private NodexaEventService $events)
    {
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    public static function tlds(bool $enabledOnly = true)
    {
        if (!Schema::hasTable('nodexa_domain_tlds')) {
            return collect();
        }

        return DB::table('nodexa_domain_tlds')->when($enabledOnly, fn ($q) => $q->where('enabled', true))->orderBy('sort')->orderBy('tld')->get();
    }

    /** "Mit-Domæne.DK" → ["mit-domæne.dk" (unicode), "xn--mit-domne-…dk" (ascii), "mit-domæne", "dk"] */
    public static function parse(string $input): array
    {
        $value = mb_strtolower(trim($input));
        $value = preg_replace('#^[a-z]+://#', '', $value);
        $value = preg_replace('#[/?\#].*$#', '', $value);
        $value = preg_replace('/^www\./', '', $value);
        $value = trim($value, ". \t");
        $parts = explode('.', $value, 2);
        $label = $parts[0];
        $tld = $parts[1] ?? null;
        $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($label, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : $label;
        if ($label === '' || !$ascii || !preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)$/', $ascii) || substr($ascii, 2, 2) === '--' && !str_starts_with($ascii, 'xn--')) {
            throw new RuntimeException('Skriv et gyldigt domænenavn med bogstaver, tal og bindestreger, fx mitfirma.dk.');
        }
        if ($tld !== null && !preg_match('/^[a-z]{2,20}(\.[a-z]{2,20})?$/', $tld)) {
            throw new RuntimeException('Domæneendelsen er ikke gyldig.');
        }

        return [$label, $ascii, $tld];
    }

    /**
     * Availability of a domain: "available", "taken" or "unknown".
     * Uses RDAP (rdap.org follows the registry); falls back to DNS.
     */
    public function availability(string $asciiDomain): string
    {
        return Cache::remember('nodexa:domain:' . $asciiDomain, 600, function () use ($asciiDomain) {
            try {
                $response = Http::timeout(8)->withHeaders(['Accept' => 'application/rdap+json'])->get('https://rdap.org/domain/' . $asciiDomain);
                if ($response->status() === 404) {
                    return 'available';
                }
                if ($response->successful()) {
                    return 'taken';
                }
            } catch (\Throwable) {
            }
            try {
                if (@checkdnsrr($asciiDomain . '.', 'NS') || @checkdnsrr($asciiDomain . '.', 'SOA')) {
                    return 'taken';
                }
            } catch (\Throwable) {
            }

            return 'unknown';
        });
    }

    /** Results for a search, the typed TLD first. */
    public function search(string $input): array
    {
        [$label, $ascii, $tld] = self::parse($input);
        $tlds = self::tlds();
        if ($tlds->isEmpty()) {
            throw new RuntimeException('Der sælges ingen domæner lige nu.');
        }
        if ($tld && !$tlds->contains('tld', $tld)) {
            throw new RuntimeException('Vi sælger ikke .' . $tld . '-domæner. Vi har: .' . $tlds->pluck('tld')->implode(', .') . '.');
        }
        $sorted = $tld ? $tlds->sortBy(fn ($t) => $t->tld === $tld ? 0 : 1)->values() : $tlds;
        $taken = DB::table('nodexa_domains')->whereNotIn('status', ['cancelled', 'expired'])
            ->whereIn('domain', $sorted->map(fn ($t) => $label . '.' . $t->tld)->all())->pluck('domain')->all();
        $out = [];
        foreach ($sorted as $t) {
            $domain = $label . '.' . $t->tld;
            $status = in_array($domain, $taken, true) ? 'taken' : $this->availability($ascii . '.' . $t->tld);
            $out[] = ['domain' => $domain, 'tld' => $t->tld, 'status' => $status, 'register' => (float) $t->register_price, 'renew' => (float) $t->renew_price, 'transfer' => (float) $t->transfer_price, 'primary' => $tld === $t->tld];
        }

        return $out;
    }

    /** Creates the domain and its invoice. Returns the invoice id. */
    public function order(int $userId, string $input, string $type, int $years, array $nameservers = [], ?string $eppCode = null): int
    {
        [$label, , $tld] = self::parse($input);
        $tlds = self::tlds()->keyBy('tld');
        if (!$tld || !$tlds->has($tld)) {
            throw new RuntimeException('Vælg et domæne med en endelse, vi sælger.');
        }
        $t = $tlds[$tld];
        $domain = $label . '.' . $tld;
        $type = $type === 'transfer' ? 'transfer' : 'register';
        $years = $type === 'transfer' ? 1 : max(1, min(self::MAX_YEARS, $years));
        if ($type === 'transfer' && (float) $t->transfer_price <= 0 && $tld !== 'dk') {
            throw new RuntimeException('Flytning af .' . $tld . ' er ikke muligt lige nu.');
        }
        if ($type === 'transfer' && $tld !== 'dk' && trim((string) $eppCode) === '') {
            throw new RuntimeException('Skriv domænets autorisationskode (EPP-kode) fra din nuværende udbyder.');
        }
        if (DB::table('nodexa_domains')->where('domain', $domain)->whereNotIn('status', ['cancelled', 'expired'])->exists()) {
            throw new RuntimeException($domain . ' er allerede bestilt.');
        }
        $ns = array_values(array_filter(array_map(fn ($n) => strtolower(trim((string) $n)), $nameservers)));
        foreach ($ns as $n) {
            if (!preg_match('/^(?=.{4,253}$)([a-z0-9-]{1,63}\.)+[a-z]{2,}$/', $n)) {
                throw new RuntimeException('Navneserveren "' . $n . '" er ikke gyldig.');
            }
        }
        // .dk transfers are free and approved by the domain holder at DK Hostmaster.
        $price = $type === 'transfer' ? (float) $t->transfer_price : (float) $t->register_price + (float) $t->renew_price * ($years - 1);
        $label = $type === 'transfer' ? 'Flytning af ' . $domain . ' (inkl. 1 års fornyelse)' : 'Registrering af ' . $domain . ' (' . $years . ' år)';

        return DB::transaction(function () use ($userId, $domain, $tld, $type, $years, $ns, $eppCode, $price, $label, $t) {
            $domainId = DB::table('nodexa_domains')->insertGetId([
                'user_id' => $userId, 'domain' => $domain, 'tld' => $tld, 'type' => $type, 'status' => 'awaiting_payment',
                'years' => $years, 'recurring_amount' => (float) $t->renew_price, 'auto_renew' => true,
                'nameservers' => $ns ? json_encode($ns) : null,
                'epp_code' => $eppCode ? Crypt::encryptString(trim($eppCode)) : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($price <= 0) {
                DB::table('nodexa_domains')->where('id', $domainId)->update(['status' => 'pending', 'action_required' => $type]);
                $this->events->audit($userId, 'domains', 'domain.ordered', 'Domæne ' . $domain . ' bestilt (' . $type . ')', 'domain', $domainId);

                return 0;
            }
            $invoiceId = DB::table('nodexa_invoices')->insertGetId([
                'user_id' => $userId, 'number' => 'NX-' . now()->format('Ym') . '-' . strtoupper(Str::random(8)), 'status' => 'unpaid',
                'subtotal' => $price, 'tax' => 0, 'total' => $price, 'currency' => 'DKK', 'due_at' => now()->addDays(3),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('nodexa_invoice_items')->insert(['invoice_id' => $invoiceId, 'description' => $label, 'quantity' => 1, 'unit_price' => $price, 'total' => $price, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('nodexa_domains')->where('id', $domainId)->update(['invoice_id' => $invoiceId]);
            $this->events->audit($userId, 'domains', 'domain.ordered', 'Domæne ' . $domain . ' bestilt (' . $type . ')', 'domain', $domainId, ['invoice_id' => $invoiceId]);

            return $invoiceId;
        });
    }

    /** Called when any invoice is paid. */
    public function applyPaidInvoice(int $invoiceId): void
    {
        if (!Schema::hasTable('nodexa_domains')) {
            return;
        }
        foreach (DB::table('nodexa_domains')->where('invoice_id', $invoiceId)->where('status', 'awaiting_payment')->get() as $d) {
            DB::table('nodexa_domains')->where('id', $d->id)->update(['status' => 'pending', 'action_required' => $d->type, 'updated_at' => now()]);
            $this->events->audit(null, 'domains', 'domain.paid', $d->domain . ' er betalt og skal ' . ($d->type === 'transfer' ? 'flyttes' : 'registreres') . ' hos registraren', 'domain', (int) $d->id);
            $this->events->notify((int) $d->user_id, 'Domæne bestilt', $d->domain . ' er betalt. Vi ' . ($d->type === 'transfer' ? 'flytter' : 'registrerer') . ' det nu og giver besked, når det er klar.', 'services', '/client/domains');
        }
        foreach (DB::table('nodexa_domains')->where('renewal_invoice_id', $invoiceId)->get() as $d) {
            $from = $d->expires_at && \Carbon\Carbon::parse($d->expires_at)->isFuture() ? \Carbon\Carbon::parse($d->expires_at) : now();
            DB::table('nodexa_domains')->where('id', $d->id)->update([
                'expires_at' => $from->copy()->addYear(), 'status' => 'active', 'renewal_invoice_id' => null,
                'action_required' => 'renew', 'updated_at' => now(),
            ]);
            $this->events->audit(null, 'domains', 'domain.renewal_paid', $d->domain . ' er fornyet og skal fornyes hos registraren', 'domain', (int) $d->id);
        }
    }

    /** Admin marks the registrar work as done. */
    public function markDone(int $domainId, ?string $expiresAt, ?int $adminId): void
    {
        $d = DB::table('nodexa_domains')->where('id', $domainId)->first();
        if (!$d || !$d->action_required) {
            throw new RuntimeException('Domænet venter ikke på noget.');
        }
        $values = ['action_required' => null, 'updated_at' => now()];
        if (in_array($d->action_required, ['register', 'transfer'], true)) {
            $values += [
                'status' => 'active', 'registered_at' => $d->registered_at ?? now(),
                'expires_at' => $expiresAt ? \Carbon\Carbon::parse($expiresAt)->endOfDay() : now()->addYears(max(1, (int) $d->years)),
                'epp_code' => null,
            ];
        } elseif ($expiresAt) {
            $values['expires_at'] = \Carbon\Carbon::parse($expiresAt)->endOfDay();
        }
        DB::table('nodexa_domains')->where('id', $domainId)->update($values);
        $this->events->audit($adminId, 'domains', 'domain.registrar_done', $d->domain . ': ' . $d->action_required . ' udført hos registraren', 'domain', $domainId);
        if ($d->action_required !== 'renew') {
            $expires = DB::table('nodexa_domains')->where('id', $domainId)->value('expires_at');
            EmailTemplates::sendMessage('domain_registered', (int) $d->user_id, [
                'domæne' => (string) $d->domain,
                'udløber' => $expires ? \Carbon\Carbon::parse($expires)->locale('da')->isoFormat('D. MMMM YYYY') : '',
                'handling' => $d->action_required === 'transfer' ? 'flyttet til os' : 'registreret',
                'link' => url('/client/domains'),
            ], 'services');
            $this->events->notify((int) $d->user_id, 'Dit domæne er klar', $d->domain . ' er nu ' . ($d->action_required === 'transfer' ? 'flyttet til os' : 'registreret') . '.', 'services', '/client/domains');
        }
    }

    /** Renewal invoices 30 days before expiry, and expiry. Run by the automation. */
    public function runRenewals(): int
    {
        if (!Schema::hasTable('nodexa_domains')) {
            return 0;
        }
        $created = 0;
        $due = DB::table('nodexa_domains')->where('status', 'active')->where('auto_renew', true)->whereNull('renewal_invoice_id')
            ->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(30))->get();
        foreach ($due as $d) {
            $price = (float) (DB::table('nodexa_domain_tlds')->where('tld', $d->tld)->value('renew_price') ?? $d->recurring_amount);
            if ($price <= 0) {
                continue;
            }
            $invoiceId = DB::transaction(function () use ($d, $price) {
                $row = DB::table('nodexa_domains')->where('id', $d->id)->lockForUpdate()->first();
                if (!$row || $row->renewal_invoice_id) {
                    return null;
                }
                $id = DB::table('nodexa_invoices')->insertGetId([
                    'user_id' => $d->user_id, 'number' => 'NX-' . now()->format('Ym') . '-' . strtoupper(Str::random(8)), 'status' => 'unpaid',
                    'subtotal' => $price, 'tax' => 0, 'total' => $price, 'currency' => 'DKK',
                    'due_at' => \Carbon\Carbon::parse($d->expires_at)->subDays(3)->max(now()->addDays(3)),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('nodexa_invoice_items')->insert(['invoice_id' => $id, 'description' => 'Fornyelse af ' . $d->domain . ' (1 år)', 'quantity' => 1, 'unit_price' => $price, 'total' => $price, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('nodexa_domains')->where('id', $d->id)->update(['renewal_invoice_id' => $id, 'recurring_amount' => $price, 'updated_at' => now()]);

                return $id;
            });
            if ($invoiceId) {
                $created++;
                app(InvoiceMailService::class)->created($invoiceId);
            }
        }
        // Lapsed domains.
        $expired = DB::table('nodexa_domains')->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<', now())->get();
        foreach ($expired as $d) {
            DB::table('nodexa_domains')->where('id', $d->id)->update(['status' => 'expired', 'updated_at' => now()]);
            if ($d->renewal_invoice_id) {
                DB::table('nodexa_invoices')->where('id', $d->renewal_invoice_id)->whereIn('status', ['unpaid', 'overdue'])->update(['status' => 'cancelled', 'updated_at' => now()]);
            }
            EmailTemplates::sendMessage('domain_expired', (int) $d->user_id, [
                'domæne' => (string) $d->domain,
                'udløber' => \Carbon\Carbon::parse($d->expires_at)->locale('da')->isoFormat('D. MMMM YYYY'),
                'link' => url('/client/domains'),
            ], 'services');
            $this->events->notify((int) $d->user_id, 'Domænet er udløbet', $d->domain . ' er udløbet. Kontakt support, hvis du vil have det tilbage.', 'warning', '/client/domains');
        }

        return $created;
    }
}
