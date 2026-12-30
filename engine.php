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
const UNITS = ['g' => '100 g', 'each' => 'One item'];

const MEAL_TYPES = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];

function load_foods(): array
{
    $foods = [];
    foreach (db()->query('SELECT * FROM foods ORDER BY name') as $food) {
        $foods[$food['id']] = $food;
    }
    return $foods;
}

/** All meals, newest date first. */
function load_meals(): array
{
    return db()->query("SELECT * FROM meals
        ORDER BY `date` DESC, FIELD(`type`, 'Breakfast', 'Lunch', 'Dinner', 'Snack'), created")->fetchAll();
}

function load_profile(): array
{
    $profile = db()->query('SELECT sex, age, height, weight, activity, goal FROM profile WHERE id = 1')->fetch();
    return $profile ?: [];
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
    $unit = (string) ($in['unit'] ?? $food['unit']);
    if (!isset(UNITS[$unit])) throw new InvalidArgumentException('Choose grams or items.');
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
        'created'  => date('Y-m-d H:i:s'),
    ];
    foreach ($values as $key => $value) {
        $meal[$key] = $value === null ? null : round($value * $quantity / ($unit === 'g' ? 100 : 1), 2);
    }

    insert_row('meals', $meal);

    if (!empty($in['remember'])) {
        $row = ['unit' => $unit] + $values;
        $columns = implode(' = ?, ', array_keys($row)) . ' = ?';
        db()->prepare("UPDATE foods SET $columns WHERE id = ?")->execute([...array_values($row), $food['id']]);
    }

    return $date;
}

function delete_meal(string $id): void
{
    db()->prepare('DELETE FROM meals WHERE id = ?')->execute([$id]);
}

/** Saves a new food and returns its key. */
function add_food(array $in): string
{
    $name = trim((string) ($in['name'] ?? ''));
    $unit = (string) ($in['unit'] ?? '');
    if ($name === '' || mb_strlen($name) > 60) throw new InvalidArgumentException('Give the food a name of up to 60 characters.');
    if (!isset(UNITS[$unit])) throw new InvalidArgumentException('Choose whether the values are for one item or for 100 g.');

    $key = 'food_' . bin2hex(random_bytes(4));
    try {
        insert_row('foods', ['id' => $key, 'name' => $name, 'unit' => $unit] + read_values($in, $unit));
    } catch (PDOException $ex) {
        // 1062 = duplicate value; names are unique regardless of capitals.
        if (($ex->errorInfo[1] ?? 0) !== 1062) throw $ex;
        throw new InvalidArgumentException("$name is already in your food list.");
    }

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

// key => [label, TDEE multiplier]
const ACTIVITY = [
    'sedentary' => ['Mostly sitting, little exercise', 1.2],
    'light'     => ['Light exercise 1–3 days a week', 1.375],
    'moderate'  => ['Moderate exercise 3–5 days a week', 1.55],
    'active'    => ['Hard exercise 6–7 days a week', 1.725],
    'very'      => ['Physical job or training twice a day', 1.9],
];

// kcal added to TDEE => label. The weekly rates are rough estimates.
const GOALS = [
    -500 => 'Lose weight, about 0.5 kg a week',
    -250 => 'Lose weight slowly, about 0.25 kg a week',
    0    => 'Keep my weight',
    250  => 'Gain weight slowly, about 0.25 kg a week',
    500  => 'Gain weight, about 0.5 kg a week',
];

function bmi(float $kg, float $cm): float
{
    return $kg / (($cm / 100) ** 2);
}

function save_profile(array $in): void
{
    $sex      = (string) ($in['sex'] ?? '');
    $age      = filter_var($in['age'] ?? '', FILTER_VALIDATE_INT);
    $height   = filter_var($in['height'] ?? '', FILTER_VALIDATE_FLOAT);
    $weight   = filter_var($in['weight'] ?? '', FILTER_VALIDATE_FLOAT);
    $activity = (string) ($in['activity'] ?? '');
    $goal     = filter_var($in['goal'] ?? '', FILTER_VALIDATE_INT);

    if (!in_array($sex, ['male', 'female'], true)) throw new InvalidArgumentException('Choose male or female; the formula needs it.');
    if ($age === false || $age < 18 || $age > 100) throw new InvalidArgumentException('These formulas are for adults. Enter an age from 18 to 100.');
    if ($height === false || $height < 120 || $height > 230) throw new InvalidArgumentException('Enter your height in centimetres, from 120 to 230.');
    if ($weight === false || $weight < 30 || $weight > 300) throw new InvalidArgumentException('Enter your weight in kilograms, from 30 to 300.');
    if (!isset(ACTIVITY[$activity])) throw new InvalidArgumentException('Choose how active you are.');
    if ($goal === false || !isset(GOALS[$goal])) throw new InvalidArgumentException('Choose a goal.');
    if ($goal < 0 && bmi($weight, $height) < 18.5) {
        throw new InvalidArgumentException('Your BMI is below 18.5 (underweight), so a calorie deficit is not offered. Please speak to a doctor or dietitian.');
    }

    $profile = compact('sex', 'age', 'height', 'weight', 'activity', 'goal');
    $row = ['id' => 1] + $profile;
    db()->prepare('REPLACE INTO profile (' . implode(', ', array_keys($row)) . ') VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute(array_values($row));
}

/** BMI, BMR (Mifflin-St Jeor), TDEE and the daily calorie target. */
function body_numbers(array $p): array
{
    $bmi = round(bmi($p['weight'], $p['height']), 1);
    $category = $bmi < 18.5 ? 'Underweight' : ($bmi < 25 ? 'Healthy range' : ($bmi < 30 ? 'Overweight' : 'Obese'));
    $bmr = 10 * $p['weight'] + 6.25 * $p['height'] - 5 * $p['age'] + ($p['sex'] === 'male' ? 5 : -161);
    $tdee = (int) round($bmr * ACTIVITY[$p['activity']][1]);
    $target = $tdee + $p['goal'];

    // A deficit never takes the target under a common minimum.
    $floor = min($tdee, $p['sex'] === 'male' ? 1500 : 1200);
    $limited = $p['goal'] < 0 && $target < $floor;
    if ($limited) $target = $floor;

    return compact('bmi', 'category', 'bmr', 'tdee', 'target', 'limited');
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
