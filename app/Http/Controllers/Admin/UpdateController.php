<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Pterodactyl\Http\Controllers\Controller;

class UpdateController extends Controller
{
    private const REPOSITORY = 'yupthatpandadk/Nodexa';

    public function index(): View
    {
        $installed = $this->installedVersion();
        [$latest, $releases] = $this->checkRelease(includeHistory: true);
        if ($latest !== null) {
            // The Update Center just asked GitHub; share the answer with the banner.
            $this->rememberLatest($latest);
        }
        $error = $latest === null ? 'Kunne ikke bekræfte versionen fra GitHub. Kontrollér forbindelsen og læse-tokenen i /etc/nodexa/github-token, hvis repositoryet er privat.' : null;

        $log = is_readable('/var/log/nodexa-update.log') ? '/var/log/nodexa-update.log' : storage_path('logs/nodexa-update.log');
        $lock = storage_path('app/nodexa-update.lock');
        $pidFile = storage_path('app/nodexa-update.pid');
        $running = $this->isUpdaterRunning($lock, $pidFile);
        $previousProgress = $this->readProgress();
        $updateFailed = !$running && $this->needsRepair($previousProgress);

        // A legacy web updater wrote to the logfile, whereas the first
        // systemd implementation wrote only to journald. Detect when the
        // displayed logfile predates the most recent attempt.
        $lastProgressAt = strtotime((string) ($previousProgress['updated_at'] ?? ''));
        $lastLogAt = is_file($log) ? @filemtime($log) : false;
        $logMayBeStale = !$running && $lastProgressAt !== false
            && ($lastLogAt === false || $lastLogAt < $lastProgressAt - 15);

        // An interrupted Git reset may have already advanced NODEXA_VERSION.
        // Never hide its failure just because the local version matches main.

        return view('admin.updates.index', [
            'installed' => $installed,
            'latest' => $latest,
            'error' => $error,
            'running' => $running,
            'updateFailed' => $updateFailed,
            'canUpdate' => !$running && $this->canInstall($installed, $latest, $updateFailed),
            'lastProgress' => $previousProgress,
            'logMayBeStale' => $logMayBeStale,
            'releases' => $releases,
            'log' => file_exists($log) ? implode("\n", array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -80)) : null,
        ]);
    }

    public function progress(): JsonResponse
    {
        $lock = storage_path('app/nodexa-update.lock');
        $pidFile = storage_path('app/nodexa-update.pid');
        $running = $this->isUpdaterRunning($lock, $pidFile);
        $progress = ['percent' => $running ? 1 : 100, 'step' => $running ? 'Starting update…' : 'Idle', 'status' => $running ? 'running' : 'idle'];

        $progress = array_merge($progress, $this->readProgress());
        $progress['running'] = $running;
        if (!$running && in_array($progress['status'] ?? '', ['queued', 'running'], true)) {
            $progress['status'] = 'failed';
            $progress['step'] = 'Opdateringstjenesten stoppede før afslutning. Brug Repair i Update Center.';
            $progress['percent'] = min(99, (int) ($progress['percent'] ?? 1));
        }

        return response()->json($progress)->header('Cache-Control', 'no-store');
    }

    public function install(Request $request): JsonResponse|RedirectResponse
    {
        $result = $this->startUpdate();
        [$status, $message] = $result;

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'queued' => $status === 202, 'attempt_id' => $result[2] ?? null], $status);
        }

        return redirect()->route('admin.updates')->with($status < 400 ? 'success' : 'error', $message);
    }

    private function startUpdate(): array
    {
        [$latest] = $this->checkRelease();
        if ($latest === null) {
            return [503, 'Kunne ikke bekræfte versionen fra GitHub. Kontrollér forbindelsen og læse-tokenen i /etc/nodexa/github-token, hvis repositoryet er privat.'];
        }

        if (!function_exists('exec') || !is_file(base_path('bin/nodexa-update'))) {
            return [503, 'Opdateringstjenesten kan ikke startes fra panelet. Kontrollér serveropsætningen via SSH.'];
        }

        // Serialize the check and start across PHP workers. The separate
        // marker file is also written and removed by the systemd updater.
        $queue = @fopen(storage_path('app/nodexa-update-queue.lock'), 'c');
        if ($queue === false) {
            return [500, 'Update Center kan ikke skrive i storage/app.'];
        }

        try {
            if (!flock($queue, LOCK_EX | LOCK_NB)) {
                return [409, 'En opdatering er allerede ved at blive startet.'];
            }

            return $this->queueUpdate($latest);
        } finally {
            fclose($queue);
        }
    }

    /**
     * Optional admin notice; use the same authenticated version check as Update Center.
     * Cache the result (including unavailable status) to avoid a request on every page.
     */
    public function latestForBanner(): ?string
    {
        // Never make an admin page wait for GitHub. The banner shows the last
        // known result; when it is missing or old, it is refreshed after the
        // response has been sent. One check per 10 minutes keeps
        // unauthenticated installs well inside GitHub's rate limit.
        $cache = \Illuminate\Support\Facades\Cache::store();
        try {
            $result = $cache->get('nodexa.update.banner.v3');
            if (!is_array($result) || ($result['checked_at'] ?? 0) < time() - self::BANNER_TTL) {
                if ($cache->add('nodexa.update.banner.lock', 1, 120)) {
                    app()->terminating(function () use ($cache) {
                        try {
                            [$latest] = $this->checkRelease();
                        } catch (\Throwable) {
                            $latest = null;
                        }
                        $previous = $cache->get('nodexa.update.banner.v3');
                        $cache->put('nodexa.update.banner.v3', [
                            'version' => $latest ?? ($previous['version'] ?? null),
                            'checked_at' => time(),
                        ], 86400);
                        $cache->forget('nodexa.update.banner.lock');
                    });
                }
            }

            return $this->parseVersion($result['version'] ?? null);
        } catch (\Throwable $exception) {
            return null;
        }
    }

    private const BANNER_TTL = 600;

    private function rememberLatest(string $latest): void
    {
        try {
            \Illuminate\Support\Facades\Cache::store()->put('nodexa.update.banner.v3', ['version' => $latest, 'checked_at' => time()], 86400);
        } catch (\Throwable) {
        }
    }

    private function githubToken(): ?string
    {
        // The root-owned file is outside the checkout and survives updates and
        // Laravel config caching. Only root and the web service group can read it.
        $path = '/etc/nodexa/github-token';
        $token = is_readable($path) ? trim((string) @file_get_contents($path)) : '';
        if ($token === '') {
            $token = trim((string) env('NODEXA_GITHUB_TOKEN', ''));
        }

        return $token !== '' ? $token : null;
    }

    private function checkRelease(bool $includeHistory = false): array
    {
        $latest = null;
        $releases = [];
        $token = $this->githubToken();
        $nonce = bin2hex(random_bytes(8));
        $headers = [
            'Cache-Control' => 'no-cache, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'User-Agent' => 'Nodexa-Update-Center',
        ];
        $api = 'https://api.github.com/repos/' . self::REPOSITORY . '/contents/';
        $raw = 'https://raw.githubusercontent.com/' . self::REPOSITORY . '/main/';

        $readApi = function (string $file) use ($token, $nonce, $headers, $api): ?string {
            try {
                $request = Http::timeout(5)->withoutRedirecting()->withHeaders(array_merge($headers, [
                    'Accept' => 'application/vnd.github+json',
                    'X-GitHub-Api-Version' => '2022-11-28',
                ]));
                if ($token !== null) {
                    $request->withToken($token);
                }
                $response = $request->get($api . $file, ['ref' => 'main', '_nodexa' => $nonce]);
                if ($response->successful() && $response->json('encoding') === 'base64') {
                    $encoded = $response->json('content');
                    $decoded = is_string($encoded) ? base64_decode($encoded, true) : false;

                    return is_string($decoded) ? $decoded : null;
                }
            } catch (ConnectionException) {
                // Never log the authenticated request or its headers.
            }

            return null;
        };

        $readRaw = function (string $file) use ($nonce, $headers, $raw): ?string {
            try {
                $response = Http::timeout(5)->withHeaders($headers)->get($raw . $file, ['_nodexa' => $nonce]);

                return $response->successful() ? $response->body() : null;
            } catch (ConnectionException) {
                return null;
            }
        };

        $latest = $this->parseVersion($readApi('NODEXA_VERSION'));
        // Private repositories require the API. Never send the token to the
        // raw CDN or use an anonymous result when authenticated access failed.
        if ($token === null) {
            $rawVersion = $this->parseVersion($readRaw('NODEXA_VERSION'));
            if ($rawVersion !== null && ($latest === null || version_compare($rawVersion, $latest, '>'))) {
                $latest = $rawVersion;
            }
        }

        if ($includeHistory || ($latest === null && $token === null)) {
            $historyBody = $readApi('NODEXA_CHANGELOG.json');
            if ($historyBody === null && $token === null) {
                $historyBody = $readRaw('NODEXA_CHANGELOG.json');
            }
            $history = is_string($historyBody) ? json_decode($historyBody, true) : null;
            if (is_array($history)) {
                $releases = is_array($history['releases'] ?? null) ? $history['releases'] : [];
                if ($token === null) {
                    $latest ??= $this->parseVersion($history['latest'] ?? $releases[0]['version'] ?? null);
                }
            }
        }

        return [$latest, $releases];
    }

    private function installedVersion(): string
    {
        return $this->parseVersion(@file_get_contents(base_path('NODEXA_VERSION'))) ?? 'dev';
    }

    private function parseVersion(mixed $value): ?string
    {
        $version = is_string($value) ? trim($value) : '';

        return preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $version) ? $version : null;
    }

    private function readProgress(): array
    {
        $progress = json_decode((string) @file_get_contents(storage_path('app/nodexa-update-progress.json')), true);

        return is_array($progress) ? $progress : [];
    }

    private function needsRepair(array $progress): bool
    {
        return in_array($progress['status'] ?? '', ['failed', 'queued', 'running'], true);
    }

    private function canInstall(string $installed, ?string $latest, bool $needsRepair): bool
    {
        return $latest !== null && ($installed === 'dev' || version_compare($latest, $installed, '>')
            || ($installed === $latest && $needsRepair));
    }

    private function queueUpdate(string $latest): array
    {
        $lock = storage_path('app/nodexa-update.lock');
        $pidFile = storage_path('app/nodexa-update.pid');
        if ($this->isUpdaterRunning($lock, $pidFile)) {
            return [409, 'En opdatering kører allerede.'];
        }

        if (!$this->canInstall($this->installedVersion(), $latest, $this->needsRepair($this->readProgress()))) {
            return [200, 'Der er ingen nyere Nodexa-version at installere.'];
        }

        @unlink($pidFile);
        if (@file_put_contents($lock, now()->toIso8601String()) === false) {
            return [500, 'Update Center kan ikke skrive i storage/app.'];
        }
        $attemptId = bin2hex(random_bytes(16));
        if (!$this->writeProgress(1, 'Venter på Nodexas opdateringstjeneste…', 'queued', $attemptId)) {
            @unlink($lock);
            return [500, 'Update Center kan ikke gemme status i storage/app.'];
        }

        $output = [];
        $exitCode = 1;
        exec('sudo -n /usr/bin/systemctl start --no-block nodexa-update.service 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            $this->writeProgress(1, 'Nodexas opdateringstjeneste kunne ikke startes.', 'failed', $attemptId);
            @unlink($lock);

            return [503, 'Opdateringstjenesten kunne ikke starte. Kontrollér den via SSH, eller kør Nodexa-installeren med sudo for at konfigurere den.'];
        }

        return [202, 'Opdateringen er sat i kø.', $attemptId];
    }

    private function writeProgress(int $percent, string $step, string $status, string $attemptId): bool
    {
        $path = storage_path('app/nodexa-update-progress.json');
        $temp = @tempnam(dirname($path), '.nodexa-progress-');
        if ($temp === false) {
            return false;
        }
        $written = @file_put_contents($temp, json_encode([
            'percent' => $percent,
            'step' => $step,
            'status' => $status,
            'attempt_id' => $attemptId,
            'updated_at' => now()->toIso8601String(),
        ])) !== false;
        if (!$written || !@rename($temp, $path)) {
            @unlink($temp);
            return false;
        }
        return true;
    }

    private function isUpdaterRunning(string $lock, string $pidFile): bool
    {
        if (!is_file($lock) && !is_file($pidFile)) {
            return false;
        }

        // Query the actual systemd unit instead of trusting an old PID which
        // Linux may have recycled for an unrelated process.
        $unitOutput = [];
        if (function_exists('exec')) {
            exec('/usr/bin/systemctl is-active nodexa-update.service 2>/dev/null', $unitOutput);
        }
        $unitState = trim((string) ($unitOutput[0] ?? ''));
        if (in_array($unitState, ['active', 'activating'], true)) {
            return true;
        }

        // Compatibility for an update already running from the older script.
        $pid = is_file($pidFile) ? trim((string) @file_get_contents($pidFile)) : '';
        if ($pid !== '' && ctype_digit($pid) && is_dir('/proc/' . $pid)) {
            $cmdline = @file_get_contents('/proc/' . $pid . '/cmdline');
            if (is_string($cmdline) && str_contains($cmdline, 'bin/nodexa-update')) {
                return true;
            }
        }

        // Leave a small startup window while systemd creates the process.
        return is_file($lock) && (time() - (int) @filemtime($lock)) < 20;
    }
}
