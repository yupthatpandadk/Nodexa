<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use RuntimeException;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\GetServerRequest;
use Pterodactyl\Services\Nodexa\Addons\FiveMService;
use Pterodactyl\Services\Nodexa\Addons\AddonRegistry;
use Pterodactyl\Services\Nodexa\Addons\SubdomainService;
use Pterodactyl\Services\Nodexa\Addons\GamePluginService;
use Pterodactyl\Services\Nodexa\Addons\ServerVersionService;
use Pterodactyl\Services\Nodexa\Addons\RestartScheduleService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Server panel endpoints for the Addon Manager addons. Each one checks that
 * the addon is on for the server and that the user has the right permission.
 * Errors meant for the customer come back as 422 with a Danish message.
 */
class NodexaAddonController extends ClientApiController
{
    private function guard(GetServerRequest $request, Server $server, string $addon, string|array $permissions): void
    {
        AddonRegistry::assertEnabled($server, $addon);
        foreach ((array) $permissions as $permission) {
            if (!$request->user()->can($permission, $server)) {
                throw new AccessDeniedHttpException('Du har ikke adgang til dette på serveren.');
            }
        }
    }

    private function run(callable $fn): JsonResponse
    {
        try {
            return new JsonResponse($fn());
        } catch (RuntimeException $e) {
            return new JsonResponse(['errors' => [['code' => 'NodexaAddonError', 'status' => '422', 'detail' => $e->getMessage()]]], 422);
        } catch (\Illuminate\Http\Client\HttpClientException|\Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException $e) {
            report($e);

            return new JsonResponse(['errors' => [['code' => 'NodexaAddonError', 'status' => '422', 'detail' => $e instanceof \Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException ? 'Noden svarede ikke. Prøv igen om lidt.' : 'En ekstern tjeneste svarede ikke. Prøv igen om lidt.']]], 422);
        }
    }

    private function log(string $event, array $props = []): void
    {
        Activity::event('server:nodexa.' . $event)->property($props)->log();
    }

    // ------------------------------------------------------------ subdomains

    public function subdomains(GetServerRequest $request, Server $server, SubdomainService $service): JsonResponse
    {
        $this->guard($request, $server, 'subdomains', Permission::ACTION_ALLOCATION_READ);

        return $this->run(fn () => $service->overview($server));
    }

    public function createSubdomain(GetServerRequest $request, Server $server, SubdomainService $service): JsonResponse
    {
        $this->guard($request, $server, 'subdomains', Permission::ACTION_ALLOCATION_UPDATE);
        $data = $request->validate(['name' => 'required|string|max:63', 'domain' => 'required|string|max:190']);

        return $this->run(function () use ($service, $server, $data) {
            $row = $service->create($server, $data['name'], $data['domain']);
            $this->log('subdomain.create', ['address' => $row->name . '.' . $row->domain]);

            return $service->overview($server);
        });
    }

    public function addCustomDomain(GetServerRequest $request, Server $server, SubdomainService $service): JsonResponse
    {
        $this->guard($request, $server, 'subdomains', Permission::ACTION_ALLOCATION_UPDATE);
        $data = $request->validate(['host' => 'required|string|max:190']);

        return $this->run(function () use ($service, $server, $data) {
            $row = $service->addCustom($server, $data['host']);
            $this->log('subdomain.custom', ['host' => $row->name]);

            return $service->overview($server);
        });
    }

    public function verifyCustomDomain(GetServerRequest $request, Server $server, int $subdomain, SubdomainService $service): JsonResponse
    {
        $this->guard($request, $server, 'subdomains', Permission::ACTION_ALLOCATION_READ);

        return $this->run(fn () => ['problem' => $service->verify($server, $subdomain)] + $service->overview($server));
    }

    public function deleteSubdomain(GetServerRequest $request, Server $server, int $subdomain, SubdomainService $service): JsonResponse
    {
        $this->guard($request, $server, 'subdomains', Permission::ACTION_ALLOCATION_UPDATE);

        return $this->run(function () use ($service, $server, $subdomain) {
            $service->delete($server, $subdomain);
            $this->log('subdomain.delete', ['id' => $subdomain]);

            return $service->overview($server);
        });
    }

    // ------------------------------------------------------------ versions

    public function versions(GetServerRequest $request, Server $server, ServerVersionService $service): JsonResponse
    {
        $this->guard($request, $server, 'version-switcher', Permission::ACTION_FILE_READ);
        $type = (string) $request->query('type', '');

        return $this->run(fn () => $type !== '' ? ['versions' => $service->versions($type)] : $service->overview($server));
    }

    public function installVersion(GetServerRequest $request, Server $server, ServerVersionService $service): JsonResponse
    {
        $this->guard($request, $server, 'version-switcher', [Permission::ACTION_FILE_CREATE, Permission::ACTION_STARTUP_UPDATE]);
        $data = $request->validate(['type' => 'required|string|max:20', 'version' => 'nullable|string|max:40']);

        return $this->run(function () use ($service, $server, $data) {
            $message = $service->install($server, $data['type'], $data['version'] ?? null);
            $this->log('version.install', $data);

            return ['message' => $message];
        });
    }

    // ------------------------------------------------------------ restarts

    public function restart(GetServerRequest $request, Server $server, RestartScheduleService $service): JsonResponse
    {
        $this->guard($request, $server, 'scheduled-restarts', Permission::ACTION_SCHEDULE_READ);

        return new JsonResponse(['restart' => $service->get($server), 'warnings' => RestartScheduleService::WARNINGS, 'default_message' => RestartScheduleService::DEFAULT_MESSAGE]);
    }

    public function saveRestart(GetServerRequest $request, Server $server, RestartScheduleService $service): JsonResponse
    {
        $this->guard($request, $server, 'scheduled-restarts', [Permission::ACTION_SCHEDULE_CREATE, Permission::ACTION_SCHEDULE_UPDATE]);
        $data = $request->validate([
            'time' => 'required|string|size:5',
            'warnings' => 'nullable|array',
            'warnings.*' => 'integer',
            'command' => 'nullable|string|max:40',
            'message' => 'nullable|string|max:200',
            'active' => 'nullable|boolean',
        ]);

        return $this->run(function () use ($service, $server, $data, $request) {
            $result = $service->save($server, $data['time'], $data['warnings'] ?? [], (string) ($data['command'] ?? ''), (string) ($data['message'] ?? ''), $request->boolean('active', true));
            $this->log('restart.save', ['time' => $data['time']]);

            return ['restart' => $result];
        });
    }

    public function deleteRestart(GetServerRequest $request, Server $server, RestartScheduleService $service): JsonResponse
    {
        $this->guard($request, $server, 'scheduled-restarts', Permission::ACTION_SCHEDULE_DELETE);
        $service->delete($server);
        $this->log('restart.delete');

        return new JsonResponse(['restart' => null]);
    }

    // ------------------------------------------------------------ FiveM

    public function fivemResources(GetServerRequest $request, Server $server, FiveMService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-resource-manager', [Permission::ACTION_FILE_READ, Permission::ACTION_FILE_READ_CONTENT]);

        return $this->run(fn () => $service->resources($server));
    }

    public function fivemRelease(GetServerRequest $request, Server $server, FiveMService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-resource-manager', Permission::ACTION_FILE_READ);
        $request->validate(['repo' => 'required|string|max:200']);

        return $this->run(fn () => $service->release((string) $request->query('repo')));
    }

    public function fivemInstall(GetServerRequest $request, Server $server, FiveMService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-resource-manager', [Permission::ACTION_FILE_CREATE, Permission::ACTION_FILE_UPDATE]);
        $data = $request->validate(['repo' => 'required|string|max:200', 'name' => 'nullable|string|max:100', 'ensure' => 'nullable|boolean']);

        return $this->run(function () use ($service, $server, $data, $request) {
            $result = $service->install($server, $data['repo'], $data['name'] ?? null, $request->boolean('ensure', true));
            $this->log('fivem.install', $result + ['repo' => $data['repo']]);

            return $result + $service->resources($server);
        });
    }

    public function fivemToggle(GetServerRequest $request, Server $server, FiveMService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-resource-manager', Permission::ACTION_FILE_UPDATE);
        $data = $request->validate(['name' => 'required|string|max:100', 'enabled' => 'required|boolean']);

        return $this->run(function () use ($service, $server, $data) {
            $service->setEnabled($server, $data['name'], (bool) $data['enabled']);
            $this->log('fivem.toggle', $data);

            return $service->resources($server);
        });
    }

    public function fivemRemove(GetServerRequest $request, Server $server, FiveMService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-resource-manager', [Permission::ACTION_FILE_DELETE, Permission::ACTION_FILE_UPDATE]);
        $data = $request->validate(['name' => 'required|string|max:100']);

        return $this->run(function () use ($service, $server, $data) {
            $service->remove($server, $data['name']);
            $this->log('fivem.remove', $data);

            return $service->resources($server);
        });
    }

    public function fivemConfig(GetServerRequest $request, Server $server, FiveMService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-server-cfg', Permission::ACTION_FILE_READ_CONTENT);

        return $this->run(fn () => $service->config($server));
    }

    public function saveFivemConfig(GetServerRequest $request, Server $server, FiveMService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-server-cfg', Permission::ACTION_FILE_UPDATE);
        $data = $request->validate(['values' => 'required|array', 'values.*' => 'nullable|string|max:300']);

        return $this->run(function () use ($service, $server, $data) {
            $result = $service->saveConfig($server, $data['values']);
            $this->log('fivem.config', ['keys' => array_keys($data['values'])]);

            return $result;
        });
    }

    // ------------------------------------------------------------ Rust plugins

    public function rustPlugins(GetServerRequest $request, Server $server, GamePluginService $service): JsonResponse
    {
        $this->guard($request, $server, 'rust-plugin-manager', Permission::ACTION_FILE_READ);

        return $this->run(fn () => $request->has('query') || $request->has('page')
            ? $service->searchUmod((string) $request->query('query', ''), (int) $request->query('page', 1))
            : $service->installedRust($server));
    }

    public function installRustPlugin(GetServerRequest $request, Server $server, GamePluginService $service): JsonResponse
    {
        $this->guard($request, $server, 'rust-plugin-manager', Permission::ACTION_FILE_CREATE);
        $data = $request->validate(['name' => 'required|string|max:80']);

        return $this->run(function () use ($service, $server, $data) {
            $message = $service->installRust($server, $data['name']);
            $this->log('rust.install', $data);

            return ['message' => $message] + $service->installedRust($server);
        });
    }

    public function removeRustPlugin(GetServerRequest $request, Server $server, GamePluginService $service): JsonResponse
    {
        $this->guard($request, $server, 'rust-plugin-manager', Permission::ACTION_FILE_DELETE);
        $data = $request->validate(['name' => 'required|string|max:80']);

        return $this->run(function () use ($service, $server, $data) {
            $service->removeRust($server, $data['name']);
            $this->log('rust.remove', $data);

            return $service->installedRust($server);
        });
    }

    // ------------------------------------------------------------ Geyser

    public function geyser(GetServerRequest $request, Server $server, GamePluginService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-geyser', Permission::ACTION_FILE_READ);

        return $this->run(fn () => $service->geyserStatus($server));
    }

    public function installGeyser(GetServerRequest $request, Server $server, GamePluginService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-geyser', Permission::ACTION_FILE_CREATE);
        $data = $request->validate(['platform' => 'required|string|max:20', 'floodgate' => 'nullable|boolean']);

        return $this->run(function () use ($service, $server, $data, $request) {
            $message = $service->installGeyser($server, $data['platform'], $request->boolean('floodgate', true));
            $this->log('geyser.install', $data);

            return ['message' => $message] + $service->geyserStatus($server);
        });
    }

    public function configureGeyser(GetServerRequest $request, Server $server, GamePluginService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-geyser', Permission::ACTION_FILE_UPDATE);
        $data = $request->validate(['platform' => 'required|string|max:20']);

        return $this->run(function () use ($service, $server, $data) {
            $message = $service->configureGeyser($server, $data['platform']);
            $this->log('geyser.configure', $data);

            return ['message' => $message];
        });
    }
}
