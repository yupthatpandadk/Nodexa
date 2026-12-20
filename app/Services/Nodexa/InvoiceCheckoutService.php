<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Facades\DB;

/**
 * "Betal nu" for a customer's invoice: with Wallet credit or by card.
 *
 * Invoices that belong to a cart checkout are paid through that checkout
 * (it provisions the ordered services), so they are refused here.
 */
class InvoiceCheckoutService
{
    public function __construct(
        private WalletService $wallet,
        private WalletUsagePolicy $walletPolicy,
        private StripePaymentService $stripe,
        private InvoicePaymentService $payments,
    ) {
    }

    /** What the invoice page may offer for this invoice. */
    public function options(object $invoice, int $userId): array
    {
        $payable = in_array($invoice->status, ['unpaid', 'overdue'], true) && !$invoice->cart_checkout_id;
        $cents = (int) round((float) $invoice->total * 100);
        $balance = $this->wallet->balanceCents($userId);
        $serviceType = $invoice->subscription_id
            ? DB::table('nodexa_subscriptions')->where('id', $invoice->subscription_id)->value('service_type')
            : null;
        $walletAllowed = $serviceType !== 'flax_vps' || $this->walletPolicy->allowsVps();

        return [
            'payable' => $payable,
            'checkout_order' => in_array($invoice->status, ['unpaid', 'overdue'], true) && $invoice->cart_checkout_id
                ? (int) $invoice->cart_checkout_id : null,
            'wallet_balance_cents' => $balance,
            'wallet_allowed' => $walletAllowed && strtoupper((string) $invoice->currency) === 'DKK',
            'wallet_enough' => $balance >= $cents,
            'card' => $this->stripe->isEnabled() && $cents >= 250,
            'card_label' => InvoiceSettings::stripeMethodsLabel(),
            'bank' => InvoiceSettings::get('bank_enabled') && trim(InvoiceSettings::get('bank_details')) !== '',
            'bank_details' => InvoiceSettings::get('bank_details'),
            'transfer_reported_at' => $invoice->transfer_reported_at ?? null,
        ];
    }

    public function payWithWallet(int $invoiceId, int $userId): array
    {
        $invoice = $this->invoiceFor($invoiceId, $userId);

        // An open card payment must be closed first, so the customer can't
        // pay the same invoice twice.
        if ($invoice->stripe_session_id) {
            try {
                $this->stripe->expireUnpaidCheckoutSession((string) $invoice->stripe_session_id);
            } catch (\Throwable $exception) {
                report($exception);
                throw new RuntimeException('Der er en kortbetaling i gang for fakturaen. Vent et øjeblik, og genindlæs siden.');
            }
            DB::table('nodexa_invoices')->where('id', $invoiceId)->update(['stripe_session_id' => null, 'updated_at' => now()]);
        }

        $reference = $this->wallet->debitInvoice($invoiceId, $userId);
        $result = $this->payments->markPaid($invoiceId, 'wallet', $reference);

        if ($result['already_paid']) {
            $paidWith = DB::table('nodexa_invoices')->where('id', $invoiceId)->value('payment_reference');
            if ($paidWith !== $reference) {
                $this->wallet->refundInvoiceDebit($invoiceId, $userId);
                throw new RuntimeException('Fakturaen var allerede betalt. Din kredit er ikke brugt.');
            }
        }

        return $result;
    }

    /** @return array{url: string, paid: bool} */
    public function startCardPayment(int $invoiceId, int $userId): array
    {
        $this->invoiceFor($invoiceId, $userId);

        return $this->stripe->createInvoiceSession($invoiceId, $userId);
    }

    private function invoiceFor(int $invoiceId, int $userId): object
    {
        $invoice = DB::table('nodexa_invoices')->where('id', $invoiceId)->where('user_id', $userId)->first();
        if (!$invoice || (bool) ($invoice->hidden_from_client ?? false)) {
            throw new RuntimeException('Fakturaen blev ikke fundet.');
        }

        if ($invoice->cart_checkout_id) {
            throw new RuntimeException('Fakturaen hører til en ordre. Betal den fra ordresiden.');
        }

        if (!in_array($invoice->status, ['unpaid', 'overdue'], true)) {
            throw new RuntimeException($invoice->status === 'paid' ? 'Fakturaen er allerede betalt.' : 'Fakturaen kan ikke betales.');
        }

        return $invoice;
    }

    /**
     * The customer says they paid by bank transfer. Nothing is marked paid:
     * an admin checks the bank account and confirms it.
     */
    public function reportTransfer(int $invoiceId, int $userId): void
    {
        $invoice = $this->invoiceFor($invoiceId, $userId);
        if (!InvoiceSettings::get('bank_enabled')) {
            throw new RuntimeException('Bankoverførsel er ikke slået til.');
        }
        if ($invoice->transfer_reported_at) {
            return;
        }
        DB::table('nodexa_invoices')->where('id', $invoiceId)->update(['transfer_reported_at' => now(), 'updated_at' => now()]);
        $events = app(NodexaEventService::class);
        $events->audit($userId, 'billing', 'invoice.transfer_reported', 'Kunden har meldt bankoverførsel for faktura ' . $invoice->number, 'invoice', $invoiceId);
        $events->emit('invoice.transfer_reported', ['invoice_id' => $invoiceId, 'number' => $invoice->number], $userId);
        PushService::pingAdmins('store');
    }
}
