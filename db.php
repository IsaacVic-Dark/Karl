<?php

function db_config(): array
{
    return require __DIR__ . '/config.php';
}

function db_connect(bool $selectDatabase = true): PDO
{
    $c = db_config();
    $dsn = "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4";
    if ($selectDatabase) {
        $dsn .= ";dbname={$c['database']}";
    }
    try {
        return new PDO($dsn, $c['user'], $c['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $ex) {
        // Do not show connection details on the page.
        error_log($ex->getMessage());
        http_response_code(500);
        exit('Cannot connect to the database. Check that MySQL is running in Laragon, that config.php is correct and that you have run migrate.php.' . PHP_EOL);
    }
}

/** One shared connection per request. */
function db(): PDO
{
    static $pdo = null;
    return $pdo ??= db_connect();
}

/** Inserts an array as a row. Column names come from the code, never from the user. */
function insert_row(string $table, array $row): void
{
    $columns = '`' . implode('`, `', array_keys($row)) . '`';
    $marks = implode(', ', array_fill(0, count($row), '?'));
    db()->prepare("INSERT INTO $table ($columns) VALUES ($marks)")->execute(array_values($row));
}
