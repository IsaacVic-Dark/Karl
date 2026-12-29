# Meal record

## Run
    php -S localhost:8000
Open http://localhost:8000. The `data` folder must be writable.

## Data
- `data/meals.json`: your meal record. Back this file up.
- `data/data.json`: saved foods, per one item or per 100 g. Back this up too.

## Changing the design
The built stylesheet is included, so Node is only needed if you edit classes:

    npm install
    npm run css

## Before putting it online
There is no login. `data/.htaccess` blocks the data folder on Apache only;
PHP's built-in server and Nginx ignore it.
