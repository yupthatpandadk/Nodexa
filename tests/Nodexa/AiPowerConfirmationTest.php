<?php

namespace Pterodactyl\Tests\Nodexa;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Facade;
use Mockery;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\Nodexa\Ai\AiAssistant;
use Pterodactyl\Services\Nodexa\Ai\AiServerTools;
use Pterodactyl\Services\Nodexa\Ai\AiSettings;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AiPowerConfirmationTest extends TestCase
{
    private function fixture(): array
    {
        $settings = Mockery::mock(AiSettings::class);
        $settings->shouldReceive('powerEnabled')->andReturn(true);
        $power = Mockery::mock(DaemonPowerRepository::class);
        $service = Mockery::mock(AiServerTools::class, [
            $settings, Mockery::mock(AiAssistant::class),
            Mockery::mock(DaemonFileRepository::class), $power,
            Mockery::mock(DaemonServerRepository::class),
        ])->makePartial();
        $user = (new User())->forceFill(['id' => 7]);
        $server = (new Server())->forceFill(['uuid' => 'abc', 'name' => 'Test server']);

        return [$service, $power, $user, $server];
    }

    public function testProposalCannotExecuteAndConfirmationIsBoundAndSingleUse(): void
    {
        $previousContainer = Container::getInstance();
        $previousFacadeApp = Facade::getFacadeApplication();
        $app = new Application(dirname(__DIR__, 2));
        $app->instance('validator', $previousContainer->make(\Illuminate\Contracts\Validation\Factory::class));
        Facade::setFacadeApplication($app);
        Cache::swap(new Repository(new ArrayStore()));

        try {
            [$service, $power, $user, $server] = $this->fixture();
            $service->shouldReceive('server')->with($user, 'abc', Permission::ACTION_CONTROL_RESTART)->twice()->andReturn($server);
            $power->shouldReceive('setServer')->with($server)->once()->andReturnSelf();
            $power->shouldReceive('send')->with('restart')->once()->andReturn(Mockery::mock(ResponseInterface::class));

            $proposal = $service->propose($user, 'session-a', 'abc', 'restart');
            foreach ([['session-b', 'abc'], ['session-a', 'other']] as [$session, $uuid]) {
                try {
                    $service->confirm($user, $session, $uuid, $proposal['token']);
                    self::fail('Mismatched confirmation executed');
                } catch (HttpException $e) {
                    self::assertSame(403, $e->getStatusCode());
                }
            }

            self::assertSame(['action' => 'restart', 'uuid' => 'abc'], $service->confirm($user, 'session-a', 'abc', $proposal['token']));
            try {
                $service->confirm($user, 'session-a', 'abc', $proposal['token']);
                self::fail('Replay executed');
            } catch (HttpException $e) {
                self::assertSame(403, $e->getStatusCode());
            }
        } finally {
            Cache::clearResolvedInstance('cache');
            Facade::setFacadeApplication($previousFacadeApp);
            Container::setInstance($previousContainer);
            Mockery::close();
        }
    }
}
