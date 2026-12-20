<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;

/**
 * Nodexa runs independently of upstream Pterodactyl services: no telemetry,
 * its own version line and release manifest, and the MIT notices kept.
 */
class IndependenceTest extends TestCase
{
    private function root(string $path = ''): string
    {
        return dirname(__DIR__, 2) . ($path !== '' ? '/' . $path : '');
    }

    private function source(string $path): string
    {
        return (string) file_get_contents($this->root($path));
    }

    /** @return iterable<string> */
    private function phpFiles(string $dir): iterable
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root($dir), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }

    public function testNoTelemetryOrUpstreamServicesAreContacted(): void
    {
        foreach (['app', 'config', 'routes'] as $dir) {
            foreach ($this->phpFiles($dir) as $file) {
                $src = (string) file_get_contents($file);
                $this->assertStringNotContainsString('telemetry.pterodactyl.io', $src, $file);
                $this->assertStringNotContainsString('cdn.pterodactyl.io', $src, $file);
                $this->assertStringNotContainsString('github.com/pterodactyl/panel/releases', $src, $file);
                $this->assertStringNotContainsString('TelemetryCollectionService', $src, $file);
            }
        }
        $this->assertFileDoesNotExist($this->root('app/Services/Telemetry/TelemetryCollectionService.php'));
    }

    public function testVersionComesFromNodexaVersionFile(): void
    {
        $version = trim($this->source('NODEXA_VERSION'));
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
        $this->assertStringContainsString("/NODEXA_VERSION'", $this->source('config/app.php'));
        $this->assertStringNotContainsString("'version' => '1.15.1'", $this->source('config/app.php'));
    }

    public function testReleaseManifestAndChangelogMatchTheVersion(): void
    {
        $version = trim($this->source('NODEXA_VERSION'));
        $manifest = json_decode($this->source('release.json'), true);
        $changelog = json_decode($this->source('NODEXA_CHANGELOG.json'), true);

        $this->assertSame($version, $manifest['panel'] ?? null, 'Run bin/nodexa-release to refresh release.json.');
        $this->assertSame($version, $changelog['latest'] ?? null);
        $this->assertSame($version, $changelog['releases'][0]['version'] ?? null);
        $this->assertNotEmpty($changelog['releases'][0]['changes'] ?? []);

        $engine = is_file($this->root('engine/VERSION')) ? trim($this->source('engine/VERSION')) : null;
        $this->assertSame($engine, $manifest['engine'] ?? null);
    }

    public function testUpgradeCommandUsesTheNodexaUpdater(): void
    {
        $src = $this->source('app/Console/Commands/UpgradeCommand.php');
        $this->assertStringContainsString("base_path('bin/nodexa-update')", $src);
        $this->assertStringNotContainsString('panel.tar.gz', $src);
    }

    public function testMitNoticesArePreserved(): void
    {
        $license = $this->source('LICENSE.md');
        $this->assertStringContainsString('Copyright © Dane Everitt <dane@daneeveritt.com> and contributors', $license);
        $this->assertStringContainsString('The above copyright notice and this permission notice shall be included in all', $license);
        $this->assertStringContainsString('Pterodactyl Panel', $this->source('NOTICE.md'));
    }

    public function testCommandsAreNodexaWithUpstreamAliases(): void
    {
        $found = 0;
        foreach ($this->phpFiles('app/Console/Commands') as $file) {
            $src = (string) file_get_contents($file);
            if (str_contains($file, '/Commands/Nodexa/')) {
                continue; // Nodexa's own commands never had a p: name.
            }
            $this->assertDoesNotMatchRegularExpression('/protected \\$signature = \'p:/', $src, $file);
            if (preg_match('/protected \\$signature = \'nodexa:([a-z:-]+)/', $src, $m) && $m[1] !== 'upgrade') {
                $this->assertStringContainsString('protected $aliases = [\'p:' . $m[1] . '\'];', $src, $file);
                ++$found;
            }
        }
        $this->assertGreaterThanOrEqual(17, $found);
    }

    public function testCustomersSeeNodexaNotPterodactyl(): void
    {
        $this->assertStringContainsString('container@nodexa~', $this->source('resources/scripts/components/server/console/Console.tsx'));
        $this->assertStringContainsString("env('APP_NAME', 'Nodexa')", $this->source('config/app.php'));
        $this->assertStringContainsString("env('MAIL_FROM_NAME', 'Nodexa')", $this->source('config/mail.php'));
    }

    public function testInstallerMenuOnlyOffersScriptsThatExist(): void
    {
        preg_match_all('/run_remote ([a-z_]+\.sh)/', $this->source('install.sh'), $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $script) {
            $this->assertFileExists($this->root('installers/' . $script), "install.sh offers missing installers/$script");
        }
        $this->assertStringContainsString('migrate.sh', $this->source('install.sh'));
    }

    public function testFreshInstallNeedsNothingFromPterodactyl(): void
    {
        $panel = $this->source('installers/panel.sh');
        $this->assertStringContainsString('yupthatpandadk/Nodexa', $panel);
        $this->assertDoesNotMatchRegularExpression('#github\.com/pterodactyl/|pterodactyl\.io#', $panel);
        $this->assertStringContainsString('nodexa:user:make', $panel);

        $migrate = $this->source('installers/migrate.sh');
        $this->assertStringContainsString('mysqldump', $migrate, 'Migration must back up the database first.');
        $this->assertStringContainsString('--rollback', $migrate);
    }

    public function testNodexaEngineIsAnIndependentWingsCompatibleFork(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', trim($this->source('engine/VERSION')));
        $this->assertStringContainsString('module github.com/yupthatpandadk/Nodexa/engine', $this->source('engine/go.mod'));
        $this->assertStringContainsString('var Version = "nodexa-develop"', $this->source('engine/system/const.go'));
        $this->assertStringContainsString('system.Version=nodexa-$(VERSION)', $this->source('engine/Makefile'));

        // MIT notice of the upstream Wings authors is kept.
        $license = $this->source('engine/LICENSE');
        $this->assertStringContainsString('Dane Everitt', $license);
        $this->assertStringContainsString('Permission is hereby granted, free of charge', $license);

        // No upstream service is contacted by default.
        $this->assertStringContainsString('DefaultHastebinUrl = ""', $this->source('engine/cmd/diagnostics.go'));

        // Existing Wings nodes and servers keep working.
        $config = $this->source('engine/config/config.go');
        $this->assertStringContainsString('LegacyLocation = "/etc/pterodactyl/config.yml"', $config);
        $this->assertStringContainsString('default:"/var/lib/pterodactyl/volumes"', $config);
        $this->assertStringContainsString('labels["Service"] = "Pterodactyl"', $this->source('engine/environment/docker/container.go'));
        $this->assertStringContainsString('Requires=docker.service', $this->source('installers/wings.sh'));
    }

    public function testFrontendRunsOnReact18(): void
    {
        $package = json_decode($this->source('package.json'), true);
        $this->assertMatchesRegularExpression('/^\^18\./', $package['dependencies']['react']);
        $this->assertMatchesRegularExpression('/^\^18\./', $package['dependencies']['react-dom']);
        $this->assertArrayNotHasKey('react-hot-loader', $package['dependencies']);

        $entry = $this->source('resources/scripts/index.tsx');
        $this->assertStringContainsString("from 'react-dom/client'", $entry);
        $this->assertStringContainsString('createRoot(', $entry);
        $this->assertStringNotContainsString('ReactDOM.render', $entry);
    }

    public function testEngineIsBuiltFromItsReleasedVersion(): void
    {
        $installer = $this->source('installers/wings.sh');
        $this->assertStringContainsString('log -1 --format=%H FETCH_HEAD -- engine/VERSION', $installer);
        $this->assertStringContainsString('/usr/local/sbin/nodexa-engine-update', $installer);
        $this->assertStringContainsString('Bump engine/VERSION', $this->source('bin/nodexa-release'));
    }

    public function testEngineCanBeUpdatedFromThePanel(): void
    {
        $router = $this->source('engine/router/router.go');
        $this->assertStringContainsString('protected.POST("/api/nodexa/update", postEngineUpdate)', $router);
        $this->assertStringContainsString("'/api/nodexa/update'", $this->source('app/Repositories/Wings/DaemonConfigurationRepository.php'));
        $this->assertStringContainsString("EngineUpdateController::class, 'store'", $this->source('routes/admin.php'));
        $this->assertStringContainsString('id="nx-engine-update"', $this->source('resources/views/admin/nodes/view/index.blade.php'));
    }

    public function testNoBrokenUpstreamLeftovers(): void
    {
        $this->assertFileExists($this->root('.env.example'));
        $this->assertFileDoesNotExist($this->root('Dockerfile'));
        $this->assertFileDoesNotExist($this->root('docker-compose.example.yml'));
        $this->assertSame('nodexa-panel', json_decode($this->source('package.json'), true)['name']);
    }

    public function testCustomerPagesUseTheV3DesignInDanish(): void
    {
        foreach (glob($this->root('resources/scripts/components/auth/*Container.tsx')) as $file) {
            $src = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/<Field\s+light/', $src, $file);
            $this->assertDoesNotMatchRegularExpression("/'(Return to Login|Continue|Reset Password|Send Email)'|>\\s*(Login|Continue)\\s*</", $src, $file);
        }
        foreach (['dashboard/AccountApiContainer.tsx', 'dashboard/ssh/AccountSSHContainer.tsx', 'dashboard/activity/ActivityLogContainer.tsx', 'server/schedules/ScheduleEditContainer.tsx'] as $page) {
            $this->assertStringContainsString("from '@/components/server/v3ui'", $this->source('resources/scripts/components/' . $page), $page);
        }
        $this->assertStringContainsString('Annuller', $this->source('resources/scripts/components/elements/ConfirmationModal.tsx'));
    }

    public function testClientAreaUsesTheSharedWhmcsLayout(): void
    {
        foreach (glob($this->root('resources/views/store/client/{*,tickets/*,services/*}.blade.php'), GLOB_BRACE) as $file) {
            $src = (string) file_get_contents($file);
            if (!str_contains($src, '@extends(')) {
                continue; // partials
            }
            $name = basename(dirname($file)) . '/' . basename($file);
            if ($name === 'client/layout.blade.php') {
                $this->assertStringContainsString("@extends('store.layout')", $src);
                continue;
            }
            $this->assertStringContainsString("@extends('store.client.layout')", $src, $name);
            $this->assertStringContainsString("@section('client_content')", $src, $name);
        }
        $routes = $this->source('routes/storefront.php');
        $this->assertStringContainsString("name('store.client.services')", $routes);
        $this->assertStringContainsString("name('store.client.services.show')", $routes);
    }

    public function testCustomersCanPayInvoicesOnlineAndAllPathsShareOnePaymentService(): void
    {
        $routes = $this->source('routes/storefront.php');
        foreach (['store.client.invoices', 'store.client.invoices.show', 'store.client.invoices.pdf', 'store.client.invoices.pay.wallet', 'store.client.invoices.pay.card', 'store.client.invoices.stripe.success'] as $name) {
            $this->assertStringContainsString("name('" . $name . "')", $routes, $name);
        }
        // Admin, Wallet and Stripe all mark invoices paid the same way.
        $this->assertStringContainsString('InvoicePaymentService $payments', $this->source('app/Http/Controllers/Admin/OperationsController.php'));
        $this->assertStringContainsString('$this->invoicePayments->markPaid(', $this->source('app/Services/Nodexa/StripePaymentService.php'));
        $this->assertStringContainsString('$this->payments->markPaid(', $this->source('app/Services/Nodexa/InvoiceCheckoutService.php'));
        // Cart-checkout invoices are paid from the order page.
        $this->assertStringContainsString('Betal den fra ordresiden', $this->source('app/Services/Nodexa/InvoiceCheckoutService.php'));
    }

    public function testClientAreaExtrasAreWiredUp(): void
    {
        $routes = $this->source('routes/storefront.php');
        foreach (['store.client.announcements', 'store.client.emails', 'store.client.emails.body', 'store.client.contacts', 'store.client.quotes', 'store.client.quotes.accept', 'store.client.quotes.decline', 'store.client.quotes.pdf'] as $name) {
            $this->assertStringContainsString("name('" . $name . "')", $routes, $name);
        }
        $admin = $this->source('routes/admin.php');
        $this->assertStringContainsString("name('admin.announcements')", $admin);
        $this->assertStringContainsString("name('admin.quotes')", $admin);
        // Delegated admins are checked against a permission for both areas.
        $permissions = $this->source('app/Http/Middleware/AdminPermission.php');
        $this->assertStringContainsString("'announcements' => 'announcements'", $permissions);
        $this->assertStringContainsString("'quotes' => 'store'", $permissions);
        // Email history and contact copies hook into every outgoing mail.
        $this->assertStringContainsString('CustomerMailListener::class', $this->source('app/Providers/EventServiceProvider.php'));
        // Mails with passwords are tagged sensitive: hidden and never copied.
        $this->assertStringContainsString('CustomerMail::tag($message, \'services\', true)', $this->source('app/Services/Nodexa/VpsDeliveryMailService.php'));
        // The mail body is shown sandboxed, without scripts.
        $this->assertStringContainsString("default-src 'none'", $this->source('app/Http/Controllers/ClientExtrasController.php'));
    }

    public function testQuotesCanTargetAServerTheCustomerOwns(): void
    {
        $service = $this->source('app/Services/Nodexa/QuoteService.php');
        $this->assertStringContainsString("Serveren tilhører ikke den valgte kunde.", $service);
        $this->assertStringContainsString("'emails.nodexa-billing'", $this->source('app/Services/Nodexa/InvoiceMailService.php'));
        // Long attachment names must not widen the ticket page on phones.
        $this->assertStringContainsString('.ticketAttachment', $this->source('resources/views/store/client/tickets/styles.blade.php'));
    }

    public function testQuoteLinesHaveBillingCyclesAndProducts(): void
    {
        $service = $this->source('app/Services/Nodexa/QuoteService.php');
        foreach (['one_time', 'monthly', 'quarterly', 'semiannually', 'annually', 'biennially'] as $cycle) {
            $this->assertStringContainsString("'" . $cycle . "' =>", $service);
        }
        $this->assertStringContainsString("nodexa_store_products", $service);
        $this->assertStringContainsString("nodexa_flax_products", $service);
    }

    public function testPaidUpgradeQuotesUpdateTheSubscriptionOnce(): void
    {
        $this->assertStringContainsString('applyPaidInvoice($invoiceId)', $this->source('app/Services/Nodexa/InvoicePaymentService.php'));
        $service = $this->source('app/Services/Nodexa/QuoteService.php');
        $this->assertStringContainsString("whereNull('applied_at')->lockForUpdate()", $service);
        $this->assertStringContainsString('$remaining / $periodDays', $service);
    }

    public function testInvoicesShowVatAndFreezeItWhenPaid(): void
    {
        $this->assertStringContainsString("'vat_amount' => \$vat['vat'] ?? null", $this->source('app/Services/Nodexa/InvoicePaymentService.php'));
        $this->assertStringContainsString('Heraf moms', $this->source('resources/views/store/client/invoices/show.blade.php'));
        $this->assertStringContainsString("'invoice-settings' => 'store'", $this->source('app/Http/Middleware/AdminPermission.php'));
    }

    public function testPlatformMailsUseTheNewTemplateSafely(): void
    {
        $this->assertStringContainsString("CustomerMail::tag(\$message, 'security', true)", $this->source('app/Notifications/AccountCreated.php'));
        $this->assertStringContainsString('Skriv dit svar over denne linje', $this->source('app/Services/Support/TicketMailImporter.php'));
        $this->assertStringContainsString('MailBody::blocks', $this->source('resources/views/emails/nodexa-message.blade.php'));
        $this->assertStringContainsString("name('admin.users.emails')", $this->source('routes/admin.php'));
    }

    public function testCustomersCanUpgradeToABiggerPackage(): void
    {
        $this->assertStringContainsString("name('store.client.services.upgrade')", $this->source('routes/storefront.php'));
        $service = $this->source('app/Services/Nodexa/SelfUpgradeService.php');
        $this->assertStringContainsString("'price_monthly', '>', \$current->price_monthly", $service);
        $this->assertStringContainsString('$this->quotes->accept($quoteId, $userId)', $service);
    }
}
