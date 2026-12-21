<?php

namespace Pterodactyl\Http\Controllers\Admin;

use RuntimeException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\ServerBillingService;

class ServerBillingController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private ServerBillingService $billing)
    {
    }

    public function index(): View
    {
        $products = DB::table('nodexa_store_products')->orderBy('egg_id')->orderBy('price_monthly')
            ->get(['id', 'name', 'egg_id', 'memory', 'price_monthly', 'enabled']);

        return view('admin.operations.server-billing', [
            'servers' => $this->billing->unbilled(),
            'products' => $products,
            'intervals' => ServerBillingService::INTERVALS,
        ]);
    }

    public function store(Request $request, int $server): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => 'required|integer',
            'amount' => 'required|numeric|min:1|max:100000',
            'interval' => 'required|in:' . implode(',', array_keys(ServerBillingService::INTERVALS)),
            'first' => 'required|in:now,date',
            'first_date' => 'nullable|required_if:first,date|date',
            'mode' => 'nullable|in:paid,free',
            'free_months' => 'nullable|integer|min:0|max:12',
        ]);
        $freeMonths = (int) ($data['free_months'] ?? 0) ?: null;
        $free = ($data['mode'] ?? 'paid') === 'free';
        try {
            $this->billing->start($server, (int) $data['product_id'], (float) $data['amount'], $data['interval'],
                $data['first'] === 'now' ? 'now' : (string) $data['first_date'], (int) $request->user()->id, $free, $freeMonths);
            $name = DB::table('servers')->where('id', $server)->value('name');
            $this->alert->success($free ? ($freeMonths
                ? $name . ' er gratis i ' . $freeMonths . ' ' . ($freeMonths === 1 ? 'måned' : 'måneder') . '. Derefter faktureres ' . number_format((float) $data['amount'], 2, ',', '.') . ' kr. pr. periode.'
                : $name . ' er sat til gratis. Den bliver ikke faktureret.') : ($data['first'] === 'now'
                ? 'Betaling er startet for ' . $name . '. Kunden får den første faktura inden for et par minutter.'
                : 'Betaling er startet for ' . $name . '. Den første faktura kommer ' . \Carbon\Carbon::parse($data['first_date'])->format('d.m.Y') . '.'))->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.operations.server-billing');
    }

    public function free(Request $request, int $subscription): RedirectResponse
    {
        $months = (int) ($request->validate(['months' => 'nullable|integer|min:0|max:12'])['months'] ?? 0) ?: null;
        try {
            $this->billing->makeFree($subscription, (int) $request->user()->id, $months);
            $until = DB::table('nodexa_subscriptions')->where('id', $subscription)->value('free_until');
            $this->alert->success($until
                ? 'Abonnementet er gratis til ' . \Carbon\Carbon::parse($until)->format('d.m.Y') . '. Derefter faktureres den normale pris igen.'
                : 'Abonnementet er nu gratis. Åbne fakturaer er annulleret.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->to(route('admin.operations') . '#subscriptions');
    }

    public function resume(Request $request, int $subscription): RedirectResponse
    {
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:100000']);
        try {
            $this->billing->resume($subscription, (float) $data['amount'], 'now', (int) $request->user()->id);
            $this->alert->success('Betalingen er startet igen. Kunden får en faktura inden for et par minutter.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->to(route('admin.operations') . '#subscriptions');
    }
}
