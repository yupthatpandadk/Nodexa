<?php

namespace Pterodactyl\Http\Controllers\Admin\Settings;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\FaviconService;
use Prologue\Alerts\AlertsMessageBag;

class FaviconController extends Controller
{
    public function __construct(private FaviconService $favicon, private AlertsMessageBag $alert)
    {
    }

    public function show(): Response
    {
        $icon = $this->favicon->current();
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
            'favicon' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:512', 'dimensions:max_width=512,max_height=512'],
        ]);

        try {
            $this->favicon->save($request->file('favicon'));
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['favicon' => 'Favicon kunne ikke gemmes. Kontrollér filen og storage-rettighederne.']);
        }

        $this->alert->success('Favicon er gemt og bruges nu på Nodexa.')->flash();

        return redirect()->route('admin.settings');
    }

    public function reset(): RedirectResponse
    {
        try {
            $this->favicon->reset();
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['favicon' => 'Favicon kunne ikke nulstilles. Kontrollér storage-rettighederne.']);
        }

        $this->alert->success('Standard-favicon er gendannet.')->flash();

        return redirect()->route('admin.settings');
    }
}
