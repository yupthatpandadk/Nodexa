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
        ]);
        try {
            $this->billing->start($server, (int) $data['product_id'], (float) $data['amount'], $data['interval'],
                $data['first'] === 'now' ? 'now' : (string) $data['first_date'], (int) $request->user()->id);
            $name = DB::table('servers')->where('id', $server)->value('name');
            $this->alert->success($data['first'] === 'now'
                ? 'Betaling er startet for ' . $name . '. Kunden får den første faktura inden for et par minutter.'
                : 'Betaling er startet for ' . $name . '. Den første faktura kommer ' . \Carbon\Carbon::parse($data['first_date'])->format('d.m.Y') . '.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.operations.server-billing');
    }
}
