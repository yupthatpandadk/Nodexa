<?php

namespace Pterodactyl\Http\Controllers\Nodexa;

use Illuminate\Http\Request;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Pterodactyl\Services\Nodexa\Addons\ScriptStoreService;

/**
 * The node downloads a Script Store zip from here. The link is signed, lasts
 * ten minutes and is only made for a server whose owner may use the script.
 */
class ScriptDownloadController extends Controller
{
    public function __invoke(Request $request, int $script, string $server, ScriptStoreService $service): BinaryFileResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        $row = DB::table('nodexa_scripts')->where('id', $script)->first();
        $owner = Server::query()->where('uuid', $server)->value('owner_id');
        abort_unless($row && $owner && $service->canUse($row, (int) $owner), 404);
        $path = $service->filePath($row);
        abort_unless($path !== null, 404);

        return response()->download($path, $row->slug . '.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']);
    }
}
