<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Services\Nodexa\Ai\AiSettings;
use Pterodactyl\Services\Nodexa\PlatformNavigation;
use Pterodactyl\Services\Nodexa\PlatformReadiness;

final class PlatformController extends Controller
{
    public function customer(Request $request, AiSettings $ai): Response
    {
        try {
            $available = $ai->availableFor($request->user());
        } catch (\Throwable) {
            $available = false;
        }

        return response()->view('store.client.platform', [
            'modules' => PlatformNavigation::customer($available),
            'isStaff' => $request->user()->hasAdminAccess(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function admin(Request $request, PlatformReadiness $readiness): Response
    {
        $user = $request->user();
        abort_unless($user->hasAdminAccess(), 403);

        return response()->view('admin.platform', [
            'modules' => PlatformNavigation::admin($user),
            // Delegated staff must not see owner's infrastructure diagnostics.
            'checks' => $user->root_admin ? $readiness->checks() : [],
        ])->header('Cache-Control', 'private, no-store');
    }
}
