<?php

namespace Pterodactyl\Services\Servers;

use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\Databases\DatabaseManagementService;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class ServerDeletionService
{
    protected bool $force = false;

    /** @var (callable(string, int, int): void)|null step name, done and total (for databases) */
    protected $progress = null;

    /**
     * ServerDeletionService constructor.
     */
    public function __construct(
        private ConnectionInterface $connection,
        private DaemonServerRepository $daemonServerRepository,
        private DatabaseManagementService $databaseManagementService,
    ) {
    }

    /**
     * Set if the server should be forcibly deleted from the panel (ignoring daemon errors) or not.
     */
    public function withForce(bool $bool = true): self
    {
        $this->force = $bool;

        return $this;
    }

    /** Report each step, so the admin page can show how far the deletion is. */
    public function withProgress(?callable $progress): self
    {
        $this->progress = $progress;

        return $this;
    }

    private function step(string $step, int $done = 0, int $total = 0): void
    {
        if ($this->progress) {
            ($this->progress)($step, $done, $total);
        }
    }

    /**
     * Delete a server from the panel, clear any allocation notes, and remove any associated databases from hosts.
     *
     * @throws \Throwable
     * @throws \Pterodactyl\Exceptions\DisplayException
     */
    public function handle(Server $server): void
    {
        $this->step('node');
        try {
            $this->daemonServerRepository->setServer($server)->delete();
        } catch (DaemonConnectionException $exception) {
            // If there is an error not caused a 404 error and this isn't a forced delete,
            // go ahead and bail out. We specifically ignore a 404 since that can be assumed
            // to be a safe error, meaning the server doesn't exist at all on Wings so there
            // is no reason we need to bail out from that.
            if (!$this->force && $exception->getStatusCode() !== Response::HTTP_NOT_FOUND) {
                throw $exception;
            }

            Log::warning($exception);
        }

        // DNS records made by the Subdomæner addon point at this server's IP.
        $this->step('addons');
        try {
            app(\Pterodactyl\Services\Nodexa\Addons\SubdomainService::class)->deleteAllFor((int) $server->id);
            \Illuminate\Support\Facades\DB::table('nodexa_fivem_resources')->where('server_id', $server->id)->delete();
            foreach (['nodexa_script_installs', 'nodexa_server_alerts', 'nodexa_rust_wipes', 'nodexa_modpack_installs'] as $table) {
                \Illuminate\Support\Facades\DB::table($table)->where('server_id', $server->id)->delete();
            }
            \Illuminate\Support\Facades\DB::table('settings')->whereIn('key', ['nodexa:mapvoice:' . $server->id, 'nodexa:fxserver:' . $server->id, 'nodexa:backup:' . $server->id])->delete();
        } catch (\Throwable $exception) {
            Log::warning($exception);
        }

        $databases = $server->databases;
        $this->step('databases', 0, $databases->count());
        $this->connection->transaction(function () use ($server, $databases) {
            foreach ($databases as $i => $database) {
                $this->step('databases', $i, $databases->count());
                try {
                    $this->databaseManagementService->delete($database);
                } catch (\Exception $exception) {
                    if (!$this->force) {
                        throw $exception;
                    }

                    // Oh well, just try to delete the database entry we have from the database
                    // so that the server itself can be deleted. This will leave it dangling on
                    // the host instance, but we couldn't delete it anyways so not sure how we would
                    // handle this better anyways.
                    //
                    // @see https://github.com/pterodactyl/panel/issues/2085
                    $database->delete();

                    Log::warning($exception);
                }
            }

            $this->step('panel');
            // clear any allocation notes for the server
            $server->allocations()->update(['notes' => null]);


            $server->delete();
        });
    }
}
