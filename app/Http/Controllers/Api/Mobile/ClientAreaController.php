<?php

namespace Pterodactyl\Http\Controllers\Api\Mobile;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\SupportTicket;
use Pterodactyl\Services\Nodexa\WalletService;

/**
 * Read-mostly Client Area data for the Android app. Every query is scoped to
 * the signed-in user; nothing here accepts a user id from the request.
 */
class ClientAreaController extends Controller
{
    public const UNPAID = ['unpaid', 'overdue'];
    public const OPEN_TICKETS = ['open', 'customer_reply', 'waiting_customer', 'answered'];

    public function __construct(private WalletService $wallet)
    {
    }

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $unpaid = $this->has('nodexa_invoices')
            ? DB::table('nodexa_invoices')->where('user_id', $user->id)->whereIn('status', self::UNPAID)
            : null;

        return response()->json(['data' => [
            'wallet' => $this->walletSummary($user->id),
            'servers' => $user->accessibleServers()->count(),
            'vps' => $this->has('nodexa_flax_services') ? DB::table('nodexa_flax_services')->where('user_id', $user->id)->whereNotIn('status', ['cancelled', 'terminated'])->count() : 0,
            'unpaid_invoices' => [
                'count' => $unpaid ? (clone $unpaid)->count() : 0,
                'amount' => $unpaid ? round((float) (clone $unpaid)->sum('total'), 2) : 0.0,
            ],
            'open_tickets' => SupportTicket::query()->where('user_id', $user->id)->whereIn('status', self::OPEN_TICKETS)->count(),
            'unread_notifications' => $this->has('nodexa_notifications') ? DB::table('nodexa_notifications')->where('user_id', $user->id)->whereNull('read_at')->count() : 0,
            'two_factor' => (bool) $user->use_totp,
        ]]);
    }

    public function wallet(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = $this->has('nodexa_wallet_transactions') ? $this->wallet->transactions($user->id, 50) : collect();

        return response()->json(['data' => [
            'wallet' => $this->walletSummary($user->id),
            'transactions' => collect($rows)->map(fn ($t) => [
                'id' => (int) $t->id,
                'amount' => ((int) $t->amount_cents) / 100,
                'balance_after' => ((int) $t->balance_after_cents) / 100,
                'currency' => $t->currency,
                'type' => $t->type,
                'description' => $t->description,
                'created_at' => $this->date($t->created_at),
            ])->values(),
        ]]);
    }

    public function invoices(Request $request): JsonResponse
    {
        if (!$this->has('nodexa_invoices')) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('nodexa_invoices')->where('user_id', $request->user()->id)->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($i) => [
            'id' => (int) $i->id,
            'number' => $i->number,
            'status' => $i->status,
            'total' => (float) $i->total,
            'currency' => $i->currency,
            'due_at' => $this->date($i->due_at),
            'paid_at' => $this->date($i->paid_at),
            'created_at' => $this->date($i->created_at),
            'url' => url('/client/billing'),
        ])->values()]);
    }

    public function services(Request $request): JsonResponse
    {
        $user = $request->user();
        $subscriptions = $this->has('nodexa_subscriptions')
            ? DB::table('nodexa_subscriptions as s')
                ->leftJoin('servers as sv', 'sv.id', '=', 's.server_id')
                ->where('s.user_id', $user->id)
                ->orderByDesc('s.id')->limit(100)
                ->get(['s.id', 's.status', 's.amount', 's.currency', 's.interval', 's.next_invoice_at', 's.cancel_at', 'sv.name as server_name', 'sv.uuid as server_uuid', 'sv.uuidShort as server_identifier'])
            : collect();

        $vps = $this->has('nodexa_flax_services')
            ? DB::table('nodexa_flax_services as v')
                ->leftJoin('nodexa_flax_products as p', 'p.id', '=', 'v.product_id')
                ->where('v.user_id', $user->id)
                ->orderByDesc('v.id')->limit(100)
                ->get(['v.id', 'v.hostname', 'v.status', 'v.expires_at', 'p.name as product', 'p.vcpu', 'p.memory_mb', 'p.disk_gb', 'p.monthly_price'])
            : collect();

        return response()->json(['data' => [
            'subscriptions' => $subscriptions->map(fn ($s) => [
                'id' => (int) $s->id,
                'status' => $s->status,
                'amount' => (float) $s->amount,
                'currency' => $s->currency,
                'interval' => $s->interval,
                'next_invoice_at' => $this->date($s->next_invoice_at),
                'cancel_at' => $this->date($s->cancel_at),
                'server' => $s->server_uuid ? ['name' => $s->server_name, 'uuid' => $s->server_uuid, 'identifier' => $s->server_identifier] : null,
            ])->values(),
            'vps' => $vps->map(fn ($v) => [
                'id' => (int) $v->id,
                'hostname' => $v->hostname,
                'status' => $v->status,
                'product' => $v->product,
                'vcpu' => $v->vcpu !== null ? (int) $v->vcpu : null,
                'memory_mb' => $v->memory_mb !== null ? (int) $v->memory_mb : null,
                'disk_gb' => $v->disk_gb !== null ? (int) $v->disk_gb : null,
                'monthly_price' => $v->monthly_price !== null ? (float) $v->monthly_price : null,
                'expires_at' => $this->date($v->expires_at),
                'url' => url('/client/vps/' . $v->id),
            ])->values(),
        ]]);
    }

    public function notifications(Request $request): JsonResponse
    {
        if (!$this->has('nodexa_notifications')) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('nodexa_notifications')->where('user_id', $request->user()->id)->orderByDesc('id')->limit(50)->get();

        return response()->json(['data' => $rows->map(fn ($n) => [
            'id' => (int) $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'message' => $n->message,
            'url' => $n->url,
            'read' => $n->read_at !== null,
            'created_at' => $this->date($n->created_at),
        ])->values()]);
    }

    public function readNotifications(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => 'nullable|integer|min:1']);
        if ($this->has('nodexa_notifications')) {
            DB::table('nodexa_notifications')
                ->where('user_id', $request->user()->id)
                ->whereNull('read_at')
                ->when(!empty($data['id']), fn ($q) => $q->where('id', $data['id']))
                ->update(['read_at' => now(), 'updated_at' => now()]);
        }

        return response()->json([], 204);
    }

    private function walletSummary(int $userId): array
    {
        $currency = $this->has('nodexa_wallets')
            ? (DB::table('nodexa_wallets')->where('user_id', $userId)->value('currency') ?: 'DKK')
            : 'DKK';

        return [
            'balance' => $this->has('nodexa_wallets') ? $this->wallet->balanceCents($userId) / 100 : 0.0,
            'currency' => $currency,
        ];
    }

    private function has(string $table): bool
    {
        static $cache = [];

        return $cache[$table] ??= Schema::hasTable($table);
    }

    private function date($value): ?string
    {
        return $value ? \Illuminate\Support\Carbon::parse($value)->toIso8601String() : null;
    }
}
