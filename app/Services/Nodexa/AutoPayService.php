<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic payment with a saved card.
 *
 * The customer saves a card once through Stripe Checkout (setup mode). From
 * then on, unpaid invoices are charged off-session on their due date. A failed
 * charge is retried after RETRY_DAYS, at most MAX_ATTEMPTS times, and the
 * customer gets a mail with a link to pay by hand. After that the normal
 * reminders and dunning take over.
 *
 * Only cards: MobilePay and PayPal can't be charged without the customer.
 */
final class AutoPayService
{
    public const MAX_ATTEMPTS = 3;
    public const RETRY_DAYS = 3;
    public const BRANDS = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'amex' => 'American Express', 'dankort' => 'Dankort', 'maestro' => 'Maestro', 'discover' => 'Discover', 'jcb' => 'JCB', 'unionpay' => 'UnionPay', 'diners' => 'Diners'];

    public function __construct(private StripePaymentService $stripe, private InvoicePaymentService $payments)
    {
    }

    public static function available(): bool
    {
        try {
            return Schema::hasTable('nodexa_payment_methods') && app(StripePaymentService::class)->isEnabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /** The customer's saved card, or null. */
    public function method(int $userId): ?object
    {
        $row = DB::table('nodexa_payment_methods')->where('user_id', $userId)->first();

        return $row && $row->stripe_payment_method_id ? $row : null;
    }

    public function enabledFor(int $userId): bool
    {
        $row = $this->method($userId);

        return (bool) ($row?->autopay);
    }

    /** "Visa •••• 4242" */
    public static function label(object $method): string
    {
        return (self::BRANDS[strtolower((string) $method->brand)] ?? ucfirst((string) ($method->brand ?: 'Kort'))) . ' •••• ' . $method->last4;
    }

    public static function expired(object $method, ?\DateTimeInterface $now = null): bool
    {
        $now = $now ?? now();
        if (!$method->exp_year || !$method->exp_month) {
            return false;
        }

        return (int) $method->exp_year * 100 + (int) $method->exp_month < (int) $now->format('Y') * 100 + (int) $now->format('n');
    }

    /** Start Stripe Checkout to save a card. Returns the Stripe URL. */
    public function startSetup(int $userId): string
    {
        if (!$this->stripe->isEnabled()) {
            throw new RuntimeException('Kortbetaling er ikke slået til. Kontakt support.');
        }
        $user = DB::table('users')->where('id', $userId)->first(['id', 'email', 'name_first', 'name_last', 'username']);
        if (!$user) {
            throw new RuntimeException('Kunden blev ikke fundet.');
        }

        $row = DB::table('nodexa_payment_methods')->where('user_id', $userId)->first();
        $customer = $row?->stripe_customer_id;
        if (!$customer) {
            $response = $this->stripe->api('POST', '/customers', [
                'email' => $user->email,
                'name' => trim($user->name_first . ' ' . $user->name_last) ?: $user->username,
                'metadata[user_id]' => (string) $userId,
            ], 'nodexa-customer-' . $userId);
            if (!$response->successful() || !str_starts_with((string) $response->json('id'), 'cus_')) {
                throw new RuntimeException($this->stripe->apiError($response));
            }
            $customer = (string) $response->json('id');
        }

        $response = $this->stripe->api('POST', '/checkout/sessions', [
            'mode' => 'setup',
            'customer' => $customer,
            'currency' => 'dkk',
            'payment_method_types[0]' => 'card',
            'success_url' => url('/client/autopay/return') . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => url('/client/invoices') . '?autopay=cancelled',
            'metadata[autopay_user_id]' => (string) $userId,
            'setup_intent_data[metadata][autopay_user_id]' => (string) $userId,
        ]);
        if (!$response->successful() || empty($response->json('url')) || !str_starts_with((string) $response->json('id'), 'cs_')) {
            throw new RuntimeException($this->stripe->apiError($response));
        }

        DB::table('nodexa_payment_methods')->updateOrInsert(['user_id' => $userId], [
            'stripe_customer_id' => $customer,
            'setup_session_id' => (string) $response->json('id'),
            'updated_at' => now(),
            'created_at' => $row?->created_at ?? now(),
        ]);

        return (string) $response->json('url');
    }

    /**
     * The customer is back from Stripe: save the card and turn auto-pay on.
     *
     * @return object the saved method
     */
    public function completeSetup(int $userId, string $sessionId): object
    {
        $row = DB::table('nodexa_payment_methods')->where('user_id', $userId)->first();
        if (!$row || !preg_match('/^cs_[A-Za-z0-9_]+$/', $sessionId) || !$row->setup_session_id || !hash_equals((string) $row->setup_session_id, $sessionId)) {
            throw new RuntimeException('Kortet matcher ikke din konto. Prøv igen.');
        }

        $response = $this->stripe->api('GET', '/checkout/sessions/' . rawurlencode($sessionId), ['expand' => ['setup_intent.payment_method']]);
        if (!$response->successful()) {
            throw new RuntimeException($this->stripe->apiError($response));
        }
        $session = $response->json();
        $intent = $session['setup_intent'] ?? null;
        $pm = is_array($intent) ? ($intent['payment_method'] ?? null) : null;
        if (($session['mode'] ?? '') !== 'setup' || ($session['customer'] ?? '') !== $row->stripe_customer_id
            || ($intent['status'] ?? '') !== 'succeeded' || !is_array($pm) || ($pm['type'] ?? '') !== 'card') {
            throw new RuntimeException('Stripe har ikke gemt kortet. Prøv igen.');
        }

        if ($row->stripe_payment_method_id && $row->stripe_payment_method_id !== $pm['id']) {
            $this->detach((string) $row->stripe_payment_method_id);
        }
        DB::table('nodexa_payment_methods')->where('user_id', $userId)->update([
            'stripe_payment_method_id' => (string) $pm['id'],
            'brand' => mb_substr((string) ($pm['card']['brand'] ?? ''), 0, 30),
            'last4' => mb_substr((string) ($pm['card']['last4'] ?? ''), 0, 4),
            'exp_month' => (int) ($pm['card']['exp_month'] ?? 0) ?: null,
            'exp_year' => (int) ($pm['card']['exp_year'] ?? 0) ?: null,
            'autopay' => true,
            'setup_session_id' => null,
            'updated_at' => now(),
        ]);
        // Invoices that failed with the old card get a fresh set of attempts.
        DB::table('nodexa_invoices')->where('user_id', $userId)->whereIn('status', ['unpaid', 'overdue'])
            ->update(['autopay_attempts' => 0, 'autopay_last_at' => null, 'autopay_error' => null]);

        return $this->method($userId);
    }

    /** Remove the saved card and turn auto-pay off. */
    public function disable(int $userId): void
    {
        $row = DB::table('nodexa_payment_methods')->where('user_id', $userId)->first();
        if (!$row) {
            return;
        }
        if ($row->stripe_payment_method_id) {
            $this->detach((string) $row->stripe_payment_method_id);
        }
        DB::table('nodexa_payment_methods')->where('user_id', $userId)->update([
            'stripe_payment_method_id' => null, 'brand' => null, 'last4' => null, 'exp_month' => null, 'exp_year' => null,
            'autopay' => false, 'setup_session_id' => null, 'updated_at' => now(),
        ]);
    }

    /** User ids with auto-pay on (used to skip "pay soon" reminders). */
    public static function userIds(): array
    {
        try {
            return DB::table('nodexa_payment_methods')->where('autopay', true)->whereNotNull('stripe_payment_method_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Charge every due invoice of customers with auto-pay on.
     *
     * @return int invoices paid
     */
    public function chargeDue(): int
    {
        if (!self::available()) {
            return 0;
        }
        $invoices = DB::table('nodexa_invoices as i')
            ->join('nodexa_payment_methods as m', 'm.user_id', '=', 'i.user_id')
            ->where('m.autopay', true)->whereNotNull('m.stripe_payment_method_id')
            ->whereIn('i.status', ['unpaid', 'overdue'])
            ->whereNotNull('i.due_at')->where('i.due_at', '<=', now())
            ->where('i.autopay_attempts', '<', self::MAX_ATTEMPTS)
            ->where(fn ($q) => $q->whereNull('i.autopay_last_at')->orWhere('i.autopay_last_at', '<=', now()->subDays(self::RETRY_DAYS))->orWhere('i.autopay_error', 'processing'))
            ->when(Schema::hasColumn('nodexa_invoices', 'hidden_from_client'), fn ($q) => $q->where(fn ($w) => $w->whereNull('i.hidden_from_client')->orWhere('i.hidden_from_client', false)))
            ->orderBy('i.id')->limit(100)
            ->get(['i.*', 'm.stripe_customer_id', 'm.stripe_payment_method_id', 'm.brand', 'm.last4']);

        $paid = 0;
        foreach ($invoices as $invoice) {
            try {
                $paid += $this->charge($invoice) ? 1 : 0;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $paid;
    }

    /** Charge one invoice. True when it is paid. */
    public function charge(object $invoice): bool
    {
        // A payment Stripe is still processing: check it instead of charging again.
        if ($invoice->autopay_error === 'processing' && str_starts_with((string) $invoice->stripe_payment_intent_id, 'pi_')) {
            $response = $this->stripe->api('GET', '/payment_intents/' . rawurlencode((string) $invoice->stripe_payment_intent_id));

            return $response->successful() ? $this->applyIntent($invoice, $response->json()) : false;
        }

        $cents = (int) round((float) $invoice->total * 100);
        if ($cents < 250) {
            return false;
        }
        $attempt = (int) $invoice->autopay_attempts + 1;
        // Count the attempt first, so a crash can never charge in a loop.
        DB::table('nodexa_invoices')->where('id', $invoice->id)->update(['autopay_attempts' => $attempt, 'autopay_last_at' => now()]);

        $response = $this->stripe->api('POST', '/payment_intents', [
            'amount' => $cents,
            'currency' => strtolower($invoice->currency ?: 'DKK'),
            'customer' => $invoice->stripe_customer_id,
            'payment_method' => $invoice->stripe_payment_method_id,
            'off_session' => 'true',
            'confirm' => 'true',
            'description' => 'Faktura ' . $invoice->number,
            'metadata[invoice_id]' => (string) $invoice->id,
            'metadata[invoice_number]' => (string) $invoice->number,
            'metadata[autopay]' => '1',
        ], 'nodexa-autopay-' . $invoice->id . '-' . $cents . '-' . $attempt);

        if ($response->successful()) {
            return $this->applyIntent($invoice, $response->json());
        }

        $error = $response->json('error') ?? [];
        $intentId = (string) ($error['payment_intent']['id'] ?? '');
        $message = $this->failureText((string) ($error['code'] ?? ''), (string) ($error['decline_code'] ?? ''), (string) ($error['message'] ?? ''));
        DB::table('nodexa_invoices')->where('id', $invoice->id)->update(array_filter([
            'autopay_error' => mb_substr($message, 0, 255),
            'stripe_payment_intent_id' => str_starts_with($intentId, 'pi_') ? $intentId : null,
            'updated_at' => now(),
        ], fn ($v) => $v !== null));
        $this->notifyFailure($invoice, $message, $attempt);

        return false;
    }

    private function applyIntent(object $invoice, array $intent): bool
    {
        $status = (string) ($intent['status'] ?? '');
        $id = (string) ($intent['id'] ?? '');
        if ($status === 'succeeded' && (int) ($intent['amount_received'] ?? $intent['amount'] ?? 0) === (int) round((float) $invoice->total * 100)) {
            DB::table('nodexa_invoices')->where('id', $invoice->id)->update(['stripe_payment_intent_id' => $id, 'autopay_error' => null, 'updated_at' => now()]);
            $this->payments->markPaid((int) $invoice->id, 'stripe', $id);

            return true;
        }
        if ($status === 'processing') {
            DB::table('nodexa_invoices')->where('id', $invoice->id)->update(['stripe_payment_intent_id' => $id, 'autopay_error' => 'processing', 'updated_at' => now()]);

            return false;
        }
        $message = $status === 'requires_action' ? $this->failureText('authentication_required', '', '') : 'Betalingen blev ikke gennemført.';
        DB::table('nodexa_invoices')->where('id', $invoice->id)->update(['autopay_error' => $message, 'updated_at' => now()]);
        $this->notifyFailure($invoice, $message, (int) $invoice->autopay_attempts + 1);

        return false;
    }

    private function failureText(string $code, string $decline, string $fallback): string
    {
        return match (true) {
            $code === 'authentication_required' || $decline === 'authentication_required' => 'Din bank vil have, at du godkender betalingen. Betal fakturaen selv denne gang.',
            $code === 'expired_card' || $decline === 'expired_card' => 'Kortet er udløbet. Tilføj et nyt kort.',
            in_array($decline, ['insufficient_funds', 'withdrawal_count_limit_exceeded'], true) => 'Der var ikke dækning på kortet.',
            $code === 'card_declined' => 'Kortet blev afvist af banken.',
            default => $fallback !== '' ? 'Betalingen fejlede: ' . mb_substr($fallback, 0, 180) : 'Betalingen fejlede.',
        };
    }

    private function notifyFailure(object $invoice, string $message, int $attempt): void
    {
        try {
            $label = self::label($invoice);
            app(NodexaEventService::class)->notify((int) $invoice->user_id, 'Automatisk betaling fejlede', $invoice->number . ': ' . $message, 'warning', '/client/invoices/' . $invoice->id);
            EmailTemplates::sendMessage('autopay_failed', (int) $invoice->user_id, [
                'fakturanummer' => $invoice->number,
                'beløb' => number_format((float) $invoice->total, 2, ',', '.') . ' ' . $invoice->currency,
                'kort' => $label,
                'fejl' => $message,
                'næste_forsøg' => $attempt < self::MAX_ATTEMPTS ? 'Vi prøver igen om ' . self::RETRY_DAYS . ' dage.' : 'Vi prøver ikke igen automatisk.',
                'link' => url('/client/invoices/' . $invoice->id),
            ], 'billing');
        } catch (\Throwable $e) {
            Log::warning('Auto-pay failure notice failed', ['invoice_id' => $invoice->id, 'exception' => get_class($e)]);
        }
    }

    private function detach(string $paymentMethod): void
    {
        try {
            $this->stripe->api('POST', '/payment_methods/' . rawurlencode($paymentMethod) . '/detach');
        } catch (\Throwable) {
            // The card is removed here either way.
        }
    }
}
