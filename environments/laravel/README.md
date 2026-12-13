# Laravel PHP environment

Lando's `laravel` recipe, with Node in the PHP container for Vite, and a
`lando laravel-install` command that creates the app with the official installer.

```bash
lenv new --type=laravel        # or pick "laravel" at the first question
cd myapp.lndo.site
lando start
lando laravel-install --react --pest --npm
lando composer run dev         # Vite on http://localhost:5173, queue and logs
```

## Who decides what

| `lenv new` (the environment) | `lando laravel-install` (the app) |
|---|---|
| PHP, database, database tool, webserver, Xdebug | Starter kit, tests, Boost, npm, and whatever else the Laravel installer asks |

Everything after `lando laravel-install` goes to `laravel new`. lenv only passes the database
(`--database`), which belongs to the environment. Without options, the installer asks its own
questions.

The install script creates the app in a temporary folder (the installer refuses a folder that
is not empty), moves it to the project root, points `.env` at Lando and runs the migrations:

| `.env` | Value |
|---|---|
| `APP_NAME` | the project name |
| `APP_URL` | `https://<name>.lndo.site` |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `pgsql`, `mysql` or `mariadb`; `database`; `5432` or `3306` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | PostgreSQL: `laravel`, `postgres`, empty. MySQL and MariaDB: `laravel`, `laravel`, `laravel` |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT` | `smtp`, `mail` (the Mailpit service), `1025` |

## Options

| Setting | Options | Default |
|---|---|---|
| PHP | `8.3`, `8.4` | `8.3` |
| Database | `postgres:16`, `mysql:8.0`, `mariadb:11.4` | `postgres:16` |
| Database tool | PostgreSQL: `adminer`, `pgadmin`, `none`. MySQL and MariaDB: `adminer`, `phpmyadmin`, `none` | `adminer` |
| Webserver | `apache`, `nginx` | `apache` |
| Xdebug | `off`, `debug` | `off` |

Starter kits checked end to end through `lando laravel-install`: React, Vue, Svelte and
Livewire, with PHPUnit or Pest. Laravel Boost installs too (see Known limits).

A setting with a single option is not asked. Each option was added only after it passed the
end-to-end tests (`tests/e2e.php`).

## Addresses

| Service | Address |
|---|---|
| Site | `https://<name>.lndo.site` |
| Vite | `http://localhost:5173` (while `lando composer run dev` runs) |
| Mailpit | `http://mail.<name>.lndo.site` |
| Database tool | `http://db.<name>.lndo.site`. Adminer on PostgreSQL: server `database`, user `postgres`, password `lenv`; on MySQL and MariaDB: user `laravel`, password `laravel`. pgAdmin opens without a login, with the database registered. phpMyAdmin signs in by itself |

## Known limits

- **Adminer and Postgres:** Lando's Postgres accepts any password, and Adminer refuses to log in
  to such a server. lenv mounts Adminer's `Password` plugin (`.lando/adminer-password.php`): the
  password `lenv` is checked by Adminer, which then connects without a password.
- **One Vite at a time:** port 5173 is one per machine. It is published from
  `.lando/compose.vite.yml`, not from the appserver `overrides`: Lando copies those to the
  Nginx container too, and two containers cannot publish the same port.
- **Laravel Boost and `LARAVEL_SAIL`:** Boost reads the variable only to pre-select its Sail
  integration, which it offers only when `vendor/bin/sail` and a `compose.yml` exist in the
  project root. A lenv project has neither in the root, so Boost does not tell agents to use
  Sail (checked: `boost.json` has `"sail": false`). Without a terminal, `boost:install` writes no
  guideline files because no agent is selected; run `lando artisan boost:install` in a terminal
  to pick them.
- **`LARAVEL_SAIL=1`** is set in the container so the Laravel Vite plugin listens outside it and
  advertises `http://localhost:5173`. In the app, only `artisan serve` reads it.

## Files

| File | What it is |
|---|---|
| `environment.php` | The definition: questions, template, files, URLs |
| `e2e.php` | The end-to-end checks run by `tests/e2e.php` |
| `templates/.lando.yml` | The Landofile template |
| `templates/.lando/laravel-install.sh` | `lando laravel-install` |
| `templates/README.md` | The project's `.lando/README.md` |
