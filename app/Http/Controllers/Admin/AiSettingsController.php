<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\Ai\AiAssistant;
use Pterodactyl\Services\Nodexa\Ai\AiProviderException;
use Pterodactyl\Services\Nodexa\Ai\AiSettings;

class AiSettingsController extends Controller
{
    public function __construct(private AiSettings $settings, private AiAssistant $assistant)
    {
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()?->root_admin, 403);

        return view('admin.ai.index', ['settings' => $this->settings]);
    }

    public function save(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        $data = $request->validate([
            'instructions' => 'nullable|string|max:2000',
            'provider' => 'required|in:ollama,compatible',
            'model' => ['required', 'string', 'max:150', 'regex:/\A[A-Za-z0-9._:\/-]+\z/'],
        ]);
        $data['instructions'] = $data['instructions'] ?? '';
        $this->settings->save($data + [
            'streaming' => $request->boolean('streaming') ? '1' : '0',
            'power' => $request->boolean('power') ? '1' : '0',
            'inspection' => $request->boolean('inspection') ? '1' : '0',
            'enabled' => $request->boolean('enabled') ? '1' : '0',
            'customers' => $request->boolean('customers') ? '1' : '0',
        ]);

        return back()->with('success', 'AI settings saved.');
    }

    public function test(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        try {
            $this->assistant->reply([['role' => 'user', 'content' => 'Reply with OK.']], 16);

            return back()->with('success', 'AI provider responded successfully.');
        } catch (AiProviderException $exception) {
            return back()->withErrors(['ai' => $exception->diagnostic()]);
        } catch (\Throwable) {
            return back()->withErrors(['ai' => 'Uventet fejl i Nodexa AI. Kontrollér serverens PHP- og Ollama-log.']);
        }
    }
}
