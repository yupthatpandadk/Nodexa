<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use PDO;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Server;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;

class DatabaseBrowserController extends ClientApiController
{
    private function database(Request $request, Server $server, Database $database): Database
    {
        abort_unless($database->server_id === $server->id, 404);
        // SQL access is equivalent to possessing the database credentials.
        // A server subuser without both permissions must not use this browser.
        abort_unless($request->user()->can(\Pterodactyl\Models\Permission::ACTION_DATABASE_READ, $server)
            && $request->user()->can(\Pterodactyl\Models\Permission::ACTION_DATABASE_VIEW_PASSWORD, $server), 403);
        $database->loadMissing('host');

        return $database;
    }

    private function pdo(Database $database, bool $buffered = true): PDO
    {
        $host = $database->host;
        // Pterodactyl encrypts database passwords with Encrypter::encrypt(),
        // which serializes the plaintext before encryption. decryptString() uses
        // unserialize=false and would therefore return the serialized payload
        // (for example s:24:"...") as the MariaDB password, causing error 1045.
        // decrypt() mirrors Pterodactyl's own DatabaseManagementService exactly.
        $password = Crypt::decrypt((string) $database->password);
        abort_unless(is_string($password), 500, 'Unable to decrypt database credentials.');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host->host, $host->port, $database->database);

        return new PDO($dsn, $database->username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            (PHP_VERSION_ID >= 80400 ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY) => $buffered,
        ]);
    }

    private function identifier(string $value): string
    {
        if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 64 || preg_match('/[\x00-\x1f\x7f]/u', $value)) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(422, 'Invalid database identifier.');
        }
        return chr(96) . str_replace(chr(96), chr(96).chr(96), $value) . chr(96);
    }

    private function validateRowValues(array $values): void
    {
        foreach ($values as $column => $value) {
            abort_unless(is_string($column) || is_int($column), 422, 'Invalid column.');
            abort_unless(is_scalar($value) || $value === null, 422, 'Database values must be scalar or NULL.');
        }
    }

    private function primaryKeys(PDO $pdo, string $tableSql): array
    {
        $keys = $pdo->query("SHOW INDEX FROM {$tableSql} WHERE Key_name = 'PRIMARY'")->fetchAll();
        usort($keys, fn ($a, $b) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);
        return array_map(fn ($key) => (string) $key['Column_name'], $keys);
    }

    private function rowIdentity(Request $request, PDO $pdo, string $tableSql): array
    {
        $primary = $this->primaryKeys($pdo, $tableSql);
        $keys = $request->input('keys');
        // Older clients may still submit the single-key format.
        if ($keys === null && count($primary) === 1 && $request->input('key') === $primary[0]) {
            $keys = [$primary[0] => $request->input('key_value')];
        }
        abort_unless($primary && is_array($keys) && count($keys) === count($primary), 422, 'All primary key values are required.');
        $params = [];
        foreach ($primary as $column) {
            abort_unless(array_key_exists($column, $keys) && is_scalar($keys[$column]), 422, 'Invalid primary key.');
            $params[] = $keys[$column];
        }
        return [implode(' AND ', array_map(fn ($column) => $this->identifier($column) . ' = ?', $primary)), $params];
    }

    public function tables(Request $request, Server $server, Database $database): array
    {
        $database = $this->database($request, $server, $database);
        $pdo = $this->pdo($database);
        // Query information_schema explicitly for the database selected by the
        // connection. This is more reliable than SHOW TABLE STATUS across
        // MariaDB/MySQL versions and avoids depending on column-name casing.
        $currentDatabase = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        abort_if($currentDatabase === '', 422, 'No database is selected.');

        $statement = $pdo->prepare(
            'SELECT TABLE_NAME AS name, TABLE_ROWS AS row_count, ENGINE AS engine, TABLE_COLLATION AS collation '
            . 'FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME'
        );
        $statement->execute([$currentDatabase]);
        $tables = $statement->fetchAll();

        return [
            'data' => array_map(fn ($row) => [
                'name' => (string) $row['name'],
                'rows' => (int) ($row['row_count'] ?? 0),
                'engine' => $row['engine'] ?? null,
                'collation' => $row['collation'] ?? null,
            ], $tables),
            'meta' => [
                'database' => $currentDatabase,
                'table_count' => count($tables),
            ],
        ];
    }

    public function table(Request $request, Server $server, Database $database, string $table): array
    {
        $database = $this->database($request, $server, $database);
        $pdo = $this->pdo($database, false);
        $tableSql = $this->identifier($table);
        $columns = $pdo->query("SHOW COLUMNS FROM {$tableSql}")->fetchAll();
        $primary = $this->primaryKeys($pdo, $tableSql);
        $page = min(100000000, max(1, (int) $request->query('page', 1)));
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $search = trim((string) $request->query('search', ''));

        $where = '';
        $params = [];
        if ($search !== '') {
            $parts = [];
            foreach ($columns as $column) {
                $parts[] = 'CAST('.$this->identifier($column['Field']).' AS CHAR) LIKE ?';
                $params[] = '%'.$search.'%';
            }
            $where = ' WHERE '.implode(' OR ', $parts);
        }

        $count = $pdo->prepare("SELECT COUNT(*) FROM {$tableSql}{$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $count->closeCursor();
        $page = min($page, max(1, (int) ceil($total / $perPage)));
        $offset = ($page - 1) * $perPage;
        $order = $primary ? ' ORDER BY ' . implode(',', array_map([$this, 'identifier'], $primary)) : '';
        $stmt = $pdo->prepare("SELECT * FROM {$tableSql}{$where}{$order} LIMIT {$perPage} OFFSET {$offset}");
        $stmt->execute($params);

        $rows = [];
        $bytes = 0;
        while (($row = $stmt->fetch()) !== false) {
            $encoded = json_encode($row);
            abort_if($encoded === false, 422, 'Binary data cannot be safely edited in the visual table browser. Use SQL with HEX() for inspection.');
            $bytes += strlen($encoded);
            abort_if($bytes > 2 * 1024 * 1024, 413, 'This page is too large. Select fewer rows per page or use SQL to select individual columns.');
            $rows[] = $row;
        }
        $stmt->closeCursor();

        return ['data' => $rows, 'meta' => [
            'columns' => $columns, 'primary_key' => count($primary) === 1 ? $primary[0] : null, 'primary_keys' => $primary, 'page' => $page,
            'per_page' => $perPage, 'total' => $total,
        ]];
    }

    public function storeRow(Request $request, Server $server, Database $database, string $table): array
    {
        $database = $this->database($request, $server, $database);
        $pdo = $this->pdo($database);
        $values = $request->input('values', []);
        abort_unless(is_array($values) && count($values), 422, 'No values supplied.');
        $this->validateRowValues($values);
        $columns = array_keys($values);
        $sql = 'INSERT INTO '.$this->identifier($table).' ('.implode(',', array_map([$this, 'identifier'], $columns)).') VALUES ('.implode(',', array_fill(0, count($columns), '?')).')';
        $pdo->prepare($sql)->execute(array_values($values));
        return ['success' => true, 'insert_id' => $pdo->lastInsertId()];
    }

    public function updateRow(Request $request, Server $server, Database $database, string $table): array
    {
        $database = $this->database($request, $server, $database);
        $pdo = $this->pdo($database);
        $tableSql = $this->identifier($table);
        [$where, $params] = $this->rowIdentity($request, $pdo, $tableSql);
        $values = $request->input('values', []);
        abort_unless(is_array($values) && count($values), 422);
        $this->validateRowValues($values);
        $sets = implode(',', array_map(fn ($c) => $this->identifier($c).' = ?', array_keys($values)));
        $sql = 'UPDATE '.$tableSql.' SET '.$sets.' WHERE '.$where.' LIMIT 1';
        $pdo->prepare($sql)->execute([...array_values($values), ...$params]);
        return ['success' => true];
    }

    public function deleteRow(Request $request, Server $server, Database $database, string $table): array
    {
        $database = $this->database($request, $server, $database);
        $pdo = $this->pdo($database);
        $tableSql = $this->identifier($table);
        [$where, $params] = $this->rowIdentity($request, $pdo, $tableSql);
        $stmt = $pdo->prepare('DELETE FROM '.$tableSql.' WHERE '.$where.' LIMIT 1');
        $stmt->execute($params);
        return ['success' => true];
    }

    public function executeSql(Request $request, Server $server, Database $database): array|\Illuminate\Http\JsonResponse
    {
        $database = $this->database($request, $server, $database);
        $sql = trim((string) $request->input('sql', ''));
        abort_if($sql === '', 422, 'SQL query is required.');
        abort_if(strlen($sql) > 1024 * 1024, 413, 'SQL query is too large.');

        $pdo = $this->pdo($database, false);
        $started = microtime(true);

        try {
            $statement = $pdo->prepare($sql);
            $statement->execute();

            $rows = [];
            $columns = [];
            $truncated = false;
            $bytes = 0;
            $affected = $statement->rowCount();
            if ($statement->columnCount() > 0) {
                while (($row = $statement->fetch()) !== false) {
                    $bytes += strlen(json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE) ?: '');
                    if (count($rows) >= 500 || $bytes > 2 * 1024 * 1024) {
                        $truncated = true;
                        break;
                    }
                    $rows[] = $row;
                }
                $columns = count($rows) ? array_keys($rows[0]) : [];
                $statement->closeCursor();
            }

            return [
                'success' => true,
                'data' => $rows,
                'meta' => [
                    'columns' => $columns,
                    'affected_rows' => $affected,
                    'returned_rows' => count($rows),
                    'truncated' => $truncated,
                    'duration_ms' => round((microtime(true) - $started) * 1000, 2),
                ],
            ];
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    public function importSql(Request $request, Server $server, Database $database): array|\Illuminate\Http\JsonResponse
    {
        $database = $this->database($request, $server, $database);
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        abort_unless($file && $file->isValid(), 422, 'Invalid SQL file.');
        abort_unless(strtolower($file->getClientOriginalExtension()) === 'sql', 422, 'Only .sql files are supported.');

        $sql = file_get_contents($file->getRealPath());
        abort_if($sql === false || trim($sql) === '', 422, 'The SQL file is empty.');

        $pdo = $this->pdo($database);
        $started = microtime(true);

        try {
            $pdo->beginTransaction();
            $pdo->exec($sql);
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }

            return [
                'success' => true,
                'meta' => [
                    'filename' => $file->getClientOriginalName(),
                    'size' => $file->getSize(),
                    'duration_ms' => round((microtime(true) - $started) * 1000, 2),
                ],
            ];
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return response()->json([
                'success' => false,
                'error' => 'Import failed; some statements may already have committed. Verify the database or restore a backup before retrying. ' . $exception->getMessage(),
            ], 422);
        }
    }

}
