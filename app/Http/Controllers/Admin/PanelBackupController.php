<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\PanelBackupService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Admin → Panel-backups (owner only: a backup holds the whole database). */
class PanelBackupController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private PanelBackupService $backups)
    {
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()?->root_admin, 403);

        return view('admin.backups.index', [
            'backups' => $this->backups->list(),
            'settings' => $this->backups->settings(),
            'last' => $this->backups->last(),
            'offsiteReady' => $this->backups->offsiteConfigured(),
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        @set_time_limit(1800);
        try {
            $result = $this->backups->create('manual');
            $this->alert->success('Backup lavet: ' . $result['name'] . '.' . ($result['offsite'] !== null && $result['offsite'] !== 'ok' ? ' Offsite-upload fejlede: ' . $result['offsite'] : ''))->flash();
        } catch (\Throwable $e) {
            report($e);
            $this->alert->danger('Backup fejlede: ' . $e->getMessage())->flash();
        }

        return redirect()->route('admin.backups');
    }

    public function download(Request $request, string $name): BinaryFileResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        $path = $this->backups->path($name);
        abort_unless($path, 404);

        return response()->download($path, $name, ['Content-Type' => 'application/gzip', 'Cache-Control' => 'no-store']);
    }

    public function delete(Request $request, string $name): RedirectResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        $this->backups->delete($name)
            ? $this->alert->success('Backup slettet.')->flash()
            : $this->alert->danger('Backup blev ikke fundet.')->flash();

        return redirect()->route('admin.backups');
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        $data = $request->validate([
            'hour' => 'required|integer|min:0|max:23',
            'keep_days' => 'required|integer|min:1|max:365',
            'keep_min' => 'required|integer|min:1|max:50',
            's3_endpoint' => 'nullable|url:https|max:255',
            's3_region' => 'nullable|string|max:64',
            's3_bucket' => 'nullable|string|max:128',
            's3_key' => 'nullable|string|max:255',
            's3_secret' => 'nullable|string|max:255',
            's3_prefix' => 'nullable|string|max:100|regex:/^[A-Za-z0-9._\/-]*$/',
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $data['offsite'] = $request->boolean('offsite');
        $this->backups->saveSettings($data);

        if ($request->input('action') === 'test') {
            $error = $this->backups->testOffsite();
            $error === null
                ? $this->alert->success('Indstillinger gemt. Forbindelsen til bucket virker.')->flash()
                : $this->alert->danger('Indstillinger gemt, men testen fejlede: ' . $error)->flash();
        } else {
            $this->alert->success('Indstillinger gemt.')->flash();
        }

        return redirect()->route('admin.backups');
    }
}
