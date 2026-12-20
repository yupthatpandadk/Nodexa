<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Rule-based fraud check for new orders. A flagged order is held in the
 * status "review" and cannot be paid until an admin approves it, so no money
 * is taken and nothing is provisioned for a fraudulent order.
 *
 * Rules (each can be switched off under Admin → Svindelkontrol):
 *  - disposable e-mail domain
 *  - new account ordering for a large amount
 *  - many orders in 24 hours
 *  - the same IP placed orders for other accounts recently
 *  - the customer's group requires manual review
 */
class FraudCheckService
{
    private const PREFIX = 'nodexa:fraud:';

    public const DEFAULTS = [
        'enabled' => false,
        'disposable' => true,
        'new_account_hours' => 24,
        'new_account_amount' => 500,
        'max_orders_day' => 3,
        'shared_ip' => true,
    ];

    /** Common throwaway mail providers. */
    public const DISPOSABLE = [
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'sharklasers.com', '10minutemail.com', 'temp-mail.org', 'tempmail.com',
        'yopmail.com', 'trashmail.com', 'getnada.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com', 'mintemail.com',
        'mohmal.com', 'emailondeck.com', 'tempail.com', 'mailnesia.com', 'spamgourmet.com', 'tempr.email', 'discard.email', 'burnermail.io',
        'mailpoof.com', 'moakt.com', 'tmail.ws', 'temp-mail.io', 'luxusmail.org', 'inboxkitten.com', 'mail.tm', 'emailfake.com',
    ];

    public function __construct(private NodexaEventService $events)
    {
    }

    public static function settings(): array
    {
        $out = self::DEFAULTS;
        try {
            foreach (DB::table('settings')->where('key', 'like', self::PREFIX . '%')->pluck('value', 'key') as $key => $value) {
                $name = substr($key, strlen(self::PREFIX));
                if (array_key_exists($name, self::DEFAULTS)) {
                    $out[$name] = is_bool(self::DEFAULTS[$name]) ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : max(0, (int) $value);
                }
            }
        } catch (\Throwable) {
        }

        return $out;
    }

    public static function save(array $values): void
    {
        foreach (self::DEFAULTS as $name => $default) {
            if (!array_key_exists($name, $values)) {
                continue;
            }
            $value = is_bool($default) ? ((bool) $values[$name] ? '1' : '0') : (string) max(0, (int) $values[$name]);
            DB::table('settings')->updateOrInsert(['key' => self::PREFIX . $name], ['value' => $value]);
        }
    }

    /** @return list<string> reasons the order looks risky (empty = fine) */
    public function reasons(object $checkout, ?string $ip): array
    {
        $group = CustomerGroups::forUser((int) $checkout->user_id);
        if ($group && $group->skip_fraud_check) {
            return [];
        }
        $reasons = [];
        if ($group && $group->require_review) {
            $reasons[] = 'Kundegruppen "' . $group->name . '" kræver manuel godkendelse.';
        }
        $s = self::settings();
        if (!$s['enabled']) {
            return $reasons;
        }
        $user = DB::table('users')->where('id', $checkout->user_id)->first(['email', 'created_at']);
        $domain = strtolower((string) substr(strrchr((string) ($user->email ?? ''), '@') ?: '', 1));
        if ($s['disposable'] && $domain !== '' && in_array($domain, self::DISPOSABLE, true)) {
            $reasons[] = 'Engangs-e-mail (' . $domain . ').';
        }
        if ($s['new_account_hours'] > 0 && $s['new_account_amount'] > 0 && $user && $user->created_at
            && \Carbon\Carbon::parse($user->created_at)->gt(now()->subHours($s['new_account_hours']))
            && (float) $checkout->total >= $s['new_account_amount']) {
            $reasons[] = 'Ny konto (under ' . $s['new_account_hours'] . ' timer) bestiller for ' . number_format((float) $checkout->total, 2, ',', '.') . ' kr.';
        }
        if ($s['max_orders_day'] > 0) {
            $count = DB::table('nodexa_cart_checkouts')->where('user_id', $checkout->user_id)->where('created_at', '>=', now()->subDay())->count();
            if ($count > $s['max_orders_day']) {
                $reasons[] = $count . ' ordrer på 24 timer.';
            }
        }
        if ($s['shared_ip'] && $ip) {
            $others = DB::table('nodexa_cart_checkouts')->where('ip', $ip)->where('user_id', '!=', $checkout->user_id)
                ->where('created_at', '>=', now()->subDays(30))->distinct()->count('user_id');
            if ($others > 0) {
                $reasons[] = 'Samme IP-adresse som ' . $others . ' ' . ($others === 1 ? 'anden konto' : 'andre konti') . ' de sidste 30 dage.';
            }
        }

        return $reasons;
    }

    /** Runs the check on a new order. Returns true when it was put on hold. */
    public function check(int $checkoutId, ?string $ip): bool
    {
        $checkout = DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->first();
        if (!$checkout) {
            return false;
        }
        DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->update(['ip' => $ip ? mb_substr($ip, 0, 45) : null]);
        $reasons = $this->reasons($checkout, $ip);
        if ($reasons === []) {
            return false;
        }
        $held = DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->where('status', 'awaiting_payment')->whereNull('paid_at')
            ->update(['status' => 'review', 'fraud_status' => 'review', 'fraud_reasons' => json_encode($reasons, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        if ($held) {
            $this->events->audit(null, 'billing', 'order.fraud_review', 'Ordre ' . $checkout->number . ' sat til gennemgang', 'checkout', $checkoutId, ['reasons' => $reasons]);
        }

        return (bool) $held;
    }

    public function approve(int $checkoutId, int $adminId): void
    {
        $checkout = DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->first();
        $done = DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->where('status', 'review')
            ->update(['status' => 'awaiting_payment', 'fraud_status' => 'approved', 'fraud_reviewed_by' => $adminId, 'fraud_reviewed_at' => now(), 'updated_at' => now()]);
        if (!$done) {
            throw new RuntimeException('Ordren venter ikke på godkendelse.');
        }
        $this->events->notify((int) $checkout->user_id, 'Ordre godkendt', 'Ordre ' . $checkout->number . ' er godkendt og kan nu betales.', 'billing', '/cart/orders/' . $checkoutId);
        $this->events->audit($adminId, 'billing', 'order.fraud_approved', 'Ordre ' . $checkout->number . ' godkendt', 'checkout', $checkoutId);
    }

    public function reject(int $checkoutId, int $adminId): void
    {
        $checkout = DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->first();
        $done = DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->where('status', 'review')
            ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'fraud_status' => 'rejected', 'fraud_reviewed_by' => $adminId, 'fraud_reviewed_at' => now(), 'updated_at' => now()]);
        if (!$done) {
            throw new RuntimeException('Ordren venter ikke på godkendelse.');
        }
        $this->events->notify((int) $checkout->user_id, 'Ordre afvist', 'Ordre ' . $checkout->number . ' er afvist. Kontakt support, hvis du mener, det er en fejl.', 'warning', '/cart/orders/' . $checkoutId);
        $this->events->audit($adminId, 'billing', 'order.fraud_rejected', 'Ordre ' . $checkout->number . ' afvist', 'checkout', $checkoutId);
    }
}
