<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Helpers\SoftwareVersionService;
use Pterodactyl\Services\Nodexa\AdminDashboardService;

class BaseController extends Controller
{
    /**
     * BaseController constructor.
     */
    public function __construct(private SoftwareVersionService $version, private AdminDashboardService $dashboard)
    {
    }

    /**
     * Return the admin index view.
     */
    public function index(): View
    {
        $installed = trim((string) @file_get_contents(base_path('NODEXA_VERSION'))) ?: 'dev';
        $latest = null;
        try {
            $latest = app(UpdateController::class)->latestForBanner();
        } catch (\Throwable $exception) {
            report($exception);
        }

        return view('admin.index', array_merge($this->dashboard->build(request()->user()), [
            'version' => $this->version,
            'installedVersion' => $installed,
            'latestVersion' => $latest,
        ]));
    }
}
