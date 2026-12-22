<?php

namespace Pterodactyl\Services\Nodexa\Ai;

use Pterodactyl\Models\Permission;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AiServerTools
{
    private int $fileRequests = 0;
    private float $fileDeadline = 0;

    private const POWER = [
        'start' => Permission::ACTION_CONTROL_START,
        'stop' => Permission::ACTION_CONTROL_STOP,
        'restart' => Permission::ACTION_CONTROL_RESTART,
    ];

    public function __construct(
        private AiSettings $settings,
        private AiAssistant $assistant,
        private DaemonFileRepository $files,
        private DaemonPowerRepository $power,
        private DaemonServerRepository $daemon,
    ) {
    }

    // Only the current user message can select an operation; model text, history,
    // retrieved documents and log files never execute commands.
    public static function command(string $message): ?array
    {
        $message = trim($message);
        if (preg_match('~^/(start|stop|restart|status|diagnose|plugins|crash|console|motd)$~iD', $message, $m)) {
            return [strtolower($m[1]), '/'];
        }
        if (preg_match('~^/(ls|read|search|config)\s+([^\r\n]+)$~iD', $message, $m)) {
            return [strtolower($m[1]), trim($m[2])];
        }
        if (preg_match('~^(?:kan du |vil du )?(genstart|start|stop|restart)(?:e|pe)? (?:min |den valgte |the |my )?server(?:en)?[.!?]?$~iuD', $message, $m)) {
            return [mb_strtolower($m[1]) === 'genstart' ? 'restart' : strtolower($m[1]), '/'];
        }
        if (preg_match('~^(?:vis |tjek |check )?(?:serverstatus|serverens status|status|ressourcer|server status)[.!?]?$~iuD', $message)) {
            return ['status', '/'];
        }
        if (preg_match('~^(?:vis|list|vis mig|læs|read|analyser)\s+(?:filen|mappen|file|directory)\s+(/[^\r\n]+)$~iuD', $message, $m)) {
            return [preg_match('~\b(?:mappen|directory)\b~iu', $message) ? 'ls' : 'read', trim($m[1])];
        }
        if (preg_match('~^(?:hvorfor crasher min (?:minecraft-)?server|hvordan finder jeg fejl i min fivem-server|analys[eé]r (?:serverens )?logs?|fejlsøg (?:min )?server(?:en)?)[.!?]?$~iuD', $message)) {
            return ['diagnose', '/'];
        }

        // A read-only intent, including common Danish spelling mistakes.
        if (preg_match('~\b(?:motd|modt)\b~iu', $message) && preg_match('~\b(?:plugin|plugins|tjek|tjekke|find|finde|undersøg|check|inspect)\b~iu', $message)) {
            return ['motd', '/'];
        }

        return null;
    }

    public function server(User $user, string $uuid, string $permission): Server
    {
        $server = $this->assistant->serverQuery($user)->where('uuid', $uuid)->firstOrFail();
        abort_unless($user->can($permission, $server), 403);
        $server->validateCurrentState();

        return $server;
    }

    public function propose(User $user, string $session, string $uuid, string $action): array
    {
        abort_unless($this->settings->powerEnabled() && isset(self::POWER[$action]), 403);
        $server = $this->server($user, $uuid, self::POWER[$action]);
        $token = Str::random(64);
        Cache::put('nodexa.ai.power.' . hash('sha256', $token), [
            'user' => $user->id, 'session' => hash('sha256', $session), 'uuid' => $server->uuid, 'action' => $action,
        ], 120);

        return ['token' => $token, 'action' => $action, 'server' => $server->name, 'uuid' => $server->uuid];
    }

    public function confirm(User $user, string $session, string $uuid, string $token): array
    {
        abort_unless($this->settings->powerEnabled(), 403);
        $key = 'nodexa.ai.power.' . hash('sha256', $token);
        $lock = Cache::lock($key . '.lock', 120);
        abort_unless($lock->get(), 409);
        try {
            $pending = Cache::get($key);
            abort_unless(is_array($pending) && $pending['user'] === $user->id
                && hash_equals($pending['session'], hash('sha256', $session))
                && $pending['uuid'] === $uuid && isset(self::POWER[$pending['action']]), 403);
            // Consume before executing even if Wings subsequently fails. Recheck
            // server state and the exact power permission on a fresh model.
            Cache::forget($key);
            $server = $this->server($user, $uuid, self::POWER[$pending['action']]);
            $this->power->setServer($server)->send($pending['action']);

            return ['action' => $pending['action'], 'uuid' => $server->uuid];
        } finally {
            $lock->release();
        }
    }

    public static function isPower(string $action): bool
    {
        return isset(self::POWER[$action]);
    }

    public static function path(string $path): string
    {
        if (strlen($path) > 512 || preg_match('~[\x00-\x1f\x7f%\\\\]~', $path)) {
            throw new \InvalidArgumentException('Invalid path.');
        }
        $parts = array_values(array_filter(explode('/', $path), fn ($part) => $part !== ''));
        if (count($parts) > 8) {
            throw new \InvalidArgumentException('Path is too deep.');
        }
        foreach ($parts as $part) {
            if ($part === '.' || $part === '..' || str_starts_with($part, '.') || preg_match('~(?:secret|credential|password|token|private.?key|\.pem$|\.key$|\.p12$|\.pfx$|\.jks$|\.sqlite|\.db$|\.sql$|\.zip$|\.tar$|\.gz$|\.bak$)~i', $part)) {
                throw new \InvalidArgumentException('Sensitive or unsupported path.');
            }
        }

        return '/' . implode('/', $parts);
    }

    private function entries(Server $server, string $path): array
    {
        $json = $this->boundedFileRequest($server, 'files/list-directory', ['directory' => $path], 1048576);
        $entries = json_decode($json, true);
        if (!is_array($entries) || !array_is_list($entries)) {
            throw new \InvalidArgumentException('Invalid directory response.');
        }

        return $entries;
    }

    private function boundedFileRequest(Server $server, string $endpoint, array $query, int $limit): string
    {
        if (++$this->fileRequests > 24 || microtime(true) >= $this->fileDeadline) {
            throw new \InvalidArgumentException('Inspection budget exceeded.');
        }
        // Use the existing node authentication, but stream at most the allowed
        // bytes even when a file changes after the size check.
        $response = $this->files->setServer($server)->getHttpClient()->get(
            '/api/servers/' . $server->uuid . '/' . $endpoint,
            ['query' => $query, 'allow_redirects' => false, 'stream' => true, 'timeout' => 5, 'read_timeout' => 5, 'connect_timeout' => 3]
        );
        $body = $response->getBody();
        $result = '';
        try {
            if ($response->getStatusCode() !== 200 || (int) $response->getHeaderLine('Content-Length') > $limit) {
                throw new \InvalidArgumentException('File response exceeds limit or failed.');
            }
            while (!$body->eof()) {
                if (microtime(true) >= $this->fileDeadline) {
                    throw new \InvalidArgumentException('Inspection budget exceeded.');
                }
                $part = $body->read(min(8192, $limit + 1 - strlen($result)));
                if ($part === '') {
                    break;
                }
                $result .= $part;
                if (strlen($result) > $limit) {
                    throw new \InvalidArgumentException('File response exceeds limit.');
                }
            }

            return $result;
        } finally {
            $body->close();
        }
    }

    // Check each component in Wings' own directory listing. Never follow
    // symlinks; Wings also enforces its own server filesystem boundary.
    private function locate(Server $server, string $path): ?array
    {
        $path = self::path($path);
        $parent = '';
        $parts = array_filter(explode('/', $path), fn ($part) => $part !== '');
        $entry = null;
        foreach ($parts as $part) {
            $entry = null;
            foreach ($this->entries($server, $parent ?: '/') as $candidate) {
                if (is_array($candidate) && ($candidate['name'] ?? null) === $part) {
                    $entry = $candidate;
                    break;
                }
            }
            if (!$entry || ($entry['symlink'] ?? true)) {
                throw new \InvalidArgumentException('Path not found or symlink.');
            }
            $parent .= '/' . $part;
        }

        return $entry;
    }

    private function list(Server $server, string $path): array
    {
        $path = self::path($path);
        $entry = $this->locate($server, $path);
        if ($entry && ($entry['file'] ?? true)) {
            throw new \InvalidArgumentException('Not a directory.');
        }
        $result = [];
        foreach ($this->entries($server, $path) as $item) {
            if (!is_array($item) || ($item['symlink'] ?? true) || !is_string($item['name'] ?? null) || str_contains($item['name'], '/')) {
                continue;
            }
            try {
                $child = self::path(rtrim($path, '/') . '/' . $item['name']);
            } catch (\InvalidArgumentException) {
                continue;
            }
            $result[] = ['path' => $child, 'file' => (bool) ($item['file'] ?? true), 'size' => (int) ($item['size'] ?? 0)];
            if (count($result) >= 60) {
                break;
            }
        }

        return $result;
    }

    public static function redact(string $content): string
    {
        // Best effort, not a guarantee. Never send raw binary data.
        if (!mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
            throw new \InvalidArgumentException('Binary file.');
        }
        $content = preg_replace('~-----BEGIN [^-]+-----.*?-----END [^-]+-----~s', '[REDACTED]', $content) ?? '';
        $content = preg_replace('~^.*(?:password|passwd|secret|token|api[_ -]?key|authorization|license[_ -]?key|connection[_ -]?string|mongodb(?:\+srv)?://|mysql://|postgres(?:ql)?://|redis://).*$~mi', '[REDACTED]', $content) ?? '';

        return mb_substr($content, -5000);
    }

    private function read(Server $server, string $path): array
    {
        $path = self::path($path);
        $entry = $this->locate($server, $path);
        if (!$entry || !($entry['file'] ?? false) || !isset($entry['size']) || $entry['size'] > 262144) {
            throw new \InvalidArgumentException('File is missing, not a file or exceeds 256 KiB.');
        }
        $content = $this->boundedFileRequest($server, 'files/contents', ['file' => $path], 262144);
        if (strlen($content) > 262144) {
            throw new \InvalidArgumentException('File exceeds 256 KiB.');
        }

        return ['path' => $path, 'excerpt' => self::redact($content), 'excerpt_only' => true];
    }

    private function search(Server $server, string $term): array
    {
        if (mb_strlen($term) < 2 || mb_strlen($term) > 100) {
            throw new \InvalidArgumentException('Invalid search term.');
        }
        $queue = ['/'];
        $matches = [];
        // Bounded traversal: never crawl the entire disk in a single request.
        for ($i = 0; $i < 6 && isset($queue[$i]); ++$i) {
            foreach ($this->list($server, $queue[$i]) as $entry) {
                if (mb_stripos(basename($entry['path']), $term) !== false) {
                    $matches[] = $entry;
                }
                if (!$entry['file'] && count($queue) < 6) {
                    $queue[] = $entry['path'];
                }
            }
        }

        return ['matches' => array_slice($matches, 0, 40), 'bounded_search' => true];
    }

    private function motd(Server $server): array
    {
        $evidence = [];
        $candidates = [];
        $paths = ['/server.properties', '/velocity.toml', '/config.yml'];
        try {
            foreach ($this->list($server, '/plugins') as $entry) {
                if (preg_match('~motd|server.?list|maintenance|ping|tablist~i', basename($entry['path']))) {
                    $candidates[] = $entry['path'];
                    if (!$entry['file'] && count($paths) < 6) {
                        $paths[] = $entry['path'] . '/config.yml';
                    }
                }
            }
        } catch (\InvalidArgumentException) {
            // Some servers have no plugins directory.
        }
        foreach ($paths as $path) {
            try {
                $file = $this->read($server, $path);
                $lines = preg_split('/\R/u', $file['excerpt']) ?: [];
                $matches = array_values(array_filter($lines, fn ($line) => preg_match('~motd|server.?list|server.?ping~i', $line)));
                if ($matches) {
                    $evidence[] = ['path' => $path, 'matching_lines' => mb_substr(implode("\n", $matches), 0, 1000)];
                }
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        return [
            'plugin_candidates' => array_slice($candidates, 0, 20),
            'motd_config_evidence' => $evidence,
            'note' => 'Bounded inspection of likely MOTD plugins and config excerpts only. Candidate names do not prove which plugin overrides the live MOTD. If inconclusive, say so.',
        ];
    }

    public function inspect(User $user, string $uuid, string $action, string $argument): array
    {
        abort_unless($this->settings->inspectionEnabled(), 403);
        $this->fileRequests = 0;
        $this->fileDeadline = microtime(true) + 18;
        if ($action === 'status') {
            $server = $this->server($user, $uuid, Permission::ACTION_WEBSOCKET_CONNECT);
            $stats = $this->daemon->setServer($server)->getDetails();

            return ['state' => Arr::get($stats, 'state'), 'resources' => Arr::only($stats['utilization'] ?? [], ['memory_bytes', 'cpu_absolute', 'disk_bytes', 'uptime'])];
        }
        // File contents are only sent to the operator's configured Ollama, never
        // to an OpenAI-compatible provider. Users must explicitly consent.
        abort_unless($this->settings->provider() === 'ollama', 403);
        if ($action === 'console') {
            $server = $this->server($user, $uuid, Permission::ACTION_WEBSOCKET_CONNECT);
            $json = $this->boundedFileRequest($server, 'logs', ['size' => 80], 262144);
            $data = json_decode($json, true)['data'] ?? null;
            if (is_array($data)) {
                $data = implode("\n", array_filter($data, 'is_string'));
            }
            if (!is_string($data)) {
                throw new \InvalidArgumentException('No console log data.');
            }

            return ['console_excerpt' => self::redact($data), 'note' => 'Recent Wings console log snapshot, not a continuous stream.'];
        }
        $server = $this->server($user, $uuid, Permission::ACTION_FILE_READ);
        if (in_array($action, ['read', 'diagnose', 'crash', 'config', 'motd'], true)) {
            abort_unless($user->can(Permission::ACTION_FILE_READ_CONTENT, $server), 403);
        }
        if ($action === 'motd') {
            return $this->motd($server);
        }
        if ($action === 'crash') {
            $reports = $this->list($server, '/crash-reports');
            $paths = array_column(array_filter($reports, fn ($entry) => $entry['file'] && str_ends_with($entry['path'], '.txt')), 'path');
            rsort($paths);
            return $paths ? ['crash_report' => $this->read($server, $paths[0])] : ['note' => 'No crash reports found.'];
        }
        if ($action === 'diagnose') {
            foreach (['/logs/latest.log', '/server.log', '/console.log', '/logs/server.log', '/FXServer.log'] as $path) {
                try {
                    return ['log' => $this->read($server, $path), 'note' => 'Latest available saved log excerpt; not a live console.'];
                } catch (\InvalidArgumentException) {
                    continue;
                }
            }

            return ['note' => 'No supported saved log found. Ask user for the path or use /ls /.'];
        }
        return match ($action) {
            'ls' => ['entries' => $this->list($server, $argument)],
            'read', 'config' => $this->read($server, $argument),
            'search' => $this->search($server, $argument),
            'plugins' => $this->search($server, 'plugin'),
            default => throw new \InvalidArgumentException('Unknown operation.'),
        };
    }
}
