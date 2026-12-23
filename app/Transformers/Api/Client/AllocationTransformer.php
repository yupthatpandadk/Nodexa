<?php

namespace Pterodactyl\Transformers\Api\Client;

use Pterodactyl\Models\Allocation;
use Pterodactyl\Services\Nodexa\InternalNetwork;

class AllocationTransformer extends BaseClientTransformer
{
    /**
     * Return the resource name for the JSONAPI output.
     */
    public function getResourceName(): string
    {
        return 'allocation';
    }

    public function transform(Allocation $model): array
    {
        return [
            'id' => $model->id,
            'ip' => $model->ip,
            'ip_alias' => $model->ip_alias,
            'port' => $model->port,
            'notes' => $model->notes,
            'is_default' => $model->server->allocation_id === $model->id,
            // For BungeeCord/Velocity on the same node; null when hidden by an admin.
            'internal_address' => InternalNetwork::addressFor($model, (int) $model->node_id),
            'internal_visible' => InternalNetwork::visibleOn((int) $model->node_id),
        ];
    }
}
