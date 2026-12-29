<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;

final class PlatformSafetyTest extends TestCase
{
    public function test_database_backup_is_mandatory_before_source_or_schema_changes(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2) . '/bin/nodexa-update');
        $backup = strpos($script, 'BACKUP_NAME="$(runuser');
        $verified = strpos($script, 'gzip -t -- "$BACKUP/$BACKUP_NAME"');
        $reset = strpos($script, 'git reset --hard "$TARGET"');
        $migration = strpos($script, 'php artisan migrate --force');
        foreach ([$backup, $verified, $reset, $migration] as $position) {
            $this->assertIsInt($position);
        }
        $this->assertTrue($backup < $verified && $verified < $reset && $reset < $migration);
        $this->assertStringContainsString('flock -n 9', $script);
        $this->assertStringContainsString('MIGRATIONS_STARTED=1', $script);
        $this->assertStringContainsString('RECOVERY REQUIRED: migrations may have modified the database', $script);
        $this->assertStringContainsString('/var/lib/nodexa-panel-recovery', $script);
    }

    public function test_node_installer_does_not_send_enrollment_code_as_an_argument_or_url(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2) . '/installers/enroll-node.sh');
        $this->assertStringContainsString('read -rsp', $script);
        $this->assertStringContainsString('curl --config -', $script);
        $this->assertStringContainsString("Existing node configuration found", $script);
        $this->assertStringContainsString("--proto '=https'", $script);
    }
}
