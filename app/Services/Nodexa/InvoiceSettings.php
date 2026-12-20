<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company and VAT details printed on invoices, quotes and billing mails.
 *
 * Set under Admin → Fakturaindstillinger (stored in the settings table). The
 * NODEXA_INVOICE_* values in .env are used until something is saved there.
 *
 * Prices in Nodexa include VAT (moms), as is normal for Danish consumer prices.
 * With a VAT rate set, invoices show how much of the total is VAT
 * ("heraf moms 25 %"); the amount the customer pays is not changed.
 */
final class InvoiceSettings
{
    public const KEYS = ['company', 'pay_to', 'cvr', 'vat_rate', 'footer', 'emails', 'stripe_methods', 'bank_enabled', 'bank_details', 'suspend_days', 'late_fee', 'late_fee_days', 'terminate_days'];

    /** Stripe Checkout payment methods admins can choose (Stripe type => label). */
    public const STRIPE_METHODS = ['card' => 'Kort', 'mobilepay' => 'MobilePay', 'paypal' => 'PayPal'];
    private const PREFIX = 'nodexa:invoice:';

    /** @var array<string, string|null>|null */
    private static ?array $stored = null;

    public static function get(string $key): mixed
    {
        $stored = self::stored();
        if (array_key_exists($key, $stored) && $stored[$key] !== null) {
            $value = $stored[$key];
        } else {
            $value = match ($key) {
                'company' => config('nodexa.invoice.company', config('app.name', 'Nodexa')),
                'pay_to' => config('nodexa.invoice.pay_to', ''),
                'footer' => config('nodexa.invoice.footer', ''),
                'cvr' => config('nodexa.invoice.cvr', ''),
                'vat_rate' => config('nodexa.invoice.vat_rate', 0),
                'emails' => config('nodexa.invoice.emails', true),
                'stripe_methods' => '',
                'bank_enabled' => false,
                'bank_details' => '',
                'suspend_days' => 0,
                'late_fee' => 0,
                'late_fee_days' => 10,
                'terminate_days' => 0,
                default => null,
            };
        }

        return match ($key) {
            'vat_rate' => max(0.0, min(100.0, (float) str_replace(',', '.', (string) $value))),
            'emails', 'bank_enabled' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'suspend_days', 'late_fee_days', 'terminate_days' => max(0, min(365, (int) $value)),
            'late_fee' => max(0.0, min(10000.0, (float) str_replace(',', '.', (string) $value))),
            default => (string) $value,
        };
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if (!in_array($key, self::KEYS, true)) {
                continue;
            }
            DB::table('settings')->updateOrInsert(['key' => self::PREFIX . $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? '')]);
        }
        self::$stored = null;
    }

    /**
     * Stripe payment methods chosen by the admin. Empty means "whatever is
     * switched on in the Stripe dashboard" (Stripe's automatic payment methods).
     *
     * @return list<string>
     */
    public static function stripeMethods(): array
    {
        return array_values(array_intersect(array_keys(self::STRIPE_METHODS), array_filter(explode(',', self::get('stripe_methods')))));
    }

    /** "kort, MobilePay eller PayPal" for buttons; null when automatic. */
    public static function stripeMethodsLabel(): ?string
    {
        $labels = array_map(fn ($m) => self::STRIPE_METHODS[$m], self::stripeMethods());
        if ($labels === []) {
            return null;
        }
        $labels[0] = $labels[0] === 'Kort' ? 'kort' : $labels[0];
        $last = array_pop($labels);

        return $labels ? implode(', ', $labels) . ' eller ' . $last : $last;
    }

    /** Company block for invoice and quote pages and PDFs. */
    public static function company(): array
    {
        $payTo = self::get('pay_to');
        $cvr = trim(self::get('cvr'));
        if ($cvr !== '' && !str_contains(mb_strtolower($payTo), 'cvr')) {
            $payTo = trim($payTo . "\nCVR " . $cvr);
        }

        return ['name' => self::get('company'), 'pay_to' => $payTo, 'footer' => self::get('footer'), 'cvr' => $cvr, 'vat_rate' => self::get('vat_rate')];
    }

    /**
     * VAT contained in an amount that includes VAT. Uses the amount stored on a
     * paid invoice when there is one, so a later rate change doesn't rewrite it.
     *
     * @return array{rate: float, vat: float, net: float}|null null when no VAT is set
     */
    public static function vat(float $total, ?float $storedVat = null, ?float $rate = null): ?array
    {
        if ($storedVat !== null && $storedVat > 0) {
            $rate = $rate ?? self::get('vat_rate');

            return ['rate' => $rate, 'vat' => round($storedVat, 2), 'net' => round($total - $storedVat, 2)];
        }
        $rate = $rate ?? self::get('vat_rate');
        if ($rate <= 0) {
            return null;
        }
        $vat = round($total * $rate / (100 + $rate), 2);

        return ['rate' => $rate, 'vat' => $vat, 'net' => round($total - $vat, 2)];
    }

    /**
     * VAT on an invoice. A late fee (rykkergebyr) is outside VAT, so it is
     * left out of the VAT calculation but stays in the amount without VAT.
     */
    public static function invoiceVat(object $invoice): ?array
    {
        $fee = (float) ($invoice->late_fee ?? 0);
        $total = (float) $invoice->total;
        $vat = self::vat($total - $fee, isset($invoice->vat_amount) && $invoice->vat_amount !== null ? (float) $invoice->vat_amount : null, isset($invoice->vat_rate) && $invoice->vat_rate !== null ? (float) $invoice->vat_rate : null);
        if ($vat) {
            $vat['net'] = round($total - $vat['vat'], 2);
        }

        return $vat;
    }

    public static function rateLabel(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, ',', ''), '0'), ',') . ' %';
    }

    /** @return array<string, string|null> */
    private static function stored(): array
    {
        if (self::$stored !== null) {
            return self::$stored;
        }
        self::$stored = [];
        try {
            if (Schema::hasTable('settings')) {
                foreach (DB::table('settings')->where('key', 'like', self::PREFIX . '%')->get(['key', 'value']) as $row) {
                    self::$stored[substr($row->key, strlen(self::PREFIX))] = $row->value;
                }
            }
        } catch (\Throwable) {
            // Settings are optional; fall back to .env.
        }

        return self::$stored;
    }
}
