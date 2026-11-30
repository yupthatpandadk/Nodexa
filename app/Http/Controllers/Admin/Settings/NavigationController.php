<?php

namespace Pterodactyl\Http\Controllers\Admin\Settings;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\NavigationService;

class NavigationController extends Controller
{
    public function __construct(
        private NavigationService $navigation,
        private AlertsMessageBag $alert,
    ) {
    }

    public function index(): View
    {
        return view('admin.settings.navigation', [
            'items' => $this->navigation->all(),
            'maxItems' => NavigationService::MAX_ITEMS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'items' => ['nullable', 'array', 'max:' . NavigationService::MAX_ITEMS],
            'items.*.label' => ['nullable', 'string', 'max:' . NavigationService::MAX_LABEL],
            'items.*.url' => ['nullable', 'string', 'max:' . NavigationService::MAX_URL],
            'items.*.new_tab' => ['nullable', 'boolean'],
            'items.*.enabled' => ['nullable', 'boolean'],
        ]);

        $submitted = array_values((array) $request->input('items', []));
        $rejected = [];
        foreach ($submitted as $index => $item) {
            $label = trim((string) ($item['label'] ?? ''));
            $url = trim((string) ($item['url'] ?? ''));
            if ($label === '' && $url === '') {
                continue; // empty row, ignore silently
            }
            if ($label === '' || !NavigationService::isSafeUrl($url)) {
                $rejected[] = $index + 1;
            }
        }

        if ($rejected) {
            return back()->withInput()->withErrors([
                'items' => 'Række ' . implode(', ', $rejected) . ' mangler et navn eller har en ugyldig adresse. Brug en sti som /hosting eller en fuld adresse som https://discord.gg/…',
            ]);
        }

        $this->navigation->save($submitted);
        $this->alert->success('Menuen er gemt og vises nu på hjemmesiden.')->flash();

        return redirect()->route('admin.settings.navigation');
    }

    public function reset(): RedirectResponse
    {
        $this->navigation->reset();
        $this->alert->success('Menuen er nulstillet til standardlinks.')->flash();

        return redirect()->route('admin.settings.navigation');
    }
}
