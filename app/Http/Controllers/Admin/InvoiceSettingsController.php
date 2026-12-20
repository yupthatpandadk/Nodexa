<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\InvoiceSettings;

class InvoiceSettingsController extends Controller
{
    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(): View
    {
        return view('admin.invoice-settings', [
            'settings' => collect(InvoiceSettings::KEYS)->mapWithKeys(fn ($key) => [$key => InvoiceSettings::get($key)])->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company' => 'required|string|max:120',
            'pay_to' => 'nullable|string|max:1000',
            'cvr' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z]{0,2}\s?[0-9 ]{6,14}$/'],
            'vat_rate' => 'nullable|numeric|min:0|max:100',
            'footer' => 'nullable|string|max:1000',
            'emails' => 'nullable|boolean',
        ], ['cvr.regex' => 'CVR-nummeret skal bestå af tal, fx 12345678 eller DK12345678.']);

        InvoiceSettings::save([
            'company' => trim($data['company']),
            'pay_to' => trim((string) ($data['pay_to'] ?? '')),
            'cvr' => trim((string) ($data['cvr'] ?? '')),
            'vat_rate' => (string) (float) ($data['vat_rate'] ?? 0),
            'footer' => trim((string) ($data['footer'] ?? '')),
            'emails' => (bool) ($data['emails'] ?? false),
        ]);
        $this->alert->success('Fakturaindstillingerne er gemt.')->flash();

        return redirect()->route('admin.invoice-settings');
    }
}
