<?php

namespace Pterodactyl\Http\Controllers\Admin;

use RuntimeException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\CustomerGroups;
use Pterodactyl\Services\Nodexa\FraudCheckService;

class CustomerGroupController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private FraudCheckService $fraud)
    {
    }

    public function index(): View
    {
        return view('admin.customer-groups.index', [
            'groups' => DB::table('nodexa_customer_groups as g')
                ->leftJoin('nodexa_customer_group_users as m', 'm.group_id', '=', 'g.id')
                ->groupBy('g.id', 'g.name', 'g.description', 'g.discount_percent', 'g.color', 'g.require_review', 'g.skip_fraud_check', 'g.created_at', 'g.updated_at')
                ->orderBy('g.name')->get(['g.*', DB::raw('COUNT(m.user_id) as members')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        DB::table('nodexa_customer_groups')->insert($this->data($request) + ['created_at' => now(), 'updated_at' => now()]);
        $this->alert->success('Kundegruppen er oprettet.')->flash();

        return redirect()->route('admin.customer-groups');
    }

    public function update(Request $request, int $group): RedirectResponse
    {
        DB::table('nodexa_customer_groups')->where('id', $group)->update($this->data($request) + ['updated_at' => now()]);
        CustomerGroups::flush();
        $this->alert->success('Kundegruppen er gemt.')->flash();

        return redirect()->route('admin.customer-groups');
    }

    public function destroy(int $group): RedirectResponse
    {
        DB::transaction(function () use ($group) {
            DB::table('nodexa_customer_group_users')->where('group_id', $group)->delete();
            DB::table('nodexa_customer_groups')->where('id', $group)->delete();
        });
        CustomerGroups::flush();
        $this->alert->success('Kundegruppen er slettet. Medlemmerne har ingen gruppe nu.')->flash();

        return redirect()->route('admin.customer-groups');
    }

    public function assign(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['group_id' => 'nullable|integer|exists:nodexa_customer_groups,id']);
        abort_unless(DB::table('users')->where('id', $user)->exists(), 404);
        CustomerGroups::assign($user, $data['group_id'] ?? null);
        $this->alert->success('Kundegruppen er opdateret. Rabatten gælder nye ordrer.')->flash();

        return back();
    }

    public function fraud(): View
    {
        return view('admin.customer-groups.fraud', [
            'settings' => FraudCheckService::settings(),
            'pending' => DB::table('nodexa_cart_checkouts as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
                ->where('c.status', 'review')->orderBy('c.created_at')
                ->get(['c.*', 'u.username', 'u.email', 'u.created_at as user_created_at']),
            'recent' => DB::table('nodexa_cart_checkouts as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
                ->whereIn('c.fraud_status', ['approved', 'rejected'])->orderByDesc('c.fraud_reviewed_at')->limit(15)
                ->get(['c.id', 'c.number', 'c.total', 'c.fraud_status', 'c.fraud_reviewed_at', 'u.email']),
        ]);
    }

    public function saveFraud(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean', 'disposable' => 'nullable|boolean', 'shared_ip' => 'nullable|boolean',
            'new_account_hours' => 'required|integer|min:0|max:720', 'new_account_amount' => 'required|integer|min:0|max:1000000',
            'max_orders_day' => 'required|integer|min:0|max:100',
        ]);
        FraudCheckService::save([
            'enabled' => (bool) ($data['enabled'] ?? false), 'disposable' => (bool) ($data['disposable'] ?? false), 'shared_ip' => (bool) ($data['shared_ip'] ?? false),
        ] + $data);
        $this->alert->success('Svindelkontrollen er gemt.')->flash();

        return redirect()->route('admin.fraud');
    }

    public function review(Request $request, int $checkout): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject']);
        try {
            $data['decision'] === 'approve'
                ? $this->fraud->approve($checkout, (int) $request->user()->id)
                : $this->fraud->reject($checkout, (int) $request->user()->id);
            $this->alert->success($data['decision'] === 'approve' ? 'Ordren er godkendt, og kunden kan nu betale.' : 'Ordren er afvist.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.fraud');
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'description' => 'nullable|string|max:255',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'require_review' => 'nullable|boolean',
            'skip_fraud_check' => 'nullable|boolean',
        ]);

        return [
            'name' => trim($data['name']),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'discount_percent' => round((float) ($data['discount_percent'] ?? 0), 2),
            'color' => $data['color'] ?? '#f97316',
            'require_review' => (bool) ($data['require_review'] ?? false),
            'skip_fraud_check' => (bool) ($data['skip_fraud_check'] ?? false),
        ];
    }
}
