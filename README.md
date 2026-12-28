# Tomato Lane

A personal kanban board with a built-in pomodoro timer, time tracking, breaks
and statistics. Rebuilt from scratch to replace the Filament-based
`kanbanflow-dashboard`, which stays read-only as a reference for business rules
and tests.

## Stack

- Laravel 13, PHP 8.5
- Inertia 3 + Vue 3 + TypeScript, Tailwind CSS 4 (Laravel Vue starter kit)
- PostgreSQL 16 (local: Docker, production: `caws`)
- Pest 5, Pint, PHPStan, vue-tsc

## Local setup

The app is served by Herd at <http://tomato-lane.test> (`~/Codes` is a parked path).

```bash
docker compose up -d        # Postgres 16 on 127.0.0.1:5432
composer setup              # install, .env, key, migrate, build assets
composer dev                # optional: Vite dev server, queue, logs
```

`docker compose up` creates two databases with the same encoding and locale as
production (`UTF8`, `C.UTF-8`):

| Database           | Used by                        |
| ------------------ | ------------------------------ |
| `tomato_lane`      | the app (`.env`)               |
| `tomato_lane_test` | the Pest suite (`phpunit.xml`) |

The local credentials (`tomato_lane` / `tomato_lane`) exist only inside the
container, which listens on loopback only.

For something to look at, fill the test account with a year and a half of cards,
tracked time and planned hours. This replaces everything in that account:

```bash
php artisan db:seed --class=DemoSeeder   # test@example.com / password
```

Its last entries are from just before you seed, so seed again for a fresh
history. Other accounts are left alone.

To start over with an empty database:

```bash
docker compose down -v && docker compose up -d && php artisan migrate
```

## Time zones

PHP, Laravel and Postgres all run in UTC, and timestamps are stored as
`timestamptz`. `APP_USER_TIMEZONE` (default `America/Vancouver`) is used only
for calendar boundaries the user sees, such as which cards the Done column
groups under "Today".

## Notifications

The browser shows a notification when a pomodoro or a break reaches 00:00, as
long as a tab with the app is open. It asks for permission on the first Start or
"Take break". Browsers only allow this over HTTPS or on `localhost`, so not on
<http://tomato-lane.test>.

## Projects and planned hours

A project is a name for a card colour ("Edit projects" on the board). Projects
marked as default are the ones the dashboard holds against the planned hours,
and the ones "Projects: Default only" leaves in the timer log's CSV, which the
weekly report reads.

Plan a month with "Plan month" under Estimates, then correct single days there.
The dialog shows the result before it saves. The command line does the same:

```bash
php artisan app:initialize-estimation 2027-01 --weekly=30,32,32,18,0 --mon=6 --wed=4
```

`--weekly` is the maximum for each Monday to Sunday week the month touches. Days
with an option of their own come first, the other weekdays share the rest, and
Saturday gets the remainder. Days that are already planned never change; only
the dialog can replace them, when asked to. Weeks without a maximum get
`ESTIMATION_BASE_SECONDS` (6 hours) per weekday.

## CSV exports

The Tasks page exports either the default projects, which is what the weekly
report reads, or the rows it shows. Both have the same columns and a total, and
round each row to a tenth of an hour before adding up, so the total can differ a
little from the one on the page.

## Importing from kanbanflow-dashboard

`app:import-kanbanflow` reads the old database through the `KANBANFLOW_DB_*`
settings and never writes to it. Rehearse with `--dry-run`; it prints the hours
in both apps, which should be the same.

```bash
KANBANFLOW_DB_CONNECTION=sqlite \
KANBANFLOW_DB_DATABASE=~/Codes/kanbanflow-dashboard/database/database.sqlite \
php artisan app:import-kanbanflow you@example.com --dry-run
```

- Cards that KanbanFlow's webhook created were never on a board. They go to
  Done on their date.
- Those cards have a total but no time entries. The import makes up one manual
  entry per card on the card's date, from 8:00 on, so that all hours still count
  on the same day.
- The old app stored times without a timezone. `--timezone` says which one it
  was, and `--until` when it changed to `APP_USER_TIMEZONE`.
- A card in a color this app does not have becomes white, and a project in
  such a color is left out. `--color=custom1:brown` imports the color as one of
  this app's instead; a project that already had that color is then left out.
- A board that is in use is refused. `--replace` deletes its cards, time,
  projects and planned days first, after a question.

## Production

First-time setup on the server, as the user that deploys:

1. Point the domain in `deploy/nginx.conf` at the server, clone the repository
   to `/var/www/tomato-lane`, and make `storage` and `bootstrap/cache` writable
   for `www-data`.
2. Create `.env` from `.env.example` with at least:

    ```ini
    APP_ENV=production
    APP_DEBUG=false
    APP_URL=https://tomato-lane.januki.ca
    REGISTRATION_ENABLED=false
    LOG_LEVEL=warning
    SESSION_SECURE_COOKIE=true
    DB_DATABASE=tomatolane
    DB_USERNAME=tomatolane
    DB_PASSWORD=...
    ```

    Mail is only needed for password resets.

3. Run `composer install --no-dev` and `php artisan key:generate`.
4. Run `deploy/deploy.sh` on your own machine. It also does every later deploy:
   it builds the assets locally, then updates the code and the database.
5. Install `deploy/nginx.conf` and run certbot.
6. Create the account and import the old data, with the old app's MySQL login in
   `KANBANFLOW_DB_USERNAME` and `KANBANFLOW_DB_PASSWORD`:

    ```bash
    php artisan app:create-user you@example.com
    php artisan app:import-kanbanflow you@example.com \
        --timezone=America/Toronto --until="2026-11-30 19:59+00" \
        --color=custom1:brown --color=custom2:green --dry-run
    ```

    `config:cache` ignores later changes to `.env`: run `php artisan optimize`
    after adding the login, and again after removing it.

## Checks

```bash
composer test         # Pint, PHPStan, Pest (against Postgres)
npm test              # frontend unit tests (Vitest via vite-plus)
npm run check         # frontend format + lint
npm run types:check
```
