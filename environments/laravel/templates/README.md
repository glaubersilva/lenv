# __PROJECT_NAME__: local Laravel environment

Laravel PHP development environment for **__PROJECT_NAME__**, created by
[Lenv](https://github.com/glaubersilva/lenv) on Lando's `laravel` recipe. This file and
`.lando/docs/` belong to Lenv: `lenv rebuild` rewrites them. Your app's own README stays in the
project root.

## URLs

| Service       | URL                                    | Notes |
|---------------|----------------------------------------|-------|
| Site          | https://__PROJECT_NAME__.lndo.site     | Served by the webserver from `public/` |
| Vite          | http://localhost:__VITE_PORT__                  | While `lando composer run dev` runs |
| Mailpit       | http://mail.__PROJECT_NAME__.lndo.site | Every email the app sends |
| Reverb        | wss://reverb.__PROJECT_NAME__.lndo.site | Only with Reverb, while `lando reverb` runs |
| Admin user    | https://__PROJECT_NAME__.lndo.site/login | Email `admin@lndo.site`, password `admin`, created by `lando laravel-install`. The login page comes with a starter kit; `php-react` and `spa` also have `test@example.com`, password `password` |
| Database tool | http://db.__PROJECT_NAME__.lndo.site   | Adminer: server `database`, database `laravel`; on PostgreSQL user `postgres`, password `lenv`; on MySQL/MariaDB user `laravel`, password `laravel`. pgAdmin opens without a login; phpMyAdmin signs in by itself |
| PHP info      | https://__PROJECT_NAME__.lndo.site/lenv-phpinfo.php | `public/lenv-phpinfo.php`, copied from `.lando/` by `lando laravel-install` and `lando laravel-setup`. Answers only inside Lando |
| Xdebug info   | https://__PROJECT_NAME__.lndo.site/lenv-xdebuginfo.php | `public/lenv-xdebuginfo.php`, the same way |

## First time setup

**1. Start the environment:**

```bash
lando start
```

**2. Create the Laravel app:**

If the app already existed (Lenv's files were added with `lenv new --existing`), set it up
instead, and skip to step 3:

```bash
lando laravel-setup
```

It installs the dependencies, points `.env` at Lando, generates the app key, builds the front end
and runs the migrations, then lists the variables the app reads that `.env` does not set. Their
values come from your team.

For a new app:

```bash
lando laravel-install
```

In a terminal it first shows how the app can draw its screens (the table below) as a list: the
arrow keys move, Enter chooses, and the list starts on `inertia-react`. Then it runs the official
Laravel installer, which asks its own questions when the choice is a starter kit.

The starter kits first ask which login features to enable (email verification, registration,
two-factor authentication, passkeys, password confirmation). All five start selected: the space
bar unselects the highlighted one, and Enter confirms. With none selected, the app keeps only the
login and password reset pages; `lando artisan db:seed` creates a user to log in with
(`test@example.com`, password `password`).

The installer ends with a box that says `cd .lenv-laravel-app`. That is its temporary folder:
Lenv moves the app to the project folder right after.

Lenv installs Laravel Boost itself, after the app is in place, unless you pass `--no-boost`.
In a terminal, `boost:install` asks which AI agents to set up: mark them with the space bar. A
starter kit app has no agent file (`CLAUDE.md`, `AGENTS.md`), so the list starts empty. Without a
terminal, Boost sets up the agents it finds in the app; when it finds none, Lenv says to run
`lando artisan boost:install` in a terminal.

To answer everything up front, in a script or from an AI agent:

```bash
lando laravel-install --ui=inertia-react --pest --npm
lando laravel-install --ui=php-react --pest
```

`--ui`, `--boost` and `--no-boost` are Lenv's. Every other option goes to the installer: the
tests (`--pest` or `--phpunit`), and `--npm` to install and build the front end of a starter
kit. A starter kit option (`--react`, `--vue`, `--svelte`, `--livewire`) also answers
the screens question. Without a terminal and without `--ui` or a starter kit option, no screen
choice is applied: you get the plain Laravel skeleton. Lenv passes the database, which belongs
to the environment.

The command creates the app in a temporary folder, moves it here (it never overwrites a file
that is already here), points `.env` at Lando (the `database` service, Mailpit on `mail:1025`,
`APP_URL`) and runs the migrations.

The screen choices:

| `--ui` | In short |
|---|---|
| `inertia-react` (default) | React pages served by Laravel, no API in between, login ready (official starter kit) |
| `inertia-vue`, `inertia-svelte` | The same, with Vue or Svelte |
| `livewire` | Components in PHP, updated by the server, login ready |
| `blade` | Server-rendered PHP pages, no JavaScript build, no login |
| `php-react` | PHP pages that mount a React app, which reads a JSON API on the same domain with the session, like plugin screens in the WordPress admin. The same API takes API keys limited to some abilities (`lando artisan example:api-key test@example.com --ability=example:read`, then `Authorization: Bearer <key>` on `/api/example/private`). Example at `/example` |
| `spa` | A separate React app in `frontend/` over a Laravel JSON API, with a token login, like a React app over the WordPress REST API |

The full explanation is in `.lando/ui/choices.txt` and in Lenv's Laravel README.

**3. Work on the app:**

```bash
lando composer run dev
```

It starts Vite (the page reloads when a file changes), the queue worker and the logs. The site
opens without it too, from the last `npm run build`.

With `--ui=spa`, the screens are in `frontend/`: `cd frontend && lando npm run dev` serves them
on http://localhost:__VITE_PORT__ (log in as `test@example.com` / `password`), and Laravel only answers
the API at https://__PROJECT_NAME__.lndo.site/api. Do not run both Vite servers at once: they
share port __VITE_PORT__.

## Day to day

### Working on the screens: `lando composer run dev`

Keep it running in a terminal while you work, and open the site,
https://__PROJECT_NAME__.lndo.site. When you save a file in `resources/`, the page updates by
itself. Without it, the site still works, with the assets of the last `npm run build`, and does
not update as you save.

It opens a panel with four tabs (`tab` switches, `q` quits):

| Tab | What it is |
|---|---|
| `server` | `php artisan serve` on `http://127.0.0.1:8000`, inside the container. Lando does not use it: the site is served by the webserver at https://__PROJECT_NAME__.lndo.site. Ignore it |
| `queue` | The queue worker, which runs the queued jobs |
| `logs` | The Laravel log (`storage/logs/laravel.log`) as it is written |
| `vite` | The Vite dev server, which hands the scripts and styles to the site and reloads the page |

Vite answers on http://localhost:__VITE_PORT__ only while the command runs. That address is not
the app: opened in the browser, it shows a "Laravel + Vite" page that points to the site. The
`404` status of that page is normal. Before the command runs, the browser cannot connect to it
at all.

### Commands

| What | Command |
|---|---|
| Artisan | `lando artisan ...` (e.g. `lando artisan migrate`, `lando artisan tinker`) |
| Tests | `lando artisan test` |
| Composer | `lando composer ...` |
| npm / npx / node | `lando npm ...`, `lando npx ...`, `lando node ...` |
| Database console | PostgreSQL: `lando psql -d laravel` (`lando psql` alone opens another, empty database). MySQL/MariaDB: `lando mysql laravel` |
| Xdebug at runtime | `lenv xdebug on` / `lenv xdebug off` |
| Reverb (with Reverb) | `lando reverb` starts the WebSocket server, on port 8080 behind `wss://reverb.__PROJECT_NAME__.lndo.site` |
| Redis (with Redis) | `lando ssh -s cache -c redis-cli`. The cache (database 1) and the queue live in the `cache` service |
| Project settings | `lenv status`, `lenv update` (PHP, database, database tool, webserver, Redis, Reverb, Vite port, Xdebug), then `lando rebuild -y` |

## Database

| Field | Value |
|---|---|
| Host (inside the containers) | `database` |
| Port | `5432` (PostgreSQL) or `3306` (MySQL, MariaDB) |
| Database | `laravel` |
| User | `postgres` (PostgreSQL) or `laravel` |
| Password | empty on PostgreSQL (the Lando Postgres trusts every connection from the environment), `laravel` on MySQL and MariaDB |

From a desktop tool (DBeaver, PhpStorm), use the port `lando info` shows; it changes between
starts.

## Known limits

- The Vite port (__VITE_PORT__) is one per machine: two projects with the same port cannot run at the same time.
  Move this one with `lenv update --vite-port=<5173-5182>` and `lando rebuild -y`.
- `LARAVEL_SAIL=1` is set in the container so the Vite dev server listens outside it and
  advertises `http://localhost:__VITE_PORT__`. Only `artisan serve` reads it in the app, and Lando does
  not use that.

## Git

Lenv's files are `__LANDO_FILE__`, `.lando/` and the two diagnostic pages its scripts copy into
`public/`. To keep them out of git on this machine only, without changing the app's `.gitignore`:

```bash
printf '__LANDO_FILE__\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n' >> .git/info/exclude
```

`.git/info/exclude` works like `.gitignore`, but stays in your clone. It cannot hide a file git
already tracks: if Lenv replaced the app's own `.lando.yml` (`--replace-lando-file`), leave that one
out of the line.

## Guides

- [docs/troubleshooting.md](docs/troubleshooting.md): Lando and Docker issues (`lando start`, proxy, WSL2), and messages that look like failures but are not
- [docs/xdebug.md](docs/xdebug.md): Xdebug setup for PhpStorm, VS Code and WSL2
