<?php

namespace Pterodactyl\Http\Controllers\Admin\Settings;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\LogoService;
use Prologue\Alerts\AlertsMessageBag;

class LogoController extends Controller
{
    public function __construct(private LogoService $logo, private AlertsMessageBag $alert)
    {
    }

    public function show(): Response
    {
        $icon = $this->logo->current();
        abort_unless($icon, 404);

        return response($icon['bytes'], 200, [
            'Content-Type' => $icon['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'public, max-age=300',
            'ETag' => '"' . $icon['version'] . '"',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
        ]);

        try {
            $this->logo->save($request->file('logo'));
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['logo' => 'Logo kunne ikke gemmes. Kontrollér filen og storage-rettighederne.']);
        }

        $this->alert->success('Logo er gemt og bruges nu på Nodexa.')->flash();

        return redirect()->route('admin.settings');
    }

    public function reset(): RedirectResponse
    {
        try {
            $this->logo->reset();
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['logo' => 'Logo kunne ikke nulstilles. Kontrollér storage-rettighederne.']);
        }

        $this->alert->success('Standard-logo er gendannet.')->flash();

        return redirect()->route('admin.settings');
    }
}
