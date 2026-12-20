<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\Currencies;

class CurrencyController extends Controller
{
    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(): View
    {
        $rows = DB::table('nodexa_currencies')->orderBy('code')->get();

        return view('admin.currencies.index', [
            'currencies' => $rows,
            'available' => array_diff_key(Currencies::KNOWN, $rows->keyBy('code')->all()),
            'checked' => DB::table('settings')->where('key', 'nodexa:currencies:checked')->value('value'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => 'required|in:' . implode(',', array_keys(Currencies::KNOWN)), 'rate' => 'nullable|numeric|min:0.00000001|max:100000']);
        [$name, $symbol, $after] = Currencies::KNOWN[$data['code']];
        DB::table('nodexa_currencies')->insertOrIgnore([
            'code' => $data['code'], 'name' => $name, 'symbol' => $symbol, 'symbol_after' => $after,
            'rate' => (float) ($data['rate'] ?? 0) ?: 1, 'enabled' => false, 'auto_update' => empty($data['rate']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $message = $data['code'] . ' er tilføjet.';
        if (empty($data['rate'])) {
            try {
                Currencies::updateRates();
                DB::table('nodexa_currencies')->where('code', $data['code'])->update(['enabled' => true]);
                $message .= ' Kursen er hentet, og valutaen er slået til.';
            } catch (\Throwable $e) {
                $message .= ' Kursen kunne ikke hentes automatisk, så skriv den selv og slå valutaen til.';
            }
        } else {
            DB::table('nodexa_currencies')->where('code', $data['code'])->update(['enabled' => true]);
        }
        Currencies::flush();
        $this->alert->success($message)->flash();

        return redirect()->route('admin.currencies');
    }

    public function update(Request $request, string $code): RedirectResponse
    {
        $data = $request->validate(['rate' => 'required|numeric|min:0.00000001|max:100000', 'enabled' => 'nullable|boolean', 'auto_update' => 'nullable|boolean']);
        DB::table('nodexa_currencies')->where('code', $code)->update([
            'rate' => (float) $data['rate'], 'enabled' => (bool) ($data['enabled'] ?? false), 'auto_update' => (bool) ($data['auto_update'] ?? false),
            'rate_updated_at' => now(), 'updated_at' => now(),
        ]);
        Currencies::flush();
        $this->alert->success($code . ' er gemt.')->flash();

        return redirect()->route('admin.currencies');
    }

    public function destroy(string $code): RedirectResponse
    {
        DB::table('nodexa_currencies')->where('code', $code)->delete();
        Currencies::flush();
        $this->alert->success($code . ' er fjernet. Fakturaer i ' . $code . ' beholder deres beløb.')->flash();

        return redirect()->route('admin.currencies');
    }

    public function refresh(): RedirectResponse
    {
        try {
            $count = Currencies::updateRates();
            $this->alert->success($count . ' ' . ($count === 1 ? 'kurs' : 'kurser') . ' er opdateret fra Den Europæiske Centralbank.')->flash();
        } catch (\Throwable $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.currencies');
    }
}
