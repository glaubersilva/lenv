# Laravel PHP environment

Lando's `laravel` recipe, with Node in the PHP container for Vite, and a
`lando laravel-install` command that creates the app with the official installer.

```bash
cd ~/Dev/sites                 # the folder that holds your sites
lenv new --type=laravel --name=myapp   # creates ~/Dev/sites/myapp.lndo.site
cd myapp.lndo.site
lando start
lando laravel-install          # asks how the app draws its screens; or: --ui=inertia-react --pest --npm
lando composer run dev         # Vite on http://localhost:5173, queue and logs
```

## What a project looks like

In WordPress your code goes inside the site, in `wp-content/`. In Laravel the whole folder is your
app: the code, the configuration and the dependencies. Right after `lenv new` the folder has only
Lenv's files (`.lando.yml` and `.lando/`); `lando laravel-install` creates the app around them,
and copies Lenv's two diagnostic pages into `public/`.

A project after `lando laravel-install --ui=inertia-react` (the React starter kit), checked on
2026-12-13. `<- Lenv` marks what Lenv adds; the rest is the Laravel app.

```
myapp.lndo.site/
  .lando.yml              <- Lenv: the Lando environment (PHP, webserver, database, Mailpit, tools)
  .lando/                 <- Lenv: scripts, php.ini, the project README and guides (table below)
  app/                    the app's PHP code (namespace App\)
    Http/Controllers/     controllers
    Http/Middleware/      middleware (the kit's HandleInertiaRequests)
    Models/               Eloquent models (User)
    Providers/            service providers (AppServiceProvider)
    Actions/Fortify/      the kit: what registration and password reset run
  bootstrap/app.php       where routes, middleware and exception handling are wired
  config/                 configuration files; they read .env
  database/
    migrations/           schema changes (php artisan migrate)
    factories/            fake models for tests
    seeders/              sample data (php artisan db:seed)
    database.sqlite       made by the installer; unused here, the app uses Lando's database
  public/                 the only folder the webserver serves: index.php, build/ (the built assets)
    lenv-phpinfo.php      <- Lenv: diagnostic page, https://myapp.lndo.site/lenv-phpinfo.php
    lenv-xdebuginfo.php   <- Lenv: diagnostic page for Xdebug
  resources/
    js/                   the kit: React pages, components and layouts (Inertia), and the typed routes
    css/                  the styles (Tailwind)
    views/                Blade templates (with the kit, only app.blade.php)
  routes/                 web.php and console.php (api.php after php artisan install:api)
  storage/                logs (storage/logs/laravel.log), compiled views, cache, uploaded files
  tests/                  Feature/ and Unit/, with Pest or PHPUnit
  vendor/                 Composer packages (not in git)
  node_modules/           npm packages (not in git)
  .env                    this machine's settings (not in git) <- Lenv points it at Lando
  .env.example            the same settings without secrets, in git
  artisan                 the command line: lando artisan ...
  composer.json           PHP dependencies (and composer.lock)
  package.json            JavaScript dependencies (and package-lock.json)
  vite.config.ts          the front end build
```

Without a starter kit (`--ui=blade`, `php-react` or `spa`), `app/` has only `Http/Controllers/`,
`Models/` and `Providers/`, `resources/` has `js/app.js` and `views/welcome.blade.php`, there is no
`config/fortify.php` nor `config/inertia.php`, and the build file is `vite.config.js`.

What Lenv and Lando add, beyond the Laravel app:

| What | Where | From |
|---|---|---|
| The environment: PHP, webserver, database, Node, Mailpit, the database tool, Redis and Reverb when chosen | `.lando.yml` | Lenv writes it, Lando reads it |
| `lando laravel-install`, `lando laravel-setup`, and the `.env` lines they share | `.lando/laravel-install.sh`, `laravel-setup.sh`, `laravel-env.sh` | Lenv |
| The screen choices and the `php-react` and `spa` examples | `.lando/ui/` | Lenv. With `--ui=php-react` or `spa`, `apply.php` copies the example into the app: `resources/views/screens/`, `resources/js/screens/`, `routes/api.php`, `tests/Feature/ExampleApiTest.php`, or `frontend/` |
| PHP settings and the Xdebug toggles | `.lando/php.ini`, `xdebug-on.sh`, `xdebug-off.sh` | Lenv |
| The Vite port, published from the PHP container | `.lando/compose.vite.yml` | Lenv |
| Adminer's password plugin, or pgAdmin's servers file | `.lando/adminer-password.php`, `.lando/pgadmin-servers.json` | Lenv, with that tool |
| The project's README and guides | `.lando/README.md`, `.lando/docs/` | Lenv |
| The diagnostic pages: `phpinfo()` and `xdebug_info()` | `public/lenv-phpinfo.php`, `public/lenv-xdebuginfo.php` | Lenv keeps them in `.lando/`; `lando laravel-install` and `lando laravel-setup` copy them into `public/`, the web root. They answer only inside Lando (`LANDO=ON`), so a copy committed by mistake answers 404 in production |
| The database, Mailpit and `APP_URL` lines | `.env` | `lando laravel-install` or `lando laravel-setup` |
| Containers, volumes and certificates | Outside the folder: Docker, and `~/.lando` | Lando |

Everything Lenv writes is its Landofile or inside `.lando/`. The Landofile is `.lando.yml`, or
`.lando.local.yml` in an app with its own `.lando.yml`. The only files copied out of `.lando/`
are the two diagnostic pages, into `public/`.

`lenv remove` deletes the project folder. For an app added with `lenv new --existing`, it
removes only Lenv's files and the two pages, and keeps the folder (see
[An existing Laravel app](#an-existing-laravel-app)).

**Lenv's files and git.** A Laravel project is often a git repository from its root, so Lenv's
files sit inside it. To keep them out of git on this machine only, without adding them to the
project's `.gitignore` nor committing them:

```bash
printf '.lando.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n' >> .git/info/exclude
```

`.git/info/exclude` works like `.gitignore` (same syntax), but stays in your clone. It cannot hide
a file git already tracks, such as a team's own `.lando.yml`. `lenv new` prints this line, with
the list of what it wrote.

## Screens: how the app draws them

`lando laravel-install --ui=<choice>` picks how the app draws its screens. In a terminal,
without `--ui`, it shows these choices as a list you move through with the arrow keys, the same
list as `lenv new`, with the highlighted choice explained under it (the text is in
`.lando/ui/choices.txt`).
A starter kit option given straight to the installer (`--react`, `--livewire`...) also answers it.
Without a terminal (a script, an AI agent) and without either, nothing is asked and no choice is
applied: the result is the plain Laravel skeleton, so give `--ui`.

| `--ui` | How it works | Login | Changing screens | Closest thing in WordPress |
|---|---|---|---|---|
| `inertia-react` (default in the menu) | The pages are React components. Routes, data and login stay in Laravel; each controller hands its page the data, with no API in between. Official starter kit, with shadcn/ui and typed routes | Ready (starter kit) | No reload | None |
| `inertia-vue`, `inertia-svelte` | The same, with Vue or Svelte | Ready | No reload | None |
| `livewire` | Components written in PHP. The server renders them and updates parts of the page on each interaction, without writing JavaScript | Ready | Partial updates | None |
| `blade` | PHP templates rendered by the server; every click is a new page. No JavaScript to build | Not included | Reload | A classic PHP theme |
| `php-react` | Laravel owns the routes and the session. Each screen is a Blade page with an empty `div`; `@vite` loads the React bundle, and React reads a JSON API on the same domain with the session cookie. The API also takes Sanctum tokens, so another client can use it | Not included (add Fortify, or Socialite for GitHub); the session then covers the pages and the API | Reload between pages; inside a page, React can change the URL without reloading | Plugin screens in the admin (Give): `add_menu_page` + `wp_enqueue_script` + REST API with the cookie and a nonce |
| `spa` | A separate React app in `frontend/` (Vite, React Router) that only talks to a Laravel JSON API. React owns the screens, the routes and the login | A Sanctum token, kept by the React app and sent as `Authorization: Bearer` | No reload | A React app over the WordPress REST API with a JWT, like [wapuus](https://github.com/glaubersilva/wapuus) |

`--boost` and `--no-boost` are Lenv's too. Every other option goes to the installer (`--pest`,
`--npm`...).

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

For `blade`, `php-react` and `spa` there is no starter kit, so the installer runs with `--no-interaction`:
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
cloned), **the repository is the project folder**: everything in it is the root of the site,
the folder a new project would have. Lenv's files go in that root, next to `artisan`, and
`public/` is a folder of the repository. Do not clone it into `public/`, nor into another site.

**Clone it where your sites are, as the project folder.** `lenv new --existing` does not move,
copy or delete anything: it writes its files into a folder of the current directory, and only
there. The folder is `<name>.lndo.site` by default, the same as a new project. Run it from inside
the clone, like the other `lenv` commands: when the current directory is a Laravel app, the
folder is the current one, the name defaults to the folder's (`myapp.lndo.site` gives `myapp`),
and `--existing` means Laravel, the one environment that takes it. Give `--name` when the folder
name is not a valid project name, or to use another one.

What Lenv writes depends on one thing: whether the repository has its own `.lando.yml`.

### An app without its own `.lando.yml`

Lenv writes `.lando.yml` and `.lando/`, as for a new project:

```bash
cd ~/Dev/sites
git clone <repository> myapp.lndo.site       # the project folder: ~/Dev/sites/myapp.lndo.site
cd myapp.lndo.site
lenv new --existing --yes                    # the same as --type=laravel --name=myapp --folder=.
printf '.lando.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n' >> .git/info/exclude   # keeps Lenv's files out of git status
lando start
lando laravel-setup
```

### An app with its own `.lando.yml`

The `.lando.yml` is the team's: git tracks it, and it changes with the app. Lenv never edits the
team's `.lando.yml`. Lenv writes its own Lando settings to `.lando.local.yml`, which
[Lando reads after the `.lando.yml`](https://docs.lando.dev/landofile/), and its scripts and docs
to `.lando/`:

1. Clone the app where your sites are, as the project folder, and go into it:

   ```bash
   cd ~/Dev/sites
   git clone <repository> myapp.lndo.site
   cd myapp.lndo.site
   ```

2. Add Lenv. It reads the team's settings (PHP, database, webserver, Xdebug) as the answers, and
   lists what `.lando.local.yml` adds:

   ```bash
   lenv new --existing --yes
   ```

   | In `.lando.local.yml` | What it holds |
   |---|---|
   | `name:` | The Lando app name: `myapp`, for `https://myapp.lndo.site` |
   | Addresses | `myapp.lndo.site`, the database tool and the mail catcher, next to the team's |
   | `config:` | Only what the team's file does not set (`cache: redis` with `--redis=yes`, say), and your local overrides |
   | Services | Node and the Vite port in `appserver`, the database tool, and Mailpit when the team's file has no `mail` service |
   | Tooling | `npm`, `npx`, `node`, `laravel-setup`, `xdebug-on`, `xdebug-off` |

   A service or a tool the team's file already has stays the team's. The GiveWP gateway server, a
   Laravel app, has its own MailHog service called `mail`: Lenv adds no Mailpit, and
   `mail.myapp.lndo.site` opens the team's MailHog.

3. Keep Lenv's files out of git, on this machine only:

   ```bash
   printf '.lando.local.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n' >> .git/info/exclude
   ```

4. Start the app and set it up:

   ```bash
   lando start
   lando laravel-setup
   ```

**An address of the team's that does not resolve.** The gateway server's `.lando.yml` routes
`give-gateway.local.test`, which only resolves with a line in `/etc/hosts`. `lando start` lists it
as `ENOTFOUND`; the app still works at `https://myapp.lndo.site`. `.lando.local.yml` cannot take
the address away, because Lando adds the addresses of the two files together. `lenv new` explains
this and prints the line that makes the team's address work too:
`echo '127.0.0.1 give-gateway.local.test' | sudo tee -a /etc/hosts`. The project's
`.lando/docs/troubleshooting.md` explains it
([source](../../shared/templates/docs/troubleshooting.md#lando-start-lists-an-address-as-enotfound)).

**After a `git pull` that changes the team's `.lando.yml`,** run `lenv rebuild` and
`lando rebuild -y`. Lenv follows the team's file: when the team moves to PHP 8.1, Lenv's saved
answer moves to 8.1 too, and `lenv rebuild` says what changed.

**A local override.** `lenv update --php=8.2` on an app whose `.lando.yml` says `8.0` writes
`php: '8.2'` in `.lando.local.yml`: this machine runs 8.2, the team's file stays as it is, and
Lenv warns that it is a local override. Lenv keeps it after a `git pull`, and
`lenv update --php=8.0` (the team's value) ends it.

**What Lenv cannot add to.** Its additions extend the `appserver` service of the `laravel`, `lamp`
and `lemp` recipes. A `.lando.yml` with another recipe, or none, is refused: use it as it is
(`lando start`), or replace it (below). A `.lando.local.yml` you already have is refused too:
move it aside, run `lenv new --existing`, and add your changes to the `.lando.local.yml` that
Lenv wrote. Keep a copy of your changes, because `lenv rebuild` rewrites `.lando.local.yml`.

### Replacing the app's `.lando.yml` (`--replace-lando-file`)

The exception, for a team file Lenv cannot add to: `--replace-lando-file` writes Lenv's
`.lando.yml` over the team's, and keeps a copy of the team's in `.lando/original.lando.yml`. Git
sees `.lando.yml` as changed: never commit it, and leave it out of `.git/info/exclude` (git
cannot hide a tracked file). `git restore .lando.yml` brings the team's back.

A `git pull` that changes the team's file stops on Lenv's. After it, `lenv rebuild` and
`lenv update` compare the copy with the `.lando.yml` in git, and stop when the team changed it:
Lenv's file does not have the change. They go on when you type yes on the terminal (`--yes` does
not answer it), or after you mark the change as seen with
`git show HEAD:.lando.yml > .lando/original.lando.yml`. To follow the team's file instead: `lenv
remove`, `git restore .lando.yml`, then `lenv new --existing`.

### More about existing apps

A clone with another folder name works too; name it with `--folder`, from the directory above it:

```bash
cd ~/Dev/sites
git clone <repository>                                   # ~/Dev/sites/givewp-gateway-server
lenv new --type=laravel --existing --folder=givewp-gateway-server --name=gateway --yes
```

The site is `https://<name>.lndo.site` either way; the folder name only says where the project
is.

**What is in the repository.** The folders of
[What a project looks like](#what-a-project-looks-like), without what git does not keep:
`vendor/`, `node_modules/` and `.env`, which `lando laravel-setup` creates. An older app has a few
differences: Laravel 10 and older register middleware in `app/Http/Kernel.php`, the schedule in
`app/Console/Kernel.php` and error handling in `app/Exceptions/Handler.php` (newer apps do all of
it in `bootstrap/app.php`), ship `routes/api.php` and `routes/channels.php`, and an app built
before Vite has `webpack.mix.js` (Laravel Mix). The repository may also hold the team's own
files: its `.lando.yml`, CI workflows, SQL dumps.

**What the app asks for.** With `--existing`, Lenv reads the app and suggests each setting, saying
where it came from:

| Setting | Read from, in this order |
|---|---|
| PHP | The app's own `.lando.yml`, `config.platform.php` in `composer.json`, the lowest version `require.php` allows. Lenv also names the Laravel version in `composer.lock` and the PHP it runs on |
| Database | The app's own `.lando.yml`, `DB_CONNECTION` in `.env.example` |
| Webserver | The app's own `.lando.yml` |
| Xdebug | The app's own `.lando.yml` (`true` is `debug`) |
| Node | `.nvmrc` or `.node-version`, `engines.node` in `package.json` |
| Redis | `cache:` in the app's own `.lando.yml`, then `CACHE_STORE`, `CACHE_DRIVER`, `QUEUE_CONNECTION` or `SESSION_DRIVER` set to `redis` in `.env.example` |
| Reverb | `laravel/reverb` in `composer.json` |

An option given on the command line wins over the suggestion. When the app asks for a version Lenv
does not offer, Lenv says so and uses the closest one. Check the database version against what
production runs: `.env.example` names the engine, not the version.

When that version comes from the app's own `.lando.yml`, the app keeps running it with
`.lando.local.yml`. A PHP Lenv does not offer (`7.2`, say) stays the team's, and Lenv's answer is
the closest one. A database Lenv does not offer (`mysql:8.4`, say) maps to the closest one of the
same engine (`mysql:8.0`), so that `.env`, the database tool and the README match its engine.

**Legacy versions.** An existing app may need older versions than a new one. Lenv offers these
for existing apps only; the end-to-end tests do not cover them, because a new Laravel app cannot
run on them:

| Setting | New app | Existing app, also |
|---|---|---|
| PHP | `8.3`, `8.4` | `8.2`, `8.1`, `8.0`, `7.4` |
| Database | `postgres:16`, `mysql:8.0`, `mariadb:11.4` | `mysql:5.7`, `mariadb:10.6` |
| Node | `24` | `22`, `20`, `18` |

Each Laravel version runs on these PHP versions
([support policy](https://laravel.com/docs/13.x/releases#support-policy)):

| Laravel | PHP |
|---|---|
| 8 | 7.3 to 8.1 |
| 9 | 8.0 to 8.2 |
| 10 | 8.1 to 8.3 |
| 11 | 8.2 to 8.4 |
| 12 | 8.2 to 8.5 |
| 13 | 8.3 to 8.6 |

**`lando laravel-setup`**, in this order:

1. `composer install`;
2. `.env` from `.env.example` when there is none, pointed at Lando: the database as Lando runs
   it (its type, host, port and credentials, read from `LANDO_INFO`, so a team's own credentials
   too), Mailpit, `APP_URL`, and Redis when the environment has it. The other lines stay. On
   MariaDB, an app of Laravel 10 or older gets `DB_CONNECTION=mysql`, because it has no `mariadb`
   connection;
3. the app key, when it is empty;
4. the migrations, and the diagnostic pages copied into `public/`;
5. the front end: `npm ci` when the app has a `package-lock.json` or an `npm-shrinkwrap.json`, or
   `npm install --no-package-lock` when it versions no lock file (setup adds no file to the app's
   repository), then `npm run build`, or `npm run production` for
   Laravel Mix. A Mix build runs with `NODE_OPTIONS=--openssl-legacy-provider`: Mix 6 locks may pin
   a webpack older than 5.61, which Node 17 and newer refuse (`ERR_OSSL_EVP_UNSUPPORTED`). A
   failed build does not stop the rest; the script ends with an error and suggests an older Node;
6. a list of the variables the app's own config files read with no default and `.env` does not
   set: the API keys of third-party services, whose values come from the team. Laravel's stock
   config files are left out.

**`lenv remove`** on such an app runs `lando destroy` and removes what Lenv wrote (`.lando.yml`
or `.lando.local.yml`, and its files in `.lando/`), and keeps the folder with the app. The team's
`.lando.yml` stays; after `--replace-lando-file`, Lenv puts its copy back.

Run `lando laravel-setup` again after a `git pull` that changes dependencies or migrations. For later Mix builds,
`lando ssh -c "NODE_OPTIONS=--openssl-legacy-provider npm run dev"` if `lando npm run dev` gives
`ERR_OSSL_EVP_UNSUPPORTED`. `lando laravel-install` refuses a folder that has `artisan`.

Checked by hand on 2026-12-13: the GiveWP gateway server, a Laravel 8 app with its own
`.lando.yml` (PHP 8.0, MySQL 8.0, Nginx, MailHog, Laravel Mix 6 with webpack 5.38), with
`.lando.local.yml` (the team's services and tools kept, `mail.<name>.lndo.site` on its MailHog,
`lando laravel-setup` with the Mix build on Node 24 and the migrations, the site and its 65 tests;
a PHP 8.1 local override, then back to 8.0; a change of the team's file followed by
`lenv rebuild`; `lenv remove`, which left the clone as git had it) and with
`--replace-lando-file`, and a Laravel 13 app without Lando files.

## Options

| Setting | Options | Default |
|---|---|---|
| PHP | `8.3`, `8.4` (an existing app, also `8.2` to `7.4`) | `8.3` |
| Database | `postgres:16`, `mysql:8.0`, `mariadb:11.4` (an existing app, also `mysql:5.7` and `mariadb:10.6`) | `postgres:16` |
| Database tool | PostgreSQL: `adminer`, `pgadmin`, `none`. MySQL and MariaDB: `adminer`, `phpmyadmin`, `none` | `adminer` |
| Webserver | `apache`, `nginx` | `apache` |
| Redis | `no`, `yes`. The recipe's `cache` service (port 6379), which the app's cache and queue use | `no` |
| Reverb | `no`, `yes`. WebSockets on `wss://reverb.<name>.lndo.site`; `lando reverb` starts the server | `no` |
| Vite port | `5173` to `5182`, published on the host. Each Laravel project running at the same time needs its own | `5173` |
| Node | `24` (an existing app, also `22`, `20` and `18`), installed in the PHP container for the front end build | `24` |
| Xdebug | `off`, `debug` | `off` |

Screens checked end to end through `lando laravel-install`: every `--ui` choice (the Inertia
kits for React, Vue and Svelte, Livewire, Blade, php-react and spa), with PHPUnit or Pest.
Laravel Boost installs too (see Known limits).

A setting with a single option is not asked. Each option was added only after it passed the
end-to-end tests (`tests/e2e.php`), except the legacy versions for existing apps (above).

## Addresses

| Service | Address |
|---|---|
| Site | `https://<name>.lndo.site` |
| Admin user | Email `admin@lndo.site`, password `admin`, created and verified by `lando laravel-install` (not by `lando laravel-setup`: an existing app keeps its own users). The login page, `/login`, comes with a starter kit; `php-react` and `spa` also have `test@example.com`, password `password` |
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
  integration. It offers that integration only when `vendor/bin/sail` and a `compose.yml` exist
  in the project root. A Lenv project never has the `compose.yml`, so Boost does not tell agents
  to use Sail (checked: `boost.json` has `"sail": false`). A project with a starter kit has
  `vendor/bin/sail`, because the kits require `laravel/sail`; the plain Laravel 13 skeleton does
  not.
- **`LARAVEL_SAIL=1`** is set in the container so the Laravel Vite plugin listens outside it and
  advertises `http://localhost:<vite port>`. In the app, only `artisan serve` reads it.

## Files

| File | What it is |
|---|---|
| `environment.php` | The definition: questions, template, files, URLs |
| `existing.php` | What an existing app asks for (`lenv new --existing`) |
| `e2e.php` | The end-to-end checks run by `tests/e2e.php` |
| `templates/.lando.yml` | The Landofile template |
| `templates/.lando/laravel-install.sh` | `lando laravel-install` |
| `templates/.lando/laravel-setup.sh` | `lando laravel-setup`, for an existing app |
| `templates/.lando/laravel-env.sh` | Points `.env` at Lando; shared by the two scripts |
| `templates/.lando/ui/` | The screen choices: the menu text (`choices.txt`), the menu (`menu.php`, on Lenv's `lib/select.php`, copied as `.lando/ui/select.php`), `apply.php` and the `php-react` and `spa` examples |
| `templates/.lando/compose.vite.yml` | Publishes the Vite port from the PHP container |
| `templates/README.md` | The project's `.lando/README.md` |
