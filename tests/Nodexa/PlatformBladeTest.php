<?php

namespace Pterodactyl\Tests\Nodexa;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class PlatformBladeTest extends TestCase
{
    public function test_workspace_and_node_enrollment_templates_compile(): void
    {
        $compiler = new BladeCompiler(new Filesystem(), sys_get_temp_dir());
        foreach ([
            'store/client/platform.blade.php',
            'admin/platform.blade.php',
            'partials/platform-modules.blade.php',
            'store/client/partials/topnav.blade.php',
            'admin/nodes/view/configuration.blade.php',
        ] as $path) {
            $compiled = $compiler->compileString(file_get_contents(dirname(__DIR__, 2) . '/resources/views/' . $path));
            $temp = tempnam(sys_get_temp_dir(), 'nodexa-platform-view-');
            $this->assertNotFalse($temp);
            try {
                file_put_contents($temp, $compiled);
                $lint = new Process([PHP_BINARY, '-l', $temp]);
                $lint->run();
                $this->assertTrue($lint->isSuccessful(), $path . ': ' . $lint->getOutput() . $lint->getErrorOutput());
            } finally {
                unlink($temp);
            }
        }
    }
}
