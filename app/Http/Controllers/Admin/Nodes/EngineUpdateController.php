<?php

namespace Pterodactyl\Http\Controllers\Admin\Nodes;

use Pterodactyl\Models\Node;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Helpers\SoftwareVersionService;
use Pterodactyl\Repositories\Wings\DaemonConfigurationRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Lets admins update Nodexa Engine on a node from the panel. The node runs the
 * Nodexa installer in update mode in its own systemd unit and restarts Engine.
 */
class EngineUpdateController extends Controller
{
    public function __construct(
        private DaemonConfigurationRepository $repository,
        private SoftwareVersionService $versions,
    ) {
    }

    /**
     * Update status for the node page: version, latest release and the update log.
     */
    public function show(Node $node): JsonResponse
    {
        $latest = $this->versions->getDaemon();
        $latest = $latest === 'error' ? null : $latest;

        try {
            $data = $this->repository->setNode($node)->getEngineUpdate();
        } catch (DaemonConnectionException $exception) {
            // Upstream Wings and Engine 1.0.0 don't have this endpoint (404).
            if ($exception->getStatusCode() === 404) {
                return new JsonResponse(['supported' => false, 'reason' => 'unsupported', 'latest' => $latest]);
            }

            return new JsonResponse(['supported' => false, 'reason' => 'offline', 'latest' => $latest]);
        }

        $version = (string) ($data['version'] ?? '');
        $current = str_starts_with($version, 'nodexa-') ? substr($version, 7) : null;

        return new JsonResponse([
            'supported' => (bool) ($data['supported'] ?? false),
            'reason' => ($data['supported'] ?? false) ? null : 'manual',
            'running' => (bool) ($data['running'] ?? false),
            'current' => $current,
            'latest' => $latest,
            'outdated' => $current !== null && $latest !== null && !$this->versions->isLatestDaemon($version),
            'log' => array_values(array_map('strval', (array) ($data['log'] ?? []))),
        ]);
    }

    /**
     * Starts the update on the node.
     */
    public function store(Node $node): JsonResponse
    {
        try {
            $this->repository->setNode($node)->startEngineUpdate();
        } catch (DaemonConnectionException $exception) {
            $message = match ($exception->getStatusCode()) {
                404 => 'Noden kører ikke en Nodexa Engine, der kan opdateres fra panelet. Opdatér den én gang via install.sh (Update Nodexa Engine).',
                409 => 'Der kører allerede en opdatering på noden.',
                501 => 'Noden er ikke installeret med Nodexa-installeren og kan ikke opdatere sig selv.',
                default => 'Panelet kunne ikke starte opdateringen på noden. Tjek at noden er online.',
            };

            return new JsonResponse(['error' => $message], $exception->getStatusCode() >= 400 ? $exception->getStatusCode() : 502);
        }

        Log::info('Nodexa Engine update started from the panel.', [
            'node_id' => $node->id,
            'user_id' => auth()->id(),
        ]);

        return new JsonResponse(['started' => true], 202);
    }
}
