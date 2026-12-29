<?php

date_default_timezone_set('Africa/Nairobi');

const FOODS_FILE = __DIR__ . '/data/data.json';
const MEALS_FILE = __DIR__ . '/data/meals.json';
const LOCK_FILE  = __DIR__ . '/data/.lock';

// Stored key => [label, unit, decimals]
const NUTRIENTS = [
    'calories'      => ['Energy', 'kcal', 0],
    'protein'       => ['Protein', 'g', 1],
    'fat'           => ['Fat', 'g', 1],
    'carbohydrates' => ['Carbs', 'g', 1],
    'fibre'         => ['Fibre', 'g', 1],
];

const REQUIRED = ['calories', 'protein'];

// 'each' = values are for one item (a banana); 'g' = values are for 100 g.
const UNITS = ['each' => 'One item', 'g' => '100 g'];

const MEAL_TYPES = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];

function read_json(string $file, array $default): array
{
    if (!file_exists($file)) {
        return $default;
    }
    $data = json_decode(file_get_contents($file), true);
    // Stop here rather than overwrite a damaged file with an empty one.
    if (!is_array($data)) {
        throw new RuntimeException(basename($file) . ' is not valid JSON. Fix or restore it before continuing.');
    }
    return $data;
}

function write_json(string $file, array $data): void
{
    $tmp = $file . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (file_put_contents($tmp, $json) === false || !rename($tmp, $file)) {
        throw new RuntimeException('Could not save. Check that the data folder is writable.');
    }
}

/** Runs a change while holding a lock, so two saves cannot overwrite each other. */
function with_lock(callable $change): void
{
    $lock = fopen(LOCK_FILE, 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Could not save. Check that the data folder is writable.');
    }
    try {
        $change();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function load_foods(): array
{
    $foods = read_json(FOODS_FILE, ['data' => []])['data'] ?? [];
    foreach ($foods as &$food) {
        $food['unit'] ??= 'g';
    }
    unset($food);
    uasort($foods, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $foods;
}

/** All meals, newest date first. */
function load_meals(): array
{
    $meals = read_json(MEALS_FILE, []);
    // Meals saved by the earlier version only have a weight in grams.
    foreach ($meals as &$meal) {
        $meal['unit'] ??= 'g';
        $meal['quantity'] ??= $meal['grams'];
    }
    unset($meal);
    $order = array_flip(MEAL_TYPES);
    usort($meals, fn($a, $b) =>
        [$b['date'], $order[$a['type']] ?? 9, $a['created']] <=> [$a['date'], $order[$b['type']] ?? 9, $b['created']]);
    return $meals;
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

/** Checks the nutrition fields of either form. */
function read_values(array $in, string $unit): array
{
    // A blank optional value is stored as null (unknown), which is not the same as 0.
    $values = [];
    foreach (NUTRIENTS as $key => [$label]) {
        $raw = trim((string) ($in[$key] ?? ''));
        if ($raw === '' && !in_array($key, REQUIRED, true)) {
            $values[$key] = null;
            continue;
        }
        $max = $key === 'calories' ? ($unit === 'g' ? 900 : 5000) : ($unit === 'g' ? 100 : 500);
        $value = filter_var($raw, FILTER_VALIDATE_FLOAT);
        if ($value === false || $value < 0 || $value > $max) {
            throw new InvalidArgumentException("$label must be a number from 0 to $max.");
        }
        $values[$key] = $value;
    }
    return $values;
}

function add_meal(array $in): string
{
    $food     = load_foods()[$in['food'] ?? ''] ?? null;
    $quantity = filter_var($in['quantity'] ?? '', FILTER_VALIDATE_FLOAT);
    $date     = (string) ($in['date'] ?? '');
    $type     = (string) ($in['type'] ?? '');

    if (!$food) throw new InvalidArgumentException('Choose a food from the list.');
    $unit = $food['unit'];
    $maxQuantity = $unit === 'g' ? 5000 : 100;
    if ($quantity === false || $quantity <= 0 || $quantity > $maxQuantity) {
        throw new InvalidArgumentException("Enter a quantity above 0 and no more than $maxQuantity.");
    }
    if (!valid_date($date) || $date > date('Y-m-d')) throw new InvalidArgumentException('Enter a date that is today or earlier.');
    if (!in_array($type, MEAL_TYPES, true)) throw new InvalidArgumentException('Choose which meal this was.');

    // These start as the saved values but can be changed for this meal only.
    $values = read_values($in, $unit);

    // The record keeps its own copy, so editing a food later does not rewrite history.
    $meal = [
        'id'       => bin2hex(random_bytes(8)),
        'date'     => $date,
        'type'     => $type,
        'food'     => $food['name'],
        'quantity' => $quantity,
        'unit'     => $unit,
        'created'  => date('c'),
    ];
    foreach ($values as $key => $value) {
        $meal[$key] = $value === null ? null : round($value * $quantity / ($unit === 'g' ? 100 : 1), 2);
    }

    with_lock(function () use ($meal) {
        $meals = read_json(MEALS_FILE, []);
        $meals[] = $meal;
        write_json(MEALS_FILE, $meals);
    });

    return $date;
}

function delete_meal(string $id): void
{
    with_lock(function () use ($id) {
        $meals = read_json(MEALS_FILE, []);
        write_json(MEALS_FILE, array_values(array_filter($meals, fn($m) => $m['id'] !== $id)));
    });
}

/** Saves a new food and returns its key. */
function add_food(array $in): string
{
    $name = trim((string) ($in['name'] ?? ''));
    $unit = (string) ($in['unit'] ?? '');
    if ($name === '' || mb_strlen($name) > 60) throw new InvalidArgumentException('Give the food a name of up to 60 characters.');
    if (!isset(UNITS[$unit])) throw new InvalidArgumentException('Choose whether the values are for one item or for 100 g.');

    $food = ['name' => $name, 'unit' => $unit, 'quantity' => $unit === 'g' ? 100 : 1] + read_values($in, $unit);
    $key = 'food_' . bin2hex(random_bytes(4));

    with_lock(function () use ($food, $key) {
        $file = read_json(FOODS_FILE, ['data' => []]);
        foreach ($file['data'] as $existing) {
            if (mb_strtolower($existing['name']) === mb_strtolower($food['name'])) {
                throw new InvalidArgumentException($food['name'] . ' is already in your food list.');
            }
        }
        $file['data'][$key] = $food;
        write_json(FOODS_FILE, $file);
    });

    return $key;
}

/** Sum of the known values, and how many meals had no value for each nutrient. */
function totals(array $meals): array
{
    $sum = $missing = [];
    foreach (NUTRIENTS as $key => $_) {
        $known = array_filter(array_column($meals, $key), fn($v) => $v !== null);
        $missing[$key] = count($meals) - count($known);
        $sum[$key] = $meals && !$known ? null : array_sum($known);
    }
    return [$sum, $missing];
}

function export_csv(array $meals): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="meals-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    $head = ['Date', 'Meal', 'Food', 'Quantity', 'Unit'];
    foreach (NUTRIENTS as [$label, $unit]) $head[] = "$label ($unit)";
    fputcsv($out, $head, ',', '"', '');
    foreach (array_reverse($meals) as $m) {
        // Keep spreadsheets from treating a food name as a formula.
        $name = preg_match('/^[=+\-@]/', $m['food']) ? "'" . $m['food'] : $m['food'];
        $row = [$m['date'], $m['type'], $name, $m['quantity'], $m['unit'] === 'g' ? 'g' : 'item'];
        foreach (NUTRIENTS as $key => $_) $row[] = $m[$key] ?? '';
        fputcsv($out, $row, ',', '"', '');
    }
}
