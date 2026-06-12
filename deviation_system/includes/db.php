<?php
require_once __DIR__ . '/config.php';

// Singleton PDO connection
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die('<div style="font-family:sans-serif;padding:30px;color:#c00">
                 <h2>Database Connection Failed</h2>
                 <p>' . htmlspecialchars($e->getMessage()) . '</p>
                 <p>Please check <code>includes/config.php</code> and ensure the database is running.</p>
                 </div>');
        }
    }
    return $pdo;
}

// Convenience query helpers
function dbQuery(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function dbFetch(string $sql, array $params = []): ?array {
    return dbQuery($sql, $params)->fetch() ?: null;
}

function dbFetchAll(string $sql, array $params = []): array {
    return dbQuery($sql, $params)->fetchAll();
}

function dbInsert(string $table, array $data): int {
    $cols = implode(',', array_map(fn($c) => "`$c`", array_keys($data)));
    $phs  = implode(',', array_fill(0, count($data), '?'));
    dbQuery("INSERT INTO `$table` ($cols) VALUES ($phs)", array_values($data));
    return (int) db()->lastInsertId();
}

function dbUpdate(string $table, array $data, string $where, array $whereParams = []): void {
    $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($data)));
    dbQuery("UPDATE `$table` SET $set WHERE $where",
            array_merge(array_values($data), $whereParams));
}
