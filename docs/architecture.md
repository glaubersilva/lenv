# Architecture

How the `lenv` CLI and templates are organized.

## Repository layout

`lenv` is organized by environment. Everything that belongs to one environment lives in
`environments/<name>/`; what every environment shares lives in `commands/`, `lib/` and `shared/`.

```
lenv/
  lenv                    <- CLI executable (add to PATH); loads lib/ and runs commands/<name>.php
  commands/               <- one file per command; common to every environment
    new.php  status.php  update.php  rebuild.php  remove.php
    doctor.php  fix.php  cert.php  xdebug.php
  lib/                    <- shared functions, one file per subject
    prompt.php            <- questions, confirmations, command-line options
    project.php           <- find a project, read and write its saved choices, lenv status
    template.php          <- apply templates and fragments, write a project's files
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
      templates/          <- everything that goes into a WordPress project
        .lando.yml            <- recipe template (apache, nginx, litespeed)
        .lando.frankenphp.yml <- FrankenPHP custom appserver template
        docker/               <- FrankenPHP Dockerfile, Caddyfile, entrypoint
        .lando/               <- WordPress scripts (wp-config HTTPS, DB creds, uopz, rewrites)
        README.md             <- project README template
        docs/environment.md   <- environment configuration guide
        lenv-phpinfo.php, lenv-xdebuginfo.php <- diagnostic pages served from the web root
  shared/
    fragments/            <- shared services written once: mail catcher and database tools
      fragments.php       <- kind, label and subdomain of each fragment
      <name>.yml          <- the fragment: a `proxy:` and a `services:` section
    php/                  <- what any PHP environment uses
      php.php             <- the Xdebug question and the php.ini / Xdebug files
      php.ini, php-xdebug.ini, xdebug-on.sh, xdebug-off.sh, docs/xdebug.md
    templates/docs/troubleshooting.md <- the Lando troubleshooting guide, for every project
  scripts/windows/        <- WSL interop recovery (see scripts/windows/README.md)
  docs/                   <- this documentation
  tests/
    run.php               <- fast logic tests, no Lando
    e2e.php               <- end-to-end diagnostic with real Lando projects
    fixtures/             <- what lenv wrote before the reorganization (the reference)
  README.md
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
| `questions` | `fn (array $answers): array` — the questions after name and folder, keyed by option name (`--php=`). Each has `label`, `invalid`, `summary`, `options`, `default`, and optionally `note`, `confirm` and `in_status`. Options may depend on earlier answers |
| `rules` | Checks between answers (`keys` + `check` returning an error or `null`). They run as soon as their keys are answered, and filter the end-to-end combinations |
| `template` | `fn (array $values): string` — the Landofile template for these answers |
| `fragments` | `fn (array $values): array` — the shared services to insert (`shared/fragments/`) |
| `apply` | Substitutions applied to every file the environment fills |
| `files` | `fn (array $values): array` — the files per group: `lando` (new, update, rebuild), `readme`, `docs` (new, rebuild) and `extras` (new) |
| `urls`, `next_steps` | What the `lenv new` summary and `lenv status` show, and the steps after `lando start` |
| `update_warnings` | What `lenv update` warns before applying |
| `legacy_values` | How to read a `.lando.yml` written before lenv saved its choices |
| `supports` | Common commands the environment supports, e.g. `xdebug` |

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

`lenv status`, `update` and `rebuild` read them back. A file without them (written by an older
lenv) is read by the default environment's `legacy_values`, and gets the comments on the next
`lenv update` or `lenv rebuild`.

## How templates work

Templates use `__PROJECT_NAME__` as a placeholder. Commands replace it with the project name,
then apply the environment's own substitutions (`apply`), then these extra placeholders:

| Placeholder | Replaced with |
|---|---|
| `__PROJECT_NAME__` | project name |
| `__PROJECT_IDE_PATH__` | IDE-friendly path to the project folder (`lenv new` only) |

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

## Updating templates

Changes to templates only affect **future** projects. For existing projects, use:

```bash
lenv rebuild [folder]
```

Then inside the project: `lando rebuild -y`

> `lenv rebuild` rewrites the `lando` and `docs` file groups from the templates and reapplies the
> project's saved choices, so any other custom `.lando.yml` edits are lost. It asks before
> overwriting `README.md` (default: keep existing file).

## Commands (implementation)

| Command | What it does |
|---|---|
| `lenv new` | Wizard — asks the type (when there is more than one environment), name, folder and the environment's questions; writes the project |
| `lenv status` | Show the project type, URLs, saved choices and Xdebug state (`[folder]` optional) |
| `lenv update` | Ask the environment's questions again with the current answers as defaults; rewrites the `lando` group |
| `lenv rebuild` | Rewrites the `lando` and `docs` groups; keeps `README.md` unless you opt in to replace it |
| `lenv remove` | Runs `lando destroy`, then deletes the project folder; asks for confirmation (default: no) |
| `lenv doctor` | Check Docker/Lando/WSL readiness; orphan build-engine `.exe` files are warnings only |
| `lenv fix` | WSL2 recovery wrapper (clean orphans, `lando update`, then `lando start`) |
| `lenv xdebug` | Toggle or inspect Xdebug in the running container (`on`, `off`, `status`) |

`new`, `update`, `rebuild` and `remove` take their answers as options (`--name=`, `--php=`,
`--yes`, ...), parsed by `parse_cli_args()` in `lib/prompt.php`. `--yes` accepts the default of
every question that was not given.

### `[folder]` argument

`status`, `update`, `rebuild`, `remove`, `doctor`, `fix`, and `xdebug` share `load_lenv_project()` in `lib/project.php`. Run from **inside the project** (cwd contains `.lando.yml`) or from the **parent directory** with the folder name:

```bash
lenv status                  # inside the project
lenv status mysite.lndo.site # from the parent directory
```

For `xdebug`, the folder comes after the action: `lenv xdebug status mysite.lndo.site`. `new` does not accept `[folder]`.

Validation helpers (`validate_project_name`, `validate_folder_name`) live in `lib/project.php`. Project names allow dots (e.g. for `local.*` domains required by some plugin licenses).

## Web server templates: recipe vs FrankenPHP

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

Lando's default recipe proxy **strips dots** from the app name (`local.mysite` → `localmysite.lndo.site`). lenv registers an explicit hostname so project names with dots (e.g. `local.*` for plugin licensing) resolve to the documented URL. With nginx the hostname goes to `appserver_nginx`, the container that serves HTTP; `appserver` only runs PHP-FPM there, and routing to it made half of the requests fail with a 502.

Switching to or from FrankenPHP replaces `.lando.yml` and adds or removes `docker/`. Database data is preserved; only changing the **database engine** destroys data.

LiteSpeed remains in the recipe template but is **experimental** on Lando 3.26.x — `lenv` warns before applying (see `platforms.md` and the Known issues section in the repo `README.md`).

FrankenPHP may return **404** for 10–30 seconds after `lando start` while the appserver warms up — documented in `README.md` and `shared/templates/docs/troubleshooting.md`.

## HTTPS behind Lando proxy

Lando terminates TLS at the edge proxy. The browser uses `https://`, but the appserver often receives plain HTTP on an internal port (especially FrankenPHP on `:8080`).

Lando forwards `X-Forwarded-Proto: https`, but WordPress decides asset URLs via `is_ssl()`, which checks `$_SERVER['HTTPS']`. Without that flag, WordPress emits `http://` CSS/JS on an HTTPS page — **mixed content** and an unstyled site.

### Workaround: `install-wp-config-https.php`

**Location:** `environments/wordpress/templates/.lando/install-wp-config-https.php`  
**Synced by:** `lenv new`, `lenv update`, `lenv rebuild` (the `lando` file group)  
**Run by:** `lando wp-install`, after `wp config create`:

```yaml
- php /app/.lando/install-wp-config-https.php
```

The script is idempotent: it prepends a small block to `wp-config.php` that sets `$_SERVER['HTTPS'] = 'on'` when `HTTP_X_FORWARDED_PROTO` contains `https`. It applies to **all webservers** — the bug is most visible on FrankenPHP, but the fix is the same behind Lando's proxy.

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
**Run by:** `appserver.run` in the WordPress recipe template, and FrankenPHP `docker/dev/entrypoint.sh` (Git only — FrankenPHP bakes `uopz` into the image via `install-php-extensions`)

The script is idempotent:

- Installs **`uopz`** via PECL on first container start if not already loaded (`uopz-7.1.1` on PHP 8+, `uopz-6.1.2` on PHP 7.4). Compiles once; subsequent starts skip.
- Sets `git config --global --add safe.directory '*'` so bind-mounted plugin repos on WSL are not rejected as "dubious ownership".

Uses **`run` / entrypoint**, not `build_as_root`, for the same reason as WP-CLI/Composer: build-phase networking is less reliable on macOS (see `platforms.md`).
