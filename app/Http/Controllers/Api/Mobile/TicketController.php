<?php

namespace Pterodactyl\Http\Controllers\Api\Mobile;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\SupportDepartment;
use Pterodactyl\Models\SupportSetting;
use Pterodactyl\Models\SupportTicket;
use Pterodactyl\Services\Support\TicketWorkflow;

/** Customer support tickets for the Android app. Same rules as the website. */
class TicketController extends Controller
{
    public function __construct(private TicketWorkflow $workflow)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('merged_into_id')
            ->with('server')
            ->latest('last_reply_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $tickets->map(fn (SupportTicket $t) => self::summary($t))->values()]);
    }

    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'departments' => SupportDepartment::query()->where('enabled', true)->where('hidden', false)->orderBy('name')->get()
                ->map(fn ($d) => ['key' => $d->key, 'name' => $d->name])->values(),
            'priorities' => TicketWorkflow::PRIORITIES,
            'servers' => $request->user()->servers()->orderBy('name')->get(['servers.id', 'servers.name'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => 'required|string|max:160',
            'department' => ['required', Rule::exists('nodexa_support_departments', 'key')->where('enabled', true)->where('hidden', false)],
            'priority' => ['required', Rule::in(TicketWorkflow::PRIORITIES)],
            'server_id' => 'nullable|integer',
            'message' => 'required|string|min:10|max:20000',
        ]);
        if (!empty($data['server_id'])) {
            abort_unless($request->user()->servers()->whereKey($data['server_id'])->exists(), 403);
        }

        $ticket = $this->workflow->create($request->user(), $data);

        return response()->json(['data' => self::detail($ticket->fresh())], 201);
    }

    public function show(Request $request, int $ticket): JsonResponse
    {
        $model = $this->own($request, $ticket);

        return response()->json(['data' => self::detail($model)]);
    }

    public function reply(Request $request, int $ticket): JsonResponse
    {
        $model = $this->own($request, $ticket);
        abort_if($model->merged_into_id, 422, 'Ticketen er slået sammen med en anden.');
        $data = $request->validate(['message' => 'required|string|min:2|max:20000']);
        if ($model->status === 'closed') {
            abort_unless(SupportSetting::value('allow_reopen', '1') === '1', 422, 'Ticketen er lukket.');
            $this->workflow->changeStatus($model, $request->user(), 'open', 'Reopened by customer', customer: true);
            $model->refresh();
        }
        $this->workflow->reply($model, $request->user(), $data['message']);

        return response()->json(['data' => self::detail($model->fresh())]);
    }

    public function close(Request $request, int $ticket): JsonResponse
    {
        $model = $this->own($request, $ticket);
        abort_if($model->departmentConfig?->prevent_client_close, 403, 'Kun support kan lukke denne ticket.');
        if ($model->status !== 'closed') {
            $this->workflow->changeStatus($model, $request->user(), 'closed', 'Closed by customer', customer: true);
        }

        return response()->json(['data' => self::detail($model->fresh())]);
    }

    public static function summary(SupportTicket $t): array
    {
        return [
            'id' => $t->id,
            'number' => $t->ticket_number,
            'subject' => $t->subject,
            'status' => $t->status,
            'priority' => $t->priority,
            'department' => $t->department,
            'server' => $t->server ? ['id' => $t->server->id, 'name' => $t->server->name] : null,
            'last_reply_at' => $t->last_reply_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    public static function detail(SupportTicket $t, bool $staffView = false): array
    {
        $t->loadMissing(['server', 'departmentConfig']);
        $messages = $t->messages()
            ->when(!$staffView, fn ($q) => $q->where('internal', false))
            ->orderBy('created_at')->orderBy('id')
            ->with('user')
            ->get();

        return self::summary($t) + [
            'can_reply' => $t->merged_into_id === null && ($t->status !== 'closed' || SupportSetting::value('allow_reopen', '1') === '1'),
            'can_close' => $t->status !== 'closed' && !$t->departmentConfig?->prevent_client_close,
            'customer' => $staffView && $t->user ? ['id' => $t->user->id, 'username' => $t->user->username, 'email' => $t->user->email] : null,
            'messages' => $messages->map(fn ($m) => [
                'id' => $m->id,
                'staff' => (bool) $m->staff,
                'internal' => (bool) $m->internal,
                'author' => $m->staff ? ($m->user?->username ?? 'Support') : ($m->user?->username ?? 'Kunde'),
                'message' => $m->message,
                'created_at' => $m->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function own(Request $request, int $id): SupportTicket
    {
        $ticket = SupportTicket::query()->whereKey($id)->firstOrFail();
        abort_unless($ticket->user_id === $request->user()->id, 404);

        return $ticket;
    }
}
