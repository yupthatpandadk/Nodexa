<?php

namespace Pterodactyl\Services\Nodexa;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\StoreOrder;
use Pterodactyl\Models\SupportTicket;
use Pterodactyl\Models\User;

/**
 * Read-only numbers for the admin overview (Admin → Overview).
 *
 * Every block is permission-gated and computed independently. A missing
 * table or a failing query hides that block instead of breaking the page.
 */
class AdminDashboardService
{
    public const OPEN_TICKET_STATUSES = ['open', 'customer_reply'];
    public const UNPAID_INVOICE_STATUSES = ['unpaid', 'overdue'];
    public const PENDING_ORDER_STATUSES = ['awaiting_payment'];
    public const UNDELIVERED_ORDER_STATUSES = ['paid', 'processing'];
    public const VOID_ORDER_STATUSES = ['cancelled', 'refunded', 'awaiting_payment', 'failed', 'wallet_refunded'];

    public function build(User $user): array
    {
        $can = fn (string $area) => $user->root_admin || $user->hasPermission($area . '.view');
        $now = CarbonImmutable::now(config('app.timezone', 'Europe/Copenhagen'));

        $data = [
            'canBilling' => $can('operations'),
            'canOrders' => $can('store'),
            'canTickets' => $can('tickets'),
            'canNodes' => $can('nodes'),
            'canUsers' => $can('users'),
            'now' => $now,
        ];

        if ($data['canBilling']) {
            $data['revenue'] = $this->safe(fn () => $this->revenue($now));
            $data['mrr'] = $this->safe(fn () => $this->mrr());
            $data['unpaid'] = $this->safe(fn () => $this->unpaid($now));
        }
        if ($data['canUsers']) {
            $data['customers'] = $this->safe(fn () => [
                'total' => User::query()->count(),
                'new' => User::query()->where('created_at', '>=', $now->subDays(30))->count(),
            ]);
        }
        if ($data['canOrders']) {
            $data['orders'] = $this->safe(fn () => StoreOrder::query()->with(['user', 'product'])->latest('id')->limit(6)->get());
            $data['pendingOrders'] = $this->safe(fn () => StoreOrder::query()->whereIn('status', self::PENDING_ORDER_STATUSES)->count());
            $data['undelivered'] = $this->safe(fn () => StoreOrder::query()->whereIn('status', self::UNDELIVERED_ORDER_STATUSES)->whereNull('server_id')->count());
        }
        if ($data['canTickets']) {
            $data['tickets'] = $this->safe(fn () => SupportTicket::query()->whereIn('status', self::OPEN_TICKET_STATUSES)->latest('last_reply_at')->limit(5)->get());
            $data['openTickets'] = $this->safe(fn () => SupportTicket::query()->whereIn('status', self::OPEN_TICKET_STATUSES)->count());
        }
        if ($data['canNodes']) {
            $data['nodes'] = $this->safe(fn () => $this->nodes());
        }

        return $data;
    }

    /** Paid invoices + paid storefront orders, this month, last month and a 6-month series. */
    private function revenue(CarbonImmutable $now): array
    {
        $start = $now->startOfMonth()->subMonths(5);
        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $start->addMonths($i);
            $months[$month->format('Y-m')] = ['label' => $month->locale('da')->isoFormat('MMM'), 'value' => 0.0];
        }

        $add = function ($rows) use (&$months) {
            foreach ($rows as $row) {
                $key = substr((string) $row->paid_at, 0, 7);
                if (isset($months[$key])) {
                    $months[$key]['value'] += (float) $row->amount;
                }
            }
        };

        if (Schema::hasTable('nodexa_invoices')) {
            $add(DB::table('nodexa_invoices')->where('status', 'paid')->where('paid_at', '>=', $start)
                ->select('paid_at', DB::raw('total as amount'))->get());
        }
        $add(StoreOrder::query()->whereNotNull('paid_at')->where('paid_at', '>=', $start)
            ->whereNotIn('status', self::VOID_ORDER_STATUSES)->toBase()->select('paid_at', 'amount')->get());

        $values = array_values($months);
        $current = end($values)['value'];
        $previous = $values[4]['value'] ?? 0.0;

        return [
            'month' => $current,
            'previous' => $previous,
            'change' => $previous > 0 ? (($current - $previous) / $previous) * 100 : null,
            'series' => $values,
            'max' => max(array_column($values, 'value')) ?: 0,
        ];
    }

    private function mrr(): ?array
    {
        if (!Schema::hasTable('nodexa_subscriptions')) {
            return null;
        }
        $rows = DB::table('nodexa_subscriptions')->whereIn('status', ['active', 'cancel_pending'])->get(['amount', 'interval']);
        $monthly = 0.0;
        foreach ($rows as $row) {
            $divider = match ((string) $row->interval) {
                'quarterly' => 3,
                'yearly', 'annually' => 12,
                default => 1,
            };
            $monthly += (float) $row->amount / $divider;
        }

        return ['amount' => $monthly, 'count' => $rows->count()];
    }

    private function unpaid(CarbonImmutable $now): ?array
    {
        if (!Schema::hasTable('nodexa_invoices')) {
            return null;
        }
        $base = DB::table('nodexa_invoices')->whereIn('status', self::UNPAID_INVOICE_STATUSES);

        return [
            'amount' => (float) (clone $base)->sum('total'),
            'count' => (clone $base)->count(),
            'overdue' => (clone $base)->where(function ($q) use ($now) {
                $q->where('status', 'overdue')->orWhere('due_at', '<', $now);
            })->count(),
        ];
    }

    private function nodes(): array
    {
        return Node::query()->withCount('servers')->withSum('servers', 'memory')->orderBy('name')->limit(8)->get()
            ->map(function (Node $node) {
                $capacity = (int) $node->memory;
                $used = (int) ($node->servers_sum_memory ?? 0);

                return [
                    'id' => $node->id,
                    'name' => $node->name,
                    'servers' => (int) $node->servers_count,
                    'percent' => $capacity > 0 ? min(100, (int) round($used / $capacity * 100)) : 0,
                    'maintenance' => (bool) $node->maintenance_mode,
                ];
            })->all();
    }

    private function safe(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
