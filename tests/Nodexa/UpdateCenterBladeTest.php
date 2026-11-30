<?php

namespace Pterodactyl\Tests\Nodexa;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class UpdateCenterBladeTest extends TestCase
{
    public function test_update_center_template_compiles_to_valid_php(): void
    {
        $file = dirname(__DIR__, 2) . '/resources/views/admin/updates/index.blade.php';
        $compiler = new BladeCompiler(new Filesystem(), sys_get_temp_dir());
        $compiled = $compiler->compileString(file_get_contents($file));
        $temp = tempnam(sys_get_temp_dir(), 'nodexa-update-view-');
        self::assertNotFalse($temp);
        try {
            file_put_contents($temp, $compiled);
            $process = new Process([PHP_BINARY, '-l', $temp]);
            $process->run();
            self::assertTrue($process->isSuccessful(), $process->getOutput() . $process->getErrorOutput());
            self::assertStringNotContainsString('@endphp', $compiled);
            self::assertStringContainsString('nodexa-update-progress', $compiled);
        } finally {
            unlink($temp);
        }
    }
}
