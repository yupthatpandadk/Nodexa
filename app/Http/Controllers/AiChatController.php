<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Pterodactyl\Services\Nodexa\Ai\AiServerTools;
use Pterodactyl\Services\Nodexa\Ai\AiGlobalTools;
use Pterodactyl\Services\Nodexa\Ai\AiAssistant;
use Pterodactyl\Services\Nodexa\Ai\AiProviderException;
use Pterodactyl\Services\Nodexa\Ai\AiSettings;
use Pterodactyl\Services\Nodexa\Ai\AiPlatformContext;
use Pterodactyl\Services\Nodexa\NodexaEventService;

class AiChatController extends Controller
{
    public function __construct(private AiSettings $settings, private AiAssistant $assistant, private NodexaEventService $events, private AiServerTools $tools)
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
            'provider' => $this->settings->provider(), 'globalAvailable' => $available && $this->settings->inspectionEnabled(), 'streamingEnabled' => $available && $this->settings->streamingEnabled(),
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

    public function globalScan(Request $request, AiGlobalTools $global): JsonResponse
    {
        abort_unless($this->available($request) && $this->settings->inspectionEnabled(), 403);
        $data = $request->validate([
            'message' => 'required|string|max:4000',
            'cursor' => 'required|integer|min:0',
            'consent' => 'accepted',
        ]);
        $command = AiGlobalTools::command($data['message']);
        if (!$command) {
            return response()->json(['answer' => 'Global analyse: /status, /offline, /ram, /cpu, /minecraft, /logs, /plugins, /plugin Essentials, /nodes (staff) eller /start-offline. Vælg en enkelt server for almindelig AI-chat.'])->header('Cache-Control', 'no-store');
        }
        $lock = Cache::lock('nodexa.ai.global-scan', 60);
        if (!$lock->get()) {
            return response()->json(['message' => 'En serveranalyse er allerede i gang.'], 429);
        }
        try {
            $result = $global->scan($request->user(), $command, (int) $data['cursor']);
            $this->events->audit($request->user()->id, 'ai', 'ai.global.inspect', 'Global server inspection', null, null, ['operation' => $command[0], 'checked' => count($result['rows'])], $request);

            return response()->json($result, 200, [], JSON_INVALID_UTF8_SUBSTITUTE)->header('Cache-Control', 'no-store');
        } finally {
            $lock->release();
        }
    }

    public function send(Request $request): JsonResponse|StreamedResponse
    {
        abort_unless($this->available($request), 403);
        $data = $request->validate([
            'message' => 'required|string|max:4000',
            'server' => 'nullable|uuid',
            'consent' => 'accepted',
            'stream' => 'sometimes|boolean',
            'module' => 'nullable|in:storefront,services,billing,support,game-panel,admin-billing,admin-nodes,admin-database,admin-updates',
            'history' => 'sometimes|array|max:6',
            'history.*' => 'required|array:role,content',
            'history.*.role' => 'required|in:user,assistant',
            'history.*.content' => 'required|string|max:2000',
        ]);

        $uuid = $data['server'] ?? null;
        $server = $this->assistant->serverContext($request->user(), $uuid);
        $command = AiServerTools::command($data['message']);
        $inspection = null;
        if ($command && AiServerTools::isPower($command[0])) {
            if (!$uuid) {
                return response()->json(['answer' => 'Vælg først den server, du vil styre.', 'sources' => []]);
            }
            $proposal = $this->tools->propose($request->user(), $request->session()->getId(), $uuid, $command[0]);

            return response()->json(['answer' => 'Bekræft handlingen på den valgte server. Intet er udført endnu.', 'confirmation' => $proposal, 'sources' => []])->header('Cache-Control', 'no-store');
        }
        // Keep bounded tool operations and inference under the same global lock.
        $lock = Cache::lock('nodexa.ai.inference', 300);
        if (!$lock->get()) {
            return response()->json(['message' => 'AI is busy. Please try again shortly.'], 429);
        }
        $streaming = false;
        try {
            if ($command && $uuid && $this->settings->inspectionEnabled()) {
                try {
                    $inspection = $this->tools->inspect($request->user(), $uuid, ...$command);
                    $this->events->audit($request->user()->id, 'ai', 'ai.inspect', 'AI server inspection', 'server', $uuid, ['operation' => $command[0]], $request);
                } catch (\InvalidArgumentException $exception) {
                    return response()->json(['answer' => 'Filen eller mappen kunne ikke læses. Kontroller stien, størrelse og filtype. Beskyttede filer og symlinks er udelukket.', 'sources' => []]);
                }
            } elseif ($command && (str_starts_with(trim($data['message']), '/') || $command[0] === 'motd')) {
                return response()->json(['answer' => 'Vælg en server og sørg for, at serveranalyse er aktiveret i AI Control Center.', 'sources' => []]);
            }
            $articles = $inspection !== null ? [] : $this->assistant->articles($data['message']);
            $history = array_map(fn ($entry) => ['role' => $entry['role'], 'content' => mb_substr($entry['content'], 0, 1000)], array_slice($data['history'] ?? [], -4));
            $guidance = AiPlatformContext::guidance($request->user(), $data['module'] ?? null);
            $messages = AiAssistant::messages($data['message'], $history, $server, $articles, $inspection, $this->settings->instructions(), $guidance);
            $sources = array_map(fn ($article) => ['title' => $article['title'], 'url' => $article['url']], $articles);
            $audit = function () use ($request, $uuid) {
                $this->events->audit($request->user()->id, 'ai', 'ai.reply', 'AI response generated', $uuid ? 'server' : null, $uuid, [
                    'provider' => $this->settings->provider(), 'model' => $this->settings->model(),
                ], $request);
            };
            if (($data['stream'] ?? false) && $this->settings->streamingEnabled()) {
                $streaming = true;
                return response()->stream(function () use ($messages, $sources, $audit, $lock) {
                    $emit = static function (array $event) {
                        echo json_encode($event, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE) . "\n";
                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }
                        flush();
                    };
                    $previousAbort = ignore_user_abort(true);
                    try {
                        $emit(['ready' => true]);
                        if (connection_aborted()) return;
                        $sent = false;
                        $started = microtime(true);
                        try {
                            $this->assistant->stream($messages, function ($text) use ($emit, &$sent) {
                                $sent = true;
                                $emit(['delta' => $text]);
                                if (connection_aborted()) throw new \RuntimeException('Client disconnected.');
                            });
                        } catch (\Throwable $exception) {
                            // Retry generation only, not the command/inspection. Avoid doubling
                            // long timeouts or appending a second answer to a partial stream.
                            if ($sent || microtime(true) - $started > 10 || connection_aborted()
                                || ($exception instanceof AiProviderException && $exception->reason !== 'response')) {
                                throw $exception;
                            }
                            $emit(['fallback' => true]);
                            $emit(['delta' => $this->assistant->reply($messages)]);
                        }
                        if (connection_aborted()) return;
                        $audit();
                        $emit(['done' => true, 'sources' => $sources]);
                    } catch (\Throwable) {
                        if (!connection_aborted()) $emit(['error' => 'AI-forbindelsen blev afbrudt. Prøv igen.']);
                    } finally {
                        $lock->release();
                        ignore_user_abort((bool) $previousAbort);
                    }
                }, 200, ['Content-Type' => 'application/x-ndjson', 'Cache-Control' => 'no-store, no-transform', 'X-Accel-Buffering' => 'no']);
            }
            $answer = $this->assistant->reply($messages);
            $audit();

            return response()->json(['answer' => $answer, 'sources' => $sources])->header('Cache-Control', 'no-store');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable) {
            return response()->json(['message' => 'AI is unavailable. Try again or open a support ticket.'], 503);
        } finally {
            if (!$streaming) {
                $lock->release();
            }
        }
    }

    public function confirm(Request $request): JsonResponse
    {
        abort_unless($this->available($request), 403);
        $data = $request->validate([
            'server' => 'required|uuid',
            'token' => 'required|string|size:64|alpha_num',
            'consent' => 'accepted',
        ]);
        try {
            $result = $this->tools->confirm($request->user(), $request->session()->getId(), $data['server'], $data['token']);
            $this->events->audit($request->user()->id, 'ai', 'ai.power.' . $result['action'], 'Confirmed power signal sent to Wings', 'server', $result['uuid'], [], $request);

            return response()->json(['answer' => 'Handlingen er sendt til serveren. Brug /status til at kontrollere den aktuelle tilstand.'])->header('Cache-Control', 'no-store');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable) {
            $this->events->audit($request->user()->id, 'ai', 'ai.power.failed', 'Power confirmation failed or result unknown', 'server', $data['server'], [], $request);
            return response()->json(['message' => 'Handlingen kunne ikke bekræftes. Kontrollér serverstatus før du prøver igen.'], 503);
        }
    }
}
