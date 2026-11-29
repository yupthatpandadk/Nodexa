<?php

namespace Pterodactyl\Console\Commands\Nodexa;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Services\Nodexa\StripePaymentService;

final class ReconcileNodexaCommand extends Command
{
    protected $signature = 'nodexa:reconcile
        {--stripe-credits : Read-only verification of Stripe payments converted to Wallet credit}
        {--after=0 : Start after this checkout ID}
        {--limit=25 : Maximum Stripe checkouts to inspect}
        {--release-unexecuted= : VPS service ID, only after confirming no Flax creation or charge occurred}
        {--invoice= : Exact claimed invoice ID}
        {--password-reviewed= : VPS service ID, only after verifying the provider reset is no longer running}';

    protected $description = 'Report unresolved VPS claims and review financial reconciliation without replaying provider operations.';

    public function handle(StripePaymentService $stripe): int
    {
        $release = $this->option('release-unexecuted');
        $password = $this->option('password-reviewed');
        if ($release !== null && $password !== null) {
            $this->error('Choose one reconciliation action.');
            return self::FAILURE;
        }

        if ($release !== null || $password !== null) {
            if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
                $this->error('Only a privileged server operator may resolve a claim.');
                return self::FAILURE;
            }
            return $release !== null
                ? $this->releaseUnexecuted((int) $release, (int) $this->option('invoice'))
                : $this->confirmPasswordReviewed((int) $password);
        }

        $services = DB::table('nodexa_flax_services')
            ->whereNotNull('processing_invoice_id')
            ->orWhereNotNull('credential_reset_pending_at')
            ->orderBy('id')->limit(100)
            ->get(['id', 'status', 'processing_invoice_id', 'processing_started_at', 'credential_reset_pending_at', 'upstream_server_id']);
        $this->table(['VPS', 'Status', 'Claimed invoice', 'Claim started', 'Password pending', 'Upstream known'], $services->map(fn ($s) => [
            $s->id, $s->status, $s->processing_invoice_id, $s->processing_started_at,
            $s->credential_reset_pending_at, $s->upstream_server_id ? 'yes' : 'no',
        ])->all());
        $this->line('First 100 pending records. No external operations were replayed.');

        if (!$this->option('stripe-credits')) {
            return self::SUCCESS;
        }

        $rows = DB::table('nodexa_cart_checkouts')->where('status', 'wallet_refunded')
            ->where('payment_method', 'stripe')->where('id', '>', max(0, (int) $this->option('after')))
            ->orderBy('id')->limit(max(1, min(50, (int) $this->option('limit'))))->get();
        $issues = 0;
        foreach ($rows as $checkout) {
            try {
                $stripe->assertEligibleForWalletCredit($checkout);
                $this->line('Checkout #' . $checkout->id . ': Stripe payment verified.');
            } catch (\Throwable) {
                ++$issues;
                $this->warn('Checkout #' . $checkout->id . ': manual review required (refund, dispute, mismatch or unavailable Stripe API).');
            }
        }
        if ($rows->isNotEmpty()) {
            $this->line('Next cursor: --after=' . $rows->last()->id);
        }
        return $issues ? self::FAILURE : self::SUCCESS;
    }

    private function releaseUnexecuted(int $id, int $invoice): int
    {
        if ($id < 1 || $invoice < 1 || !$this->confirm("Confirm with Flax that VPS #{$id}, invoice #{$invoice}, was NOT created or charged, and no operation remains queued. Release the local claim only?")) {
            return self::FAILURE;
        }

        $updated = DB::transaction(function () use ($id, $invoice) {
            $service = DB::table('nodexa_flax_services')->where('id', $id)->lockForUpdate()->first();
            if (!$service || (int) $service->processing_invoice_id !== $invoice
                || $service->upstream_server_id || $service->provisioned_at || $service->last_billed_invoice_id
                || $service->status !== 'provisioning' || !$service->processing_started_at
                || Carbon::parse($service->processing_started_at)->greaterThan(now()->subMinutes(30))) {
                return false;
            }
            $paid = DB::table('nodexa_invoices')->where('id', $invoice)
                ->where('subscription_id', $service->subscription_id)->where('user_id', $service->user_id)
                ->where('status', 'paid')->exists();
            if (!$paid) {
                return false;
            }
            return DB::table('nodexa_flax_services')->where('id', $id)->where('processing_invoice_id', $invoice)
                ->update([
                    'processing_invoice_id' => null, 'processing_started_at' => null,
                    'status' => 'provisioning_failed', 'last_error' => 'Operator verified no provider creation/charge; manual retry may be considered.',
                    'updated_at' => now(),
                ]) === 1;
        }, 3);
        if (!$updated) {
            $this->error('Claim is not eligible. Existing VPS/renewal claims require manual provider reconciliation.');
            return self::FAILURE;
        }
        Log::notice('Nodexa VPS creation claim manually released', ['service_id' => $id, 'invoice_id' => $invoice]);
        $this->info('Claim released. No provider operation was sent. Review before manually retrying.');
        return self::SUCCESS;
    }

    private function confirmPasswordReviewed(int $id): int
    {
        if ($id < 1 || !$this->confirm("Confirm that Flax has no pending password-reset operation for VPS #{$id}, and login or definitive rejection has been verified. Clear local cached password and claim?")) {
            return self::FAILURE;
        }
        $lock = Cache::lock('nodexa:vps:password-reset:lock:' . $id, 180);
        if (!$lock->get()) {
            $this->error('Another credential operation is in progress.');
            return self::FAILURE;
        }
        try {
            $updated = DB::table('nodexa_flax_services')->where('id', $id)
                ->whereIn('status', ['active', 'suspended'])->whereNotNull('upstream_server_id')
                ->whereNotNull('credential_reset_pending_at')->where('credential_reset_pending_at', '<=', now()->subMinutes(15))
                ->update([
                    'credential_password_encrypted' => null, 'credential_reset_pending_at' => null,
                    'credential_reset_previous_hash' => null, 'updated_at' => now(),
                ]);
            if (!$updated) {
                $this->error('No eligible pending password claim.');
                return self::FAILURE;
            }
            Log::notice('Nodexa VPS password claim manually reviewed', ['service_id' => $id]);
            $this->info('Local password claim cleared. No password reset was sent.');
            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
