<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <form method="POST" action="engine.php">
        <label for="">Meal</label>
        <input type="text" name="meal">
        <label for="">Quantity</label>
        <input type="number" name="quantity">
        <button type="submit">Submit</button>
    </form>

    <div>
        <p>
            <?php
                echo require 'engine.php';
            ?>
        </p>
    </div>
</body>
</html>