# Architecture

How the Lenv CLI and templates are organized.

## Repository layout

Lenv is organized by environment. Everything that belongs to one environment lives in
`environments/<name>/`; what every environment shares lives in `commands/`, `lib/` and `shared/`.

```
lenv/
  lenv                    <- CLI executable (add to PATH); loads lib/ and runs commands/<name>.php
  commands/               <- one file per command; common to every environment
    new.php  status.php  update.php  rebuild.php  remove.php
    doctor.php  fix.php  cert.php  xdebug.php
  lib/                    <- shared functions, one file per subject
    prompt.php            <- questions, confirmations, command-line options
    select.php            <- the arrow-key list for questions with fixed options, on a terminal
    overlay.php           <- .lando.local.yml for an app with its own .lando.yml
    project.php           <- find a project, read and write its saved choices, lenv status
    template.php          <- apply templates and fragments, write a project's files
    services.php          <- the shared services: fragment catalog, database tool rule
    environments.php      <- find and load environments, ask their questions, check their rules
    lando.php             <- call Lando for a project
    xdebug.php            <- runtime Xdebug state (environments that declare `xdebug`)
    doctor.php            <- checks behind lenv doctor and lenv fix
    cert.php              <- trusting the Lando CA
    platform.php          <- Linux, macOS and WSL; host commands
  environments/
    wordpress/
      environment.php     <- the definition (see below)
      e2e.php             <- the environment's end-to-end checks (tests/e2e.php)
      README.md           <- the environment's options, addresses and known issues
      templates/          <- everything that goes into a WordPress project
        .lando.yml            <- recipe template (apache, nginx, litespeed)
        .lando.frankenphp.yml <- FrankenPHP custom appserver template
        docker/               <- FrankenPHP Dockerfile, Caddyfile, entrypoint
        .lando/               <- WordPress scripts (wp-config HTTPS, DB creds, Composer's GitHub credential, uopz, rewrites, and redis-enable.sh with Redis)
        php.ini               <- WordPress's lines of the project's .lando/php.ini (uopz)
        README.md             <- the project's .lando/README.md
        docs/                 <- the project's .lando/docs/environment.md and troubleshooting-wordpress.md
    laravel/
      environment.php, e2e.php, README.md
      templates/
        .lando.yml            <- laravel recipe template
        .lando/laravel-install.sh <- lando laravel-install
        .lando/laravel-setup.sh   <- lando laravel-setup, for an app that already exists
        .lando/laravel-env.sh     <- the .env lines both scripts write
        .lando/ui/                <- the screen choices (--ui): choices.txt, menu.php, apply.php and the php-react and spa examples
                                     (projects also get lib/select.php there, as .lando/ui/select.php)
        .lando/compose.vite.yml   <- publishes the Vite port from the PHP container only
        README.md             <- the project's .lando/README.md
  shared/
    fragments/            <- shared services written once: Mailpit, Adminer, phpMyAdmin, pgAdmin
      fragments.php       <- the catalog: kind, label, subdomain, engines, plugin, files
      <name>.yml          <- the fragment: a `proxy:` and a `services:` section
      adminer-password.php, pgadmin-servers.json <- files the fragments bring into .lando/
    php/                  <- what any PHP environment uses
      php.php             <- the Xdebug question, the php.ini / Xdebug files and the diagnostic pages
      php.ini, php-xdebug.ini, xdebug-on.sh, xdebug-off.sh, docs/xdebug.md
      lenv-phpinfo.php, lenv-xdebuginfo.php <- diagnostic pages; they answer only when LANDO=ON
    templates/docs/troubleshooting.md <- the Lando, Docker and WSL2 troubleshooting guide, for every project
  scripts/windows/        <- WSL interop recovery (see scripts/windows/README.md)
  docs/                   <- this documentation (the tests have theirs in tests/README.md)
  tests/
    README.md             <- how to run the tests, and what each layer checks
    run.php               <- fast logic tests, no Lando; lib.php holds the runner and the fakes
    unit/                 <- the logic tests, one file per subject
    snapshots/            <- what lenv new writes now, rewritten with --update-snapshots
    fixtures/             <- what Lenv wrote before the reorganization: frozen, the migration tests start from it
    e2e.php               <- end-to-end diagnostic with real Lando projects
    e2e/                  <- its runner and HTTP helpers; each environment's checks are in its e2e.php
  README.md
  AGENTS.md               <- for AI agents: using Lenv, and working on it (CLAUDE.md points here)
```

The rules of the organization:

- `commands/` and `lib/` never name an environment; they ask the definition. A test checks it.
- A shared service is written once, as a fragment.
- Nothing in the common code presumes PHP. The PHP version and Xdebug are questions an
  environment declares; `lenv xdebug` only works for environments that declare `xdebug`.
- Adding an environment is adding a folder in `environments/`. `lenv new` lists every folder it
  finds, and asks the type first when there is more than one.
- A `.lando.yml` without a saved type belongs to the environment that declares itself `default`.

## The environment definition

`environments/<name>/environment.php` returns an array:

| Key | What it declares |
|---|---|
| `name`, `label` | `wordpress`, "WordPress" |
| `default` | `true` for the environment of `lenv new` by default and of an old `.lando.yml` |
| `questions` | `fn (array $answers): array`: the questions after name and folder, keyed by option name (`--php=`). Each has `label`, `invalid`, `summary`, `options`, `default`, and optionally `note`, `confirm` and `in_status`. Options may depend on earlier answers |
| `rules` | Checks between answers (`keys` + `check` returning an error or `null`). They run as soon as their keys are answered, and filter the end-to-end combinations |
| `template` | `fn (array $values): string`: the Landofile template for these answers |
| `fragments` | `fn (array $values): array`: the shared services to insert (`shared/fragments/`) |
| `landofile` | `fn (string $content, array $values): string`: the edits to the Landofile template for these answers (the recipe's `config` keys, the proxy service, extra tooling). It edits only the Landofile, never the other files |
| `apply` | `fn (string $content, array $values): string`: the environment's own placeholders, replaced in every file made from a template (the Landofile, scripts, the README). Keep it to placeholders: a pattern meant for the Landofile would also rewrite the examples in the docs |
| `files` | `fn (array $values): array`: the files per group: `lando` (what Lando needs: scripts, `php.ini`) and `docs` (`.lando/README.md` and `.lando/docs/`), both written by new, update and rebuild, and `extras` (new only) |
| `legacy_files` | Files an older Lenv wrote in the project root; `lenv update` and `lenv rebuild` list the ones that exist and leave them |
| `urls`, `next_steps` | What the `lenv new` summary and `lenv status` show, and the steps after `lando start` |
| `update_warnings` | What `lenv update` warns before applying |
| `legacy_values` | How to read a `.lando.yml` written before Lenv saved its choices |
| `supports` | Common commands the environment supports, e.g. `xdebug` |
| `app_files` | Optional. Files the environment's scripts copy into the app, outside Lenv's files (Laravel's diagnostic pages in `public/`): listed on the `.git/info/exclude` line, and removed by `lenv remove` from an app added with `lenv new --existing` |
| `existing` | Optional. Support for `lenv new --existing` (Lenv's files added to an app that already exists): `check` (`fn (string $dir): ?string`, an error when the folder is not such an app), `suggest` (`fn (string $dir): array`, the suggested answers and a note on where each came from) and `next_steps`. The questions receive `existing => 'yes'` in their answers, and may offer more options then (legacy versions, not covered by the end-to-end tests). For an app with its own `.lando.yml` (see below): `check_lando_file` (`fn (string $team): ?string`, an error when Lenv cannot add to that file), `team_values` (`fn (string $team): array`, the answers the team's file sets) and `config_keys` (`[question => Lando config key]`) |

## Saved choices: the `# lenv-...` comments

`lenv new`, `lenv update` and `lenv rebuild` write the project type and every answer as comments
right after the `name:` line of `.lando.yml`:

```yaml
name: mysite
# lenv-type: wordpress
# lenv-php: 8.3
# lenv-database: mysql:8.0
# lenv-webserver: apache
# lenv-xdebug: off
```

A project made with `lenv new --existing` also gets `# lenv-existing: yes`, which keeps its
environment's options for existing apps on `update` and `rebuild`. `lenv status`, `update` and
`rebuild` read the comments back. A `.lando.yml` without them, written by an older Lenv, is read
by the default environment's `legacy_values`, and gets the comments on the next `lenv update` or
`lenv rebuild`.

### An app with its own `.lando.yml`

`lib/overlay.php` handles an app with its own `.lando.yml`. Lenv's Landofile is then
`.lando.local.yml`, which Lando reads after `.lando.yml`. Lenv recognizes the project by the
`# lenv-type:` comment in `.lando.local.yml`.

Lenv first renders the Landofile it would write for a new project, then removes what the team's
file already provides:

- no `recipe:` line;
- in `config:`, only the keys the team's file does not set, and the local overrides;
- no shared service (matched by service name) and no tool that the team's file already has.

The proxy addresses stay, including Lenv's address for a service it removed: that address
(`mail.`, say) then reaches the team's service of the same name. Lando adds the lists of the two
files together (proxy addresses, build steps), so `.lando.local.yml` can add an address but never
remove one of the team's.

The answers that the team's file sets (`team_values`) follow the team's file every time Lenv reads
the project. The exceptions are the answers named in `# lenv-overrides:`, which differed from the
team's file when Lenv last wrote `.lando.local.yml`.

With `--replace-lando-file`, Lenv's Landofile is `.lando.yml`, and Lenv keeps the team's file in
`.lando/original.lando.yml`. Before writing, `update` and `rebuild` compare that copy with `git show
HEAD:.lando.yml`. When the two differ, they stop, unless a yes is typed on the terminal; `--yes`
does not answer this question.

## How templates work

Templates use placeholders. Commands replace the common ones below, then the environment's own
(`apply`). The Landofile then goes through the environment's `landofile`, which sets the answers
in it.

| Placeholder | Replaced with |
|---|---|
| `__PROJECT_NAME__` | The project name |
| `__LANDO_FILE__` | The name of Lenv's Landofile: `.lando.yml`, or `.lando.local.yml` in an app with its own `.lando.yml` |
| `__PROJECT_IDE_PATH__` | The project folder as the IDE sees it (a Windows path on WSL2), in the Xdebug guide |

### Fragments

A Landofile template marks where the shared services go:

```yaml
proxy:
  appserver:
    - __PROJECT_NAME__.lndo.site
  # lenv-fragments: proxy

services:
  ...
  # lenv-fragments: services
```

Each fragment in `shared/fragments/<name>.yml` has a `proxy:` and a `services:` section. The
environment's `fragments` lists which ones a project gets; their bodies replace the markers, in
that order.

The catalog, `shared/fragments/fragments.php`, describes each fragment:

| Key | Meaning |
|---|---|
| `kind` | `mail` or `dbtool`. Every fragment of a kind answers on the same subdomain (`mail.`, `db.`), so changing the tool never changes the address |
| `label`, `subdomain` | What `lenv new` and `lenv status` show |
| `engines` | For a database tool, the database engines it manages. `db_tool_options()` (`lib/services.php`) builds the database tool question from it |
| `plugin` | The Lando plugin the service type needs; `lenv doctor` checks it |
| `files` | Files the fragment brings into `.lando/` (Adminer's Password plugin, pgAdmin's servers file) |

Each database tool keeps its own Lando service name (`adminer`, `phpmyadmin`, `pgadmin`), on
the shared `db.` address. Lando mounts a home volume per service at `/var/www`, where
phpMyAdmin and Adminer keep their code; under one shared name, a switch kept serving the
previous tool.

## Updating templates

Changes to templates only affect **future** projects. For existing projects, use:

```bash
lenv rebuild [folder]
```

Then inside the project: `lando rebuild -y`

> `lenv rebuild` rewrites the `lando` and `docs` file groups from the templates and reapplies the
> project's saved choices, so any other custom edits of Lenv's Landofile are lost. Everything it
> writes is Lenv's Landofile (`.lando.yml`, or `.lando.local.yml` in an app with its own
> `.lando.yml`) or inside `.lando/`, which belong to Lenv; the rest of the project is never
> touched. Before applying, it lists the addresses that change and the old root files an older
> Lenv wrote.

## Commands (implementation)

| Command | What it does |
|---|---|
| `lenv new` | Asks the type (when there is more than one environment), name, folder and the environment's questions; writes the project. With `--existing`, writes Lenv's files into an app that already exists, with the environment's suggestions as defaults; in an app with its own `.lando.yml`, Lenv's Landofile is `.lando.local.yml`, and the team's file is replaced only with `--replace-lando-file`, and kept in `.lando/original.lando.yml` |
| `lenv status` | Show the project type, URLs, saved choices and Xdebug state (`[folder]` optional) |
| `lenv update` | Asks the environment's questions again with the current answers as defaults; rewrites the `lando` and `docs` groups, so the project README shows the new answers |
| `lenv rebuild` | Rewrites the `lando` and `docs` groups with the saved answers. A `README.md` or `docs/` in the project root is never touched |

In an app with its own `.lando.yml`, `update` and `rebuild` first follow the team's file (and say
what changed), then rewrite `.lando.local.yml`. After `--replace-lando-file`, they first compare
the copy of the team's file with git, as described above.
| `lenv remove` | Runs `lando destroy`, removes what it leaves (the Docker volumes of services an update removed, the images built from a Dockerfile, the app's certificates in `~/.lando/certs`), then deletes the project folder without following symbolic links; asks for confirmation (default: no). It stops before deleting anything when `lando` is missing or `lando destroy` fails. For an app added with `lenv new --existing`, it removes only the files of the `lando` and `docs` groups (`.lando.local.yml` included), puts back `.lando/original.lando.yml` as `.lando.yml` when there is one, and keeps the folder |
| `lenv doctor` | Check Docker/Lando/WSL readiness; orphan build-engine `.exe` files are warnings only |
| `lenv fix` | WSL2 recovery wrapper (clean orphans, `lando update`, then `lando start`) |
| `lenv xdebug` | Toggle or inspect Xdebug in the running container (`on`, `off`, `status`) |

`new`, `update`, `rebuild` and `remove` take their answers as options (`--name=`, `--php=`,
`--yes`, ...), parsed by `parse_cli_args()` in `lib/prompt.php`. `--yes` accepts the default of
every question that was not given.

On a terminal, a question with fixed options (and every yes/no confirmation) is a list you move
through with the arrow keys (`lib/select.php`): it switches the terminal to read single keys with
`stty`, reads Ctrl+C as a key so the terminal is always restored, and leaves one "Question:
answer" line behind. Without a terminal (a pipe, a script, an agent, `tests/run.php`) every
question is a typed prompt, as are the free fields (name, folder).

### `[folder]` argument

`status`, `update`, `rebuild`, `remove`, `doctor`, `fix`, and `xdebug` share `load_lenv_project()` in `lib/project.php`. Run from **inside the project** (cwd contains `.lando.yml`) or from the **parent directory** with the folder name:

```bash
lenv status                  # inside the project
lenv status mysite.lndo.site # from the parent directory
```

For `xdebug`, the folder comes after the action: `lenv xdebug status mysite.lndo.site`. `new` does not accept `[folder]`.

Validation helpers (`validate_project_name`, `validate_folder_name`) live in `lib/project.php`. Project names allow dots (e.g. for `local.*` domains required by some plugin licenses).

## Adding an environment

An environment is a folder in `environments/`. The common code finds it by itself: `lenv new`
lists it (and asks the type first, once there are two or more), and `tests/e2e.php` builds its
combinations from the definition.

1. **Create `environments/<name>/environment.php`** returning the definition (table above).
   Start from `environments/laravel/environment.php`. Declare only what the environment needs;
   the common code never names an environment, and a test fails if `commands/` or `lib/` does.
2. **Write the questions** with the options that work today. Reuse the shared ones: the database
   tool (`db_tool_question()`), and for PHP environments the Xdebug question and the PHP files
   from `shared/php/php.php` (require it). Add `rules` for combinations that do not work.
3. **Write the Landofile template** in `templates/.lando.yml`, with `__PROJECT_NAME__`, an
   explicit `proxy:` for the site (Lando's default proxy drops dots from the name), and the
   `# lenv-fragments: proxy` and `# lenv-fragments: services` markers.
4. **List the files** of each group in `files` (scripts in `.lando/`, `.lando/README.md` and
   `.lando/docs/`), the `urls`, the `next_steps`, the `update_warnings`, and `supports`
   (`xdebug` for PHP).
5. **Write `environments/<name>/e2e.php`**: `install`, `check_site`, `send_email`, `db_tool`,
   `status_lines`, `update_change`, `expected_files`, the `smoke` cases, `fixed` and `exclude`,
   and `extra_steps` for checks only this environment has. Start from the Laravel one.
6. **Add tests** to `tests/unit/` (what `lenv new` writes, the options) and a snapshot.
7. **Run** `php tests/run.php`, then `php tests/e2e.php --type=<name> --list` to see the
   combinations and `php tests/e2e.php smoke --type=<name>` to check them. An option goes into
   the definition only after it passes end to end.
8. **Document** the environment in `environments/<name>/README.md` and add a row to the
   Environments table of the main README.

## WordPress: web server templates, recipe vs FrankenPHP

The WordPress environment picks one of two Landofile templates (`template` in `environments/wordpress/environment.php`):

| | **Recipe** (apache, nginx, litespeed) | **FrankenPHP** |
|---|---|---|
| Template | `environments/wordpress/templates/.lando.yml` | `environments/wordpress/templates/.lando.frankenphp.yml` |
| Lando type | `recipe: wordpress` | `type: lando` (custom compose service) |
| Appserver | Lando-managed `wordpress-php` image | Custom image from `docker/frankenphp/Dockerfile` |
| Web server | Apache, Nginx, or LiteSpeed inside recipe | FrankenPHP + Caddy (`docker/dev/Caddyfile`) |
| PHP / DB / Xdebug in YAML | `config.php`, `config.database`, `config.xdebug` (plus the `# lenv-...` comments) | Build args and services (plus the `# lenv-...` comments) |
| Extra files | None | `docker/` synced on create/update; removed when switching away |
| WP-CLI / Composer | Inline `curl` in `.lando.yml` (`appserver.run` + tooling) | Same pattern + download in `docker/dev/entrypoint.sh` on boot |
| Xdebug off | Lando recipe disables extension | `LENV_XDEBUG=off` env + `lenv-xdebug-off` in entrypoint (image still builds with Xdebug) |
| Site URL env | `proxy.appserver` (`proxy.appserver_nginx` with nginx) registers `__PROJECT_NAME__.lndo.site` (dots preserved) | `WP_HOME` / `WP_SITEURL` in appserver environment |

Lando's default recipe proxy **strips dots** from the app name (`local.mysite` → `localmysite.lndo.site`). Lenv registers an explicit hostname so project names with dots (e.g. `local.*` for plugin licensing) resolve to the documented URL. With nginx the hostname goes to `appserver_nginx`, the container that serves HTTP; `appserver` only runs PHP-FPM there, and routing to it made half of the requests fail with a 502.

Switching to or from FrankenPHP replaces `.lando.yml` and adds or removes `docker/`. Database data is preserved; only changing the **database engine** destroys data.

LiteSpeed remains in the recipe template but is **experimental** on Lando 3.26.x: Lenv warns before applying (see `platforms.md` and the Known issues section of `environments/wordpress/README.md`).

FrankenPHP may return **404** for 10 to 30 seconds after `lando start` while the appserver warms up. This is documented in `environments/wordpress/README.md` and in the project's `.lando/docs/troubleshooting-wordpress.md`.

## WordPress: HTTPS behind Lando proxy

Lando terminates TLS at the edge proxy. The browser uses `https://`, but the appserver often receives plain HTTP on an internal port (especially FrankenPHP on `:8080`).

Lando forwards `X-Forwarded-Proto: https`, but WordPress decides asset URLs via `is_ssl()`, which checks `$_SERVER['HTTPS']`. Without that flag, WordPress emits `http://` CSS and JS on an HTTPS page: **mixed content**, and an unstyled site.

### Workaround: `install-wp-config-https.php`

**Location:** `environments/wordpress/templates/.lando/install-wp-config-https.php`  
**Synced by:** `lenv new`, `lenv update`, `lenv rebuild` (the `lando` file group)  
**Run by:** `lando wp-install`, after `wp config create`:

```yaml
- php /app/.lando/install-wp-config-https.php
```

The script is idempotent: it adds a small block right after the opening tag of `wp-config.php` that sets `$_SERVER['HTTPS'] = 'on'` when `HTTP_X_FORWARDED_PROTO` contains `https`. It applies to **all webservers**: the bug is most visible on FrankenPHP, but the fix is the same behind Lando's proxy. When it cannot add the block (no `wp-config.php`, or a file that does not start with `<?php`) it says so and exits with an error. It runs with the project's PHP, down to 7.4.

**Existing projects** created before this script shipped can run it once:

```bash
lando ssh -s appserver -c "php /app/.lando/install-wp-config-https.php"
```

Or re-run the HTTPS-related `wp-install` step after `lenv rebuild` copies the file into `.lando/`.

### WordPress rewrite flush (`ensure-wp-rewrites.sh`)

**Location:** `environments/wordpress/templates/.lando/ensure-wp-rewrites.sh`  
**Synced by:** `lenv new`, `lenv update`, `lenv rebuild` (the `lando` file group)  
**Run by:** `lando wp-install` on every webserver, after permalink structure and debug constants:

```yaml
- /bin/sh /app/.lando/ensure-wp-rewrites.sh
```

The script:

1. **Always** runs `wp rewrite flush --hard` so WordPress persists rewrite rules in the database (Apache, Nginx, LiteSpeed, and FrankenPHP).
2. **Only when** `config.via` is `apache`, writes the standard WordPress `.htaccess` if it is still missing (WP-CLI often cannot create it in Lando even with `--hard`).

Nginx, LiteSpeed, and FrankenPHP do not use `.htaccess`; their rewrites are handled by the web server config inside Lando. Step 2 is the Apache-specific part.

Without `.htaccess` on Apache, `/wp-json/` and other pretty URLs return 404 HTML, which breaks REST API consumers in the admin and block editor.

**Existing projects** can run it once:

```bash
lando ssh -s appserver -c "/bin/sh /app/.lando/ensure-wp-rewrites.sh"
```

### Dev PHP extensions and Git (`ensure-dev-extensions.sh`)

**Location:** `environments/wordpress/templates/.lando/ensure-dev-extensions.sh`  
**Synced by:** `lenv new`, `lenv update`, `lenv rebuild` (the `lando` file group)  
**Run by:** `appserver.run` in the WordPress recipe template, and FrankenPHP `docker/dev/entrypoint.sh` (Git only: FrankenPHP bakes `uopz` into the image via `install-php-extensions`)

The script is idempotent:

- Installs **`uopz`** via PECL on first container start if not already loaded (`uopz-7.1.1` on PHP 8+, `uopz-6.1.2` on PHP 7.4). Compiles once; subsequent starts skip.
- Sets `git config --global --add safe.directory '*'` so bind-mounted plugin repos on WSL are not rejected as "dubious ownership".

Uses **`run` / entrypoint**, not `build_as_root`, for the same reason as WP-CLI/Composer: build-phase networking is less reliable on macOS (see `platforms.md`).
