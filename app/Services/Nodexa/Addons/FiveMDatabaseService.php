<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Database;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Encryption\Encrypter;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Services\Databases\DeployServerDatabaseService;

/**
 * FiveM database in one click: creates a MySQL database for the server (within
 * its database limit), writes mysql_connection_string to server.cfg, and
 * installs oxmysql and starts it before the other resources.
 */
class FiveMDatabaseService
{
    public const OXMYSQL = 'overextended/oxmysql';

    public function __construct(
        private DaemonFileRepository $files,
        private FiveMService $fivem,
        private DeployServerDatabaseService $deploy,
        private Encrypter $encrypter,
    ) {
    }

    public function status(Server $server): array
    {
        $cfg = null;
        try {
            $cfg = $this->fivem->readCfg($server);
        } catch (\Throwable) {
        }
        $line = $cfg ? self::connectionString($cfg['content']) : null;
        $database = $this->database($server, $line);
        $ensures = $cfg ? FiveMService::ensures($cfg['content']) : [];

        return [
            'cfg' => $cfg['path'] ?? null,
            'configured' => $line !== null,
            'database' => $database ? ['name' => $database->database, 'host' => $this->host($database)] : null,
            'oxmysql' => !empty($ensures['oxmysql']),
            'mysql_async' => !empty($ensures['mysql-async']),
            'can_create' => $database !== null || $server->databases()->count() < (int) $server->database_limit,
            'limit' => (int) $server->database_limit,
            'used' => $server->databases()->count(),
        ];
    }

    public function setup(Server $server, bool $installOxmysql = true): array
    {
        $cfg = $this->fivem->readCfg($server);
        $database = $this->database($server, self::connectionString($cfg['content']));
        if (!$database) {
            if ($server->databases()->count() >= (int) $server->database_limit) {
                throw new RuntimeException((int) $server->database_limit === 0
                    ? 'Din server har ikke adgang til databaser. Opgrader pakken eller kontakt support.'
                    : 'Du har brugt alle dine databaser. Slet en under Databaser, eller opgrader pakken.');
            }
            try {
                $database = $this->deploy->handle($server, ['database' => 'fivem', 'remote' => '%']);
            } catch (\Pterodactyl\Exceptions\Service\Database\NoSuitableDatabaseHostException) {
                throw new RuntimeException('Der er ingen databaseserver på din node endnu. Kontakt support.');
            }
        }

        $url = $this->url($database);
        $content = self::setConnectionString($cfg['content'], $url);
        $this->files->setServer($server)->putContent($cfg['path'], $content);

        $hasFolder = collect($this->fivem->resourceFolders($server))->contains(fn ($r) => strtolower($r['name']) === 'oxmysql');
        if ($installOxmysql && !$hasFolder) {
            $this->fivem->install($server, self::OXMYSQL, 'oxmysql', false);
        }
        if ($installOxmysql) {
            $cfg = $this->fivem->readCfg($server);
            $this->files->setServer($server)->putContent($cfg['path'], self::ensureFirst($cfg['content'], 'oxmysql'));
        }

        return $this->status($server);
    }

    public function url(Database $database): string
    {
        $password = $this->encrypter->decrypt($database->password);

        return sprintf('mysql://%s:%s@%s:%d/%s?charset=utf8mb4', rawurlencode($database->username), rawurlencode($password), $this->host($database), (int) $database->host->port, $database->database);
    }

    private function host(Database $database): string
    {
        $host = $database->host;

        // Servers reach a database on their own node through the Docker bridge.
        return in_array($host->host, ['127.0.0.1', 'localhost'], true) ? '172.18.0.1' : $host->host;
    }

    private function database(Server $server, ?string $line): ?Database
    {
        $databases = $server->databases()->with('host')->get();
        if ($line) {
            foreach ($databases as $db) {
                if (str_contains($line, '/' . $db->database) || str_contains($line, 'database=' . $db->database)) {
                    return $db;
                }
            }
        }

        return $databases->first(fn ($db) => str_ends_with($db->database, '_fivem'));
    }

    public static function connectionString(string $content): ?string
    {
        return preg_match('/^\s*set\s+mysql_connection_string\s+"?([^"\r\n]*)"?/mi', $content, $m) && trim($m[1]) !== '' ? trim($m[1]) : null;
    }

    public static function setConnectionString(string $content, string $url): string
    {
        $line = 'set mysql_connection_string "' . $url . '"';
        if (preg_match('/^\s*set\s+mysql_connection_string\b.*$/mi', $content)) {
            return preg_replace('/^\s*set\s+mysql_connection_string\b.*$/mi', str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content, 1);
        }

        return rtrim($content) . "\n\n# Database (sat op af Nodexa)\n" . $line . "\n";
    }

    /** Move "ensure <name>" before the first other ensure/start line. */
    public static function ensureFirst(string $content, string $name): string
    {
        $lines = preg_split('/\r?\n/', $content);
        $lines = array_values(array_filter($lines, fn ($l) => !preg_match('/^\s*(ensure|start)\s+' . preg_quote($name, '/') . '\s*$/i', $l)));
        $first = null;
        foreach ($lines as $i => $l) {
            if (preg_match('/^\s*(ensure|start)\s+\S+/i', $l)) {
                $first = $i;
                break;
            }
        }
        if ($first === null) {
            $lines[] = 'ensure ' . $name;
        } else {
            array_splice($lines, $first, 0, ['ensure ' . $name]);
        }

        return implode("\n", $lines);
    }
}
