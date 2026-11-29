<?php

$json = file_get_contents('data/data.json');

$data = json_decode($json, true);


$rice = $data['data']['rice'];
$mince_meat = $data['data']['mince_meat'];
$potatoes = $data['data']['potatoes'];
$chicken = $data['data']['chicken'];
$eggs = $data['data']['eggs'];
$input = $_POST['meal'] ?? '';

if ($input = $rice['name']){
    $protein = ($rice['quantity'] * $rice['protein']) / $rice['quantity'];
    $kcal = ($rice['quantity'] * $rice['calories']) / $rice['quantity'];
    $carbs = ($rice['quantity'] * $rice['carbohydrates']) / $rice['quantity'];
    $fat = ($rice['quantity'] * $rice['fat']) / $rice['quantity'];

    return ("Your total consumption of rice is: " . $protein . " grams of protein, " . $kcal . " kcal, " . $carbs . " grams of carbohydrates, and " . $fat . " grams of fat.");
}
if ($input = $potatoes['name']){
    $protein = ($potatoes['quantity'] * $potatoes['protein']) / $potatoes['quantity'];
    $kcal = ($potatoes['quantity'] * $potatoes['calories']) / $potatoes['quantity'];
    $carbs = ($potatoes['quantity'] * $potatoes['carbohydrates']) / $potatoes['quantity'];
    $fat = ($potatoes['quantity'] * $potatoes['fat']) / $potatoes['quantity'];

    return ("Your total consumption of potatoes is: " . $protein . " grams of protein, " . $kcal . " kcal, " . $carbs . " grams of carbohydrates, and " . $fat . " grams of fat.");
}
if ($input = $chicken['name']){
    $protein = ($chicken['quantity'] * $chicken['protein']) / $chicken['quantity'];
    $kcal = ($chicken['quantity'] * $chicken['calories']) / $chicken['quantity'];
    $carbs = ($chicken['quantity'] * $chicken['carbohydrates']) / $chicken['quantity'];
    $fat = ($chicken['quantity'] * $chicken['fat']) / $chicken['quantity'];

    return ("Your total consumption of chicken is: " . $protein . " grams of protein, " . $kcal . " kcal, " . $carbs . " grams of carbohydrates, and " . $fat . " grams of fat.");
}
if ($input = $eggs['name']){
    $protein = ($eggs['quantity'] * $eggs['protein']) / $eggs['quantity'];
    $kcal = ($eggs['quantity'] * $eggs['calories']) / $eggs['quantity'];
    $carbs = ($eggs['quantity'] * $eggs['carbohydrates']) / $eggs['quantity'];
    $fat = ($eggs['quantity'] * $eggs['fat']) / $eggs['quantity'];

    return ("Your total consumption of eggs is: " . $protein . " grams of protein, " . $kcal . " kcal, " . $carbs . " grams of carbohydrates, and " . $fat . " grams of fat.");
}

