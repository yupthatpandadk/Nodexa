<?php

namespace Pterodactyl\Http\Controllers\Api\Mobile;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\SupportTicket;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodexa\AdminDashboardService;
use Pterodactyl\Services\Nodexa\NodexaEventService;
use Pterodactyl\Services\Servers\SuspensionService;
use Pterodactyl\Services\Support\SupportAccess;
use Pterodactyl\Services\Support\TicketWorkflow;

/**
 * Admin panel for the Android app. Uses the same role permissions as the website
 * (area.view / area.manage), and every change is written to the admin audit log.
 */
class AdminController extends Controller
{
    public function __construct(
        private AdminDashboardService $dashboard,
        private SuspensionService $suspension,
        private SupportAccess $access,
        private TicketWorkflow $workflow,
        private NodexaEventService $events,
    ) {
    }

    public function overview(Request $request): JsonResponse
    {
        $this->allow($request, null);
        $d = $this->dashboard->build($request->user());

        return response()->json(['data' => [
            'customers' => $d['customers'] ?? null,
            'revenue' => isset($d['revenue']) ? array_diff_key($d['revenue'], ['series' => 1]) + ['series' => array_values($d['revenue']['series'] ?? [])] : null,
            'mrr' => $d['mrr'] ?? null,
            'unpaid' => $d['unpaid'] ?? null,
            'pending_orders' => $d['pendingOrders'] ?? null,
            'undelivered_orders' => $d['undelivered'] ?? null,
            'open_tickets' => $d['openTickets'] ?? null,
            'nodes' => $d['nodes'] ?? null,
            'servers' => $request->user()->hasPermission('servers.view') ? [
                'total' => Server::query()->count(),
                'suspended' => Server::query()->where('status', Server::STATUS_SUSPENDED)->count(),
                'installing' => Server::query()->whereIn('status', [Server::STATUS_INSTALLING, Server::STATUS_INSTALL_FAILED, Server::STATUS_REINSTALL_FAILED])->count(),
            ] : null,
        ]]);
    }

    public function servers(Request $request): JsonResponse
    {
        $this->allow($request, 'servers.view');
        $q = trim((string) $request->query('q', ''));
        $servers = Server::query()
            ->with(['user', 'node', 'allocation'])
            ->when($q !== '', function ($query) use ($q) {
                $term = '%' . mb_substr($q, 0, 100) . '%';
                $query->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('uuidShort', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('username', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->orderByDesc('id')
            ->paginate(25);

        return response()->json([
            'data' => collect($servers->items())->map(fn (Server $s) => [
                'id' => $s->id,
                'uuid' => $s->uuid,
                'identifier' => $s->uuidShort,
                'name' => $s->name,
                'status' => $s->status,
                'suspended' => $s->isSuspended(),
                'owner' => $s->user ? ['id' => $s->user->id, 'username' => $s->user->username, 'email' => $s->user->email] : null,
                'node' => $s->node?->name,
                'address' => $s->allocation ? $s->allocation->alias . ':' . $s->allocation->port : null,
                'limits' => ['memory' => $s->memory, 'disk' => $s->disk, 'cpu' => $s->cpu],
            ])->values(),
            'meta' => $this->meta($servers),
        ]);
    }

    public function suspension(Request $request, int $server): JsonResponse
    {
        $this->allow($request, 'servers.manage');
        $data = $request->validate(['action' => ['required', Rule::in([SuspensionService::ACTION_SUSPEND, SuspensionService::ACTION_UNSUSPEND])]]);
        $model = Server::query()->findOrFail($server);
        $this->suspension->toggle($model, $data['action']);
        $this->audit($request, 'servers', 'mobile.servers.' . $data['action'], ucfirst($data['action']) . ' server ' . $model->uuidShort, 'server', $model->id);

        return response()->json(['data' => ['id' => $model->id, 'suspended' => $model->fresh()->isSuspended()]]);
    }

    public function users(Request $request): JsonResponse
    {
        $this->allow($request, 'users.view');
        $q = trim((string) $request->query('q', ''));
        $users = User::query()
            ->withCount('servers')
            ->when($q !== '', function ($query) use ($q) {
                $term = '%' . mb_substr($q, 0, 100) . '%';
                $query->where(fn ($w) => $w->where('username', 'like', $term)->orWhere('email', 'like', $term)
                    ->orWhere('name_first', 'like', $term)->orWhere('name_last', 'like', $term));
            })
            ->orderByDesc('id')
            ->paginate(25);

        return response()->json([
            'data' => collect($users->items())->map(fn (User $u) => [
                'id' => $u->id,
                'username' => $u->username,
                'email' => $u->email,
                'name' => trim($u->name_first . ' ' . $u->name_last),
                'root_admin' => (bool) $u->root_admin,
                'two_factor' => (bool) $u->use_totp,
                'servers' => (int) $u->servers_count,
                'created_at' => $u->created_at?->toIso8601String(),
                'avatar' => 'https://www.gravatar.com/avatar/' . md5(strtolower($u->email)) . '?s=96&d=identicon',
            ])->values(),
            'meta' => $this->meta($users),
        ]);
    }

    public function nodes(Request $request): JsonResponse
    {
        $this->allow($request, 'nodes.view');
        $nodes = Node::query()->with('location')->withCount('servers')
            ->withSum('servers', 'memory')->withSum('servers', 'disk')
            ->orderBy('name')->get();

        return response()->json(['data' => $nodes->map(function (Node $n) {
            $memory = $n->memory * (1 + max(0, $n->memory_overallocate) / 100);
            $disk = $n->disk * (1 + max(0, $n->disk_overallocate) / 100);

            return [
                'id' => $n->id,
                'name' => $n->name,
                'fqdn' => $n->fqdn,
                'location' => $n->location ? ['short' => $n->location->short, 'long' => $n->location->long] : null,
                'maintenance' => (bool) $n->maintenance_mode,
                'public' => (bool) $n->public,
                'servers' => (int) $n->servers_count,
                'memory' => ['used' => (int) $n->servers_sum_memory, 'total' => (int) $n->memory, 'percent' => $memory > 0 ? min(100, (int) round($n->servers_sum_memory / $memory * 100)) : 0],
                'disk' => ['used' => (int) $n->servers_sum_disk, 'total' => (int) $n->disk, 'percent' => $disk > 0 ? min(100, (int) round($n->servers_sum_disk / $disk * 100)) : 0],
            ];
        })->values()]);
    }

    public function tickets(Request $request): JsonResponse
    {
        $this->allow($request, 'tickets.view');
        $status = (string) $request->query('status', 'active');
        $tickets = $this->access->tickets($request->user())
            ->with(['user', 'server'])
            ->whereNull('merged_into_id')
            ->when($status === 'active', fn ($q) => $q->where('status', '!=', 'closed'))
            ->when(in_array($status, TicketWorkflow::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->latest('last_reply_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $tickets->map(fn (SupportTicket $t) => TicketController::summary($t) + [
            'customer' => $t->user ? ['id' => $t->user->id, 'username' => $t->user->username] : null,
        ])->values()]);
    }

    public function ticket(Request $request, int $ticket): JsonResponse
    {
        $this->allow($request, 'tickets.view');
        $model = SupportTicket::query()->findOrFail($ticket);
        $this->access->authorize($request->user(), $model);

        return response()->json(['data' => TicketController::detail($model, true)]);
    }

    public function reply(Request $request, int $ticket): JsonResponse
    {
        $this->allow($request, 'tickets.manage');
        $model = SupportTicket::query()->findOrFail($ticket);
        $data = $request->validate([
            'message' => 'required|string|min:2|max:20000',
            'status' => ['required', Rule::in(TicketWorkflow::STATUSES)],
            'internal' => 'nullable|boolean',
        ]);
        $this->workflow->reply($model, $request->user(), $data['message'], true, (bool) ($data['internal'] ?? false), $data['status'], [], true);
        $this->audit($request, 'tickets', 'mobile.tickets.reply', 'Replied to ticket ' . $model->ticket_number, 'ticket', $model->id);

        return response()->json(['data' => TicketController::detail($model->fresh(), true)]);
    }

    /** null permission = any admin access. */
    private function allow(Request $request, ?string $permission): void
    {
        $user = $request->user();
        abort_unless($user && $user->hasAdminAccess(), 403, 'Du har ikke adgang til admin.');
        if ($permission !== null) {
            abort_unless($user->hasPermission($permission), 403, 'Din rolle giver ikke adgang til dette.');
        }
    }

    private function meta($paginator): array
    {
        return ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage(), 'total' => $paginator->total()];
    }

    private function audit(Request $request, string $area, string $action, string $summary, string $type, int $id): void
    {
        $this->events->audit($request->user()->id, $area, $action, $summary, $type, $id, ['source' => 'android'], $request);
    }
}
