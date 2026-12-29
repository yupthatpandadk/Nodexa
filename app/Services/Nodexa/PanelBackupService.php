<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Backups of the panel database (customers, invoices, subscriptions, settings).
 *
 * Backups are gzip files in storage/app/panel-backups. A nightly run, a run
 * before each update and manual runs from Admin → Panel-backups create them.
 * Old files are removed after "keep_days", but the newest few are always kept.
 * With offsite on, each backup is also uploaded to an S3-compatible bucket
 * (AWS, Backblaze B2, Cloudflare R2, Hetzner, MinIO …).
 *
 * Settings live in the settings table under "nodexa:backup:". The S3 secret is
 * stored encrypted with APP_KEY.
 */
final class PanelBackupService
{
    public const KEYS = ['enabled', 'hour', 'keep_days', 'keep_min', 'offsite', 's3_endpoint', 's3_region', 's3_bucket', 's3_key', 's3_secret', 's3_prefix'];
    public const REASONS = ['manual' => 'Manuel', 'nightly' => 'Natlig', 'update' => 'Før opdatering'];
    private const PREFIX = 'nodexa:backup:';
    private const NAME = '/^nodexa-db-(\d{8})-(\d{6})-(manual|nightly|update)\.(sql|sqlite)\.gz$/';

    public function directory(): string
    {
        $dir = storage_path('app/panel-backups');
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir;
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $stored = DB::table('settings')->where('key', 'like', self::PREFIX . '%')->pluck('value', 'key')->all();
        $get = fn (string $k, mixed $default) => $stored[self::PREFIX . $k] ?? $default;
        $secret = (string) $get('s3_secret', '');
        try {
            $secret = $secret !== '' ? Crypt::decryptString($secret) : '';
        } catch (\Throwable) {
            $secret = '';
        }

        return [
            'enabled' => filter_var($get('enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            'hour' => max(0, min(23, (int) $get('hour', 3))),
            'keep_days' => max(1, min(365, (int) $get('keep_days', 14))),
            'keep_min' => max(1, min(50, (int) $get('keep_min', 3))),
            'offsite' => filter_var($get('offsite', '0'), FILTER_VALIDATE_BOOLEAN),
            's3_endpoint' => (string) $get('s3_endpoint', ''),
            's3_region' => (string) $get('s3_region', 'auto'),
            's3_bucket' => (string) $get('s3_bucket', ''),
            's3_key' => (string) $get('s3_key', ''),
            's3_secret' => $secret,
            's3_prefix' => trim((string) $get('s3_prefix', 'nodexa'), '/'),
        ];
    }

    /**
     * Save settings. An empty s3_secret keeps the stored one, so the form never
     * has to show it.
     *
     * @param array<string, mixed> $values
     */
    public function saveSettings(array $values): void
    {
        foreach ($values as $key => $value) {
            if (!in_array($key, self::KEYS, true)) {
                continue;
            }
            if ($key === 's3_secret') {
                if ((string) $value === '') {
                    continue;
                }
                $value = Crypt::encryptString((string) $value);
            }
            DB::table('settings')->updateOrInsert(['key' => self::PREFIX . $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? '')]);
        }
    }

    public function offsiteConfigured(?array $settings = null): bool
    {
        $s = $settings ?? $this->settings();

        return $s['offsite'] && $s['s3_bucket'] !== '' && $s['s3_key'] !== '' && $s['s3_secret'] !== '';
    }

    /** @return list<array{name: string, size: int, created_at: \Carbon\CarbonImmutable, reason: string}> */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->directory() . '/nodexa-db-*.gz') ?: [] as $file) {
            $name = basename($file);
            if (is_link($file) || !is_file($file) || !preg_match(self::NAME, $name, $m)) {
                continue;
            }
            $out[] = [
                'name' => $name,
                'size' => (int) filesize($file),
                'created_at' => \Carbon\CarbonImmutable::createFromFormat('Ymd His', $m[1] . ' ' . $m[2]),
                'reason' => $m[3],
            ];
        }
        usort($out, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return $out;
    }

    /** Full path of a backup, or null when the name is not a backup file. */
    public function path(string $name): ?string
    {
        if (!preg_match(self::NAME, $name)) {
            return null;
        }
        $path = $this->directory() . '/' . $name;

        return !is_link($path) && is_file($path) ? $path : null;
    }

    public function delete(string $name): bool
    {
        $path = $this->path($name);

        return $path !== null && @unlink($path);
    }

    /**
     * Make a backup now, prune old ones and upload it offsite when set up.
     *
     * @return array{name: string, size: int, offsite: ?string} offsite is null when off, "ok" or the error
     */
    public function create(string $reason = 'manual'): array
    {
        $reason = array_key_exists($reason, self::REASONS) ? $reason : 'manual';
        $connection = config('database.default');
        $config = config('database.connections.' . $connection);
        $driver = $config['driver'] ?? '';
        $ext = $driver === 'sqlite' ? 'sqlite' : 'sql';
        $name = sprintf('nodexa-db-%s-%s.%s.gz', now()->format('Ymd-His'), $reason, $ext);
        $path = $this->directory() . '/' . $name;

        // Write privately and publish only a complete, validated archive.
        $temp = tempnam($this->directory(), '.nodexa-backup-');
        if ($temp === false || dirname($temp) !== $this->directory()) {
            if (is_string($temp)) {
                @unlink($temp);
            }
            throw new RuntimeException('Kunne ikke oprette midlertidig backupfil.');
        }
        try {
            if (!chmod($temp, 0600)) {
                throw new RuntimeException('Kunne ikke beskytte backupfilen.');
            }
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $this->dumpMysql($config, $temp);
            } elseif ($driver === 'sqlite') {
                $snapshot = tempnam($this->directory(), '.nodexa-sqlite-');
                if ($snapshot === false || dirname($snapshot) !== $this->directory()) {
                    if (is_string($snapshot)) {
                        @unlink($snapshot);
                    }
                    throw new RuntimeException('Kunne ikke oprette SQLite-snapshot.');
                }
                try {
                    // VACUUM INTO includes committed WAL data, unlike copying the live DB file.
                    $pdo = DB::connection($connection)->getPdo();
                    $pdo->exec('VACUUM INTO ' . $pdo->quote($snapshot));
                    $this->gzipFile($snapshot, $temp);
                } finally {
                    @unlink($snapshot);
                }
            } else {
                throw new RuntimeException('Databasetypen "' . $driver . '" understøttes ikke.');
            }
            $verify = new Process(['gzip', '-t', '--', $temp], null, null, null, 1800);
            $verify->mustRun();
            if (filesize($temp) <= 0 || !link($temp, $path)) {
                throw new RuntimeException('Kunne ikke publicere backup; prøv igen.');
            }
        } finally {
            @unlink($temp);
        }

        $settings = $this->settings();
        $offsite = null;
        if ($this->offsiteConfigured($settings)) {
            try {
                $disk = $this->disk($settings);
                $stream = fopen($path, 'rb');
                $disk->writeStream($this->remoteName($settings, $name), $stream);
                is_resource($stream) && fclose($stream);
                $offsite = 'ok';
            } catch (\Throwable $e) {
                $offsite = mb_substr($e->getMessage(), 0, 300);
            }
        }

        $this->prune($settings);
        DB::table('settings')->updateOrInsert(['key' => self::PREFIX . 'last'], ['value' => json_encode(['name' => $name, 'at' => now()->toIso8601String(), 'offsite' => $offsite])]);

        return ['name' => $name, 'size' => (int) filesize($path), 'offsite' => $offsite];
    }

    /** @return array{name?: string, at?: string, offsite?: ?string}|null */
    public function last(): ?array
    {
        $value = DB::table('settings')->where('key', self::PREFIX . 'last')->value('value');

        return $value ? (json_decode($value, true) ?: null) : null;
    }

    /** Whether the nightly backup should run now (right hour, none made today). */
    public function nightlyDue(?\DateTimeInterface $now = null): bool
    {
        $settings = $this->settings();
        $now = \Carbon\CarbonImmutable::instance($now ?? now());
        if (!$settings['enabled'] || (int) $now->format('G') !== $settings['hour']) {
            return false;
        }
        foreach ($this->list() as $backup) {
            if ($backup['reason'] === 'nightly' && $backup['created_at']->isSameDay($now)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Remove backups older than keep_days, always leaving the newest keep_min.
     *
     * @return int how many local files were removed
     */
    public function prune(?array $settings = null): int
    {
        $s = $settings ?? $this->settings();
        $cutoff = now()->subDays($s['keep_days']);
        $removed = 0;
        foreach (array_slice($this->list(), $s['keep_min']) as $backup) {
            if ($backup['created_at']->lt($cutoff) && $this->delete($backup['name'])) {
                $removed++;
            }
        }

        if ($this->offsiteConfigured($s)) {
            try {
                $disk = $this->disk($s);
                $files = array_values(array_filter($disk->files($s['s3_prefix']), fn ($f) => preg_match(self::NAME, basename($f), $m)));
                rsort($files);
                foreach (array_slice($files, $s['keep_min']) as $file) {
                    preg_match(self::NAME, basename($file), $m);
                    if (\Carbon\CarbonImmutable::createFromFormat('Ymd His', $m[1] . ' ' . $m[2])->lt($cutoff)) {
                        $disk->delete($file);
                    }
                }
            } catch (\Throwable) {
                // Offsite pruning is best effort; the next run tries again.
            }
        }

        return $removed;
    }

    /** Upload a tiny file and remove it again, to check the offsite settings. */
    public function testOffsite(): ?string
    {
        $s = $this->settings();
        if (!$this->offsiteConfigured($s)) {
            return 'Udfyld bucket, nøgle og hemmelighed og slå offsite til.';
        }
        try {
            $disk = $this->disk($s);
            $file = $this->remoteName($s, '.nodexa-test');
            $disk->put($file, 'ok');
            $disk->delete($file);

            return null;
        } catch (\Throwable $e) {
            return mb_substr($e->getMessage(), 0, 300);
        }
    }

    private function remoteName(array $s, string $name): string
    {
        return ltrim($s['s3_prefix'] . '/' . $name, '/');
    }

    private function disk(array $s): Filesystem
    {
        return Storage::build(array_filter([
            'driver' => 's3',
            'key' => $s['s3_key'],
            'secret' => $s['s3_secret'],
            'region' => $s['s3_region'] ?: 'auto',
            'bucket' => $s['s3_bucket'],
            'endpoint' => $s['s3_endpoint'] ?: null,
            'use_path_style_endpoint' => $s['s3_endpoint'] !== '',
            'throw' => true,
        ], fn ($v) => $v !== null));
    }

    private function dumpMysql(array $config, string $path): void
    {
        // Credentials go in a private option file so they never show in `ps`.
        $cnf = tempnam(sys_get_temp_dir(), 'nxdb');
        chmod($cnf, 0600);
        $quote = fn ($v) => '"' . addcslashes((string) $v, "\\\"") . '"';
        $lines = ['[client]', 'user=' . $quote($config['username'] ?? ''), 'password=' . $quote($config['password'] ?? '')];
        if (!empty($config['unix_socket'])) {
            $lines[] = 'socket=' . $quote($config['unix_socket']);
        } else {
            $lines[] = 'host=' . $quote($config['host'] ?? '127.0.0.1');
            $lines[] = 'port=' . (int) ($config['port'] ?? 3306);
        }
        file_put_contents($cnf, implode("\n", $lines) . "\n");

        try {
            $process = new Process(
                ['bash', '-c', 'set -o pipefail; mysqldump --defaults-extra-file="$NX_CNF" --single-transaction --quick --routines --triggers --no-tablespaces --default-character-set=utf8mb4 "$NX_DB" | gzip -c > "$NX_OUT"'],
                null,
                ['NX_CNF' => $cnf, 'NX_DB' => (string) ($config['database'] ?? ''), 'NX_OUT' => $path],
                null,
                1800,
            );
            $process->run();
            if (!$process->isSuccessful()) {
                @unlink($path);
                throw new RuntimeException('mysqldump fejlede: ' . trim(mb_substr($process->getErrorOutput(), 0, 500)));
            }
        } finally {
            @unlink($cnf);
        }
    }

    private function gzipFile(string $source, string $target): void
    {
        if (!is_file($source)) {
            throw new RuntimeException('Databasefilen findes ikke.');
        }
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb6');
        try {
            if (!$in || !$out) {
                throw new RuntimeException('Kunne ikke åbne backupfilen.');
            }
            while (!feof($in)) {
                $chunk = fread($in, 1 << 20);
                if ($chunk === false || gzwrite($out, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Backupfilen kunne ikke skrives.');
                }
            }
        } finally {
            if (is_resource($in)) {
                fclose($in);
            }
            if (is_resource($out)) {
                gzclose($out);
            }
        }
    }
}
