<?php

namespace Pterodactyl\Http\Controllers\Api\Mobile;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\PushService;
use Pterodactyl\Services\Nodexa\ThemeService;

/**
 * Public, read-only info for the Android app: the website's active theme colours
 * (Settings -> Temaer, incl. a custom accent) and the Nodexa version.
 */
class AppInfoController extends Controller
{
    public function __construct(private ThemeService $themes)
    {
    }

    public function index(): JsonResponse
    {
        $theme = $this->themes->current();
        $c = $theme['colors'];
        $presets = ThemeService::presets();

        return response()->json(['data' => [
            'name' => config('app.name', 'NordicNode'),
            'version' => trim((string) @file_get_contents(base_path('NODEXA_VERSION'))) ?: null,
            'push' => PushService::enabled() ? ['url' => config('nodexa-push.url')] : null,
            'theme' => [
                'active' => $theme['active'],
                'name' => $presets[$theme['active']]['name'] ?? $theme['active'],
                'accent' => $c['accent'],
                'on_accent' => $c['onAccent'],
                'secondary' => $c['secondary'],
                'success' => $c['success'],
                'background' => $c['bg'],
                'surface' => $c['surface'],
                'card' => $c['card'],
                'border' => $c['border'],
            ],
        ]])->header('Cache-Control', 'public, max-age=60');
    }
}
