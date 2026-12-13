# Laravel PHP environment

Lando's `laravel` recipe, with Node in the PHP container for Vite, and a
`lando laravel-install` command that creates the app with the official installer.

```bash
lenv new --type=laravel        # or pick "laravel" at the first question
cd myapp.lndo.site
lando start
lando laravel-install          # asks how the app draws its screens; or: --ui=inertia-react --pest --npm
lando composer run dev         # Vite on http://localhost:5173, queue and logs
```

## Screens: how the app draws them

`lando laravel-install --ui=<choice>` picks how the app draws its screens. In a terminal,
without `--ui`, it shows these choices explained and asks (the text is in `.lando/ui/choices.txt`).
A starter kit option given straight to the installer (`--react`, `--livewire`...) also answers it.
Without a terminal (a script, an AI agent) and without either, nothing is asked and no choice is
applied: the result is the plain Laravel skeleton, so give `--ui`.

| `--ui` | How it works | Login | Changing screens | Closest thing in WordPress |
|---|---|---|---|---|
| `inertia-react` (default in the menu) | The pages are React components. Routes, data and login stay in Laravel; each controller hands its page the data, with no API in between. Official starter kit, with shadcn/ui and typed routes | Ready (starter kit) | No reload | — |
| `inertia-vue`, `inertia-svelte` | The same, with Vue or Svelte | Ready | No reload | — |
| `livewire` | Components written in PHP. The server renders them and updates parts of the page on each interaction, without writing JavaScript | Ready | Partial updates | — |
| `blade` | PHP templates rendered by the server; every click is a new page. No JavaScript to build | Not included | Reload | A classic PHP theme |
| `php-react` | Laravel owns the routes and the session. Each screen is a Blade page with an empty `div`; `@vite` loads the React bundle, and React reads a JSON API on the same domain with the session cookie. The API also takes Sanctum tokens, so another client can use it | Not included (add Fortify, or Socialite for GitHub); the session then covers the pages and the API | Reload between pages; inside a page, React can change the URL without reloading | Plugin screens in the admin (Give): `add_menu_page` + `wp_enqueue_script` + REST API with the cookie and a nonce |
| `spa` | A separate React app in `frontend/` (Vite, React Router) that only talks to a Laravel JSON API. React owns the screens, the routes and the login | A Sanctum token, kept by the React app and sent as `Authorization: Bearer` | No reload | A React app over the WordPress REST API with a JWT, like [wapuus](https://github.com/glaubersilva/wapuus) |

Every other option goes to the installer (`--pest`, `--npm`, `--boost`...). For `blade`,
`php-react` and `spa` there is no starter kit, so the installer runs with `--no-interaction`:
pass the choices you want as options. A starter kit option together with one of these three is
refused before anything is installed.

The `php-react` and `spa` examples are added by `.lando/ui/apply.php`. It checks every edit
first and changes nothing when the Laravel skeleton is not the one it knows; it can run again
(`lando ssh -c "php /app/.lando/ui/apply.php php-react"`), skipping what is already there.

What Lenv adds for `php-react`:

- `php artisan install:api` (Sanctum and `routes/api.php`), the `HasApiTokens` trait on `User`,
  and `statefulApi()` in `bootstrap/app.php`, so the API accepts the browser's session.
- React in the app's own Vite build (`@vitejs/plugin-react`, `@viteReactRefresh`).
- An example screen to copy: `/example` (`resources/views/screens/example.blade.php` and
  `resources/js/screens/example.jsx`, with the page data in `data-initial`, like
  `wp_localize_script`) reading `/api/example`.
- **One API, two doors:** `GET /api/example/private` (`auth:sanctum`) answers the screens through
  the session of the Laravel login, and integrations, CLIs and agents through an **API key** (a
  Sanctum token) limited to some abilities. The route checks `tokenCan('example:read')`: a key
  without that ability gets a 403, nothing at all gets a 401. On a session request `tokenCan()`
  is always true, so what a person may do is up to the policies; a key is limited by its
  abilities and by the policies. Create a key with
  `lando artisan example:api-key test@example.com --ability=example:read` (in the app, this
  becomes an "API keys" screen: create, show once, revoke). `tests/Feature/ExampleApiTest.php`
  checks the four cases, and `lando artisan test` runs it.
- The test user `test@example.com` / `password` (`db:seed`).
- Daily work is the same as any Laravel app: `lando composer run dev`.

What Lenv adds for `spa`:

- `php artisan install:api`, `HasApiTokens`, and the routes `POST /api/login` (email and password
  → token), `GET /api/user` and `POST /api/logout`, plus `GET /api/example`.
- The React app in `frontend/`, with `VITE_API_URL=https://<name>.lndo.site/api` in
  `frontend/.env`, and a test user (`test@example.com` / `password`).
- Develop with `cd frontend && lando npm run dev` (http://localhost:5173, the port the
  environment publishes, so not at the same time as Laravel's own Vite), and build with
  `lando npm run build` into `frontend/dist/`, which can be hosted anywhere. Laravel's default
  CORS settings let it call `/api/*` from another origin.

## Who decides what

| `lenv new` (the environment) | `lando laravel-install` (the app) |
|---|---|
| PHP, database, database tool, webserver, Redis, Reverb, Vite port, Xdebug | How the app draws its screens (`--ui`, above), and through the installer: tests, Boost, npm, and whatever else it asks |

Everything after `lando laravel-install`, apart from `--ui`, goes to `laravel new`. Lenv passes
the database (`--database`), which belongs to the environment.

The install script creates the app in a temporary folder (the installer refuses a folder that
is not empty), moves it to the project root, points `.env` at Lando and runs the migrations. It
never overwrites a file of yours: when the new app has an entry that already exists in the
project folder, it stops before moving anything and names it. With an `artisan` file already
there it does nothing; to start over after an install that stopped halfway, delete everything
except `.lando.yml` and `.lando/` and run it again.

| `.env` | Value |
|---|---|
| `APP_NAME` | the project name |
| `APP_URL` | `https://<name>.lndo.site` |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `pgsql`, `mysql` or `mariadb`; `database`; `5432` or `3306` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | PostgreSQL: `laravel`, `postgres`, empty. MySQL and MariaDB: `laravel`, `laravel`, `laravel` |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT` | `smtp`, `mail` (the Mailpit service), `1025` |
| With Redis: `REDIS_HOST`, `CACHE_STORE`, `QUEUE_CONNECTION` | `cache` (the recipe's Redis service), `redis`, `redis`. The session stays in the database |
| With Reverb | `php artisan install:broadcasting --reverb`, then `REVERB_HOST=localhost`, `REVERB_PORT=8080`, `REVERB_SCHEME=http` (the app talks to Reverb inside the container) and `VITE_REVERB_HOST=reverb.<name>.lndo.site`, `VITE_REVERB_PORT=443`, `VITE_REVERB_SCHEME=https` (the browser goes through the Lando proxy) |

## An existing Laravel app

`lando laravel-install` creates a new app. For an app that already exists (a repository you
cloned), the repository is the project: the Lando files go in its root, next to `artisan`, and
`public/` is a folder of the repository. Do not clone it into `public/`.

**1. Read what the app asks for.** The Laravel version is `laravel/framework` in `composer.lock`;
the PHP version is `require.php` (and `config.platform.php`) in `composer.json`, and the CI's PHP.
The database is `DB_CONNECTION` in `.env.example`. Each Laravel version supports these PHP
versions ([support policy](https://laravel.com/docs/13.x/releases#support-policy)):

| Laravel | PHP |
|---|---|
| 8 | 7.3 to 8.1 |
| 9 | 8.0 to 8.2 |
| 10 | 8.1 to 8.3 |
| 11 | 8.2 to 8.4 |
| 12 | 8.2 to 8.5 |
| 13 | 8.3 to 8.6 |

**2. Pick the environment.**

| The repository has | Use |
|---|---|
| A `.lando.yml` | The team's. Put your own changes (another address, say) in a `.lando.local.yml`, which [Lando reads after the `.lando.yml`](https://docs.lando.dev/landofile/), and keep it out of git with `.git/info/exclude`. Do not use Lenv there: `lenv rebuild` would rewrite the team's `.lando.yml` |
| Nothing, and the app runs on PHP 8.3 or 8.4 | Lenv, below |
| Nothing, and the app needs an older PHP | A `.lando.yml` written by hand with Lando's `laravel` recipe and the right `php:`. Lenv offers PHP 8.3 and 8.4 only |

**3. With Lenv.** Write the Lenv files in a scratch folder, copy them into the clone, and rebuild
there so they point at the right folder:

```bash
git clone <repository> myapp
lenv new --type=laravel --name=myapp --folder=myapp-lenv --php=8.3 --database=postgres:16 --yes
cp -r myapp-lenv/.lando.yml myapp-lenv/.lando myapp/
rm -rf myapp-lenv
cd myapp
lenv rebuild --yes
printf '.lando.yml\n.lando/\n' >> .git/info/exclude   # keeps Lenv's files out of git status
lando start
lando composer install
lando npm ci && lando npm run build                  # when the app has a package.json
cp .env.example .env                                 # then set the values below
lando artisan key:generate
lando artisan migrate                                # --seed if the app has development seeders
```

Use the database the app runs in production. In `.env`, point the app at Lando with the values of
the [`.env` table](#who-decides-what) (the database, `MAIL_HOST=mail`, `APP_URL`); in a recent
`.env.example` the `DB_*` lines are commented out and `DB_CONNECTION` is `sqlite`. Values the code
reads that `.env.example` does not list (API keys of third-party services) come from the team:

```bash
grep -rhoE "env\('[A-Z0-9_]+'" config | sed -E "s/env\('//; s/'$//" | sort -u > /tmp/read
grep -oE "^[A-Z0-9_]+" .env.example | sort -u > /tmp/listed
comm -23 /tmp/read /tmp/listed
```

`lando laravel-install` refuses a folder that has `artisan`.

Both paths were checked by hand on 2026-12-13: a Laravel 8 app with its own `.lando.yml` (PHP 8.0,
MySQL) through a `.lando.local.yml`, and a Laravel 13 app without Lando files through Lenv. Site,
migrations and the app's tests passed in both.

## Options

| Setting | Options | Default |
|---|---|---|
| PHP | `8.3`, `8.4` | `8.3` |
| Database | `postgres:16`, `mysql:8.0`, `mariadb:11.4` | `postgres:16` |
| Database tool | PostgreSQL: `adminer`, `pgadmin`, `none`. MySQL and MariaDB: `adminer`, `phpmyadmin`, `none` | `adminer` |
| Webserver | `apache`, `nginx` | `apache` |
| Redis | `no`, `yes` — the recipe's `cache` service (port 6379); the app's cache and queue use it | `no` |
| Reverb | `no`, `yes` — WebSockets on `wss://reverb.<name>.lndo.site`; `lando reverb` starts the server | `no` |
| Vite port | `5173` to `5182` — published on the host; each Laravel project running at the same time needs its own | `5173` |
| Xdebug | `off`, `debug` | `off` |

Screens checked end to end through `lando laravel-install`: every `--ui` choice (the Inertia
kits for React, Vue and Svelte, Livewire, Blade, php-react and spa), with PHPUnit or Pest.
Laravel Boost installs too (see Known limits).

A setting with a single option is not asked. Each option was added only after it passed the
end-to-end tests (`tests/e2e.php`).

## Addresses

| Service | Address |
|---|---|
| Site | `https://<name>.lndo.site` |
| Vite | `http://localhost:<vite port>` (5173 by default, while `lando composer run dev` runs) |
| Mailpit | `http://mail.<name>.lndo.site` |
| Reverb | `wss://reverb.<name>.lndo.site` (with Reverb, while `lando reverb` runs) |
| Database tool | `http://db.<name>.lndo.site`. Adminer on PostgreSQL: server `database`, user `postgres`, password `lenv`; on MySQL and MariaDB: user `laravel`, password `laravel`. pgAdmin opens without a login, with the database registered. phpMyAdmin signs in by itself |

## Known limits

- **Adminer and Postgres:** Lando's Postgres accepts any password, and Adminer refuses to log in
  to such a server. Lenv mounts Adminer's `Password` plugin (`.lando/adminer-password.php`): the
  password `lenv` is checked by Adminer, which then connects without a password.
- **Reverb is a process of the app**, not a service: `lando reverb` runs `php artisan
  reverb:start` on port 8080 in the PHP container, and `lando composer run dev` does not start
  it. Turning Reverb on in an existing app is `lenv update --reverb=yes` for the environment;
  installing broadcasting in the app (`lando artisan install:broadcasting --reverb`) and the
  `REVERB_*` lines above are up to you. `laravel-install` gives `install:broadcasting` a
  terminal with `script`, because it installs its npm packages in TTY mode.
- **One Vite port per running project:** the port is published on the host, so two projects
  with the same Vite port cannot run at the same time. Pick another with `--vite-port`
  (`lenv new`) or `lenv update --vite-port=<5173-5182>` and `lando rebuild -y`; Lenv passes it to
  the Laravel Vite plugin as `VITE_PORT`. It is published from `.lando/compose.vite.yml`, not
  from the appserver `overrides`: Lando copies those to the Nginx container too, and two
  containers cannot publish the same port.
- **Laravel Boost and `LARAVEL_SAIL`:** Boost reads the variable only to pre-select its Sail
  integration, which it offers only when `vendor/bin/sail` and a `compose.yml` exist in the
  project root. A Lenv project has `vendor/bin/sail` (the Laravel skeleton requires
  `laravel/sail`) but no `compose.yml` in the root, so Boost does not tell agents to use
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
| `templates/.lando/ui/` | The screen choices: the menu text (`choices.txt`), `apply.php` and the `php-react` and `spa` examples |
| `templates/.lando/compose.vite.yml` | Publishes the Vite port from the PHP container |
| `templates/README.md` | The project's `.lando/README.md` |
