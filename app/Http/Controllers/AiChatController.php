<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Pterodactyl\Services\Nodexa\Ai\AiAssistant;
use Pterodactyl\Services\Nodexa\Ai\AiSettings;
use Pterodactyl\Services\Nodexa\NodexaEventService;

class AiChatController extends Controller
{
    public function __construct(private AiSettings $settings, private AiAssistant $assistant, private NodexaEventService $events)
    {
    }

    private function available(Request $request): bool
    {
        return $this->settings->availableFor($request->user());
    }

    public function index(Request $request): View
    {
        $available = $this->available($request);
        $servers = collect();
        $selected = null;
        if ($available) {
            $servers = $this->assistant->serverQuery($request->user())->orderBy('name')->limit(100)->get(['uuid', 'name']);
            if (is_string($request->query('server')) && \Illuminate\Support\Str::isUuid($request->query('server'))) {
                $selected = $this->assistant->serverQuery($request->user())->where('uuid', $request->query('server'))->firstOrFail(['uuid', 'name']);
                if (!$servers->contains('uuid', $selected->uuid)) {
                    $servers->prepend($selected);
                }
            }
        }

        return view('store.client.ai', [
            'available' => $available, 'servers' => $servers, 'selected' => $selected,
            'provider' => $this->settings->provider(),
        ]);
    }

    public function context(Request $request): JsonResponse
    {
        abort_unless($this->available($request), 403);

        return response()->json([
            'servers' => $this->assistant->serverQuery($request->user())->orderBy('name')->limit(100)->get(['uuid', 'name'])
                ->map(fn ($server) => ['uuid' => $server->uuid, 'name' => $server->name])->values(),
        ])->header('Cache-Control', 'no-store');
    }

    public function send(Request $request): JsonResponse
    {
        abort_unless($this->available($request), 403);
        $data = $request->validate([
            'message' => 'required|string|max:4000',
            'server' => 'nullable|uuid',
            'consent' => 'accepted',
            'history' => 'sometimes|array|max:6',
            'history.*' => 'required|array:role,content',
            'history.*.role' => 'required|in:user,assistant',
            'history.*.content' => 'required|string|max:2000',
        ]);

        // Authorize every selected server again, regardless of UI or prompt.
        $server = $this->assistant->serverContext($request->user(), $data['server'] ?? null);
        $lock = Cache::lock('nodexa.ai.inference', 90);
        if (!$lock->get()) {
            return response()->json(['message' => 'AI is busy. Please try again shortly.'], 429);
        }
        try {
            $articles = $this->assistant->articles($data['message']);
            $messages = AiAssistant::messages($data['message'], $data['history'] ?? [], $server, $articles);
            $answer = $this->assistant->reply($messages);
            $this->events->audit($request->user()->id, 'ai', 'ai.reply', 'AI response generated', null, null, [
                'provider' => $this->settings->provider(), 'model' => $this->settings->model(),
            ], $request);

            return response()->json([
                'answer' => $answer,
                'sources' => array_map(fn ($article) => ['title' => $article['title'], 'url' => $article['url']], $articles),
            ])->header('Cache-Control', 'no-store');
        } catch (\Throwable) {
            return response()->json(['message' => 'AI is unavailable. Try again or open a support ticket.'], 503);
        } finally {
            $lock->release();
        }
    }
}
