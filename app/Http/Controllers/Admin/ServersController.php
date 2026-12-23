<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Illuminate\Http\Response;
use Pterodactyl\Models\Mount;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\MountServer;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Http\Controllers\Controller;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Services\Servers\SuspensionService;
use Pterodactyl\Repositories\Eloquent\MountRepository;
use Pterodactyl\Services\Servers\ServerDeletionService;
use Pterodactyl\Services\Servers\ReinstallServerService;
use Pterodactyl\Exceptions\Model\DataValidationException;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\Servers\BuildModificationService;
use Pterodactyl\Services\Databases\DatabasePasswordService;
use Pterodactyl\Services\Servers\DetailsModificationService;
use Pterodactyl\Services\Servers\StartupModificationService;
use Pterodactyl\Contracts\Repository\NestRepositoryInterface;
use Pterodactyl\Http\Requests\Admin\ServerDetailsFormRequest;
use Pterodactyl\Repositories\Eloquent\DatabaseHostRepository;
use Pterodactyl\Services\Databases\DatabaseManagementService;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Pterodactyl\Contracts\Repository\ServerRepositoryInterface;
use Pterodactyl\Contracts\Repository\DatabaseRepositoryInterface;
use Pterodactyl\Contracts\Repository\AllocationRepositoryInterface;
use Pterodactyl\Services\Servers\ServerConfigurationStructureService;
use Pterodactyl\Http\Requests\Admin\Servers\Databases\StoreServerDatabaseRequest;

class ServersController extends Controller
{
    /**
     * ServersController constructor.
     */
    public function __construct(
        protected AlertsMessageBag $alert,
        protected AllocationRepositoryInterface $allocationRepository,
        protected BuildModificationService $buildModificationService,
        protected ConfigRepository $config,
        protected DaemonServerRepository $daemonServerRepository,
        protected DatabaseManagementService $databaseManagementService,
        protected DatabasePasswordService $databasePasswordService,
        protected DatabaseRepositoryInterface $databaseRepository,
        protected DatabaseHostRepository $databaseHostRepository,
        protected ServerDeletionService $deletionService,
        protected DetailsModificationService $detailsModificationService,
        protected ReinstallServerService $reinstallService,
        protected ServerRepositoryInterface $repository,
        protected MountRepository $mountRepository,
        protected NestRepositoryInterface $nestRepository,
        protected ServerConfigurationStructureService $serverConfigurationStructureService,
        protected StartupModificationService $startupModificationService,
        protected SuspensionService $suspensionService,
    ) {
    }

    /**
     * Update the details for a server.
     *
     * @throws DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function setDetails(ServerDetailsFormRequest $request, Server $server): RedirectResponse
    {
        $this->detailsModificationService->handle($server, $request->normalize([
            'owner_id', 'external_id', 'name', 'description',
        ]));

        $this->alert->success(trans('admin/server.alerts.details_updated'))->flash();

        return redirect()->route('admin.servers.view.details', $server->id);
    }

    /**
     * Toggles the installation status for a server.
     *
     * @throws DisplayException
     * @throws DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function toggleInstall(Server $server): RedirectResponse
    {
        if ($server->status === Server::STATUS_INSTALL_FAILED) {
            throw new DisplayException(trans('admin/server.exceptions.marked_as_failed'));
        }

        $this->repository->update($server->id, [
            'status' => $server->isInstalled() ? Server::STATUS_INSTALLING : null,
        ], true, true);

        $this->alert->success(trans('admin/server.alerts.install_toggled'))->flash();

        return redirect()->route('admin.servers.view.manage', $server->id);
    }

    /**
     * Reinstalls the server with the currently assigned service.
     *
     * @throws DisplayException
     * @throws DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function reinstallServer(Server $server): RedirectResponse
    {
        $this->reinstallService->handle($server);
        $this->alert->success(trans('admin/server.alerts.server_reinstalled'))->flash();

        return redirect()->route('admin.servers.view.manage', $server->id);
    }

    /**
     * Manage the suspension status for a server.
     *
     * @throws DisplayException
     * @throws DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function manageSuspension(Request $request, Server $server): RedirectResponse
    {
        $this->suspensionService->toggle($server, $request->input('action'));
        $this->alert->success(trans('admin/server.alerts.suspension_toggled', [
            'status' => $request->input('action') . 'ed',
        ]))->flash();

        return redirect()->route('admin.servers.view.manage', $server->id);
    }

    /**
     * Update the build configuration for a server.
     *
     * @throws DisplayException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     * @throws ValidationException
     */
    public function updateBuild(Request $request, Server $server): RedirectResponse
    {
        try {
            $this->buildModificationService->handle($server, $request->only([
                'allocation_id', 'add_allocations', 'remove_allocations',
                'memory', 'swap', 'io', 'cpu', 'threads', 'disk',
                'database_limit', 'allocation_limit', 'backup_limit', 'oom_disabled',
            ]));
        } catch (DataValidationException $exception) {
            throw new ValidationException($exception->getValidator());
        }

        $this->alert->success(trans('admin/server.alerts.build_updated'))->flash();

        return redirect()->route('admin.servers.view.build', $server->id);
    }

    /**
     * Start the server deletion process.
     *
     * @throws DisplayException
     * @throws \Throwable
     */
    public function delete(Request $request, Server $server): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $force = $request->filled('force_delete');
        if ($request->expectsJson()) {
            return $this->startDelete($request, $server, $force);
        }
        $this->deletionService->withForce($force)->handle($server);
        $this->alert->success(trans('admin/server.alerts.server_deleted'))->flash();

        return redirect()->route('admin.servers');
    }

    /** Progress in percent at the start of each step. */
    private const DELETE_STEPS = [
        'queued' => [2, 'Starter…'],
        'node' => [8, 'Stopper serveren og sletter filerne på noden'],
        'addons' => [55, 'Fjerner subdomæner og addon-data'],
        'databases' => [65, 'Sletter databaser'],
        'panel' => [90, 'Fjerner serveren fra panelet'],
        'done' => [100, 'Serveren er slettet'],
    ];

    /** Delete in the background and let the page poll the progress. */
    private function startDelete(Request $request, Server $server, bool $force): \Illuminate\Http\JsonResponse
    {
        $cache = app('cache')->store();
        $running = $cache->get('nodexa:server-delete:server:' . $server->id);
        if ($running && ($cache->get('nodexa:server-delete:' . $running)['status'] ?? null) === 'running') {
            return new \Illuminate\Http\JsonResponse(['status_url' => route('admin.servers.delete-status', $running)]);
        }
        $token = \Illuminate\Support\Str::random(40);
        $userId = (int) $request->user()->id;
        $serverId = (int) $server->id;
        self::putDeleteState($token, $userId, $server->name, 'queued');
        $cache->put('nodexa:server-delete:server:' . $serverId, $token, now()->addHour());

        // Only plain values in the closure: it may be serialized by the queue.
        dispatch(function () use ($serverId, $force, $token, $userId) {
            self::runDelete($serverId, $force, $token, $userId);
        })->afterResponse();

        return new \Illuminate\Http\JsonResponse(['status_url' => route('admin.servers.delete-status', $token)], 202);
    }

    public static function runDelete(int $serverId, bool $force, string $token, int $userId): void
    {
        @set_time_limit(0);
        @ignore_user_abort(true);
        $server = Server::query()->find($serverId);
        if (!$server) {
            self::putDeleteState($token, $userId, '', 'done', 'done');

            return;
        }
        $name = $server->name;
        $last = 'queued';
        $service = app(ServerDeletionService::class);
        try {
            $service->withForce($force)->withProgress(function (string $step, int $done, int $total) use ($token, $userId, $name, &$last) {
                $last = $step;
                self::putDeleteState($token, $userId, $name, $step, 'running', null, $done, $total);
            })->handle($server);
            self::putDeleteState($token, $userId, $name, 'done', 'done');
        } catch (\Throwable $e) {
            report($e);
            $message = match (true) {
                $e instanceof \Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException => 'Noden svarede ikke eller meldte fejl (' . $e->getStatusCode() . '). Intet er slettet fra panelet. Prøv igen, eller brug Tving sletning.',
                $last === 'databases' || $last === 'panel' => 'En database kunne ikke slettes: ' . mb_substr($e->getMessage(), 0, 200) . ' Brug Tving sletning for at fjerne serveren alligevel.',
                default => 'Sletningen fejlede: ' . mb_substr($e->getMessage(), 0, 200),
            };
            self::putDeleteState($token, $userId, $name, $last, 'failed', $message);
        } finally {
            $service->withProgress(null);
        }
    }

    private static function putDeleteState(string $token, int $userId, string $name, string $step, string $status = 'running', ?string $error = null, int $done = 0, int $total = 0): void
    {
        [$percent, $label] = self::DELETE_STEPS[$step];
        if ($step === 'databases' && $total > 0) {
            $percent += (int) floor(25 * $done / $total);
            $label = sprintf('Sletter databaser (%d af %d)', min($done + 1, $total), $total);
        }
        app('cache')->store()->put('nodexa:server-delete:' . $token, [
            'user' => $userId, 'server' => $name, 'step' => $step, 'percent' => $percent,
            'label' => $label, 'status' => $status, 'error' => $error, 'at' => now()->timestamp,
        ], now()->addHour());
    }

    public function deleteStatus(Request $request, string $token): \Illuminate\Http\JsonResponse
    {
        $state = app('cache')->store()->get('nodexa:server-delete:' . $token);
        abort_unless(is_array($state) && $state['user'] === (int) $request->user()->id, 404);
        if ($state['status'] === 'done') {
            $this->alert->success('Serveren ' . $state['server'] . ' er slettet.')->flash();
        }
        unset($state['user']);

        return new \Illuminate\Http\JsonResponse($state + ['redirect' => route('admin.servers')]);
    }

    /**
     * Update the startup command as well as variables.
     *
     * @throws ValidationException
     */
    public function saveStartup(Request $request, Server $server): RedirectResponse
    {
        $data = $request->except('_token');
        if (!empty($data['custom_docker_image'])) {
            $data['docker_image'] = $data['custom_docker_image'];
            unset($data['custom_docker_image']);
        }

        try {
            $this->startupModificationService
                ->setUserLevel(User::USER_LEVEL_ADMIN)
                ->handle($server, $data);
        } catch (DataValidationException $exception) {
            throw new ValidationException($exception->getValidator());
        }

        $this->alert->success(trans('admin/server.alerts.startup_changed'))->flash();

        return redirect()->route('admin.servers.view.startup', $server->id);
    }

    /**
     * Creates a new database assigned to a specific server.
     *
     * @throws \Throwable
     */
    public function newDatabase(StoreServerDatabaseRequest $request, Server $server): RedirectResponse
    {
        $this->databaseManagementService->create($server, [
            'database' => DatabaseManagementService::generateUniqueDatabaseName($request->input('database'), $server->id),
            'remote' => $request->input('remote'),
            'database_host_id' => $request->input('database_host_id'),
            'max_connections' => $request->input('max_connections'),
        ]);

        return redirect()->route('admin.servers.view.database', $server->id)->withInput();
    }

    /**
     * Resets the database password for a specific database on this server.
     *
     * @throws \Throwable
     */
    public function resetDatabasePassword(Request $request, Server $server): Response
    {
        /** @var Database $database */
        $database = $server->databases()->findOrFail($request->input('database'));

        $this->databasePasswordService->handle($database);

        return response('', 204);
    }

    /**
     * Deletes a database from a server.
     *
     * @throws \Exception
     */
    public function deleteDatabase(Server $server, Database $database): Response
    {
        $this->databaseManagementService->delete($database);

        return response('', 204);
    }

    /**
     * Add a mount to a server.
     *
     * @throws \Throwable
     */
    public function addMount(Request $request, Server $server): RedirectResponse
    {
        $mountServer = (new MountServer())->forceFill([
            'mount_id' => $request->input('mount_id'),
            'server_id' => $server->id,
        ]);

        $mountServer->saveOrFail();

        $this->alert->success('Mount was added successfully.')->flash();

        return redirect()->route('admin.servers.view.mounts', $server->id);
    }

    /**
     * Remove a mount from a server.
     */
    public function deleteMount(Server $server, Mount $mount): RedirectResponse
    {
        MountServer::where('mount_id', $mount->id)->where('server_id', $server->id)->delete();

        $this->alert->success('Mount was removed successfully.')->flash();

        return redirect()->route('admin.servers.view.mounts', $server->id);
    }
}
