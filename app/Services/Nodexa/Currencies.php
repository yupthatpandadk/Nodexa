<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Currencies besides DKK.
 *
 * Shop prices are set and charged in DKK. Customers can choose to see an
 * approximate price in their own currency. Quotes and invoices can also be
 * issued in an enabled currency; Stripe then charges in that currency.
 * Rates come from the European Central Bank once a day, or are set by hand.
 */
final class Currencies
{
    public const BASE = 'DKK';
    public const COOKIE = 'nx_currency';
    private const ECB_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    /** Currencies the admin can add: code => [name, symbol, symbol after amount]. */
    public const KNOWN = [
        'EUR' => ['Euro', '€', false], 'SEK' => ['Svenske kroner', 'kr', true], 'NOK' => ['Norske kroner', 'kr', true],
        'USD' => ['Amerikanske dollar', '$', false], 'GBP' => ['Britiske pund', '£', false], 'CHF' => ['Schweizerfranc', 'CHF', true],
        'PLN' => ['Polske zloty', 'zł', true], 'ISK' => ['Islandske kroner', 'kr', true], 'CAD' => ['Canadiske dollar', 'C$', false],
    ];

    /** @var array{0: float, 1: array<string, object>}|null */
    private static ?array $memo = null;

    /** Forgets the remembered list, after an admin changed currencies. */
    public static function flush(): void
    {
        self::$memo = null;
    }

    /** @return array<string, object> enabled currencies by code, DKK first */
    public static function enabled(): array
    {
        // A page asks for this once per price, so keep it for a few seconds
        // instead of querying the database every time.
        if (self::$memo !== null && microtime(true) - self::$memo[0] < 30) {
            return self::$memo[1];
        }
        self::$memo = [microtime(true), self::load()];

        return self::$memo[1];
    }

    private static function load(): array
    {
        $out = [self::BASE => (object) ['code' => self::BASE, 'name' => 'Danske kroner', 'symbol' => 'kr', 'symbol_after' => true, 'rate' => 1.0]];
        try {
            if (Schema::hasTable('nodexa_currencies')) {
                foreach (DB::table('nodexa_currencies')->where('enabled', true)->where('rate', '>', 0)->orderBy('code')->get() as $c) {
                    $out[$c->code] = $c;
                }
            }
        } catch (\Throwable) {
        }

        return $out;
    }

    public static function format(float $amount, string $code): string
    {
        $c = self::enabled()[strtoupper($code)] ?? null;
        $number = number_format($amount, 2, ',', '.');
        if (!$c) {
            return $number . ' ' . strtoupper($code);
        }
        if ($c->code === self::BASE) {
            return $number . ' DKK';
        }

        return $c->symbol_after ? $number . ' ' . $c->symbol : $c->symbol . $number;
    }

    /** The currency the visitor chose to see prices in. */
    public static function display(): string
    {
        $code = strtoupper((string) (session(self::COOKIE) ?? request()->cookie(self::COOKIE) ?? self::BASE));

        return array_key_exists($code, self::enabled()) ? $code : self::BASE;
    }

    /** "≈ 12,34 €" for a DKK amount in the visitor's currency, or null when they see DKK. */
    public static function approx(float $dkk, ?string $code = null): ?string
    {
        $code = $code ?? self::display();
        if ($code === self::BASE) {
            return null;
        }
        $c = self::enabled()[$code] ?? null;

        return $c ? '≈ ' . self::format($dkk * (float) $c->rate, $code) : null;
    }

    /**
     * Updates auto-update currencies from the ECB reference rates.
     * Returns the number of currencies updated.
     */
    public static function updateRates(?string $xml = null): int
    {
        if ($xml === null) {
            $response = Http::timeout(15)->get(self::ECB_URL);
            if (!$response->successful()) {
                throw new RuntimeException('Kunne ikke hente kurser fra Den Europæiske Centralbank (HTTP ' . $response->status() . ').');
            }
            $xml = $response->body();
        }
        preg_match_all('/currency=[\'"]([A-Z]{3})[\'"]\s+rate=[\'"]([0-9.]+)[\'"]/', $xml, $m, PREG_SET_ORDER);
        $perEur = ['EUR' => 1.0];
        foreach ($m as [, $code, $rate]) {
            $perEur[$code] = (float) $rate;
        }
        if (empty($perEur[self::BASE])) {
            throw new RuntimeException('Svaret fra centralbanken indeholdt ingen DKK-kurs.');
        }
        $updated = 0;
        foreach (DB::table('nodexa_currencies')->where('auto_update', true)->pluck('code') as $code) {
            if (!empty($perEur[$code])) {
                DB::table('nodexa_currencies')->where('code', $code)->update([
                    'rate' => round($perEur[$code] / $perEur[self::BASE], 8),
                    'rate_updated_at' => now(),
                    'updated_at' => now(),
                ]);
                $updated++;
            }
        }
        DB::table('settings')->updateOrInsert(['key' => 'nodexa:currencies:checked'], ['value' => now()->toIso8601String()]);
        self::flush();

        return $updated;
    }

    /** Called by the automation; fetches at most once a day. */
    public static function dailyUpdate(): void
    {
        try {
            if (!Schema::hasTable('nodexa_currencies') || !DB::table('nodexa_currencies')->where('auto_update', true)->exists()) {
                return;
            }
            $last = DB::table('settings')->where('key', 'nodexa:currencies:checked')->value('value');
            if ($last && \Carbon\Carbon::parse($last)->gt(now()->subHours(20))) {
                return;
            }
            self::updateRates();
        } catch (\Throwable $e) {
            report($e);
            DB::table('settings')->updateOrInsert(['key' => 'nodexa:currencies:checked'], ['value' => now()->subHours(17)->toIso8601String()]);
        }
    }
}
