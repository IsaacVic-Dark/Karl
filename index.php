<?php
require __DIR__ . '/engine.php';

session_start();
$_SESSION['token'] ??= bin2hex(random_bytes(16));

function e($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function num(?float $value, string $key): string { return $value === null ? '–' : number_format($value, NUTRIENTS[$key][2]); }
function nice_date(string $date): string
{
    if ($date === date('Y-m-d')) return 'Today';
    if ($date === date('Y-m-d', strtotime('-1 day'))) return 'Yesterday';
    return date('D j M Y', strtotime($date));
}

// Handle form posts, then redirect so a refresh never saves twice.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], (string) ($_POST['token'] ?? ''))) {
        http_response_code(400);
        exit('This page expired. Go back, reload and try again.');
    }
    $day = (string) ($_POST['day'] ?? date('Y-m-d'));
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_meal') {
            $day = add_meal($_POST);
            $_SESSION['flash'] = ['ok' => 'Meal saved.'];
        } elseif ($action === 'delete_meal') {
            delete_meal((string) ($_POST['id'] ?? ''));
            $_SESSION['flash'] = ['ok' => 'Meal deleted.'];
        } elseif ($action === 'add_food') {
            // Select the new food in the meal form, ready for a quantity.
            $key = add_food($_POST);
            $_SESSION['flash'] = ['ok' => 'Food added. Enter the quantity and save the meal.', 'old' => ['food' => $key]];
        } elseif ($action === 'save_profile') {
            save_profile($_POST);
            $_SESSION['flash'] = ['ok' => 'Target updated.'];
        }
    } catch (InvalidArgumentException $ex) {
        $_SESSION['flash'] = ['error' => $ex->getMessage(), 'old' => $_POST];
    }
    header('Location: index.php?day=' . urlencode($day));
    exit;
}

$meals = load_meals();
if (isset($_GET['export'])) {
    export_csv($meals);
    exit;
}

$foods = load_foods();
$flash = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);
$old = $flash['old'] ?? [];
$failed = $old['action'] ?? '';
$mealOld = in_array($failed, ['add_food', 'save_profile'], true) ? [] : $old;
$profile = load_profile();
$body = $profile ? body_numbers($profile) : null;
$profileForm = $failed === 'save_profile' ? $old : $profile;
$eatenByDate = [];
$foodOld = $failed === 'add_food' ? $old : [];

$day = (string) ($_GET['day'] ?? '');
if (!valid_date($day)) $day = date('Y-m-d');

$byDate = [];
foreach ($meals as $meal) $byDate[$meal['date']][] = $meal;
foreach ($byDate as $date => $rows) $eatenByDate[$date] = totals($rows)[0]['calories'];
[$dayTotals, $dayMissing] = totals($byDate[$day] ?? []);
$dayCount = count($byDate[$day] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meal record</title>
    <link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
</head>
<body class="bg-white text-neutral-900 antialiased">
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6">

    <header class="flex items-baseline justify-between border-b-4 border-neutral-900 pb-2">
        <h1 class="text-2xl font-bold tracking-tight">Meal record</h1>
        <p class="text-sm text-neutral-600"><?= e(date('l, j F Y')) ?></p>
    </header>

    <?php if (isset($flash['ok'])): ?>
        <p role="status" class="mt-4 border-l-4 border-green-700 bg-green-50 px-3 py-2 text-sm"><?= e($flash['ok']) ?></p>
    <?php elseif (isset($flash['error'])): ?>
        <p role="alert" class="mt-4 border-l-4 border-red-700 bg-red-50 px-3 py-2 text-sm"><?= e($flash['error']) ?></p>
    <?php endif ?>

    <div class="mt-6 grid gap-10 md:grid-cols-[1fr_17rem]">
        <section>
            <h2 class="section-title">Add a meal</h2>
            <form method="POST" action="index.php" class="mt-3 grid gap-4 sm:grid-cols-2">
                <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                <input type="hidden" name="action" value="add_meal">
                <label class="field sm:col-span-2">Food
                    <select name="food" required class="control">
                        <option value="">Choose a food</option>
                        <?php foreach ($foods as $key => $food): ?>
                            <option value="<?= e($key) ?>" <?= ($mealOld['food'] ?? '') === $key ? 'selected' : '' ?>><?= e($food['name']) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label class="field">Measure in
                    <select name="unit" class="control">
                        <option value="g" <?= ($mealOld['unit'] ?? 'g') === 'g' ? 'selected' : '' ?>>Grams</option>
                        <option value="each" <?= ($mealOld['unit'] ?? '') === 'each' ? 'selected' : '' ?>>Items (how many)</option>
                    </select>
                </label>
                <label class="field"><span id="quantity-label">Quantity (grams)</span>
                    <input type="number" name="quantity" min="0" step="any" inputmode="decimal" required class="control" value="<?= e($mealOld['quantity'] ?? '') ?>">
                </label>
                <fieldset class="grid grid-cols-2 gap-3 sm:col-span-2 sm:grid-cols-5">
                    <legend class="mb-2 text-sm text-neutral-600"><strong id="basis" class="text-neutral-900">Nutrition</strong>. Filled in from the food; change anything for this meal. Fat, carbs and fibre are optional.</legend>
                    <?php foreach (NUTRIENTS as $key => [$label, $unit]): ?>
                        <label class="field"><?= $label ?> (<?= $unit ?>)
                            <input type="number" name="<?= $key ?>" min="0" step="any" inputmode="decimal" <?= in_array($key, REQUIRED, true) ? 'required' : '' ?> class="control" value="<?= e($mealOld[$key] ?? '') ?>">
                        </label>
                    <?php endforeach ?>
                </fieldset>
                <div id="switched" class="hidden text-sm sm:col-span-2">
                    <p id="switched-note" class="text-neutral-600"></p>
                    <label class="mt-1 flex items-center gap-2 font-semibold">
                        <input type="checkbox" name="remember" value="1" class="size-4 accent-green-800" <?= empty($mealOld['remember']) ? '' : 'checked' ?>>
                        Remember this for next time
                    </label>
                </div>
                <div class="border-y-2 border-neutral-900 py-2 sm:col-span-2" aria-live="polite">
                    <p class="text-sm font-bold">This meal</p>
                    <dl class="mt-1 grid grid-cols-3 gap-2 tabular-nums sm:grid-cols-5">
                        <?php foreach (NUTRIENTS as $key => [$label, $unit]): ?>
                            <div>
                                <dt class="text-sm text-neutral-600"><?= $label ?></dt>
                                <dd class="text-lg font-bold" data-total="<?= $key ?>" data-unit="<?= $unit ?>" data-decimals="<?= NUTRIENTS[$key][2] ?>">–</dd>
                            </div>
                        <?php endforeach ?>
                    </dl>
                    <p id="day-after" class="mt-2 text-sm font-semibold"></p>
                </div>
                <label class="field">Meal
                    <select name="type" required class="control">
                        <?php
                        $hour = (int) date('G');
                        $guess = $mealOld['type'] ?? ($hour < 11 ? 'Breakfast' : ($hour < 16 ? 'Lunch' : 'Dinner'));
                        foreach (MEAL_TYPES as $type): ?>
                            <option <?= $guess === $type ? 'selected' : '' ?>><?= $type ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label class="field">Date
                    <input type="date" name="date" required class="control" max="<?= date('Y-m-d') ?>" value="<?= e($mealOld['date'] ?? $day) ?>">
                </label>
                <div class="flex items-end">
                    <button class="button w-full">Save meal</button>
                </div>
            </form>

            <details class="mt-5 border-t border-neutral-300 pt-3" <?= $failed === 'add_food' ? 'open' : '' ?>>
                <summary class="cursor-pointer text-sm font-semibold text-green-800">Food not listed? Add it</summary>
                <form method="POST" action="index.php" class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                    <input type="hidden" name="action" value="add_food">
                    <input type="hidden" name="day" value="<?= e($day) ?>">
                    <label class="field col-span-2 sm:col-span-3">Name
                        <input type="text" name="name" maxlength="60" required placeholder="e.g. Banana" class="control" value="<?= e($foodOld['name'] ?? '') ?>">
                    </label>
                    <label class="field col-span-2">Values are for
                        <select name="unit" class="control">
                            <?php foreach (UNITS as $unit => $label): ?>
                                <option value="<?= $unit ?>" <?= ($foodOld['unit'] ?? 'g') === $unit ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <?php foreach (NUTRIENTS as $key => [$label, $unit]): ?>
                        <label class="field"><?= $label ?> (<?= $unit ?>)
                            <input type="number" name="<?= $key ?>" min="0" step="any" inputmode="decimal" <?= in_array($key, REQUIRED, true) ? 'required' : '' ?> class="control" value="<?= e($foodOld[$key] ?? '') ?>">
                        </label>
                    <?php endforeach ?>
                    <div class="col-span-2 sm:col-span-5"><button class="button">Add food</button></div>
                </form>
            </details>
        </section>

        <div class="grid content-start gap-6">
        <aside class="border-2 border-neutral-900 p-3">
            <h2 class="text-xl font-extrabold leading-tight"><?= e(nice_date($day)) ?></h2>
            <p class="border-b-8 border-neutral-900 pb-1 text-sm"><?= $dayCount ?> <?= $dayCount === 1 ? 'item' : 'items' ?> recorded</p>
            <?php if ($body):
                $eaten = (int) round($dayTotals['calories'] ?? 0);
                $left = $body['target'] - $eaten; ?>
                <div class="border-b-4 border-neutral-900 py-2 tabular-nums">
                    <p class="text-2xl font-extrabold <?= $left < 0 && $profile['goal'] <= 0 ? 'text-red-700' : '' ?>">
                        <?= number_format(abs($left)) ?> kcal <?= $left >= 0 ? ($profile['goal'] > 0 ? 'to go' : 'left') : 'over' ?>
                    </p>
                    <p class="text-sm"><?= number_format($eaten) ?> eaten of <?= number_format($body['target']) ?> target</p>
                    <progress class="bar mt-1" max="<?= $body['target'] ?>" value="<?= min($eaten, $body['target']) ?>" aria-label="Calories eaten against target"></progress>
                </div>
            <?php endif ?>
            <dl class="tabular-nums">
                <?php foreach (NUTRIENTS as $key => [$label, $unit]): ?>
                    <div class="flex justify-between border-b border-neutral-400 py-1.5 last:border-0 <?= $key === 'calories' ? 'border-b-4! border-neutral-900! text-2xl font-extrabold' : '' ?>">
                        <dt class="font-semibold"><?= $label ?></dt>
                        <dd><?= num($dayTotals[$key], $key) ?><?= $dayTotals[$key] === null ? '' : " $unit" . ($dayMissing[$key] ? '*' : '') ?></dd>
                    </div>
                <?php endforeach ?>
            </dl>
            <?php if (array_sum($dayMissing)): ?>
                <p class="mt-2 text-xs text-neutral-600">* or – means some items have no value, so the true total may be higher.</p>
            <?php endif ?>
        </aside>
        <div class="border-t-4 border-neutral-900 pt-2">
            <h2 class="section-title">BMI and calorie target</h2>
            <?php if ($body): ?>
                <dl class="mt-2 text-sm tabular-nums">
                    <?php foreach ([
                        'BMI' => number_format($body['bmi'], 1) . ' · ' . $body['category'],
                        'BMR (at rest)' => number_format($body['bmr']) . ' kcal',
                        'TDEE (daily burn)' => number_format($body['tdee']) . ' kcal',
                        'Daily target' => number_format($body['target']) . ' kcal',
                    ] as $label => $value): ?>
                        <div class="flex justify-between gap-2 border-b border-neutral-300 py-1.5">
                            <dt><?= $label ?></dt><dd class="text-right font-bold"><?= e($value) ?></dd>
                        </div>
                    <?php endforeach ?>
                </dl>
                <?php $diff = $body['target'] - $body['tdee']; ?>
                <?php if (!$body['limited']): ?>
                    <p class="mt-2 text-sm"><?= e(GOALS[$profile['goal']]) ?>.
                        <?= $diff < 0 ? number_format(-$diff) . ' kcal deficit a day.' : ($diff > 0 ? number_format($diff) . ' kcal surplus a day.' : '') ?>
                    </p>
                <?php else: ?>
                    <p class="mt-2 text-sm text-red-700">
                        <?= $diff < 0 ? 'Your deficit is only ' . number_format(-$diff) . ' kcal a day, so weight loss will be slower than the goal you chose.' : 'No deficit is set, because your daily burn is already very low.' ?>
                        Ask a doctor or dietitian about a safe plan.
                    </p>
                <?php endif ?>
            <?php else: ?>
                <p class="mt-2 text-sm">Enter your details to get a daily calorie target.</p>
            <?php endif ?>

            <details class="mt-3" <?= !$profile || $failed === 'save_profile' ? 'open' : '' ?>>
                <summary class="cursor-pointer text-sm font-semibold text-green-800"><?= $profile ? 'Change my details' : 'My details' ?></summary>
                <form method="POST" action="index.php" class="mt-3 grid grid-cols-2 gap-3">
                    <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                    <input type="hidden" name="action" value="save_profile">
                    <input type="hidden" name="day" value="<?= e($day) ?>">
                    <label class="field">Sex
                        <select name="sex" required class="control">
                            <option value="">Choose</option>
                            <?php foreach (['female' => 'Female', 'male' => 'Male'] as $value => $label): ?>
                                <option value="<?= $value ?>" <?= ($profileForm['sex'] ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <label class="field">Age
                        <input type="number" name="age" min="18" max="100" required class="control" value="<?= e($profileForm['age'] ?? '') ?>">
                    </label>
                    <label class="field">Height (cm)
                        <input type="number" name="height" min="120" max="230" step="any" required class="control" value="<?= e($profileForm['height'] ?? '') ?>">
                    </label>
                    <label class="field">Weight (kg)
                        <input type="number" name="weight" min="30" max="300" step="any" required class="control" value="<?= e($profileForm['weight'] ?? '') ?>">
                    </label>
                    <label class="field col-span-2">Activity
                        <select name="activity" required class="control">
                            <?php foreach (ACTIVITY as $value => [$label]): ?>
                                <option value="<?= $value ?>" <?= ($profileForm['activity'] ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <label class="field col-span-2">Goal
                        <select name="goal" required class="control">
                            <?php foreach (GOALS as $value => $label): ?>
                                <option value="<?= $value ?>" <?= (string) ($profileForm['goal'] ?? '0') === (string) $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <button class="button col-span-2">Calculate and save</button>
                </form>
            </details>
            <p class="mt-3 text-xs text-neutral-600">Estimates for adults, not medical advice. BMI cannot tell muscle from fat. If you are pregnant, breastfeeding or have a medical condition, ask a doctor for your target.</p>
        </div>
        </div>
    </div>

    <section class="mt-12">
        <div class="flex items-baseline justify-between">
            <h2 class="section-title">All meals</h2>
            <?php if ($meals): ?>
                <a href="index.php?export=csv" class="text-sm font-semibold text-green-800 underline">Download CSV</a>
            <?php endif ?>
        </div>

        <?php if (!$meals): ?>
            <p class="mt-3 border-t border-neutral-300 py-6 text-neutral-600">No meals yet. Save your first one above.</p>
        <?php else: ?>
        <div class="relative mt-3 overflow-x-auto">
            <table class="w-full min-w-[40rem] text-sm tabular-nums">
                <thead>
                    <tr class="border-b-2 border-neutral-900 text-right">
                        <th class="py-2 text-left">Food</th>
                        <th class="px-2">Qty</th>
                        <?php foreach (NUTRIENTS as [$label, $unit]): ?>
                            <th class="px-2"><?= $label ?> <span class="font-normal text-neutral-500"><?= $unit ?></span></th>
                        <?php endforeach ?>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <?php foreach ($byDate as $date => $rows): [$sum, $missing] = totals($rows); ?>
                    <tbody>
                        <tr class="border-b border-neutral-400 bg-neutral-100 text-right font-bold">
                            <th class="px-1 py-2 text-left" colspan="2">
                                <a href="index.php?day=<?= e($date) ?>" class="hover:underline"><?= e(nice_date($date)) ?></a>
                            </th>
                            <?php foreach (NUTRIENTS as $key => $_): ?>
                                <td class="px-2"><?= num($sum[$key], $key) ?><?= $missing[$key] && $sum[$key] !== null ? '*' : '' ?></td>
                            <?php endforeach ?>
                            <td></td>
                        </tr>
                        <?php foreach ($rows as $m): ?>
                            <tr class="border-b border-neutral-200 text-right">
                                <td class="py-2 pl-1 text-left"><?= e($m['food']) ?> <span class="text-neutral-500"><?= e($m['type']) ?></span></td>
                                <td class="px-2"><?= e(round($m['quantity'], 2)) ?><?= $m['unit'] === 'g' ? ' g' : '' ?></td>
                                <?php foreach (NUTRIENTS as $key => $_): ?>
                                    <td class="px-2"><?= num($m[$key], $key) ?></td>
                                <?php endforeach ?>
                                <td class="pl-2">
                                    <form method="POST" action="index.php" onsubmit="return confirm('Delete this meal?')">
                                        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                                        <input type="hidden" name="action" value="delete_meal">
                                        <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                                        <input type="hidden" name="day" value="<?= e($day) ?>">
                                        <button class="cursor-pointer text-red-700 hover:underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                <?php endforeach ?>
            </table>
        </div>
        <?php endif ?>
    </section>
</div>
<script>
    // Choosing a food fills in its saved values, which can then be edited.
    const foods = <?= json_encode((object) $foods, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const form = document.querySelector('select[name="food"]').form;
    const keys = <?= json_encode(array_keys(NUTRIENTS)) ?>;

    function show(fill) {
        const food = foods[form.elements.food.value];
        if (fill) form.elements.unit.value = food?.unit ?? 'g';
        const weighed = form.elements.unit.value === 'g';
        const switched = Boolean(food) && form.elements.unit.value !== food.unit;

        document.getElementById('quantity-label').textContent = weighed ? 'Quantity (grams)' : 'Quantity (how many)';
        document.getElementById('basis').textContent = weighed ? 'Nutrition per 100 g' : 'Nutrition for one';
        document.getElementById('switched').classList.toggle('hidden', !switched);
        if (switched) {
            document.getElementById('switched-note').textContent =
                food.name + ' is saved ' + (food.unit === 'g' ? 'per 100 g' : 'per item') + ' (' + food.calories +
                ' kcal). Enter the values ' + (weighed ? 'per 100 g.' : 'for one.');
        } else {
            form.elements.remember.checked = false;
        }
        // Saved values only apply to the measure they were saved in.
        if (fill) keys.forEach(k => form.elements[k].value = switched ? '' : food?.[k] ?? '');
    }

    const eatenByDate = <?= json_encode((object) $eatenByDate) ?>;
    const target = <?= json_encode($body['target'] ?? null) ?>;
    const gaining = <?= json_encode(($profile['goal'] ?? 0) > 0) ?>;

    function dayAfter(mealCalories) {
        const line = document.getElementById('day-after');
        if (!target || mealCalories === null) return line.textContent = '';
        const left = target - Math.round((eatenByDate[form.elements.date.value] ?? 0) + mealCalories);
        line.textContent = 'With this meal: ' + Math.abs(left).toLocaleString('en') + ' kcal ' +
            (left < 0 ? 'over' : gaining ? 'to go' : 'left') + ' for that day.';
    }

    // Value x quantity (per 100 g for weighed food), updated on every keystroke.
    function total() {
        const food = foods[form.elements.food.value];
        const quantity = parseFloat(form.elements.quantity.value);
        const servings = quantity / (form.elements.unit.value === 'g' ? 100 : 1);
        form.querySelectorAll('[data-total]').forEach(cell => {
            const value = parseFloat(form.elements[cell.dataset.total].value);
            const known = food && quantity > 0 && value >= 0;
            cell.textContent = known
                ? (value * servings).toFixed(Number(cell.dataset.decimals)) + ' ' + cell.dataset.unit
                : '–';
        });
        const calories = parseFloat(form.elements.calories.value);
        dayAfter(food && quantity > 0 && calories >= 0 ? calories * servings : null);
    }
    form.addEventListener('input', total);
    form.elements.food.addEventListener('change', () => { form.elements.quantity.value = ''; show(true); total(); });
    form.elements.unit.addEventListener('change', () => {
        // Changing the measure makes the old quantity meaningless.
        form.elements.quantity.value = '';
        const unit = form.elements.unit.value;
        const food = foods[form.elements.food.value];
        keys.forEach(k => form.elements[k].value = food?.unit === unit ? food[k] ?? '' : '');
        show(false);
        total();
    });
    // On load, keep anything already typed (for example after an error).
    show(keys.every(k => form.elements[k].value === '') && !<?= json_encode(isset($mealOld['unit'])) ?>);
    total();
</script>
</body>
</html>
