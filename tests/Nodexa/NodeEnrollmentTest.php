<?php

namespace Pterodactyl\Tests\Nodexa;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\Nodexa\NodeEnrollment;

final class NodeEnrollmentTest extends TestCase
{
    private string $directory;
    private NodeEnrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/nodexa-enrollment-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->enrollment = new NodeEnrollment(new Repository(new FileStore(new Filesystem(), $this->directory)));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        (new Filesystem())->deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_credential_is_bound_to_node_and_consumed_once(): void
    {
        $token = $this->enrollment->issue(19);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertFalse($this->enrollment->consume(19, 'invalid'));
        $this->assertFalse($this->enrollment->consume(20, $token));
        $this->assertTrue($this->enrollment->consume(19, $token));
        $this->assertFalse($this->enrollment->consume(19, $token));
    }

    public function test_credential_expires(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-29 12:00:00'));
        $token = $this->enrollment->issue(19);
        Carbon::setTestNow(Carbon::now()->addSeconds(NodeEnrollment::TTL_SECONDS + 1));
        $this->assertFalse($this->enrollment->consume(19, $token));
    }

    public function test_process_local_cache_cannot_issue_credentials(): void
    {
        $this->expectException(\RuntimeException::class);
        (new NodeEnrollment(new Repository(new ArrayStore())))->issue(19);
    }
}
