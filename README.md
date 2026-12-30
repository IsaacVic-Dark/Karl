# Meal record

## Set up (Laragon)
1. Put this folder in `C:\laragon\www` and click Start All.
2. In Laragon's Terminal: `cd C:\laragon\www\Karl` then `php migrate.php` (once only).
3. Open http://localhost/Karl

## Data
Stored in the MySQL database `meal_record` (settings in `config.php`, tables in `schema.sql`).
Back it up with HeidiSQL: right-click the database, Export database as SQL, including data.
The files in `data/` are only read by `migrate.php`.

## Changing the design
The built stylesheet is included, so Node is only needed if you edit classes:

    npm install
    npm run css

## Before putting it online
There is no login, and you should set a MySQL password.
