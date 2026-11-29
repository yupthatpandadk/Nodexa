<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Nodexa\PublicWebhookTransport;
use RuntimeException;

final class PublicWebhookTransportTest extends TestCase
{
    public function test_non_public_ipv4_addresses_are_rejected(): void
    {
        foreach (['0.0.0.0', '10.1.2.3', '127.0.0.1', '169.254.169.254', '172.16.1.1', '192.168.1.1', '100.64.0.1', '198.18.0.1', '224.0.0.1', '::1'] as $ip) {
            self::assertFalse(PublicWebhookTransport::isPublicIpv4($ip), $ip);
        }
        self::assertTrue(PublicWebhookTransport::isPublicIpv4('8.8.8.8'));
    }

    public function test_non_https_urls_are_rejected_before_dns(): void
    {
        $this->expectException(RuntimeException::class);
        (new PublicWebhookTransport())->resolve('http://example.com/');
    }

    public function test_nonstandard_ports_are_rejected_before_dns(): void
    {
        $this->expectException(RuntimeException::class);
        (new PublicWebhookTransport())->resolve('https://example.com:8443/');
    }

    public function test_credentials_in_url_are_rejected_before_dns(): void
    {
        $this->expectException(RuntimeException::class);
        (new PublicWebhookTransport())->resolve('https://user:password@example.com/');
    }
}
