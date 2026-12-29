<?php

namespace Pterodactyl\Tests\Billing;

use Carbon\Carbon;
use Mockery;
use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\StoreOrder;
use Pterodactyl\Services\Nodexa\CustomerMail;
use Pterodactyl\Services\Nodexa\QuoteService;
use Pterodactyl\Services\Nodexa\InvoiceSettings;
use Pterodactyl\Services\Nodexa\SelfUpgradeService;
use Pterodactyl\Services\Nodexa\InvoiceCheckoutService;
use Pterodactyl\Services\Nodexa\InvoicePaymentService;
use Pterodactyl\Services\Store\ProvisionStoreOrderService;
use Pterodactyl\Services\Servers\BuildModificationService;

/**
 * End-to-end checks of the Client Area billing: paying invoices, quotes,
 * prorated upgrades, new servers from quotes, VAT and customer mails.
 * Runs against an in-memory SQLite database with the real migrations.
 */
class BillingTest extends TestCase
{
    private int $userId;
    private int $serverId;
    private int $subscriptionId;
    /** @var array<int, array> resource changes sent to the panel */
    private array $builds = [];

    /** A migrated SQLite file, built once per test run and copied for every test. */
    private static ?string $template = null;

    public function createApplication()
    {
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        foreach (['views', 'sessions', 'cache'] as $dir) {
            $path = dirname(__DIR__, 2) . '/storage/framework/' . $dir;
            if (!is_dir($path)) {
                mkdir($path, 0777, true);
            }
        }
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        if (self::$template === null) {
            self::$template = tempnam(sys_get_temp_dir(), 'nx-billing-');
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => self::$template, 'prefix' => '', 'foreign_key_constraints' => false]);
            $app['db']->purge('sqlite');
            self::migrate();
            $app['db']->purge('sqlite');
        }
        // Every test gets its own copy of the migrated database.
        $database = tempnam(sys_get_temp_dir(), 'nx-billing-');
        copy(self::$template, $database);
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => false]);
        $app['db']->purge('sqlite');

        return $app;
    }

    /** Runs every migration once. A few old ones are MySQL-only; they don't touch billing. */
    private static function migrate(): void
    {
        foreach (glob(database_path('migrations/*.php')) as $file) {
            try {
                $migration = require $file;
                if (!is_object($migration) && preg_match('/class\s+(\w+)\s+extends/', (string) file_get_contents($file), $m) && class_exists($m[1], false)) {
                    $migration = new $m[1]();
                }
                if (is_object($migration) && method_exists($migration, 'up')) {
                    $migration->up();
                }
            } catch (\Throwable) {
            }
        }
        // Added by a MySQL-only migration.
        if (!\Illuminate\Support\Facades\Schema::hasColumn('servers', 'backup_limit')) {
            \Illuminate\Support\Facades\Schema::table('servers', fn ($t) => $t->unsignedInteger('backup_limit')->default(0));
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2027-04-13 12:00:00'));

        $this->builds = [];
        $builds = Mockery::mock(BuildModificationService::class);
        $builds->shouldReceive('handle')->andReturnUsing(function (Server $server, array $data) {
            $this->builds[] = $data;
            DB::table('servers')->where('id', $server->id)->update(array_intersect_key($data, array_flip(['memory', 'cpu', 'disk', 'database_limit', 'allocation_limit', 'backup_limit'])));

            return $server;
        });
        $this->app->instance(BuildModificationService::class, $builds);

        $this->userId = DB::table('users')->insertGetId([
            'uuid' => (string) Str::uuid(), 'username' => 'kunde', 'email' => 'kunde@example.com', 'name_first' => 'Mikkel', 'name_last' => 'Hansen',
            'password' => 'x', 'external_id' => '', 'language' => 'da', 'root_admin' => false, 'use_totp' => false, 'gravatar' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->serverId = DB::table('servers')->insertGetId([
            'uuid' => (string) Str::uuid(), 'uuidShort' => Str::random(8), 'node_id' => 1, 'name' => 'Survival SMP', 'description' => '', 'owner_id' => $this->userId,
            'memory' => 6144, 'swap' => 0, 'disk' => 30720, 'io' => 500, 'cpu' => 300, 'allocation_id' => 1, 'nest_id' => 1, 'egg_id' => 1,
            'startup' => 'java', 'image' => 'java', 'database_limit' => 1, 'allocation_limit' => 1, 'backup_limit' => 1, 'oom_disabled' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $products = [['Iron', 69, 6144, 30720, 300], ['Gold', 89, 8192, 40960, 300], ['Diamond', 119, 10240, 61440, 300]];
        $ids = [];
        foreach ($products as [$name, $price, $memory, $disk, $cpu]) {
            $ids[$name] = DB::table('nodexa_store_products')->insertGetId([
                'name' => $name, 'slug' => Str::slug($name), 'game' => 'minecraft', 'price_monthly' => $price, 'egg_id' => 1,
                'memory' => $memory, 'disk' => $disk, 'cpu' => $cpu, 'databases' => 3, 'backups' => 3, 'allocations' => 2,
                'enabled' => true, 'featured' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $orderId = DB::table('nodexa_store_orders')->insertGetId([
            'user_id' => $this->userId, 'product_id' => $ids['Iron'], 'status' => 'active', 'amount' => 69, 'currency' => 'DKK',
            'server_id' => $this->serverId, 'server_name' => 'Survival SMP', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Paid on 1 April, renews 1 May.
        $this->subscriptionId = DB::table('nodexa_subscriptions')->insertGetId([
            'user_id' => $this->userId, 'server_id' => $this->serverId, 'order_id' => $orderId, 'status' => 'active', 'amount' => 69,
            'currency' => 'DKK', 'interval' => 'monthly', 'next_invoice_at' => '2027-05-01 12:00:00', 'service_type' => 'game_server',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('nodexa_wallets')->insert(['user_id' => $this->userId, 'balance_cents' => 10000, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    private function invoice(float $total, string $status = 'unpaid'): int
    {
        return DB::table('nodexa_invoices')->insertGetId([
            'user_id' => $this->userId, 'number' => 'NX-T-' . Str::random(6), 'status' => $status, 'subtotal' => $total, 'tax' => 0,
            'total' => $total, 'currency' => 'DKK', 'due_at' => now()->addWeek(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_wallet_pays_an_invoice_once_and_refuses_too_little_credit(): void
    {
        $checkout = $this->app->make(InvoiceCheckoutService::class);
        $small = $this->invoice(89);
        $checkout->payWithWallet($small, $this->userId);
        $this->assertSame('paid', DB::table('nodexa_invoices')->where('id', $small)->value('status'));
        $this->assertSame(1100, (int) DB::table('nodexa_wallets')->where('user_id', $this->userId)->value('balance_cents'));

        $big = $this->invoice(149);
        $this->expectException(RuntimeException::class);
        $checkout->payWithWallet($big, $this->userId);
    }

    public function test_upgrade_quote_is_prorated_and_updates_price_and_server_when_paid(): void
    {
        $quotes = $this->app->make(QuoteService::class);
        $id = $quotes->save(null, $this->userId, 'Mere RAM', null, '2027-04-30', [
            ['description' => 'Ekstra 4 GB RAM', 'quantity' => 1, 'unit_price' => 30, 'billing_cycle' => 'monthly'],
            ['description' => 'Opsætning', 'quantity' => 1, 'unit_price' => 50, 'billing_cycle' => 'one_time'],
        ], null, 'server:' . $this->serverId, null, ['memory' => 4096]);
        $quotes->send($id);
        $invoiceId = $quotes->accept($id, $this->userId);

        // 13 April → 1 May = 18 of 30 days: 30 × 18/30 + 50.
        $this->assertSame(68.0, (float) DB::table('nodexa_invoices')->where('id', $invoiceId)->value('total'));

        $this->app->make(InvoicePaymentService::class)->markPaid($invoiceId, 'manual', 'test');
        $this->assertSame(99.0, (float) DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('amount'));
        $this->assertSame(10240, (int) DB::table('servers')->where('id', $this->serverId)->value('memory'));

        // Applying again (e.g. a duplicate webhook) changes nothing.
        $quotes->applyPaidInvoice($invoiceId);
        $this->assertSame(99.0, (float) DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('amount'));
        $this->assertCount(1, $this->builds);
    }

    public function test_customer_upgrade_to_a_bigger_package(): void
    {
        $upgrades = $this->app->make(SelfUpgradeService::class);
        $options = $upgrades->options($this->userId, $this->serverId);
        $this->assertSame(['Gold', 'Diamond'], array_map(fn ($o) => $o['product']->name, $options['options']));

        $gold = $options['options'][0];
        $this->assertSame(12.0, $gold['now']); // (89 − 69) × 18/30
        $invoiceId = $upgrades->start($this->userId, $this->serverId, (int) $gold['product']->id);
        // Ordering twice returns the same unpaid invoice.
        $this->assertSame($invoiceId, $upgrades->start($this->userId, $this->serverId, (int) $gold['product']->id));

        $this->app->make(InvoicePaymentService::class)->markPaid($invoiceId, 'manual', 'test');
        $server = DB::table('servers')->where('id', $this->serverId)->first();
        $this->assertSame(8192, (int) $server->memory);
        $this->assertSame(40960, (int) $server->disk);
        $this->assertSame(3, (int) $server->database_limit);
        $this->assertSame(89.0, (float) DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('amount'));
        $orderProduct = DB::table('nodexa_store_orders')->where('server_id', $this->serverId)->value('product_id');
        $this->assertSame('Gold', DB::table('nodexa_store_products')->where('id', $orderProduct)->value('name'));
    }

    public function test_paid_quote_for_a_new_server_creates_it_and_can_be_retried(): void
    {
        $fail = true;
        $provision = Mockery::mock(ProvisionStoreOrderService::class);
        $provision->shouldReceive('handle')->andReturnUsing(function (StoreOrder $order) use (&$fail) {
            if ($fail) {
                throw new RuntimeException('Ingen ledig node.');
            }
            $order->forceFill(['server_id' => $this->serverId, 'status' => 'active'])->save();
        });
        $this->app->instance(ProvisionStoreOrderService::class, $provision);

        $quotes = $this->app->make(QuoteService::class);
        $gold = DB::table('nodexa_store_products')->where('name', 'Gold')->value('id');
        $id = $quotes->save(null, $this->userId, 'Ny server', null, '2027-04-30', [
            ['description' => 'Minecraft Gold', 'quantity' => 1, 'unit_price' => 89, 'billing_cycle' => 'monthly'],
        ], null, null, 'game:' . $gold);
        $quotes->send($id);
        $invoiceId = $quotes->accept($id, $this->userId, 'Mit netværk');
        $this->assertSame(89.0, (float) DB::table('nodexa_invoices')->where('id', $invoiceId)->value('total'));

        $result = $this->app->make(InvoicePaymentService::class)->markPaid($invoiceId, 'manual', 'test');
        $this->assertStringContainsString('kunne ikke oprettes', (string) $result['warning']);
        $quote = DB::table('nodexa_quotes')->where('id', $id)->first();
        $this->assertNotEmpty($quote->order_id);

        $fail = false;
        $orders = DB::table('nodexa_store_orders')->count();
        $this->assertNull($quotes->retryDelivery($id));
        $this->assertSame($orders, DB::table('nodexa_store_orders')->count());
        $sub = DB::table('nodexa_subscriptions')->where('order_id', $quote->order_id)->first();
        $this->assertSame(89.0, (float) $sub->amount);
        $this->assertSame('Mit netværk', DB::table('nodexa_store_orders')->where('id', $quote->order_id)->value('server_name'));
    }

    public function test_vat_is_shown_and_frozen_when_paid(): void
    {
        InvoiceSettings::save(['vat_rate' => '25']);
        $this->assertSame(['rate' => 25.0, 'vat' => 20.0, 'net' => 80.0], InvoiceSettings::vat(100.0));

        $id = $this->invoice(15);
        $this->app->make(InvoicePaymentService::class)->markPaid($id, 'manual', 'test');
        InvoiceSettings::save(['vat_rate' => '0']);
        $row = DB::table('nodexa_invoices')->where('id', $id)->first();
        $this->assertSame(3.0, (float) $row->vat_amount);
        $this->assertNull(InvoiceSettings::vat(100.0));
    }

    public function test_mail_categories_keep_sensitive_mails_private(): void
    {
        $billing = new \Symfony\Component\Mime\Email();
        $billing->subject('Ny faktura NX-1');
        $this->assertSame('billing', CustomerMail::category($billing));

        $reset = new \Symfony\Component\Mime\Email();
        $reset->subject('Reset Password');
        $this->assertTrue(CustomerMail::sensitive($reset));

        $vps = new \Symfony\Component\Mime\Email();
        $vps->subject('Din VPS er klar');
        CustomerMail::tag($vps, 'services', true);
        $this->assertSame('services', CustomerMail::category($vps));
        $this->assertTrue(CustomerMail::sensitive($vps));
    }

    public function test_deleting_an_accepted_quote_keeps_its_invoice(): void
    {
        $quotes = $this->app->make(QuoteService::class);
        $id = $quotes->save(null, $this->userId, 'Noget', null, '2027-04-30', [['description' => 'X', 'quantity' => 1, 'unit_price' => 10]], null);
        $quotes->send($id);
        $invoiceId = $quotes->accept($id, $this->userId);

        $admin = new \Pterodactyl\Models\User();
        $admin->forceFill(['id' => 999]);
        $request = \Illuminate\Http\Request::create('/admin/quotes/' . $id, 'DELETE');
        $request->setUserResolver(fn () => $admin);
        $this->app->make(\Pterodactyl\Http\Controllers\Admin\QuoteController::class)->destroy($request, $id);

        $this->assertFalse(DB::table('nodexa_quotes')->where('id', $id)->exists());
        $this->assertTrue(DB::table('nodexa_invoices')->where('id', $invoiceId)->exists());
    }

    public function test_payment_methods_and_bank_transfer(): void
    {
        InvoiceSettings::save(['stripe_methods' => 'card,mobilepay,paypal']);
        $this->assertSame('kort, MobilePay eller PayPal', InvoiceSettings::stripeMethodsLabel());
        $params = (new \ReflectionMethod(\Pterodactyl\Services\Nodexa\StripePaymentService::class, 'paymentMethodParams'))
            ->invoke($this->app->make(\Pterodactyl\Services\Nodexa\StripePaymentService::class));
        $this->assertSame(['payment_method_types[0]' => 'card', 'payment_method_types[1]' => 'mobilepay', 'payment_method_types[2]' => 'paypal'], $params);

        InvoiceSettings::save(['stripe_methods' => '']);
        $this->assertNull(InvoiceSettings::stripeMethodsLabel());

        $checkout = $this->app->make(InvoiceCheckoutService::class);
        $id = $this->invoice(149);
        InvoiceSettings::save(['bank_enabled' => true, 'bank_details' => 'Reg.nr. 1234 · Kontonr. 1234567890']);
        $checkout->reportTransfer($id, $this->userId);
        $row = DB::table('nodexa_invoices')->where('id', $id)->first();
        $this->assertNotNull($row->transfer_reported_at);
        // Reporting a transfer never marks the invoice paid by itself.
        $this->assertSame('unpaid', $row->status);
        $this->assertTrue(DB::table('nodexa_audit_logs')->where('action', 'invoice.transfer_reported')->exists());
    }

    public function test_credit_notes_refund_to_wallet_and_stripe_and_stop_at_the_invoice_total(): void
    {
        InvoiceSettings::save(['vat_rate' => 25]);
        $notes = $this->app->make(\Pterodactyl\Services\Nodexa\CreditNoteService::class);
        $unpaid = $this->invoice(100);
        try {
            $notes->issue($unpaid, [['description' => 'X', 'unit_price' => 10]], 'wallet', null, null);
            $this->fail('An unpaid invoice must not be credited.');
        } catch (RuntimeException) {
        }

        $id = $this->invoice(200, 'paid');
        $before = (int) DB::table('nodexa_wallets')->where('user_id', $this->userId)->value('balance_cents');
        $first = $notes->issue($id, [['description' => 'Nedetid', 'quantity' => 1, 'unit_price' => 50]], 'wallet', 'Nedetid', null);
        $note = DB::table('nodexa_credit_notes')->where('id', $first)->first();
        $this->assertStringStartsWith('CN-', $note->number);
        $this->assertNotNull($note->refunded_at);
        $this->assertSame($before + 5000, (int) DB::table('nodexa_wallets')->where('user_id', $this->userId)->value('balance_cents'));
        $this->assertSame('paid', DB::table('nodexa_invoices')->where('id', $id)->value('status'));
        // Running the refund again must not credit the wallet twice.
        $notes->refund(DB::table('nodexa_credit_notes')->where('id', $first)->first());
        $this->assertSame($before + 5000, (int) DB::table('nodexa_wallets')->where('user_id', $this->userId)->value('balance_cents'));

        // More than what is left is refused; Stripe is not offered for a non-Stripe payment.
        try {
            $notes->issue($id, [['description' => 'For meget', 'unit_price' => 151]], 'none', null, null);
            $this->fail('Crediting more than the invoice must fail.');
        } catch (RuntimeException) {
        }
        $this->assertArrayNotHasKey('stripe', \Pterodactyl\Services\Nodexa\CreditNoteService::methodsFor(DB::table('nodexa_invoices')->where('id', $id)->first()));

        // A Stripe-paid invoice is refunded through Stripe for the rest of the amount.
        DB::table('nodexa_invoices')->where('id', $id)->update(['payment_method' => 'stripe', 'payment_reference' => 'pi_test123']);
        $stripe = Mockery::mock(\Pterodactyl\Services\Nodexa\StripePaymentService::class);
        $stripe->shouldReceive('refundPayment')->once()->with('pi_test123', 15000, Mockery::type('string'), Mockery::type('string'))->andReturn('re_123');
        $this->app->instance(\Pterodactyl\Services\Nodexa\StripePaymentService::class, $stripe);
        $notes = $this->app->make(\Pterodactyl\Services\Nodexa\CreditNoteService::class);
        $second = $notes->issue($id, [['description' => 'Resten', 'unit_price' => 150]], 'stripe', null, null);
        $this->assertSame('re_123', DB::table('nodexa_credit_notes')->where('id', $second)->value('refund_reference'));
        $this->assertSame('refunded', DB::table('nodexa_invoices')->where('id', $id)->value('status'));
        $this->assertEquals(0, \Pterodactyl\Services\Nodexa\CreditNoteService::remaining(DB::table('nodexa_invoices')->where('id', $id)->first()));

        // VAT is split out of the credited amount, and the PDF renders.
        $this->assertEquals(30.0, (float) DB::table('nodexa_credit_notes')->where('id', $second)->value('vat_amount'));
        $pdf = $this->app->make(\Pterodactyl\Services\Nodexa\CreditNotePdf::class)->response(DB::table('nodexa_credit_notes')->where('id', $second)->first());
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertTrue(DB::table('nodexa_audit_logs')->where('action', 'credit_note.issued')->count() === 2);
    }

    public function test_accounting_report_nets_credit_notes_and_exports_csv(): void
    {
        InvoiceSettings::save(['vat_rate' => 25]);
        $paid = $this->invoice(250, 'paid');
        DB::table('nodexa_invoices')->where('id', $paid)->update(['paid_at' => now(), 'payment_method' => 'manual']);
        $this->invoice(80);
        $this->app->make(\Pterodactyl\Services\Nodexa\CreditNoteService::class)->issue($paid, [['description' => '=HYPERLINK("x")', 'unit_price' => 50]], 'none', null, null);
        DB::table('nodexa_subscriptions')->insert(['user_id' => $this->userId, 'status' => 'active', 'amount' => 120, 'currency' => 'DKK', 'interval' => 'quarterly', 'created_at' => now(), 'updated_at' => now()]);

        $reports = $this->app->make(\Pterodactyl\Services\Nodexa\AccountingReportService::class);
        $from = \Carbon\CarbonImmutable::now()->startOfMonth();
        $to = \Carbon\CarbonImmutable::now()->endOfMonth();
        $r = $reports->report($from, $to);
        $this->assertEquals(200.0, $r['total']);
        $this->assertEquals(40.0, $r['vat']);
        $this->assertEquals(160.0, $r['net']);
        $this->assertEquals(-50.0, $r['credits']);
        $this->assertEquals(80.0, $r['outstanding']['total']);
        $this->assertEquals(40.0 + (float) DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('amount'), $r['mrr']['mrr']);

        $csv = $reports->csv($from, $to);
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Dato\";", $csv);
        $this->assertStringContainsString('"200,00";"50,00";"250,00"', $csv);
        $this->assertStringContainsString('"-40,00";"-10,00";"-50,00"', $csv);
    }

    public function test_dunning_suspends_adds_a_late_fee_and_closes_the_service(): void
    {
        InvoiceSettings::save(['vat_rate' => 25, 'suspend_days' => 3, 'late_fee' => 100, 'late_fee_days' => 10, 'terminate_days' => 14]);
        $make = function (int $daysAgo) {
            $id = $this->invoice(125, 'overdue');
            DB::table('nodexa_invoices')->where('id', $id)->update(['subscription_id' => $this->subscriptionId, 'due_at' => now()->subDays($daysAgo)]);

            return $id;
        };
        $suspension = Mockery::mock(\Pterodactyl\Services\Servers\SuspensionService::class);
        $suspension->shouldReceive('toggle')->once()->andReturnUsing(fn ($server) => DB::table('servers')->where('id', $server->id)->update(['status' => 'suspended']));
        $this->app->instance(\Pterodactyl\Services\Servers\SuspensionService::class, $suspension);
        $cancellations = Mockery::mock(\Pterodactyl\Services\Nodexa\SubscriptionCancellationService::class);
        $cancellations->shouldReceive('processDue')->once()->andReturn(1);
        $this->app->instance(\Pterodactyl\Services\Nodexa\SubscriptionCancellationService::class, $cancellations);
        $run = fn () => (new \ReflectionMethod(\Pterodactyl\Services\Nodexa\NodexaAutomationService::class, 'runDunning'))->invoke($this->app->make(\Pterodactyl\Services\Nodexa\NodexaAutomationService::class));

        $fresh = $make(1);
        $late = $make(11);
        $run();
        $this->assertNull(DB::table('nodexa_invoices')->where('id', $fresh)->value('suspended_at'));
        $this->assertNull(DB::table('nodexa_invoices')->where('id', $fresh)->value('late_fee'));
        $row = DB::table('nodexa_invoices')->where('id', $late)->first();
        $this->assertNotNull($row->suspended_at);
        $this->assertEquals(100.0, (float) $row->late_fee);
        $this->assertEquals(225.0, (float) $row->total);
        $this->assertTrue(DB::table('nodexa_invoice_items')->where('invoice_id', $late)->where('description', 'like', 'Rykkergebyr%')->exists());
        $this->assertNotNull($row->termination_warned_at);
        // The fee is outside VAT: 25 % of 125 only.
        $this->assertEquals(25.0, InvoiceSettings::invoiceVat($row)['vat']);
        $this->assertEquals(200.0, InvoiceSettings::invoiceVat($row)['net']);
        $this->assertSame('active', DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('status'));

        // Running again adds nothing twice.
        $run();
        $this->assertEquals(225.0, (float) DB::table('nodexa_invoices')->where('id', $late)->value('total'));

        // After 14 days the subscription is closed and the invoice cancelled.
        DB::table('nodexa_invoices')->where('id', $late)->update(['due_at' => now()->subDays(15)]);
        $run();
        $this->assertSame('cancel_pending', DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('status'));
        $this->assertSame('cancelled', DB::table('nodexa_invoices')->where('id', $late)->value('status'));
        $this->assertTrue(DB::table('nodexa_audit_logs')->where('action', 'subscription.terminated_unpaid')->exists());
    }

    public function test_email_templates_override_texts_and_can_be_turned_off(): void
    {
        $T = \Pterodactyl\Services\Nodexa\EmailTemplates::class;
        $T::save('invoice_created', ['enabled' => true, 'subject' => 'Hej {navn}, faktura {fakturanummer} på {beløb}', 'intro' => '', 'heading' => 'Ny faktura {fakturanummer}']);
        // Unchanged default text is not stored.
        $this->assertSame(['enabled', 'subject'], array_keys($T::stored('invoice_created')));
        $texts = $T::render('invoice_created', ['navn' => 'Mikkel', 'fakturanummer' => 'NX-1', 'beløb' => '10,00 DKK']);
        $this->assertSame('Hej Mikkel, faktura NX-1 på 10,00 DKK', $texts['subject']);
        $this->assertStringContainsString('Der er oprettet en ny faktura', $texts['intro']);

        // The activation link can not be removed from the welcome mail, and it can not be switched off.
        $T::save('welcome', ['enabled' => false, 'body' => 'Hej {navn}']);
        $this->assertTrue($T::enabled('welcome'));
        $this->assertSame("Hej A\n\nLINK", $T::render('welcome', ['navn' => 'A', 'link_tekst' => 'LINK'])['body']);

        $id = $this->invoice(10);
        $mails = $this->app->make(\Pterodactyl\Services\Nodexa\InvoiceMailService::class);
        $sent = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use (&$sent) { $sent[] = $e->message->getSubject(); });
        \Illuminate\Support\Facades\Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config(['mail.default' => 'array']);
        $mails->created($id);
        $number = DB::table('nodexa_invoices')->where('id', $id)->value('number');
        $this->assertSame(['Hej Mikkel Hansen, faktura ' . $number . ' på 10,00 DKK'], $sent);

        $T::save('invoice_created', ['enabled' => false]);
        $mails->created($id);
        $this->assertCount(1, $sent);
        $T::reset('invoice_created');
        $this->assertTrue($T::enabled('invoice_created'));
    }

    public function test_customer_group_discount_and_fraud_review(): void
    {
        $iron = (int) DB::table('nodexa_store_products')->where('name', 'Iron')->value('id');
        $cart = $this->app->make(\Pterodactyl\Services\Nodexa\NodexaCartService::class);
        $items = ['a' => ['type' => 'game_server', 'product_id' => $iron, 'configuration' => ['server_name' => 'Test']]];
        $this->assertEquals(69.0, $cart->resolve($items, null, $this->userId)['total']);

        $group = DB::table('nodexa_customer_groups')->insertGetId(['name' => 'Partner', 'discount_percent' => 10, 'color' => '#f97316', 'require_review' => true, 'created_at' => now(), 'updated_at' => now()]);
        \Pterodactyl\Services\Nodexa\CustomerGroups::assign($this->userId, $group);
        $summary = $cart->resolve($items, null, $this->userId);
        $this->assertEquals(62.1, $summary['total']);
        $this->assertEquals(6.9, $summary['group_discount']);
        $this->assertSame('Partner', $summary['group']['name']);

        $checkoutId = DB::table('nodexa_cart_checkouts')->insertGetId(['user_id' => $this->userId, 'number' => 'T-1', 'status' => 'awaiting_payment', 'subtotal' => 62.1, 'discount' => 0, 'total' => 62.1, 'currency' => 'DKK', 'created_at' => now(), 'updated_at' => now()]);
        $fraud = $this->app->make(\Pterodactyl\Services\Nodexa\FraudCheckService::class);
        // The group requires review even with the rules switched off.
        $this->assertTrue($fraud->check($checkoutId, '10.0.0.1'));
        $this->assertSame('review', DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->value('status'));
        try {
            $this->app->make(\Pterodactyl\Services\Nodexa\WalletService::class)->payCheckout($checkoutId, $this->userId);
            $this->fail('An order under review must not be payable.');
        } catch (RuntimeException) {
        }
        $fraud->approve($checkoutId, 1);
        $this->assertSame('awaiting_payment', DB::table('nodexa_cart_checkouts')->where('id', $checkoutId)->value('status'));

        // Rules: disposable mail and shared IP.
        DB::table('nodexa_customer_groups')->where('id', $group)->update(['require_review' => false]);
        \Pterodactyl\Services\Nodexa\CustomerGroups::flush();
        \Pterodactyl\Services\Nodexa\FraudCheckService::save(['enabled' => true, 'new_account_amount' => 0, 'max_orders_day' => 0]);
        DB::table('users')->where('id', $this->userId)->update(['email' => 'x@mailinator.com']);
        $other = DB::table('nodexa_cart_checkouts')->insertGetId(['user_id' => 999, 'number' => 'T-2', 'status' => 'awaiting_payment', 'subtotal' => 1, 'discount' => 0, 'total' => 1, 'currency' => 'DKK', 'ip' => '10.0.0.9', 'created_at' => now(), 'updated_at' => now()]);
        $second = DB::table('nodexa_cart_checkouts')->insertGetId(['user_id' => $this->userId, 'number' => 'T-3', 'status' => 'awaiting_payment', 'subtotal' => 69, 'discount' => 0, 'total' => 69, 'currency' => 'DKK', 'created_at' => now(), 'updated_at' => now()]);
        $reasons = $fraud->reasons(DB::table('nodexa_cart_checkouts')->where('id', $second)->first(), '10.0.0.9');
        $this->assertCount(2, $reasons);
        $this->assertTrue($fraud->check($second, '10.0.0.9'));
        $fraud->reject($second, 1);
        $this->assertSame('cancelled', DB::table('nodexa_cart_checkouts')->where('id', $second)->value('status'));

        // Trusted groups skip the check.
        DB::table('nodexa_customer_groups')->where('id', $group)->update(['skip_fraud_check' => true]);
        \Pterodactyl\Services\Nodexa\CustomerGroups::flush();
        $this->assertSame([], $fraud->reasons(DB::table('nodexa_cart_checkouts')->where('id', $second)->first(), '10.0.0.9'));
    }

    public function test_currencies_rates_display_and_quotes(): void
    {
        $C = \Pterodactyl\Services\Nodexa\Currencies::class;
        DB::table('nodexa_currencies')->insert([
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'symbol_after' => false, 'rate' => 1, 'enabled' => true, 'auto_update' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'SEK', 'name' => 'Svenske kroner', 'symbol' => 'kr', 'symbol_after' => true, 'rate' => 1.5, 'enabled' => true, 'auto_update' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $xml = "<Cube><Cube time='2026-12-18'><Cube currency='USD' rate='1.05'/><Cube currency='DKK' rate='7.4600'/><Cube currency='SEK' rate='11.50'/></Cube></Cube>";
        $this->assertSame(1, $C::updateRates($xml));
        $this->assertEqualsWithDelta(0.13404826, (float) DB::table('nodexa_currencies')->where('code', 'EUR')->value('rate'), 0.0000001);
        // Manual rates are left alone.
        $this->assertEquals(1.5, (float) DB::table('nodexa_currencies')->where('code', 'SEK')->value('rate'));
        $this->assertSame('≈ €10,05', $C::approx(74.96, 'EUR'));
        $this->assertSame('≈ 15,00 kr', $C::approx(10, 'SEK'));
        $this->assertNull($C::approx(10, 'DKK'));

        $quotes = $this->app->make(\Pterodactyl\Services\Nodexa\QuoteService::class);
        $id = $quotes->save(null, $this->userId, 'Konsulenttimer', null, '2027-04-30', [['description' => 'Opsætning', 'quantity' => 2, 'unit_price' => 50]], null, null, null, [], 'EUR');
        $this->assertSame('EUR', DB::table('nodexa_quotes')->where('id', $id)->value('currency'));
        $this->expectException(RuntimeException::class);
        $quotes->save(null, $this->userId, 'Server', null, '2027-04-30', [['description' => 'Månedlig', 'unit_price' => 50, 'billing_cycle' => 'monthly']], null, null, null, [], 'EUR');
    }

    public function test_domains_search_order_pay_register_and_renew(): void
    {
        $S = \Pterodactyl\Services\Nodexa\DomainService::class;
        $this->assertSame(['mitfirma', 'mitfirma', 'dk'], $S::parse(' https://www.MitFirma.dk/side '));
        $this->assertSame('xn--blbr-roah', $S::parse('blåbær.dk')[1]);
        try {
            $S::parse('-bad-.dk');
            $this->fail('Invalid labels must be refused.');
        } catch (RuntimeException) {
        }
        DB::table('nodexa_domain_tlds')->whereIn('tld', ['dk', 'com'])->update(['enabled' => true]);
        \Illuminate\Support\Facades\Http::fake([
            'rdap.org/domain/mitfirma.dk' => \Illuminate\Support\Facades\Http::response('', 404),
            'rdap.org/domain/mitfirma.com' => \Illuminate\Support\Facades\Http::response(['ldhName' => 'mitfirma.com'], 200),
        ]);
        $domains = $this->app->make($S);
        $results = $domains->search('mitfirma.dk');
        $this->assertSame(['mitfirma.dk', 'available', true], [$results[0]['domain'], $results[0]['status'], $results[0]['primary']]);
        $this->assertSame('taken', $results[1]['status']);

        // 2 years .dk = 79 + 79.
        $invoiceId = $domains->order($this->userId, 'mitfirma.dk', 'register', 2, ['ns1.example.dk', 'ns2.example.dk']);
        $this->assertEquals(158.0, (float) DB::table('nodexa_invoices')->where('id', $invoiceId)->value('total'));
        try {
            $domains->order($this->userId, 'mitfirma.dk', 'register', 1);
            $this->fail('A domain can not be ordered twice.');
        } catch (RuntimeException) {
        }
        $this->app->make(\Pterodactyl\Services\Nodexa\InvoicePaymentService::class)->markPaid($invoiceId, 'manual');
        $d = DB::table('nodexa_domains')->where('domain', 'mitfirma.dk')->first();
        $this->assertSame(['pending', 'register'], [$d->status, $d->action_required]);
        $domains->markDone((int) $d->id, null, 1);
        $d = DB::table('nodexa_domains')->where('id', $d->id)->first();
        $this->assertSame('active', $d->status);
        $this->assertNull($d->action_required);
        $this->assertSame(now()->addYears(2)->format('Y-m-d'), \Carbon\Carbon::parse($d->expires_at)->format('Y-m-d'));

        // 20 days before expiry a renewal invoice is created once; paying it adds a year.
        DB::table('nodexa_domains')->where('id', $d->id)->update(['expires_at' => now()->addDays(20)]);
        $this->assertSame(1, $domains->runRenewals());
        $this->assertSame(0, $domains->runRenewals());
        $renewal = (int) DB::table('nodexa_domains')->where('id', $d->id)->value('renewal_invoice_id');
        $this->app->make(\Pterodactyl\Services\Nodexa\InvoicePaymentService::class)->markPaid($renewal, 'manual');
        $d = DB::table('nodexa_domains')->where('id', $d->id)->first();
        $this->assertSame(now()->addDays(20)->addYear()->format('Y-m-d'), \Carbon\Carbon::parse($d->expires_at)->format('Y-m-d'));
        $this->assertSame('renew', $d->action_required);
        $this->assertNull($d->renewal_invoice_id);

        // Expired domains lapse and their open renewal invoice is cancelled.
        DB::table('nodexa_domains')->where('id', $d->id)->update(['expires_at' => now()->subDay()]);
        $domains->runRenewals();
        $this->assertSame('expired', DB::table('nodexa_domains')->where('id', $d->id)->value('status'));
    }

    public function test_more_placeholders_and_template_mails(): void
    {
        $T = \Pterodactyl\Services\Nodexa\EmailTemplates::class;
        // Common placeholders come from the customer.
        $T::save('service_closed', ['enabled' => true, 'body' => 'Hej {fornavn} ({email}) {service} {support}']);
        $body = $T::render('service_closed', ['service' => 'SMP', 'fakturanummer' => 'X'], $this->userId)['body'];
        $this->assertSame('Hej Mikkel (kunde@example.com) SMP ' . url('/client/tickets/create'), $body);
        // Every template lists the common placeholders.
        foreach ($T::all() as $t) {
            $this->assertArrayHasKey('fornavn', $t['vars']);
        }
        // A ticket reply always contains the reply.
        $T::save('ticket_reply', ['enabled' => true, 'body' => 'Nyt svar']);
        $this->assertSame("Nyt svar\n\nSvaret", $T::render('ticket_reply', ['besked' => 'Svaret', 'ticketnummer' => 'T', 'emne' => 'E'])['body']);

        $sent = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use (&$sent) { $sent[] = [$e->message->getSubject(), $e->message->getHtmlBody()]; });
        \Illuminate\Support\Facades\Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config(['mail.default' => 'array']);

        // Credit notes now send a mail.
        $paid = $this->invoice(100, 'paid');
        $this->app->make(\Pterodactyl\Services\Nodexa\CreditNoteService::class)->issue($paid, [['description' => 'X', 'unit_price' => 20]], 'none', 'Test', null);
        $this->assertStringStartsWith('Kreditnota CN-', $sent[0][0]);
        $this->assertStringContainsString('Ingen (rettelse af fakturaen)', $sent[0][1]);

        // Invoice mails fill the new invoice placeholders.
        $T::save('invoice_overdue', ['enabled' => true, 'intro' => '{services}: {dage_forfalden} dage, gebyr {rykkergebyr}, dato {fakturadato}']);
        $id = $this->invoice(125, 'overdue');
        DB::table('nodexa_invoices')->where('id', $id)->update(['subscription_id' => $this->subscriptionId, 'due_at' => now()->subDays(5), 'late_fee' => 100]);
        $this->app->make(\Pterodactyl\Services\Nodexa\InvoiceMailService::class)->overdue($id);
        $this->assertStringContainsString('Survival SMP: 5 dage, gebyr 100,00 DKK', html_entity_decode(end($sent)[1]));

        // Switched-off template mails are not sent.
        $T::save('domain_expired', ['enabled' => false]);
        $this->assertFalse($T::sendMessage('domain_expired', $this->userId, ['domæne' => 'a.dk', 'udløber' => '', 'link' => '']));
    }

    public function test_built_in_docs(): void
    {
        $D = \Pterodactyl\Services\Nodexa\DocsLibrary::class;
        // The migration installed every customer article; running it again adds nothing and keeps edits.
        $files = glob(resource_path('docs/customer/*.md'));
        $this->assertSame(count($files), DB::table('knowledgebase_articles')->count());
        DB::table('knowledgebase_articles')->where('slug', 'betalingsmetoder')->update(['content' => 'Rettet af admin']);
        $this->assertSame(0, $D::installCustomerDocs());
        $this->assertSame('Rettet af admin', DB::table('knowledgebase_articles')->where('slug', 'betalingsmetoder')->value('content'));
        DB::table('knowledgebase_articles')->where('slug', 'tilbud')->delete();
        $this->assertSame(1, $D::installCustomerDocs());

        // Every link between articles points to an article that exists.
        $slugs = DB::table('knowledgebase_articles')->pluck('slug')->all();
        foreach (DB::table('knowledgebase_articles')->pluck('content') as $content) {
            preg_match_all('#\(/knowledgebase/article/([a-z0-9-]+)\)#', $content, $m);
            foreach ($m[1] as $slug) {
                $this->assertContains($slug, $slugs);
            }
        }

        // Admin guide pages parse, and links between them resolve.
        $pages = $D::adminPages();
        $this->assertGreaterThanOrEqual(10, count($pages));
        foreach ($pages as $page) {
            $this->assertNotSame($page['slug'], $page['title']);
            preg_match_all('#\(/admin/docs/([a-z0-9-]+)\)#', $page['body'], $m);
            foreach ($m[1] as $slug) {
                $this->assertArrayHasKey($slug, $pages);
            }
        }
    }

    public function test_admin_made_server_gets_recurring_billing(): void
    {
        $serverId = (int) DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('server_id');
        $billing = $this->app->make(\Pterodactyl\Services\Nodexa\ServerBillingService::class);
        // A server that already has a subscription is not listed and can not get a second one.
        $this->assertFalse($billing->unbilled()->contains('id', $serverId));
        DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->update(['status' => 'cancelled']);
        $this->assertTrue($billing->unbilled()->contains('id', $serverId));

        $product = (int) DB::table('nodexa_store_products')->where('name', 'Iron')->value('id');
        $sub = $billing->start($serverId, $product, 414, 'semiannual', 'now', 1);
        $row = DB::table('nodexa_subscriptions')->where('id', $sub)->first();
        $this->assertSame(['active', 'semiannual', 414.0], [$row->status, $row->interval, (float) $row->amount]);
        $this->assertSame('active', DB::table('nodexa_store_orders')->where('id', $row->order_id)->value('status'));
        try {
            $billing->start($serverId, $product, 69, 'monthly', 'now', 1);
            $this->fail('A server can only have one subscription.');
        } catch (RuntimeException) {
        }

        // The automation invoices it and moves the next invoice six months ahead.
        $this->app->make(\Pterodactyl\Services\Nodexa\NodexaAutomationService::class)->runBilling();
        $invoice = DB::table('nodexa_invoices')->where('subscription_id', $sub)->first();
        $this->assertEquals(414.0, (float) $invoice->total);
        $next = \Carbon\Carbon::parse(DB::table('nodexa_subscriptions')->where('id', $sub)->value('next_invoice_at'));
        $this->assertSame(now()->addMonths(6)->format('Y-m-d'), $next->format('Y-m-d'));
    }

    public function test_servers_can_be_free(): void
    {
        $billing = $this->app->make(\Pterodactyl\Services\Nodexa\ServerBillingService::class);
        $automation = $this->app->make(\Pterodactyl\Services\Nodexa\NodexaAutomationService::class);

        // An existing paid subscription with an open invoice is made free.
        DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->update(['next_invoice_at' => now()->subDay()]);
        $open = $this->invoice(69, 'overdue');
        DB::table('nodexa_invoices')->where('id', $open)->update(['subscription_id' => $this->subscriptionId]);
        $suspension = Mockery::mock(\Pterodactyl\Services\Servers\SuspensionService::class);
        $suspension->shouldReceive('toggle')->andReturnNull();
        $this->app->instance(\Pterodactyl\Services\Servers\SuspensionService::class, $suspension);
        $billing->makeFree($this->subscriptionId, 1);
        $sub = DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->first();
        $this->assertSame([true, 0.0, null], [(bool) $sub->free, (float) $sub->amount, $sub->next_invoice_at]);
        $this->assertEquals(69.0, (float) $sub->regular_amount);
        $this->assertSame('cancelled', DB::table('nodexa_invoices')->where('id', $open)->value('status'));

        // The automation never invoices it, even with a due date.
        DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->update(['next_invoice_at' => now()->subDay()]);
        $before = DB::table('nodexa_invoices')->count();
        $automation->runBilling();
        $this->assertSame($before, DB::table('nodexa_invoices')->count());

        // Billing can start again at a new price.
        $billing->resume($this->subscriptionId, 79, 'now', 1);
        $automation->runBilling();
        $this->assertEquals(79.0, (float) DB::table('nodexa_invoices')->where('subscription_id', $this->subscriptionId)->orderByDesc('id')->value('total'));

        // A hand-made server can start out free.
        DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->update(['status' => 'cancelled']);
        $serverId = (int) DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('server_id');
        $product = (int) DB::table('nodexa_store_products')->where('name', 'Iron')->value('id');
        $id = $billing->start($serverId, $product, 69, 'monthly', 'now', 1, true);
        $row = DB::table('nodexa_subscriptions')->where('id', $id)->first();
        $this->assertTrue((bool) $row->free);
        $this->assertNull($row->next_invoice_at);
        $this->assertFalse($billing->unbilled()->contains('id', $serverId));
    }

    public function test_free_for_some_months_then_billing_again(): void
    {
        $billing = $this->app->make(\Pterodactyl\Services\Nodexa\ServerBillingService::class);
        $automation = $this->app->make(\Pterodactyl\Services\Nodexa\NodexaAutomationService::class);
        $suspension = Mockery::mock(\Pterodactyl\Services\Servers\SuspensionService::class);
        $suspension->shouldReceive('toggle')->andReturnNull();
        $this->app->instance(\Pterodactyl\Services\Servers\SuspensionService::class, $suspension);

        // Paid up until 10 days from now: 3 free months start after that.
        $paidUntil = now()->addDays(10);
        DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->update(['next_invoice_at' => $paidUntil]);
        $billing->makeFree($this->subscriptionId, 1, 3);
        $sub = DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->first();
        $this->assertSame($paidUntil->copy()->addMonthsNoOverflow(3)->format('Y-m-d'), \Carbon\Carbon::parse($sub->free_until)->format('Y-m-d'));

        // Extending adds to the free period.
        $billing->makeFree($this->subscriptionId, 1, 1);
        $until = \Carbon\Carbon::parse(DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->value('free_until'));
        $this->assertSame($paidUntil->copy()->addMonthsNoOverflow(3)->addMonthsNoOverflow(1)->format('Y-m-d'), $until->format('Y-m-d'));

        // Nothing is invoiced during the free period.
        $before = DB::table('nodexa_invoices')->count();
        $automation->runBilling();
        $this->assertSame($before, DB::table('nodexa_invoices')->count());

        // When it ends, the normal price is invoiced and monthly billing continues.
        DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->update(['free_until' => now()->subMinute()]);
        $automation->runBilling();
        $sub = DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->first();
        $this->assertFalse((bool) $sub->free);
        $this->assertNull($sub->free_until);
        $this->assertEquals(69.0, (float) $sub->amount);
        $this->assertEquals(69.0, (float) DB::table('nodexa_invoices')->where('subscription_id', $this->subscriptionId)->orderByDesc('id')->value('total'));
        $this->assertSame(now()->addMonth()->format('Y-m-d'), \Carbon\Carbon::parse($sub->next_invoice_at)->format('Y-m-d'));

        // A hand-made server can start with free months and needs a price for afterwards.
        DB::table('nodexa_subscriptions')->where('id', $this->subscriptionId)->update(['status' => 'cancelled']);
        $serverId = (int) $sub->server_id;
        $product = (int) DB::table('nodexa_store_products')->where('name', 'Iron')->value('id');
        $id = $billing->start($serverId, $product, 99, 'monthly', 'now', 1, true, 2);
        $row = DB::table('nodexa_subscriptions')->where('id', $id)->first();
        $this->assertSame(now()->addMonthsNoOverflow(2)->format('Y-m-d'), \Carbon\Carbon::parse($row->free_until)->format('Y-m-d'));
        $this->assertEquals(99.0, (float) $row->regular_amount);
    }

    public function test_automatic_status_and_incidents(): void
    {
        $monitor = $this->app->make(\Pterodactyl\Services\Nodexa\StatusMonitor::class);
        $result = ['status' => 'operational', 'ms' => 120, 'error' => null];
        $monitor->probe = function (string $type) use (&$result) {
            return $type === 'nodes' ? $result : ['status' => 'operational', 'ms' => 50, 'error' => null];
        };
        $nodes = fn () => DB::table('nodexa_status_components')->where('check_type', 'nodes')->first();

        $monitor->run();
        $this->assertSame('operational', $nodes()->status);

        // One failed check does not change the page; the second does.
        $result = ['status' => 'major_outage', 'ms' => null, 'error' => 'Ingen forbindelse til N1'];
        $monitor->run();
        $this->assertSame('operational', $nodes()->status);
        $monitor->run();
        $this->assertSame('major_outage', $nodes()->status);
        $this->assertFalse(DB::table('nodexa_incidents')->where('auto', true)->exists());

        // After five failed checks an incident is opened once.
        $monitor->run(); $monitor->run(); $monitor->run();
        $this->assertSame(1, DB::table('nodexa_incidents')->where('auto', true)->whereNull('resolved_at')->count());
        $this->assertSame('Game Nodes er nede', DB::table('nodexa_incidents')->where('auto', true)->value('title'));

        // Recovery shows straight away and closes the incident.
        $result = ['status' => 'operational', 'ms' => 90, 'error' => null];
        $monitor->run();
        $this->assertSame('operational', $nodes()->status);
        $this->assertSame(0, DB::table('nodexa_incidents')->where('auto', true)->whereNull('resolved_at')->count());

        // Maintenance set by an admin is left alone.
        DB::table('nodexa_status_components')->where('id', $nodes()->id)->update(['status' => 'maintenance']);
        $result = ['status' => 'major_outage', 'ms' => null, 'error' => 'x'];
        $monitor->run(); $monitor->run();
        $this->assertSame('maintenance', $nodes()->status);

        // Uptime: 2 good checks and 5 failed ones (maintenance is not checked).
        $up = \Pterodactyl\Services\Nodexa\StatusMonitor::uptime((int) $nodes()->id);
        $this->assertEqualsWithDelta(100 * 2 / 7, $up, 0.01);

        // The public page and JSON render.
        $this->assertSame(200, $this->get('/status')->status());
        $json = $this->getJson('/status.json')->assertOk()->json();
        $this->assertSame('maintenance', $json['status']);
    }

    public function test_status_page_shows_each_node(): void
    {
        $locationId = DB::table('locations')->insertGetId(['short' => 'dk', 'long' => 'Danmark', 'created_at' => now(), 'updated_at' => now()]);
        $nodeId = DB::table('nodes')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'public' => true, 'name' => 'DK-1 Ryzen', 'location_id' => $locationId,
            'fqdn' => 'node.invalid', 'memory' => 1024, 'disk' => 1024, 'daemon_token' => 'x', 'daemon_token_id' => 'abcdefghijklmnop',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $monitor = $this->app->make(\Pterodactyl\Services\Nodexa\StatusMonitor::class);
        $up = true;
        $monitor->nodeProbe = function () use (&$up) { return ['engine' => $up, 'sftp' => true, 'ms' => $up ? 12 : null]; };
        $monitor->run();
        $this->assertSame('operational', DB::table('nodexa_status_nodes')->where('node_id', $nodeId)->value('engine_status'));
        $name = DB::table('nodes')->where('id', $nodeId)->value('name');
        $this->get('/status')->assertOk()->assertSee($name);

        // Down after two failed checks, and the Game Nodes component follows.
        $up = false;
        $monitor->run();
        $this->assertSame('operational', DB::table('nodexa_status_nodes')->where('node_id', $nodeId)->value('engine_status'));
        $monitor->run();
        $this->assertSame('major_outage', DB::table('nodexa_status_nodes')->where('node_id', $nodeId)->value('engine_status'));
        $this->assertSame('major_outage', DB::table('nodexa_status_components')->where('check_type', 'nodes')->value('status'));
        $json = $this->getJson('/status.json')->json();
        $this->assertSame('major_outage', $json['nodes'][0]['status']);

        // Admins can hide the nodes.
        DB::table('settings')->insert(['key' => 'nodexa:status:show_nodes', 'value' => '0']);
        $this->get('/status')->assertOk()->assertDontSee('<h2 class="sp-h2">Nodes</h2>', false);
    }

    public function test_admin_can_resend_a_logged_mail(): void
    {
        \Illuminate\Support\Facades\Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config(['mail.default' => 'array']);
        $sent = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use (&$sent) {
            $sent[] = [$e->message->getSubject(), $e->message->getTo()[0]->getAddress(), $e->message->getHtmlBody()];
        });
        $log = DB::table('nodexa_email_logs')->insertGetId([
            'user_id' => $this->userId, 'recipient' => 'old@example.com', 'subject' => 'Ny faktura NX-1', 'category' => 'billing',
            'redacted' => false, 'body_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('<p>Hej, her er din faktura.</p>'), 'sent_at' => now()->subDay(),
        ]);
        $resender = $this->app->make(\Pterodactyl\Services\Nodexa\MailResendService::class);
        $resender->resend($log, 'ny@example.com', 1);
        $this->assertSame(['Ny faktura NX-1', 'ny@example.com', '<p>Hej, her er din faktura.</p>'], $sent[0]);
        // The resend is logged on the same customer, even at another address.
        $this->assertSame($this->userId, (int) DB::table('nodexa_email_logs')->where('recipient', 'ny@example.com')->value('user_id'));
        $this->assertTrue(DB::table('nodexa_audit_logs')->where('action', 'mail.resent')->exists());

        // Mails without stored content (login links) can't be resent.
        $secret = DB::table('nodexa_email_logs')->insertGetId(['user_id' => $this->userId, 'recipient' => 'x@example.com', 'subject' => 'Nulstil', 'category' => 'security', 'redacted' => true, 'body_encrypted' => null, 'sent_at' => now()]);
        $this->expectException(RuntimeException::class);
        $resender->resend($secret, 'x@example.com', 1);
    }

    public function test_panel_backups_are_made_pruned_and_kept_private(): void
    {
        $storage = sys_get_temp_dir() . '/nx-storage-' . Str::random(6);
        mkdir($storage . '/app', 0777, true);
        $this->app->useStoragePath($storage);
        $backups = app(\Pterodactyl\Services\Nodexa\PanelBackupService::class);

        // Defaults, and the secret is stored encrypted and kept when left empty.
        $this->assertTrue($backups->settings()['enabled']);
        $backups->saveSettings(['keep_days' => 7, 'keep_min' => 2, 's3_secret' => 'hemmelig', 'offsite' => true]);
        $this->assertNotSame('hemmelig', DB::table('settings')->where('key', 'nodexa:backup:s3_secret')->value('value'));
        $backups->saveSettings(['s3_secret' => '']);
        $this->assertSame('hemmelig', $backups->settings()['s3_secret']);
        $this->assertFalse($backups->offsiteConfigured(), 'No bucket or key yet');

        $result = $backups->create('manual');
        $this->assertNull($result['offsite']);
        $this->assertMatchesRegularExpression('/^nodexa-db-20270413-120000-manual\.sqlite\.gz$/', $result['name']);
        $path = $backups->path($result['name']);
        $this->assertNotNull($path);
        $this->assertSame('SQLite format 3', substr((string) gzdecode((string) file_get_contents($path)), 0, 15));
        $this->assertSame($result['name'], $backups->last()['name']);
        // Verify a real restore into a separate database, not just gzip headers.
        $restored = tempnam(sys_get_temp_dir(), 'nodexa-restore-');
        try {
            file_put_contents($restored, gzdecode(file_get_contents($path)));
            $pdo = new \PDO('sqlite:' . $restored);
            $this->assertSame((int) DB::table('users')->count(), (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
            unset($pdo);
        } finally {
            unlink($restored);
        }

        // Only real backup names resolve, so nothing else can be downloaded.
        $this->assertNull($backups->path('../../.env'));
        $this->assertNull($backups->path('nodexa-db-20270413-120000-manual.sql.gz.php'));

        // Old files go after keep_days, but the newest keep_min always stay.
        foreach (['20270301-030700-nightly', '20270302-030700-nightly', '20270410-030700-nightly'] as $stamp) {
            file_put_contents($backups->directory() . "/nodexa-db-$stamp.sql.gz", 'x');
        }
        $this->assertSame(2, $backups->prune());
        $this->assertSame(['nodexa-db-20270413-120000-manual.sqlite.gz', 'nodexa-db-20270410-030700-nightly.sql.gz'], array_column($backups->list(), 'name'));
        $backups->saveSettings(['keep_min' => 1, 'keep_days' => 1]);
        $this->assertSame(1, $backups->prune());

        // The nightly run happens once, at the chosen hour.
        $backups->saveSettings(['hour' => 3]);
        $this->assertFalse($backups->nightlyDue(Carbon::parse('2027-04-13 12:00:00')));
        $this->assertTrue($backups->nightlyDue(Carbon::parse('2027-04-14 03:07:00')));
        file_put_contents($backups->directory() . '/nodexa-db-20270414-030700-nightly.sql.gz', 'x');
        $this->assertFalse($backups->nightlyDue(Carbon::parse('2027-04-14 03:30:00')));
        $backups->saveSettings(['enabled' => false]);
        $this->assertFalse($backups->nightlyDue(Carbon::parse('2027-04-15 03:07:00')));

        $this->assertTrue($backups->delete('nodexa-db-20270414-030700-nightly.sql.gz'));
        $this->assertFalse($backups->delete('../NODEXA_VERSION'));
        array_map('unlink', glob($backups->directory() . '/*') ?: []);
    }

    public function test_platform_routes_use_existing_session_and_authorization_boundaries(): void
    {
        $routes = app('router')->getRoutes();
        $customer = $routes->getByName('store.client.platform');
        $admin = $routes->getByName('admin.platform');
        $enrollment = $routes->getByName('nodexa.nodes.enroll');
        $this->assertNotNull($customer);
        $this->assertNotNull($admin);
        $this->assertNotNull($enrollment);
        $this->assertContains('auth', $customer->gatherMiddleware());
        $this->assertContains(\Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class, $customer->gatherMiddleware());
        $this->assertContains(\Pterodactyl\Http\Middleware\AdminAuthenticate::class, $admin->gatherMiddleware());
        $this->assertContains(\Pterodactyl\Http\Middleware\AdminPermission::class, $admin->gatherMiddleware());
        $this->assertContains(\Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class, $routes->getByName('store.client.invoices.pay.wallet')->gatherMiddleware());
        $this->assertNotContains('api', $enrollment->gatherMiddleware(), 'Enrollment uses a one-time credential, not Sanctum');
        $this->assertContains('POST', $enrollment->methods());
    }

    public function test_admins_can_be_required_to_use_2fa(): void
    {
        $owner = DB::table('users')->insertGetId([
            'uuid' => (string) Str::uuid(), 'username' => 'ejer', 'email' => 'ejer@example.com', 'name_first' => 'E', 'name_last' => 'J',
            'password' => 'x', 'external_id' => '', 'language' => 'da', 'root_admin' => true, 'use_totp' => false, 'gravatar' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $list = \Pterodactyl\Http\Controllers\Admin\Settings\TwoFactorRequirementController::adminsWithout2fa();
        $this->assertSame(['ejer'], $list->pluck('username')->all(), 'Customers are not listed');

        $middleware = app(\Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class);
        $run = function (int $userId) use ($middleware) {
            $request = \Illuminate\Http\Request::create('/admin/users', 'GET');
            $request->setUserResolver(fn () => \Pterodactyl\Models\User::find($userId));
            $request->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', '/admin/users', []))->name('admin.users'));

            return $middleware->handle($request, fn () => response('ok'));
        };

        config()->set('pterodactyl.auth.2fa_required', 0);
        $this->assertSame('ok', $run($owner)->getContent());

        $this->actingAs(\Pterodactyl\Models\User::find($owner));
        app(\Pterodactyl\Http\Controllers\Admin\Settings\TwoFactorRequirementController::class)->store(\tap(\Illuminate\Http\Request::create('/admin/settings/require-2fa', 'POST'), fn ($r) => $r->setUserResolver(fn () => \Pterodactyl\Models\User::find($owner))));
        $this->assertSame('1', DB::table('settings')->where('key', 'settings::pterodactyl:auth:2fa_required')->value('value'));
        $this->assertSame(1, (int) config('pterodactyl.auth.2fa_required'));

        $this->assertTrue($run($owner)->isRedirect(url('/account')), 'An admin without 2FA is sent to set it up');
        $this->assertSame('ok', $run($this->userId)->getContent(), 'Customers are not affected');
        DB::table('users')->where('id', $owner)->update(['use_totp' => true]);
        $this->assertSame('ok', $run($owner)->getContent());
    }

    public function test_status_page_subscribers_get_incident_updates(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'discord.com/api/webhooks/111111/good*' => \Illuminate\Support\Facades\Http::response(null, 204),
            'discord.com/api/webhooks/222222/*' => \Illuminate\Support\Facades\Http::response(['message' => 'Unknown Webhook'], 404),
        ]);
        $subs = app(\Pterodactyl\Services\Nodexa\StatusSubscriptions::class);
        $sent = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use (&$sent) {
            $sent[] = [$e->message->getTo()[0]->getAddress(), $e->message->getSubject(), $e->message->getHtmlBody()];
        });
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config()->set('mail.default', 'array');

        // E-mail: double opt-in.
        $subs->subscribeEmail(' Fan@Example.com ');
        $subs->subscribeEmail('fan@example.com');
        $row = DB::table('nodexa_status_subscribers')->where('email', 'fan@example.com')->first();
        $this->assertSame(1, DB::table('nodexa_status_subscribers')->count());
        $this->assertNull($row->confirmed_at);
        $this->assertCount(2, $sent, 'Subscribing again resends the confirmation');
        $this->assertStringContainsString('Bekræft', $sent[0][1]);
        $this->assertStringContainsString('/status/confirm/' . $row->token, $sent[0][2]);

        // Discord: only real webhook URLs, tested on subscribe.
        $this->assertFalse(\Pterodactyl\Services\Nodexa\StatusSubscriptions::validWebhook('https://evil.example.com/api/webhooks/1/abc'));
        $this->assertFalse(\Pterodactyl\Services\Nodexa\StatusSubscriptions::validWebhook('http://discord.com/api/webhooks/111111/goodgoodgoodgoodgoodgood'));
        $subs->subscribeDiscord('https://discord.com/api/webhooks/111111/goodgoodgoodgoodgoodgood');
        $subs->subscribeDiscord('https://discord.com/api/webhooks/111111/goodgoodgoodgoodgoodgood');
        $this->assertSame(1, DB::table('nodexa_status_subscribers')->where('type', 'discord')->count());
        $this->assertStringNotContainsString('goodgood', (string) DB::table('nodexa_status_subscribers')->where('type', 'discord')->value('webhook'), 'Stored encrypted');
        try {
            $subs->subscribeDiscord('https://discord.com/api/webhooks/222222/deaddeaddeaddeaddeaddead');
            $this->fail('A webhook that does not work is refused');
        } catch (RuntimeException) {
        }

        $incident = DB::table('nodexa_incidents')->insertGetId(['title' => 'Panel er nede', 'severity' => 'major', 'status' => 'investigating', 'message' => 'x', 'published' => true, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $sent = [];
        $this->assertSame(1, $subs->notify($incident, 'investigating', 'Vi undersøger det.'), 'Only Discord: the e-mail is not confirmed yet');
        $this->assertSame([], $sent);

        $this->assertTrue($subs->confirm($row->token));
        $this->assertSame(2, $subs->notify($incident, 'resolved', 'Alt kører igen.'));
        $this->assertSame('fan@example.com', $sent[0][0]);
        $this->assertSame('[Løst] Panel er nede', $sent[0][1]);
        $this->assertStringContainsString('Alt kører igen.', $sent[0][2]);
        $this->assertStringContainsString('/status/unsubscribe/' . $row->token, $sent[0][2]);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_contains($r->url(), '111111') && ($r['embeds'][0]['title'] ?? '') === 'Panel er nede' && $r['allowed_mentions'] === ['parse' => []]);

        // Unpublished incidents are not sent.
        $hidden = DB::table('nodexa_incidents')->insertGetId(['title' => 'Intern', 'severity' => 'minor', 'status' => 'investigating', 'message' => 'x', 'published' => false, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, $subs->notify($hidden, 'investigating', 'x'));

        // Unsubscribe needs a click (POST), not just opening the link.
        $this->get('/status/unsubscribe/' . $row->token)->assertRedirect();
        $this->assertTrue(DB::table('nodexa_status_subscribers')->where('token', $row->token)->exists());
        $this->assertTrue($subs->unsubscribe($row->token));
        $this->assertFalse(DB::table('nodexa_status_subscribers')->where('token', $row->token)->exists());
    }

    public function test_autopay_saves_a_card_and_charges_due_invoices(): void
    {
        DB::table('nodexa_stripe_settings')->insert(['id' => 1, 'enabled' => true, 'secret_key_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('sk_test_x'), 'created_at' => now(), 'updated_at' => now()]);
        $calls = [];
        $decline = false;
        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $r) use (&$calls, &$decline) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $calls[] = [$r->method(), $path, $r->data(), $r->header('Idempotency-Key')[0] ?? null];
            return match (true) {
                $path === '/v1/customers' => \Illuminate\Support\Facades\Http::response(['id' => 'cus_1']),
                $r->method() === 'POST' && $path === '/v1/checkout/sessions' => \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
                $path === '/v1/checkout/sessions/cs_test_1' => \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_1', 'mode' => 'setup', 'customer' => 'cus_1', 'setup_intent' => ['status' => 'succeeded', 'payment_method' => ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 8, 'exp_year' => 2029]]]]),
                $path === '/v1/payment_intents' && !$decline => \Illuminate\Support\Facades\Http::response(['id' => 'pi_ok', 'status' => 'succeeded', 'amount' => (int) $r['amount'], 'amount_received' => (int) $r['amount']]),
                $path === '/v1/payment_intents' => \Illuminate\Support\Facades\Http::response(['error' => ['type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'Your card has insufficient funds.', 'payment_intent' => ['id' => 'pi_bad']]], 402),
                str_ends_with($path, '/detach') => \Illuminate\Support\Facades\Http::response(['id' => 'pm_1']),
                default => \Illuminate\Support\Facades\Http::response(['error' => ['message' => 'unexpected ' . $path]], 400),
            };
        });
        $autopay = app(\Pterodactyl\Services\Nodexa\AutoPayService::class);
        $this->assertTrue(\Pterodactyl\Services\Nodexa\AutoPayService::available());

        // Save a card.
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_1', $autopay->startSetup($this->userId));
        $setup = collect($calls)->firstWhere(1, '/v1/checkout/sessions');
        $this->assertSame(['setup', 'cus_1', 'card'], [$setup[2]['mode'], $setup[2]['customer'], $setup[2]['payment_method_types[0]'] ?? $setup[2]['payment_method_types'][0]]);
        try {
            $autopay->completeSetup($this->userId, 'cs_test_other');
            $this->fail('Another session is refused');
        } catch (RuntimeException) {
        }
        $method = $autopay->completeSetup($this->userId, 'cs_test_1');
        $this->assertSame('Visa •••• 4242', \Pterodactyl\Services\Nodexa\AutoPayService::label($method));
        $this->assertTrue($autopay->enabledFor($this->userId));
        $this->assertFalse(\Pterodactyl\Services\Nodexa\AutoPayService::expired($method));
        $this->assertSame([$this->userId], \Pterodactyl\Services\Nodexa\AutoPayService::userIds());

        $invoice = fn (string $number, string $due) => DB::table('nodexa_invoices')->insertGetId([
            'user_id' => $this->userId, 'subscription_id' => $this->subscriptionId, 'number' => $number, 'status' => 'unpaid',
            'subtotal' => 69, 'tax' => 0, 'total' => 69, 'currency' => 'DKK', 'due_at' => $due, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $due = $invoice('NX-AP-1', '2027-04-13 08:00:00');
        $later = $invoice('NX-AP-2', '2027-04-20 08:00:00');

        // Due invoices are charged off-session; invoices not yet due wait.
        $this->assertSame(1, $autopay->chargeDue());
        $charge = collect($calls)->firstWhere(1, '/v1/payment_intents');
        $this->assertSame(['6900', 'dkk', 'cus_1', 'pm_1', 'true', 'true'], [(string) $charge[2]['amount'], $charge[2]['currency'], $charge[2]['customer'], $charge[2]['payment_method'], $charge[2]['off_session'], $charge[2]['confirm']]);
        $this->assertSame('nodexa-autopay-' . $due . '-6900-1', $charge[3]);
        $row = DB::table('nodexa_invoices')->where('id', $due)->first();
        $this->assertSame('paid', $row->status);
        $this->assertSame('pi_ok', $row->stripe_payment_intent_id);
        $this->assertSame('unpaid', DB::table('nodexa_invoices')->where('id', $later)->value('status'));

        // A declined card: the customer is told, and we retry after 3 days, at most 3 times.
        $decline = true;
        Carbon::setTestNow(Carbon::parse('2027-04-20 12:00:00'));
        $this->assertSame(0, $autopay->chargeDue());
        $row = DB::table('nodexa_invoices')->where('id', $later)->first();
        $this->assertSame(['unpaid', 1, 'Der var ikke dækning på kortet.'], [$row->status, (int) $row->autopay_attempts, $row->autopay_error]);
        $count = count($calls);
        $autopay->chargeDue();
        $this->assertCount($count, $calls, 'No retry within 3 days');
        Carbon::setTestNow(Carbon::parse('2027-04-23 12:00:00'));
        $autopay->chargeDue();
        Carbon::setTestNow(Carbon::parse('2027-04-26 12:00:00'));
        $autopay->chargeDue();
        Carbon::setTestNow(Carbon::parse('2027-04-29 12:00:00'));
        $autopay->chargeDue();
        $this->assertSame(3, (int) DB::table('nodexa_invoices')->where('id', $later)->value('autopay_attempts'));

        // A new card gives failed invoices new attempts. Turning it off removes the card.
        $decline = false;
        $autopay->startSetup($this->userId);
        $autopay->completeSetup($this->userId, 'cs_test_1');
        $this->assertSame(1, $autopay->chargeDue());
        $autopay->disable($this->userId);
        $this->assertNull($autopay->method($this->userId));
        $this->assertTrue(collect($calls)->contains(fn ($c) => $c[1] === '/v1/payment_methods/pm_1/detach'));
        $this->assertSame([], \Pterodactyl\Services\Nodexa\AutoPayService::userIds());
    }

    public function test_openprovider_registers_transfers_and_renews_paid_domains(): void
    {
        $registrar = app(\Pterodactyl\Services\Nodexa\RegistrarService::class);
        $this->assertFalse($registrar->enabled(), 'Off until set up');
        $this->assertSame(0, $registrar->processPending());

        $calls = [];
        $transferStatus = 'REQ';
        $fail = false;
        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $r) use (&$calls, &$transferStatus, &$fail) {
            $path = substr(parse_url($r->url(), PHP_URL_PATH), strlen('/v1beta'));
            $calls[] = [$r->method(), $path, $r->data()];
            $ok = fn ($data) => \Illuminate\Support\Facades\Http::response(['code' => 0, 'data' => $data]);
            return match (true) {
                $path === '/auth/login' => $ok(['token' => 'tok']),
                $fail && $r->method() === 'POST' && $path === '/domains' => \Illuminate\Support\Facades\Http::response(['code' => 346, 'desc' => 'Domain is already registered'], 400),
                $path === '/customers/NN123-DK' => $ok(['handle' => 'NN123-DK']),
                $r->method() === 'GET' && $path === '/domains' => $ok(['results' => [], 'total' => 0]),
                $r->method() === 'POST' && $path === '/domains' => $ok(['id' => 501, 'status' => 'ACT', 'expiration_date' => '2029-04-13 12:00:00']),
                $path === '/domains/transfer' => $ok(['id' => 502, 'status' => 'REQ']),
                $path === '/domains/502' => $ok(['id' => 502, 'status' => $transferStatus, 'expiration_date' => '2028-01-02 00:00:00']),
                $path === '/domains/503' => $ok(['id' => 503, 'status' => 'ACT', 'expiration_date' => count(array_filter($GLOBALS['nxRenewed'] ?? [])) ? '2028-06-01 00:00:00' : '2027-06-01 00:00:00']),
                $path === '/domains/503/renew' => (function () use ($ok) { $GLOBALS['nxRenewed'] = [true]; return $ok(['id' => 503]); })(),
                default => \Illuminate\Support\Facades\Http::response(['code' => 1, 'desc' => 'unexpected ' . $path], 400),
            };
        });
        $GLOBALS['nxRenewed'] = [];

        $registrar->saveSettings(['enabled' => true, 'mode' => 'sandbox', 'username' => 'nordic', 'password' => 'hemmelig', 'handle' => 'nn123-dk', 'nameservers' => 'ns1.openprovider.nl, ns2.openprovider.be']);
        $this->assertNotSame('hemmelig', DB::table('settings')->where('key', 'nodexa:registrar:password')->value('value'));
        $this->assertNull($registrar->test());
        $this->assertTrue($registrar->enabled());
        $this->assertStringStartsWith('http://api.sandbox.openprovider.nl:8480/v1beta', 'http://api.sandbox.openprovider.nl:8480/v1beta' . $calls[0][1]);

        $domain = fn (string $name, string $type, string $action, array $extra = []) => DB::table('nodexa_domains')->insertGetId($extra + [
            'user_id' => $this->userId, 'domain' => $name, 'tld' => explode('.', $name, 2)[1], 'type' => $type, 'status' => $action === 'renew' ? 'active' : 'pending',
            'action_required' => $action, 'years' => 2, 'recurring_amount' => 99, 'auto_renew' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $new = $domain('mitfirma.dk', 'register', 'register', ['owner_handle' => 'KUNDE1-DK', 'nameservers' => json_encode(['ns1.kunde.dk', 'ns2.kunde.dk'])]);
        $move = $domain('flyt.com', 'transfer', 'transfer', ['epp_code' => \Illuminate\Support\Facades\Crypt::encryptString('EPP-123')]);
        $renew = $domain('gammel.dk', 'register', 'renew', ['registrar_id' => '503', 'expires_at' => '2028-06-01 00:00:00']);

        $this->assertSame(2, $registrar->processPending(), 'Register and renew finish; the transfer waits');

        $create = collect($calls)->first(fn ($c) => $c[0] === 'POST' && $c[1] === '/domains');
        $this->assertSame(['name' => 'mitfirma', 'extension' => 'dk'], $create[2]['domain']);
        $this->assertSame([2, 'KUNDE1-DK', 'NN123-DK', 'off'], [$create[2]['period'], $create[2]['owner_handle'], $create[2]['admin_handle'], $create[2]['autorenew']]);
        $this->assertSame([['name' => 'ns1.kunde.dk'], ['name' => 'ns2.kunde.dk']], $create[2]['name_servers']);
        $row = DB::table('nodexa_domains')->where('id', $new)->first();
        $this->assertSame(['active', null, '501', '2029-04-13'], [$row->status, $row->action_required, $row->registrar_id, substr((string) $row->expires_at, 0, 10)]);

        $transfer = collect($calls)->first(fn ($c) => $c[1] === '/domains/transfer');
        $this->assertSame(['EPP-123', [['name' => 'ns1.openprovider.nl'], ['name' => 'ns2.openprovider.be']]], [$transfer[2]['auth_code'], $transfer[2]['name_servers']]);
        $this->assertSame('transfer', DB::table('nodexa_domains')->where('id', $move)->value('action_required'));
        $this->assertSame('REQ', DB::table('nodexa_domains')->where('id', $move)->value('registrar_status'));

        $this->assertSame('2028-06-01', substr((string) DB::table('nodexa_domains')->where('id', $renew)->value('expires_at'), 0, 10));
        $this->assertNull(DB::table('nodexa_domains')->where('id', $renew)->value('action_required'));

        // The approved transfer finishes on a later run, without a second transfer request.
        $transferStatus = 'ACT';
        Carbon::setTestNow(now()->addHour());
        $this->assertSame(1, $registrar->processPending());
        $this->assertSame(1, collect($calls)->where(1, '/domains/transfer')->count());
        $this->assertSame('active', DB::table('nodexa_domains')->where('id', $move)->value('status'));

        // An error is kept for the admin, and the domain stays on the to-do list.
        $fail = true;
        $taken = $domain('optaget.dk', 'register', 'register', ['nameservers' => json_encode(['a.ns.dk', 'b.ns.dk'])]);
        Carbon::setTestNow(now()->addHour());
        $this->assertSame(0, $registrar->processPending());
        $row = DB::table('nodexa_domains')->where('id', $taken)->first();
        $this->assertSame(['register', 'Openprovider: Domain is already registered', 1], [$row->action_required, $row->registrar_error, (int) $row->registrar_attempts]);
        foreach ([1, 2, 3] as $i) {
            Carbon::setTestNow(now()->addHour());
            $registrar->processPending();
        }
        $this->assertSame(3, (int) DB::table('nodexa_domains')->where('id', $taken)->value('registrar_attempts'), 'Stops after 3 tries');
        unset($GLOBALS['nxRenewed']);
    }

    public function test_customers_see_internal_addresses_unless_an_admin_hides_them(): void
    {
        $net = \Pterodactyl\Services\Nodexa\InternalNetwork::class;
        $net::flush();
        $alloc = fn (string $ip, int $port = 25565) => (object) ['ip' => $ip, 'port' => $port];

        // Private IPs are used as they are; 0.0.0.0 means the Docker gateway; a public IP has none.
        $this->assertSame('10.0.0.5:25565', $net::addressFor($alloc('10.0.0.5'), 1));
        $this->assertSame('192.168.1.20:25566', $net::addressFor($alloc('192.168.1.20', 25566), 1));
        $this->assertSame('172.18.0.1:25565', $net::addressFor($alloc('0.0.0.0'), 1));
        $this->assertNull($net::addressFor($alloc('185.0.0.10'), 1));
        $this->assertNull($net::addressFor(null, 1));

        // A node's internal IP wins over the gateway and a public IP.
        $net::save(true, [1 => ['ip' => '10.10.0.2', 'show' => true], 2 => ['ip' => '', 'show' => false]]);
        $this->assertSame('10.10.0.2:25565', $net::addressFor($alloc('0.0.0.0'), 1));
        $this->assertSame('10.10.0.2:25565', $net::addressFor($alloc('185.0.0.10'), 1));
        $this->assertSame('10.0.0.5:25565', $net::addressFor($alloc('10.0.0.5'), 1));

        // Hidden on one node, or for everyone.
        $this->assertNull($net::addressFor($alloc('10.0.0.5'), 2));
        $this->assertSame('172.18.0.1:25565', $net::addressFor($alloc('0.0.0.0'), 3), 'Nodes without settings show it');
        $net::save(false, [1 => ['ip' => '10.10.0.2', 'show' => true]]);
        $this->assertNull($net::addressFor($alloc('10.0.0.5'), 1));
        $this->assertSame('10.10.0.2', $net::ipFor('0.0.0.0', 1), 'Admins still see what customers would get');

        try {
            $net::save(true, [1 => ['ip' => 'not-an-ip']]);
            $this->fail('Invalid IPs are refused');
        } catch (\InvalidArgumentException) {
        }
        $net::save(true, []);
    }

    /** A nest and egg for addon tests; returns the egg id. */
    private function addonEgg(string $nest, string $egg): int
    {
        $nestId = DB::table('nests')->insertGetId(['uuid' => (string) Str::uuid(), 'author' => 'x@example.com', 'name' => $nest, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('eggs')->insertGetId(['uuid' => (string) Str::uuid(), 'nest_id' => $nestId, 'author' => 'x@example.com', 'name' => $egg, 'docker_images' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_addons_start_on_for_their_games(): void
    {
        $paper = $this->addonEgg('Minecraft', 'Paper');
        $rust = $this->addonEgg('Rust', 'Rust');
        $fivem = $this->addonEgg('FiveM', 'FXServer');
        $velocity = $this->addonEgg('Minecraft Proxies', 'Velocity');
        $rows = \Pterodactyl\Services\Nodexa\Addons\AddonRegistry::all();
        $eggs = fn (string $key) => array_map('intval', array_filter(explode(',', (string) $rows[$key]->egg_ids)));

        $this->assertContains($paper, $eggs('minecraft-geyser'));
        $this->assertNotContains($velocity, $eggs('minecraft-worlds'), 'A proxy has no worlds');
        $this->assertSame([$rust], $eggs('rust-plugin-manager'));
        $this->assertSame([$fivem], $eggs('fivem-resource-manager'));
        $this->assertEqualsCanonicalizing([$paper, $rust], array_values(array_intersect($eggs('version-switcher'), [$paper, $rust, $fivem, $velocity])));
        $this->assertContains($fivem, $eggs('subdomains'));
        $this->assertContains($fivem, $eggs('scheduled-restarts'));
        $this->assertEmpty($eggs('minecraft-plugin-manager'), 'Existing addons keep needing a choice');

        DB::table('servers')->where('id', $this->serverId)->update(['egg_id' => $rust]);
        $flags = \Pterodactyl\Services\Nodexa\Addons\AddonRegistry::enabledFor(\Pterodactyl\Models\Server::find($this->serverId));
        $this->assertTrue($flags['rust-plugin-manager']);
        $this->assertFalse($flags['minecraft-geyser']);
        $rows['rust-plugin-manager']->update(['enabled' => false]);
        $this->assertFalse(\Pterodactyl\Services\Nodexa\Addons\AddonRegistry::enabledFor(\Pterodactyl\Models\Server::find($this->serverId))['rust-plugin-manager']);
    }

    public function test_subdomains_create_cloudflare_records_and_clean_up(): void
    {
        $paper = $this->addonEgg('Minecraft', 'Paper');
        DB::table('servers')->where('id', $this->serverId)->update(['egg_id' => $paper]);
        DB::table('allocations')->insert(['id' => 1, 'node_id' => 1, 'ip' => '0.0.0.0', 'ip_alias' => '185.10.20.30', 'port' => 25565, 'server_id' => $this->serverId, 'created_at' => now(), 'updated_at' => now()]);
        $calls = [];
        $taken = ['lobby.nordicnode.org'];
        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $r) use (&$calls, $taken) {
            $path = substr(parse_url($r->url(), PHP_URL_PATH), strlen('/client/v4'));
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $calls[] = [$r->method(), $path, $r->data()];
            $ok = fn ($result) => \Illuminate\Support\Facades\Http::response(['success' => true, 'result' => $result]);
            return match (true) {
                $path === '/user/tokens/verify' => $ok(['status' => 'active']),
                $path === '/zones' => $ok(($q['name'] ?? '') === 'nordicnode.org' ? [['id' => 'zone1']] : []),
                $r->method() === 'GET' && $path === '/zones/zone1/dns_records' => $ok(in_array($q['name'] ?? '', $taken, true) ? [['id' => 'x']] : []),
                $r->method() === 'POST' => $ok(['id' => 'rec' . count($calls)]),
                $r->method() === 'DELETE' => $ok(['id' => basename($path)]),
                default => \Illuminate\Support\Facades\Http::response(['success' => false, 'errors' => [['code' => 1, 'message' => 'nope']]], 400),
            };
        });
        $service = app(\Pterodactyl\Services\Nodexa\Addons\SubdomainService::class);
        $server = fn () => \Pterodactyl\Models\Server::find($this->serverId);
        $this->assertFalse($service->configured());

        $service->save('cf-token', ['NordicNode.org'], 1, ['shop', 'nordic*']);
        $this->assertTrue($service->configured());
        $this->assertNull($service->test());
        $this->assertNotSame('cf-token', json_decode(DB::table('settings')->where('key', 'nodexa:addon:subdomains')->value('value'), true)['token']);

        foreach (['www', 'shop', 'nordicmc', 'Bad_Name', '-x', 'lobby'] as $bad) {
            try {
                $service->create($server(), $bad, 'nordicnode.org');
                $this->fail($bad . ' should be refused');
            } catch (RuntimeException) {
            }
        }
        $row = $service->create($server(), 'Survival', 'nordicnode.org');
        $this->assertSame('survival', $row->name);
        $posts = collect($calls)->where(0, 'POST')->values();
        $this->assertSame(['A', 'survival.nordicnode.org', '185.10.20.30', false], [$posts[0][2]['type'], $posts[0][2]['name'], $posts[0][2]['content'], $posts[0][2]['proxied']]);
        $this->assertSame(['SRV', '_minecraft._tcp.survival.nordicnode.org', 25565, 'survival.nordicnode.org'], [$posts[1][2]['type'], $posts[1][2]['name'], $posts[1][2]['data']['port'], $posts[1][2]['data']['target']]);
        $overview = $service->overview($server());
        $this->assertSame('survival.nordicnode.org', $overview['subdomains'][0]['address']);
        $this->assertTrue($overview['subdomains'][0]['srv']);

        try {
            $service->create($server(), 'creative', 'nordicnode.org');
            $this->fail('Only one per server');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('allerede 1', $e->getMessage());
        }

        $service->delete($server(), (int) $row->id);
        $this->assertSame(2, collect($calls)->where(0, 'DELETE')->count());
        $this->assertSame(0, DB::table('nodexa_subdomains')->count());
    }

    public function test_fivem_server_cfg_settings_and_ensure_lines(): void
    {
        $fivem = \Pterodactyl\Services\Nodexa\Addons\FiveMService::class;
        $cfg = "endpoint_add_tcp \"0.0.0.0:30120\"\nsv_hostname \"Gammel\"\nset onesync off\n# ensure gammel\nensure chat\nensure chat\nsv_maxclients 32\n";
        $values = $fivem::parseSettings($cfg);
        $this->assertSame(['Gammel', 'off', '32', null], [$values['sv_hostname'], $values['onesync'], $values['sv_maxclients'], $values['sv_licenseKey']]);

        $cfg = $fivem::setSetting($cfg, 'sv_hostname', 'NordicRP', 'set');
        $cfg = $fivem::setSetting($cfg, 'sv_licenseKey', 'cfxk_abc', 'set');
        $cfg = $fivem::setSetting($cfg, 'onesync', 'on', 'set');
        $cfg = $fivem::setSetting($cfg, 'tags', 'roleplay, danish', 'sets');
        $cfg = $fivem::setSetting($cfg, 'sv_maxclients', '', 'set');
        $values = $fivem::parseSettings($cfg);
        $this->assertSame(['NordicRP', 'cfxk_abc', 'on', 'roleplay, danish', null], [$values['sv_hostname'], $values['sv_licenseKey'], $values['onesync'], $values['tags'], $values['sv_maxclients']]);
        $this->assertStringContainsString("set onesync on\n", $cfg);
        $this->assertStringContainsString('sets tags "roleplay, danish"', $cfg);

        $this->assertSame(['gammel' => false, 'chat' => true], $fivem::ensures($cfg));
        $cfg = $fivem::toggleEnsure($cfg, 'gammel', true);
        $cfg = $fivem::toggleEnsure($cfg, 'chat', false);
        $cfg = $fivem::toggleEnsure($cfg, 'ny-ressource', true);
        $this->assertSame(['gammel' => true, 'chat' => false, 'ny-ressource' => true], $fivem::ensures($cfg));
        $this->assertSame(1, substr_count($cfg, "\nensure gammel"));

        $this->assertSame('overextended/ox_lib', $fivem::repo('https://github.com/overextended/ox_lib/releases'));
        $this->assertSame('a/b', $fivem::repo('a/b'));
        $this->expectException(RuntimeException::class);
        $fivem::repo('https://evil.example.com/a/b');
    }

    public function test_daily_restart_schedule_with_warnings(): void
    {
        config()->set('app.timezone', 'UTC');
        $service = app(\Pterodactyl\Services\Nodexa\Addons\RestartScheduleService::class);
        $server = \Pterodactyl\Models\Server::find($this->serverId);
        $this->assertNull($service->get($server));

        $result = $service->save($server, '05:00', [1, 15, 5, 7], 'say', 'Genstart om {minutter} min!');
        $this->assertSame('05:00', $result['time']);
        $this->assertSame([15, 5, 1], $result['warnings']);
        $schedule = \Pterodactyl\Models\Schedule::query()->where('server_id', $server->id)->first();
        // 05:00 Danish summer time (test date is in April) = 03:00 UTC, minus 15 min of warnings.
        $this->assertSame(['2', '45'], [(string) $schedule->cron_hour, (string) $schedule->cron_minute]);
        $tasks = $schedule->tasks()->orderBy('sequence_id')->get();
        $this->assertSame(['say Genstart om 15 min!', 'say Genstart om 5 min!', 'say Genstart om 1 min!', 'restart'], $tasks->pluck('payload')->all());
        $this->assertSame([0, 600, 240, 60], $tasks->pluck('time_offset')->all());
        $this->assertTrue($tasks->every(fn ($t) => $t->time_offset <= 900));

        // Saving again replaces it; a bad time or command is refused.
        $service->save($server, '23:30', [], 'say', '');
        $this->assertSame(1, \Pterodactyl\Models\Schedule::query()->where('server_id', $server->id)->count());
        $this->assertSame(['restart'], \Pterodactyl\Models\Schedule::query()->where('server_id', $server->id)->first()->tasks->pluck('payload')->all());
        foreach ([['25:00', 'say'], ['05:00', 'say; stop']] as [$time, $command]) {
            try {
                $service->save($server, $time, [], $command, '');
                $this->fail('Refused: ' . $time . ' ' . $command);
            } catch (RuntimeException) {
            }
        }

        // After summer time ends the hour is moved back one.
        Carbon::setTestNow(Carbon::parse('2027-11-10 12:00:00'));
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2027-11-10 12:00:00'));
        $this->assertSame(1, $service->realign());
        $this->assertSame('22', (string) \Pterodactyl\Models\Schedule::query()->where('server_id', $server->id)->first()->cron_hour);
        \Carbon\CarbonImmutable::setTestNow();
        $service->delete($server);
        $this->assertNull($service->get($server));
    }

    public function test_subdomain_defaults_suggestion_and_own_domains(): void
    {
        config()->set('app.url', 'https://nordicnode.org');
        $service = app(\Pterodactyl\Services\Nodexa\Addons\SubdomainService::class);
        $this->assertSame(['nordicnode.org', 'play.nordicnode.org', 'mc.nordicnode.org', 'fivem.nordicnode.org', 'rust.nordicnode.org'], array_column($service->settings()['domains'], 'domain'));
        config()->set('app.url', 'https://panel.example.co.uk');
        $this->assertSame('example.co.uk', \Pterodactyl\Services\Nodexa\Addons\SubdomainService::defaultDomains()[0]);
        config()->set('app.url', 'https://nordicnode.org');

        $paper = $this->addonEgg('Minecraft', 'Paper');
        DB::table('servers')->where('id', $this->serverId)->update(['egg_id' => $paper, 'name' => 'Survival SMP!']);
        DB::table('allocations')->insert(['id' => 1, 'node_id' => 1, 'ip' => '0.0.0.0', 'ip_alias' => '185.10.20.30', 'port' => 25570, 'server_id' => $this->serverId, 'created_at' => now(), 'updated_at' => now()]);
        $server = fn () => \Pterodactyl\Models\Server::find($this->serverId);
        $this->assertSame('survival-smp', $service->suggestion($server()));

        // Our own domains are refused as "own domain".
        try {
            $service->addCustom($server(), 'x.mc.nordicnode.org');
            $this->fail('Own domains must not be one of ours');
        } catch (RuntimeException) {
        }
        $row = $service->addCustom($server(), 'https://Play.MitDomaene.dk');
        $this->assertSame('play.mitdomaene.dk', $row->name);
        $records = $service->overview($server())['subdomains'][0]['records'];
        $this->assertSame([['type' => 'A', 'name' => 'play.mitdomaene.dk', 'value' => '185.10.20.30'], ['type' => 'SRV', 'name' => '_minecraft._tcp.play.mitdomaene.dk', 'value' => '0 5 25570 play.mitdomaene.dk']], $records);
        $this->assertFalse($service->overview($server())['subdomains'][0]['verified']);

        $dns = [];
        \Pterodactyl\Services\Nodexa\Addons\SubdomainService::$resolver = function (string $host, string $type) use (&$dns) {
            return $dns[$type . ' ' . $host] ?? [];
        };
        $this->assertStringContainsString('ingen A-post', $service->verify($server(), (int) $row->id));
        $dns['A play.mitdomaene.dk'] = ['1.2.3.4'];
        $this->assertStringContainsString('peger på 1.2.3.4', $service->verify($server(), (int) $row->id));
        $dns['A play.mitdomaene.dk'] = ['185.10.20.30'];
        $this->assertStringContainsString('SRV-posten mangler', $service->verify($server(), (int) $row->id));
        $dns['SRV _minecraft._tcp.play.mitdomaene.dk'] = ['25570 play.mitdomaene.dk'];
        $this->assertNull($service->verify($server(), (int) $row->id));
        $this->assertTrue($service->overview($server())['subdomains'][0]['verified']);
        \Pterodactyl\Services\Nodexa\Addons\SubdomainService::$resolver = null;

        // Removing an own domain needs no Cloudflare call.
        $service->delete($server(), (int) $row->id);
        $this->assertSame(0, DB::table('nodexa_subdomains')->count());
    }

    public function test_more_addons_are_ticked_for_their_games(): void
    {
        $paper = $this->addonEgg('Minecraft', 'Paper');
        $rust = $this->addonEgg('Rust', 'Rust');
        $fivem = $this->addonEgg('FiveM', 'FXServer');
        $rows = \Pterodactyl\Services\Nodexa\Addons\AddonRegistry::all();
        $eggs = fn (string $key) => array_map('intval', array_filter(explode(',', (string) $rows[$key]->egg_ids)));

        foreach (['minecraft-modpacks', 'minecraft-properties', 'minecraft-map-voice'] as $key) {
            $this->assertSame([$paper], array_values(array_intersect($eggs($key), [$paper, $rust, $fivem])), $key);
        }
        foreach (['fivem-script-store', 'fivem-database', 'fivem-artifacts'] as $key) {
            $this->assertSame([$fivem], array_values(array_intersect($eggs($key), [$paper, $rust, $fivem])), $key);
        }
        $this->assertSame([$rust], array_values(array_intersect($eggs('rust-wipes'), [$paper, $rust, $fivem])));
        foreach (['discord-alerts', 'log-share', 'daily-backups'] as $key) {
            $this->assertEqualsCanonicalizing([$paper, $rust, $fivem], array_values(array_intersect($eggs($key), [$paper, $rust, $fivem])), $key);
        }
    }

    public function test_addon_text_helpers(): void
    {
        $props = \Pterodactyl\Services\Nodexa\Addons\MinecraftPropertiesService::class;
        $content = "#Minecraft server properties\nmotd=\\u00A7aHej p\\u00E5 dig\nserver-port=25565\npvp=true\n";
        $this->assertSame(['motd' => '§aHej på dig', 'server-port' => '25565', 'pvp' => 'true'], $props::parse($content));
        $content = $props::set($content, 'motd', '§bNordic §lSMP');
        $content = $props::set($content, 'max-players', '50');
        $this->assertStringContainsString("motd=\\u00A7bNordic \\u00A7lSMP\n", $content);
        $this->assertSame('50', $props::parse($content)['max-players']);

        $db = \Pterodactyl\Services\Nodexa\Addons\FiveMDatabaseService::class;
        $cfg = "sv_hostname \"x\"\nensure chat\nensure es_extended\n";
        $this->assertNull($db::connectionString($cfg));
        $cfg = $db::setConnectionString($cfg, 'mysql://u:p$1@172.18.0.1:3306/s1_fivem?charset=utf8mb4');
        $this->assertSame('mysql://u:p$1@172.18.0.1:3306/s1_fivem?charset=utf8mb4', $db::connectionString($cfg));
        $cfg = $db::setConnectionString($cfg, 'mysql://u:new@h:3306/db');
        $this->assertSame(1, substr_count($cfg, 'mysql_connection_string'));
        $cfg = $db::ensureFirst($cfg . "ensure oxmysql\n", 'oxmysql');
        $this->assertSame(['oxmysql', 'chat', 'es_extended'], array_keys(\Pterodactyl\Services\Nodexa\Addons\FiveMService::ensures($cfg)));

        $clean = \Pterodactyl\Services\Nodexa\Addons\LogShareService::clean("\e[31mred\e[0m\nsv_licenseKey cfxk_secret123\nrcon.password=hunter2\nset mysql_connection_string \"mysql://a:b@c/d\"\nhttps://discord.com/api/webhooks/123456/abcdefghijklmnopqrstuvwxyz\n");
        $this->assertStringNotContainsString('cfxk_secret123', $clean);
        $this->assertStringNotContainsString('hunter2', $clean);
        $this->assertStringNotContainsString('a:b@', $clean);
        $this->assertStringNotContainsString('abcdefghijklmnop', $clean);
        $this->assertStringStartsWith("red\n", $clean);

        $artifacts = app(\Pterodactyl\Services\Nodexa\Addons\FiveMArtifactService::class);
        $this->assertTrue($artifacts->allowed('https://runtime.fivem.net/artifacts/fivem/build_proot_linux/master/7290-abc/fx.tar.xz'));
        $this->assertFalse($artifacts->allowed('https://evil.example.com/fx.tar.xz'));
    }

    public function test_rust_wipe_dates(): void
    {
        config()->set('app.timezone', 'UTC');
        $wipes = app(\Pterodactyl\Services\Nodexa\Addons\RustWipeService::class);
        $at = \Carbon\CarbonImmutable::parse('2027-01-05 12:00:00', 'Europe/Copenhagen'); // a Tuesday
        // Weekly on Thursday 20:00 Danish time (winter: 19:00 UTC).
        $this->assertSame('2027-01-07 19:00', $wipes->nextRun('weekly', 4, '20:00', $at)->format('Y-m-d H:i'));
        // Every second week skips one after a wipe.
        $this->assertSame('2027-01-14 19:00', $wipes->nextRun('biweekly', 4, '20:00', $at)->format('Y-m-d H:i'));
        // Force wipe: first Thursday of the month, next month once it has passed.
        $this->assertSame('2027-01-07 19:00', $wipes->nextRun('force', 4, '20:00', $at)->format('Y-m-d H:i'));
        $this->assertSame('2027-02-04 19:00', $wipes->nextRun('force', 4, '20:00', $at->setDate(2027, 1, 8))->format('Y-m-d H:i'));

        $server = \Pterodactyl\Models\Server::find($this->serverId);
        $saved = $wipes->save($server, ['mode' => 'weekly', 'weekday' => 5, 'time' => '18:30', 'blueprints' => true]);
        $this->assertTrue($saved['blueprints'] && $saved['enabled'] && $saved['new_seed']);
        $this->assertNotNull($saved['next_at']);
        $this->expectException(RuntimeException::class);
        $wipes->save($server, ['mode' => 'weekly', 'time' => '7pm']);
    }

    public function test_server_alerts_skip_planned_stops_and_throttle_memory(): void
    {
        $posts = [];
        \Illuminate\Support\Facades\Http::fake(function ($r) use (&$posts) {
            $posts[] = $r->data()['embeds'][0]['title'] ?? 'x';

            return \Illuminate\Support\Facades\Http::response('', 204);
        });
        $service = app(\Pterodactyl\Services\Nodexa\Addons\ServerAlertService::class);
        $server = \Pterodactyl\Models\Server::find($this->serverId);
        try {
            $service->save($server, 'https://example.com/hook', ['crash']);
            $this->fail('Only Discord webhooks');
        } catch (RuntimeException) {
        }
        $service->save($server, 'https://discord.com/api/webhooks/123456/abcdefghijklmnopqrstuvwxyz', ['crash', 'offline', 'memory', 'bogus']);
        $this->assertSame(['crash', 'offline', 'memory'], $service->get($server)['events']);
        $this->assertSame(['Advarsler er slået til'], $posts);
        $this->assertStringNotContainsString('discord.com', (string) DB::table('nodexa_server_alerts')->value('webhook'));

        $row = fn () => DB::table('nodexa_server_alerts')->first();
        $check = fn (string $state, int $used = 0) => $service->handle($server, $row(), ['state' => $state, 'utilization' => ['memory_bytes' => $used, 'memory_limit_bytes' => 1000]]);
        $this->assertSame(0, $check('running'));
        $this->assertSame(1, $check('starting'), 'running → starting without a panel action is a crash');
        $this->assertSame('Serveren crashede', end($posts));
        $check('running');

        // A stop from the panel is not reported.
        $logId = DB::table('activity_logs')->insertGetId(['event' => 'server:power.stop', 'ip' => '127.0.0.1', 'properties' => '{}', 'timestamp' => now()]);
        DB::table('activity_log_subjects')->insert(['activity_log_id' => $logId, 'subject_type' => 'server', 'subject_id' => $this->serverId]);
        $this->assertSame(0, $check('offline'));
        DB::table('activity_logs')->delete();
        $check('running');
        $this->assertSame(1, $check('offline'));

        $check('running');
        $this->assertSame(1, $check('running', 950));
        $this->assertSame(0, $check('running', 960), 'Memory alerts at most every 30 minutes');
    }

    public function test_daily_backup_schedule(): void
    {
        config()->set('app.timezone', 'UTC');
        $service = app(\Pterodactyl\Services\Nodexa\Addons\DailyBackupService::class);
        $server = \Pterodactyl\Models\Server::find($this->serverId);
        $result = $service->save($server, '04:00', '*', "logs\n\n*.log", true, false);
        $this->assertSame(['04:00', '*', "logs\n*.log"], [$result['time'], $result['day'], $result['ignored']]);
        $schedule = \Pterodactyl\Models\Schedule::query()->where('server_id', $server->id)->first();
        $this->assertSame(['2', '0', '*'], [(string) $schedule->cron_hour, (string) $schedule->cron_minute, (string) $schedule->cron_day_of_week]);
        $this->assertSame(['backup'], $schedule->tasks->pluck('action')->all());

        // Monday 01:00 Danish summer time is Sunday 23:00 UTC.
        $service->save($server, '01:00', '1', '', true, false);
        $schedule->refresh();
        $this->assertSame(['23', '0'], [(string) $schedule->cron_hour, (string) $schedule->cron_day_of_week]);
        $this->assertSame(1, \Pterodactyl\Models\Schedule::query()->where('server_id', $server->id)->count());

        DB::table('servers')->where('id', $server->id)->update(['backup_limit' => 0]);
        $this->expectException(RuntimeException::class);
        $service->save(\Pterodactyl\Models\Server::find($server->id), '04:00', '*', '');
    }

    public function test_script_store_access_and_signed_download(): void
    {
        $service = app(\Pterodactyl\Services\Nodexa\Addons\ScriptStoreService::class);
        $make = function (array $files) {
            $path = tempnam(sys_get_temp_dir(), 'nxs') . '.zip';
            $zip = new \ZipArchive();
            $zip->open($path, \ZipArchive::CREATE);
            foreach ($files as $name => $body) {
                $zip->addFromString($name, $body);
            }
            $zip->close();

            return new \Illuminate\Http\UploadedFile($path, 'script.zip', 'application/zip', null, true);
        };
        try {
            $service->save(['name' => 'Garage'], $make(['readme.txt' => 'x']));
            $this->fail('A zip without fxmanifest.lua is refused');
        } catch (RuntimeException) {
        }
        $script = $service->save(['name' => 'NN Garage', 'version' => '1.2.0'], $make(['nn_garage/fxmanifest.lua' => 'fx_version "cerulean"', 'nn_garage/client.lua' => '']));
        $this->assertSame('nn_garage', $script->slug);
        $this->assertNotNull($service->filePath($script));

        $server = \Pterodactyl\Models\Server::find($this->serverId);
        $this->assertFalse($service->canUse($script, $this->userId));
        $this->assertFalse($service->catalog($server)[0]['owned']);
        $url = $service->downloadUrl($script, $server);
        $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
        $this->get($path)->assertNotFound();

        $email = DB::table('users')->where('id', $this->userId)->value('email');
        $service->grant($script->id, $email, 'Ordre 42');
        $this->assertTrue($service->catalog($server)[0]['owned']);
        $this->get($path)->assertOk()->assertHeader('content-type', 'application/zip');
        $this->get(parse_url($url, PHP_URL_PATH) . '?expires=9999999999&signature=nope')->assertForbidden();

        $service->revoke($script->id, $this->userId);
        $this->assertFalse($service->canUse($script, $this->userId));
        @unlink($service->filePath($script));
    }

    public function test_server_deletion_reports_progress(): void
    {
        $admin = DB::table('users')->insertGetId([
            'uuid' => (string) Str::uuid(), 'username' => 'sletter', 'email' => 'sletter@example.com', 'name_first' => 'S', 'name_last' => 'L',
            'password' => 'x', 'external_id' => '', 'language' => 'da', 'root_admin' => true, 'use_totp' => false, 'gravatar' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $fail = true;
        $this->app->instance(\Pterodactyl\Repositories\Wings\DaemonServerRepository::class, new class($fail) extends \Pterodactyl\Repositories\Wings\DaemonServerRepository {
            public function __construct(public bool &$fail)
            {
            }

            public function setServer(\Pterodactyl\Models\Server $server): static
            {
                return $this;
            }

            public function delete(): void
            {
                if ($this->fail) {
                    throw new \Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException(new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('DELETE', '/')));
                }
            }
        });
        $controller = app(\Pterodactyl\Http\Controllers\Admin\ServersController::class);
        $request = function (string $url, string $method = 'POST') use ($admin) {
            $r = \Illuminate\Http\Request::create($url, $method, [], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $r->setUserResolver(fn () => \Pterodactyl\Models\User::find($admin));

            return $r;
        };
        $start = function () use ($controller, $request) {
            $response = $controller->delete($request('/admin/servers/view/1/delete'), \Pterodactyl\Models\Server::find($this->serverId));
            $this->assertSame(202, $response->getStatusCode());
            $this->app->terminate();

            return basename($response->getData(true)['status_url']);
        };

        $token = $start();
        $state = $controller->deleteStatus($request('/x', 'GET'), $token)->getData(true);
        $this->assertSame(['failed', 'node'], [$state['status'], $state['step']]);
        $this->assertStringContainsString('Noden svarede ikke', $state['error']);
        $this->assertNotNull(\Pterodactyl\Models\Server::find($this->serverId), 'Nothing is deleted when the node fails');

        $fail = false;
        $token = $start();
        $state = $controller->deleteStatus($request('/x', 'GET'), $token)->getData(true);
        $this->assertSame(['done', 100], [$state['status'], $state['percent']]);
        $this->assertNull(\Pterodactyl\Models\Server::find($this->serverId));

        // Another admin cannot read the progress.
        $other = $request('/x', 'GET');
        $other->setUserResolver(fn () => \Pterodactyl\Models\User::find($this->userId));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $controller->deleteStatus($other, $token);
    }

    public function test_backup_notifications(): void
    {
        $posts = [];
        \Illuminate\Support\Facades\Http::fake(function ($r) use (&$posts) {
            $posts[] = $r->data()['embeds'][0]['title'] ?? 'x';

            return \Illuminate\Support\Facades\Http::response('', 204);
        });
        $sent = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use (&$sent) {
            $sent[] = $e->message->getSubject();
        });
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config()->set('mail.default', 'array');
        if (!\Illuminate\Support\Facades\Schema::hasTable('backups')) {
            \Illuminate\Support\Facades\Schema::create('backups', function ($t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('server_id');
                $t->char('uuid', 36);
                $t->boolean('is_successful')->default(false);
                $t->string('upload_id')->nullable();
                $t->boolean('is_locked')->default(false);
                $t->string('name');
                $t->text('ignored_files');
                $t->string('disk');
                $t->string('checksum')->nullable();
                $t->unsignedBigInteger('bytes')->default(0);
                $t->timestamp('completed_at')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        $server = \Pterodactyl\Models\Server::find($this->serverId);
        app(\Pterodactyl\Services\Nodexa\Addons\ServerAlertService::class)->save($server, 'https://discord.com/api/webhooks/123456/abcdefghijklmnopqrstuvwxyz', ['backup_failed']);
        $make = fn (string $name) => \Pterodactyl\Models\Backup::query()->forceCreate([
            'server_id' => $this->serverId, 'uuid' => (string) Str::uuid(), 'name' => $name, 'ignored_files' => [], 'disk' => 'wings',
            'is_successful' => false, 'is_locked' => false, 'bytes' => 351000000, 'completed_at' => now(),
        ]);
        $notifier = app(\Pterodactyl\Services\Nodexa\Addons\BackupNotifier::class);
        $bell = fn () => DB::table('nodexa_notifications')->where('user_id', $this->userId)->pluck('title')->all();

        // An automatic backup that worked: no bell, no Discord (not picked).
        $notifier->completed($make('Nodexa: daglig backup'), true);
        $this->assertSame([], $bell());
        $this->assertCount(1, $posts);

        // A backup the customer started: bell + app push.
        $manual = $make('ZematicV1');
        $logId = DB::table('activity_logs')->insertGetId(['event' => 'server:backup.start', 'ip' => '127.0.0.1', 'actor_type' => 'user', 'actor_id' => $this->userId, 'properties' => '{}', 'timestamp' => now()]);
        DB::table('activity_log_subjects')->insert(['activity_log_id' => $logId, 'subject_type' => 'backup', 'subject_id' => $manual->id]);
        $notifier->completed($manual, true);
        $this->assertSame(['Backup færdig'], $bell());
        $this->assertStringContainsString('334,7 MB', DB::table('nodexa_notifications')->value('message'));

        // A failed backup: bell, e-mail to the owner and the Discord webhook.
        $notifier->completed($make('Nodexa: daglig backup'), false);
        $this->assertSame(['Backup færdig', 'Backup fejlede'], $bell());
        $this->assertSame(['Backup af Survival SMP fejlede'], $sent);
        $this->assertSame('Backup fejlede', end($posts));
    }

    public function test_node_ports_move_to_internal(): void
    {
        $net = \Pterodactyl\Services\Nodexa\InternalNetwork::class;
        $row = fn (int $id, string $ip, int $port, ?int $server = null) => DB::table('allocations')->insert(['id' => $id, 'node_id' => 1, 'ip' => $ip, 'ip_alias' => null, 'port' => $port, 'server_id' => $server, 'created_at' => now(), 'updated_at' => now()]);
        $row(11, '195.201.104.234', 2345, $this->serverId);
        $row(12, '195.201.104.234', 25565);
        $row(13, '195.201.104.235', 25565);
        $row(14, '10.0.0.5', 30000);

        try {
            $net::convertNode(1);
            $this->fail('Port 25565 on two IPs clashes');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('25565', $e->getMessage());
        }
        $this->assertSame('195.201.104.234', DB::table('allocations')->where('id', 11)->value('ip'), 'Nothing changes on a clash');

        DB::table('allocations')->where('id', 13)->delete();
        $result = $net::convertNode(1);
        $this->assertSame(2, $result['changed']);
        $this->assertSame(['Survival SMP'], $result['servers']);
        $a = DB::table('allocations')->where('id', 11)->first();
        $this->assertSame(['0.0.0.0', '195.201.104.234'], [$a->ip, $a->ip_alias]);
        $this->assertSame('10.0.0.5', DB::table('allocations')->where('id', 14)->value('ip'), 'Private IPs stay');
        $net::flush();
        $this->assertSame('172.18.0.1:2345', $net::addressFor($a, 1));
        $this->assertCount(0, $net::publicAllocations(1));
    }

    public function test_security_headers(): void
    {
        $middleware = new \Pterodactyl\Http\Middleware\SetSecurityHeaders();
        $plain = $middleware->handle(\Illuminate\Http\Request::create('http://panel.test/'), fn () => new \Illuminate\Http\Response('ok'));
        $this->assertSame("frame-ancestors 'none'; base-uri 'self'; object-src 'none'", $plain->headers->get('Content-Security-Policy'));
        $this->assertSame('strict-origin-when-cross-origin', $plain->headers->get('Referrer-Policy'));
        $this->assertNotNull($plain->headers->get('Permissions-Policy'));
        $this->assertNull($plain->headers->get('Strict-Transport-Security'), 'No HSTS over plain HTTP');

        $secure = $middleware->handle(\Illuminate\Http\Request::create('https://panel.test/'), fn () => new \Illuminate\Http\Response('ok'));
        $this->assertSame('max-age=31536000', $secure->headers->get('Strict-Transport-Security'));
        $this->assertStringEndsWith('upgrade-insecure-requests', $secure->headers->get('Content-Security-Policy'));

        // A response with its own policy (mail bodies in an iframe) keeps it.
        $own = $middleware->handle(\Illuminate\Http\Request::create('https://panel.test/'), fn () => new \Illuminate\Http\Response('ok', 200, ['Content-Security-Policy' => "frame-ancestors 'self'"]));
        $this->assertSame("frame-ancestors 'self'", $own->headers->get('Content-Security-Policy'));
    }

    public function test_login_locks_an_account_after_many_failures_from_any_ip(): void
    {
        $email = DB::table('users')->where('id', $this->userId)->value('email');
        DB::table('users')->where('id', $this->userId)->update(['password' => password_hash('Rigtig123!', PASSWORD_BCRYPT)]);
        $attempt = function (string $password, string $ip) use ($email) {
            $request = \Illuminate\Http\Request::create('/auth/login', 'POST', ['user' => $email, 'password' => $password], [], [], ['REMOTE_ADDR' => $ip]);
            $request->setLaravelSession($this->app['session.store']);
            $request->setRouteResolver(fn () => (new \Illuminate\Routing\Route('POST', 'auth/login', []))->name('auth.login'));
            try {
                app(\Pterodactyl\Http\Controllers\Auth\LoginController::class)->login($request);

                return 'ok';
            } catch (\Pterodactyl\Exceptions\DisplayException $e) {
                return $e->getMessage();
            }
        };
        for ($i = 0; $i < 10; $i++) {
            $attempt('forkert', '10.0.' . $i . '.1'); // a new IP every time
        }
        $this->assertStringContainsString('For mange forkerte forsøg på denne konto', $attempt('Rigtig123!', '10.9.9.9'));
        \Illuminate\Support\Facades\RateLimiter::clear(\Pterodactyl\Http\Controllers\Auth\LoginController::accountLockKey($email));
        $this->assertSame('ok', $attempt('Rigtig123!', '10.9.9.9'));
    }
}
