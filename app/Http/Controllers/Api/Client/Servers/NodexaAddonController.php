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
use Pterodactyl\Services\Nodexa\Addons\ModpackService;
use Pterodactyl\Services\Nodexa\Addons\ScriptStoreService;
use Pterodactyl\Services\Nodexa\Addons\ServerAlertService;
use Pterodactyl\Services\Nodexa\Addons\FiveMDatabaseService;
use Pterodactyl\Services\Nodexa\Addons\MinecraftPropertiesService;
use Pterodactyl\Services\Nodexa\Addons\RustWipeService;
use Pterodactyl\Services\Nodexa\Addons\FiveMArtifactService;
use Pterodactyl\Services\Nodexa\Addons\MapVoiceService;
use Pterodactyl\Services\Nodexa\Addons\LogShareService;
use Pterodactyl\Services\Nodexa\Addons\DailyBackupService;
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

    // ------------------------------------------------------------ modpacks

    public function modpack(GetServerRequest $request, Server $server, ModpackService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-modpacks', Permission::ACTION_FILE_READ);

        return $this->run(fn () => ['install' => $service->status($server)]);
    }

    public function searchModpacks(GetServerRequest $request, Server $server, ModpackService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-modpacks', Permission::ACTION_FILE_READ);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:0|max:50']);

        return $this->run(fn () => $service->search(trim((string) ($data['q'] ?? '')), (int) ($data['page'] ?? 0)));
    }

    public function modpackVersions(GetServerRequest $request, Server $server, string $project, ModpackService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-modpacks', Permission::ACTION_FILE_READ);

        return $this->run(fn () => ['versions' => $service->versions($project)]);
    }

    public function installModpack(GetServerRequest $request, Server $server, ModpackService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-modpacks', [Permission::ACTION_FILE_CREATE, Permission::ACTION_FILE_DELETE, Permission::ACTION_STARTUP_UPDATE]);
        $data = $request->validate(['version' => 'required|string|max:20|regex:/^[A-Za-z0-9]+$/', 'clean' => 'nullable|boolean']);

        return $this->run(function () use ($service, $server, $data, $request) {
            $row = $service->start($server, $data['version'], $request->boolean('clean'));
            $this->log('modpack.install', ['project' => $row->project, 'version' => $row->version_name]);

            return ['install' => $row];
        });
    }

    // ------------------------------------------------------------ script store

    public function scripts(GetServerRequest $request, Server $server, ScriptStoreService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-script-store', Permission::ACTION_FILE_READ);

        return $this->run(fn () => ['scripts' => $service->catalog($server)]);
    }

    public function installScript(GetServerRequest $request, Server $server, ScriptStoreService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-script-store', [Permission::ACTION_FILE_CREATE, Permission::ACTION_FILE_UPDATE]);
        $data = $request->validate(['script' => 'required|integer']);

        return $this->run(function () use ($service, $server, $data) {
            $result = $service->install($server, (int) $data['script']);
            $this->log('script.install', $result);

            return ['message' => $result['name'] . ' ' . $result['version'] . ' er installeret og startes ved næste genstart.', 'scripts' => $service->catalog($server)];
        });
    }

    public function removeScript(GetServerRequest $request, Server $server, ScriptStoreService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-script-store', [Permission::ACTION_FILE_DELETE, Permission::ACTION_FILE_UPDATE]);
        $data = $request->validate(['script' => 'required|integer']);

        return $this->run(function () use ($service, $server, $data) {
            $service->remove($server, (int) $data['script']);
            $this->log('script.remove', $data);

            return ['scripts' => $service->catalog($server)];
        });
    }

    // ------------------------------------------------------------ discord alerts

    public function alerts(GetServerRequest $request, Server $server, ServerAlertService $service): JsonResponse
    {
        $this->guard($request, $server, 'discord-alerts', Permission::ACTION_SETTINGS_RENAME);

        return $this->run(fn () => ['alerts' => $service->get($server), 'events' => ServerAlertService::EVENTS]);
    }

    public function saveAlerts(GetServerRequest $request, Server $server, ServerAlertService $service): JsonResponse
    {
        $this->guard($request, $server, 'discord-alerts', Permission::ACTION_SETTINGS_RENAME);
        $data = $request->validate(['webhook' => 'nullable|string|max:255', 'events' => 'present|array', 'events.*' => 'string|max:20']);

        return $this->run(function () use ($service, $server, $data) {
            $service->save($server, $data['webhook'] ?? null, $data['events']);
            $this->log('alerts.save', ['events' => $data['events']]);

            return ['alerts' => $service->get($server), 'events' => ServerAlertService::EVENTS];
        });
    }

    public function testAlerts(GetServerRequest $request, Server $server, ServerAlertService $service): JsonResponse
    {
        $this->guard($request, $server, 'discord-alerts', Permission::ACTION_SETTINGS_RENAME);

        return $this->run(function () use ($service, $server) {
            if (!$service->test($server)) {
                throw new RuntimeException('Beskeden kunne ikke sendes. Tjek webhooken.');
            }

            return ['message' => 'Testbesked sendt.'];
        });
    }

    public function deleteAlerts(GetServerRequest $request, Server $server, ServerAlertService $service): JsonResponse
    {
        $this->guard($request, $server, 'discord-alerts', Permission::ACTION_SETTINGS_RENAME);
        $service->delete($server);
        $this->log('alerts.delete');

        return new JsonResponse(['alerts' => null, 'events' => ServerAlertService::EVENTS]);
    }

    // ------------------------------------------------------------ fivem database

    public function fivemDatabase(GetServerRequest $request, Server $server, FiveMDatabaseService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-database', [Permission::ACTION_DATABASE_READ, Permission::ACTION_FILE_READ_CONTENT]);

        return $this->run(fn () => $service->status($server));
    }

    public function setupFivemDatabase(GetServerRequest $request, Server $server, FiveMDatabaseService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-database', [Permission::ACTION_DATABASE_CREATE, Permission::ACTION_DATABASE_VIEW_PASSWORD, Permission::ACTION_FILE_UPDATE, Permission::ACTION_FILE_CREATE]);

        return $this->run(function () use ($service, $server, $request) {
            $status = $service->setup($server, $request->boolean('oxmysql', true));
            $this->log('fivem.database');

            return ['message' => 'Databasen er sat op. Genstart serveren.'] + $status;
        });
    }

    // ------------------------------------------------------------ server.properties

    public function properties(GetServerRequest $request, Server $server, MinecraftPropertiesService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-properties', Permission::ACTION_FILE_READ_CONTENT);

        return $this->run(fn () => $service->get($server));
    }

    public function saveProperties(GetServerRequest $request, Server $server, MinecraftPropertiesService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-properties', Permission::ACTION_FILE_UPDATE);
        $data = $request->validate(['values' => 'present|array|max:120', 'values.*' => 'nullable|string|max:500']);

        return $this->run(function () use ($service, $server, $data) {
            $result = $service->save($server, array_map(fn ($v) => (string) $v, $data['values']));
            $this->log('properties.save', ['keys' => array_keys($data['values'])]);

            return $result;
        });
    }

    public function saveServerIcon(GetServerRequest $request, Server $server, MinecraftPropertiesService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-properties', [Permission::ACTION_FILE_CREATE, Permission::ACTION_FILE_UPDATE]);
        $data = $request->validate(['icon' => 'nullable|string|max:400000']);

        return $this->run(function () use ($service, $server, $data) {
            $service->setIcon($server, $data['icon'] ?? null);
            $this->log('properties.icon');

            return $service->get($server);
        });
    }

    // ------------------------------------------------------------ rust wipes

    public function wipes(GetServerRequest $request, Server $server, RustWipeService $service): JsonResponse
    {
        $this->guard($request, $server, 'rust-wipes', Permission::ACTION_SCHEDULE_READ);

        return $this->run(fn () => ['wipe' => $service->get($server), 'modes' => RustWipeService::MODES, 'days' => RustWipeService::DAYS]);
    }

    public function saveWipes(GetServerRequest $request, Server $server, RustWipeService $service): JsonResponse
    {
        $this->guard($request, $server, 'rust-wipes', [Permission::ACTION_SCHEDULE_UPDATE, Permission::ACTION_FILE_DELETE]);
        $data = $request->validate([
            'mode' => 'required|string|in:weekly,biweekly,force', 'weekday' => 'nullable|integer|between:0,6', 'time' => 'required|string|size:5',
            'blueprints' => 'nullable|boolean', 'new_seed' => 'nullable|boolean', 'enabled' => 'nullable|boolean',
        ]);

        return $this->run(function () use ($service, $server, $data) {
            $wipe = $service->save($server, $data);
            $this->log('wipes.save', $data);

            return ['wipe' => $wipe, 'modes' => RustWipeService::MODES, 'days' => RustWipeService::DAYS];
        });
    }

    public function wipeNow(GetServerRequest $request, Server $server, RustWipeService $service): JsonResponse
    {
        $this->guard($request, $server, 'rust-wipes', [Permission::ACTION_CONTROL_STOP, Permission::ACTION_CONTROL_START, Permission::ACTION_FILE_DELETE]);

        return $this->run(function () use ($service, $server, $request) {
            $service->wipeNow($server, $request->boolean('blueprints'), $request->boolean('new_seed', true));
            $this->log('wipes.now', ['blueprints' => $request->boolean('blueprints')]);

            return ['message' => 'Wipet er startet. Serveren stopper, wipes og starter igen inden for et par minutter.', 'wipe' => $service->get($server), 'modes' => RustWipeService::MODES, 'days' => RustWipeService::DAYS];
        });
    }

    public function deleteWipes(GetServerRequest $request, Server $server, RustWipeService $service): JsonResponse
    {
        $this->guard($request, $server, 'rust-wipes', Permission::ACTION_SCHEDULE_DELETE);
        $service->delete($server);
        $this->log('wipes.delete');

        return new JsonResponse(['wipe' => null, 'modes' => RustWipeService::MODES, 'days' => RustWipeService::DAYS]);
    }

    // ------------------------------------------------------------ fivem artifacts

    public function artifacts(GetServerRequest $request, Server $server, FiveMArtifactService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-artifacts', Permission::ACTION_FILE_READ);

        return $this->run(fn () => $service->overview($server));
    }

    public function installArtifact(GetServerRequest $request, Server $server, FiveMArtifactService $service): JsonResponse
    {
        $this->guard($request, $server, 'fivem-artifacts', [Permission::ACTION_FILE_CREATE, Permission::ACTION_FILE_DELETE]);
        $data = $request->validate(['channel' => 'required|string|in:recommended,optional,latest,critical']);

        return $this->run(function () use ($service, $server, $data) {
            $build = $service->install($server, $data['channel']);
            $this->log('fivem.artifact', ['build' => $build]);

            return ['message' => 'FXServer ' . $build . ' er installeret. Start serveren.'] + $service->overview($server);
        });
    }

    // ------------------------------------------------------------ map and voice

    public function mapVoice(GetServerRequest $request, Server $server, MapVoiceService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-map-voice', Permission::ACTION_FILE_READ);

        return $this->run(fn () => $service->status($server));
    }

    public function installMapVoice(GetServerRequest $request, Server $server, MapVoiceService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-map-voice', [Permission::ACTION_FILE_CREATE, Permission::ACTION_ALLOCATION_CREATE]);
        $data = $request->validate(['addons' => 'required|array', 'addons.*' => 'string|in:bluemap,voicechat']);

        return $this->run(function () use ($service, $server, $data) {
            $message = $service->install($server, $data['addons']);
            $this->log('mapvoice.install', $data);

            return ['message' => $message] + $service->status($server->refresh());
        });
    }

    public function configureMapVoice(GetServerRequest $request, Server $server, MapVoiceService $service): JsonResponse
    {
        $this->guard($request, $server, 'minecraft-map-voice', Permission::ACTION_FILE_UPDATE);

        return $this->run(function () use ($service, $server, $request) {
            $message = $service->configure($server, $request->boolean('accept_download'));
            $this->log('mapvoice.configure');

            return ['message' => $message] + $service->status($server);
        });
    }

    // ------------------------------------------------------------ log share

    public function logFiles(GetServerRequest $request, Server $server, LogShareService $service): JsonResponse
    {
        $this->guard($request, $server, 'log-share', Permission::ACTION_FILE_READ_CONTENT);

        return $this->run(fn () => ['files' => $service->available($server)]);
    }

    public function shareLog(GetServerRequest $request, Server $server, LogShareService $service): JsonResponse
    {
        $this->guard($request, $server, 'log-share', Permission::ACTION_FILE_READ_CONTENT);
        $data = $request->validate(['path' => 'nullable|string|max:120', 'console' => 'nullable|string|max:2000000']);

        return $this->run(function () use ($service, $server, $data) {
            $result = $service->share($server, $data['path'] ?? null, $data['console'] ?? null);
            $this->log('log.share', ['path' => $data['path'] ?? 'console', 'url' => $result['url']]);

            return $result;
        });
    }

    // ------------------------------------------------------------ daily backups

    public function autoBackups(GetServerRequest $request, Server $server, DailyBackupService $service): JsonResponse
    {
        $this->guard($request, $server, 'daily-backups', Permission::ACTION_SCHEDULE_READ);

        return $this->run(fn () => ['backup' => $service->get($server), 'days' => DailyBackupService::DAYS, 'limit' => (int) $server->backup_limit]);
    }

    public function saveAutoBackups(GetServerRequest $request, Server $server, DailyBackupService $service): JsonResponse
    {
        $this->guard($request, $server, 'daily-backups', [Permission::ACTION_SCHEDULE_UPDATE, Permission::ACTION_SCHEDULE_CREATE, Permission::ACTION_BACKUP_CREATE, Permission::ACTION_BACKUP_DELETE]);
        $data = $request->validate([
            'time' => 'required|string|size:5', 'day' => 'nullable|string|max:1', 'ignored' => 'nullable|string|max:5000',
            'active' => 'nullable|boolean', 'only_when_online' => 'nullable|boolean',
        ]);

        return $this->run(function () use ($service, $server, $data, $request) {
            $backup = $service->save($server, $data['time'], $data['day'] ?? '*', $data['ignored'] ?? '', $request->boolean('active', true), $request->boolean('only_when_online'));
            $this->log('backups.schedule', ['time' => $data['time'], 'day' => $data['day'] ?? '*']);

            return ['backup' => $backup, 'days' => DailyBackupService::DAYS, 'limit' => (int) $server->backup_limit];
        });
    }

    public function deleteAutoBackups(GetServerRequest $request, Server $server, DailyBackupService $service): JsonResponse
    {
        $this->guard($request, $server, 'daily-backups', Permission::ACTION_SCHEDULE_DELETE);
        $service->delete($server);
        $this->log('backups.schedule.delete');

        return new JsonResponse(['backup' => null, 'days' => DailyBackupService::DAYS, 'limit' => (int) $server->backup_limit]);
    }
}
