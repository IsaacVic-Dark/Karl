<?php

// Copies the JSON files in data/ into MySQL. Run once: php migrate.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/engine.php';

function json_file(string $name): array
{
    $file = __DIR__ . "/data/$name";
    if (!file_exists($file)) {
        echo "Note: data/$name not found, skipping it.\n";
        return [];
    }
    $data = json_decode(file_get_contents($file), true);
    if (!is_array($data)) {
        exit("data/$name is not valid JSON. Nothing was imported.\n");
    }
    return $data;
}

$foods = json_file('data.json')['data'] ?? [];
$meals = json_file('meals.json');
$profile = json_file('profile.json');

// Create the database and tables.
$name = str_replace('`', '', db_config()['database']);
$server = db_connect(false);
$server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
foreach (explode(';', preg_replace('/--.*$/m', '', file_get_contents(__DIR__ . '/schema.sql'))) as $sql) {
    if (trim($sql) !== '') db()->exec($sql);
}

// Importing twice would bring back meals you have since deleted.
if (db()->query('SELECT (SELECT COUNT(*) FROM foods) + (SELECT COUNT(*) FROM meals) + (SELECT COUNT(*) FROM profile)')->fetchColumn() > 0) {
    exit("The database already has data, so nothing was imported.\n");
}

// All or nothing: a failure part way leaves the tables empty.
db()->beginTransaction();
try {
    foreach ($foods as $id => $food) {
        $unit = $food['unit'] ?? 'g';
        $per = $unit === 'g' ? 100 : 1;
        $row = ['id' => $id, 'name' => $food['name'], 'unit' => $unit];
        foreach (NUTRIENTS as $key => $_) {
            $row[$key] = isset($food[$key]) ? $food[$key] * $per / ($food['quantity'] ?? $per) : null;
        }
        insert_row('foods', $row);
    }
    foreach ($meals as $meal) {
        $row = [
            'id'       => $meal['id'],
            'date'     => $meal['date'],
            'type'     => $meal['type'],
            'food'     => $meal['food'],
            'quantity' => $meal['quantity'] ?? $meal['grams'],
            'unit'     => $meal['unit'] ?? 'g',
            'created'  => date('Y-m-d H:i:s', strtotime($meal['created'])),
        ];
        foreach (NUTRIENTS as $key => $_) {
            $row[$key] = $meal[$key] ?? null;
        }
        insert_row('meals', $row);
    }
    if ($profile) {
        insert_row('profile', ['id' => 1] + $profile);
    }
    db()->commit();
} catch (Throwable $ex) {
    db()->rollBack();
    exit('Import failed, nothing was imported: ' . $ex->getMessage() . "\n");
}

printf("Imported %d foods, %d meals and %d profile.\n", count($foods), count($meals), $profile ? 1 : 0);
