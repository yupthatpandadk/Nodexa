<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Models\Node;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\NodeEnrollment;

final class NodeAutoDeployController extends Controller
{
    public function __invoke(Request $request, Node $node, NodeEnrollment $enrollment): JsonResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        $panel = rtrim((string) config('app.url'), '/');
        abort_unless(parse_url($panel, PHP_URL_SCHEME) === 'https' && parse_url($panel, PHP_URL_HOST), 422, 'Configure an HTTPS APP_URL before generating a node enrollment.');

        return response()->json([
            'node' => $node->id,
            'token' => $enrollment->issue($node->id),
            'endpoint' => $panel . route('nodexa.nodes.enroll', ['node' => $node->id], false),
            'expires_in' => NodeEnrollment::TTL_SECONDS,
        ])->header('Cache-Control', 'private, no-store');
    }
}
