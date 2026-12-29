<?php

namespace Pterodactyl\Http\Controllers\Nodexa;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\Nodexa\NodeEnrollment;

final class NodeEnrollmentController extends Controller
{
    public function __invoke(Request $request, int $node, NodeEnrollment $enrollment): Response
    {
        abort_unless($request->isSecure(), 403);
        $token = $request->bearerToken();
        abort_unless(is_string($token) && $enrollment->consume($node, $token), 403);
        $model = Node::query()->findOrFail($node);

        return response($model->getYamlConfiguration(), 200, [
            'Content-Type' => 'application/yaml',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
