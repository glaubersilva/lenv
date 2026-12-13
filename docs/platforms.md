# Platform differences

Internal notes on how **Windows + WSL2 (Ubuntu)** and **macOS** behave differently when running Lando environments created by Lenv. It explains the template decisions. Lenv does **not** copy it into projects.

For end-user troubleshooting, see `shared/templates/docs/troubleshooting.md` (synced to projects via `lenv rebuild`).

---

## Supported platforms

| Platform | Status | Notes |
|---|---|---|
| Windows + WSL2 (Ubuntu) | Primary | Docker Desktop WSL integration required |
| macOS (Intel) | Supported | Native amd64 Docker images |
| macOS (Apple Silicon) | Supported | amd64 images via emulation; slower startup |
| Native Linux (no WSL) | Supported | Where the end-to-end tests run (`docs/testing.md`) |

The Laravel PHP environment, Mailpit and the database tool choice were checked end to end on
native Linux only; WSL2 and macOS were not tested again after them.

Both platforms share the same templates. The differences are handled inside the container or documented in the troubleshooting guide. There are no separate Landofiles per platform.

### Web server options

| Server | Supported in Lenv | How |
|---|---|---|
| Apache | Yes | `config.via: apache` (default) |
| Nginx | Yes | `config.via: nginx` |
| LiteSpeed | Experimental | `config.via: litespeed`. Fails on Lando 3.26.x; Lenv warns before applying it |
| FrankenPHP | Yes | Custom `type: lando` template with `docker/frankenphp/` |

`lenv new` and `lenv update` support all four options. Switching to or from FrankenPHP replaces `.lando.yml` and syncs or removes `docker/`.

The table above is the WordPress environment. The Laravel PHP environment offers Apache and
Nginx on Lando's `laravel` recipe (see `environments/laravel/README.md`).

### Email and database tool (shared services)

Every environment gets the same two shared services, written once in `shared/fragments/`:

| Service | Now | An older Lenv |
|---|---|---|
| Email capture | **Mailpit** (`type: mailpit`, service `mail`, `mailFrom: appserver`) at `mail.{name}.lndo.site`. Works with the recipe appservers and with the FrankenPHP custom appserver | MailHog at `mailhog.{name}.lndo.site` |
| Database tool | A choice: **Adminer** (default), **phpMyAdmin** (MySQL, MariaDB), **pgAdmin** (PostgreSQL) or none, always at `db.{name}.lndo.site` | phpMyAdmin, always, at `phpmyadmin.{name}.lndo.site` |

Notes behind the templates:

- The proxy line for Mailpit needs no port; Adminer answers on 8080, phpMyAdmin and pgAdmin on 80.
- Each database tool keeps its own service name (`adminer`, `phpmyadmin`, `pgadmin`) on the shared
  `db.` address: Lando mounts a home volume per service at `/var/www`, where phpMyAdmin and
  Adminer keep their code, so a shared service name kept serving the old tool after a switch.
- Lando's Postgres accepts any password, and Adminer refuses such servers. Lenv mounts
  Adminer's `Password` plugin: the password `lenv` is checked by Adminer, which connects without
  one. MySQL and MariaDB logins (`admin`/`admin`, `laravel`/`laravel`) work as usual.
- pgAdmin runs in desktop mode (no login). The database is registered from
  `.lando/pgadmin-servers.json`, for the desktop user (`pgadmin4@pgadmin.org`).
- Lando's phpMyAdmin service signs in by itself, as root.
- `lenv doctor` checks that Lando has `@lando/mailpit` and `@lando/phpmyadmin`.
- `lando destroy` keeps the home volume of a service that an update removed, the images built
  from a Dockerfile (FrankenPHP) and the certificates it made in `~/.lando/certs`; `lenv remove`
  deletes those too, by the app's Docker Compose project name.

These were checked on Linux only (Lando 3.26.9, Docker 29.10); WSL2 and macOS were not tested.

### Project names with dots

Lando's default recipe proxy strips dots from the app name (`local.mysite` → `localmysite.lndo.site`). The wordpress recipe template registers `__PROJECT_NAME__.lndo.site` under `proxy:` (`appserver`, or `appserver_nginx` with Nginx), so the URL in the docs matches WordPress `siteurl` / `home`. The FrankenPHP template registers its appserver the same way.

### Lenv CLI (host-side)

| Command | Notes |
|---|---|
| `lenv status [folder]` | Project config; Xdebug shows `configured` vs `runtime` |
| `lenv update [folder]` | Change the environment's settings (PHP, database, database tool, webserver, Xdebug...) |
| `lenv rebuild [folder]` | Re-sync templates from this repo |
| `lenv remove [folder]` | `lando destroy`, what it leaves behind, and the project folder |
| `lenv doctor [folder]` | Preflight checks for Layer 1 issues (Docker, PowerShell); orphan `.exe` files are warnings only |
| `lenv fix [folder]` | WSL2 recovery: clean orphans, `lando update`, then `lando start` |
| `lenv cert [status]` | Trust the Lando CA in the host system store so `https://*.lndo.site` is valid HTTPS |
| `lenv xdebug on/off/status [folder]` | Runtime Xdebug toggle |

All except `new` and `cert` take an optional `[folder]`: run them inside the project, or pass the folder name from the parent directory.

On a terminal, the questions with fixed options are arrow-key lists (`lib/select.php`), which switch the terminal to single keys with `stty`. This was checked on Linux only; macOS and WSL2 have `stty` too, but were not tested.

---

## Two layers of problems

Issues fall into two separate layers. Confusing them leads to misdiagnosis.

### Layer 1: Lando host setup (before containers start)

Problems with Lando's own infrastructure: build engine, proxy, WSL ↔ Windows interop, Docker API connectivity.

| Symptom | Typical platform |
|---|---|
| `Could not automatically start Docker` (Docker is actually running) | WSL2 |
| `WSL ERROR: UtilAcceptVsock: accept4 failed 110` | WSL2 |
| Random `.exe` files (~500 MB) in project root | WSL2 only |
| `lando start` hangs after proxy starts | WSL2 (also seen after Docker Desktop updates) |
| Stale proxy / `network not found` | Both (after interrupted starts) |

**macOS users can usually skip WSL-specific troubleshooting.** These issues are documented in `shared/templates/docs/troubleshooting.md` because they affect end users on Windows.

### Layer 2: container provisioning (inside appserver)

Problems with what ends up inside the running container: WP-CLI, Composer, WordPress core.

| Symptom | Typical platform |
|---|---|
| `wp: not found` / `composer: not found` | macOS (especially Apple Silicon) |
| `lando wp-install` fails on first run | macOS (when WP-CLI not provisioned by recipe) |
| Build step curl/github failures during `lando rebuild` | macOS (recipe internal steps) |

These are **template problems**, solved in `.lando.yml`. Users do not work around them by hand.

---

## Container layer: why macOS broke but WSL did not

### What we observed (macOS Apple Silicon, 2025)

On a fresh `lenv new` + `lando start` + `lando install`:

```
/bin/sh: 1: wp: not found
```

Inside the container:

- `/usr/local/bin/wp` did not exist
- `/usr/local/bin/composer` did not exist
- `lando wp` and `lando composer` both failed
- `lando rebuild` showed `One of your v3 build steps failed` and occasional `curl: Failed to connect to github.com port 80`

On WSL/Ubuntu (amd64), the same template often worked because the Lando `wordpress` recipe successfully completed its build steps that install WP-CLI and Composer.

### Root causes

| Factor | WSL2 (Ubuntu) | macOS (Apple Silicon) |
|---|---|---|
| Container image arch | `linux/amd64` (native) | `linux/amd64` (emulated via Rosetta/QEMU) |
| Lando recipe build steps | Usually complete | Often fail or skip tool installation |
| Network during container build | Stable | Intermittent failures (curl to GitHub) |
| `run:` step with bare `composer` | Failed after recipe also failed | Same: both failures together |

The template originally assumed the `wordpress` recipe would provision `wp` and `composer`. That assumption held on WSL but not on macOS.

### Why we did not fix this with `build_as_root` + curl

We tried installing via `build_as_root` with HTTPS curl. It failed on macOS during the build phase with the same GitHub connectivity errors, while manual `lando ssh` + curl worked seconds later.

Build-time networking inside Lando is less reliable than runtime networking. Downloading WP-CLI and Composer on first container start (or before tooling commands) avoids build-phase failures and keeps versions current without vendoring binaries in the repo.

---

## Template decisions (and why)

### Runtime download of WP-CLI and Composer

**Location:** `.lando.yml` / `.lando.frankenphp.yml` (`appserver.run` and tooling), `docker/dev/entrypoint.sh` (FrankenPHP)

**Copied by:** `lenv new`, `lenv rebuild`

**Installed by:** inline `curl` in the Landofile on first `lando start`, and before `lando wp`, `lando composer`, and `lando wp-install`:

```yaml
appserver:
  run:
    - test -x /usr/local/bin/wp || (curl -fsSL ... -o /usr/local/bin/wp && chmod +x /usr/local/bin/wp)
    - test -x /usr/local/bin/composer || (curl -fsSL ... -o /usr/local/bin/composer && chmod +x /usr/local/bin/composer)
```

```yaml
wp:
  cmd: /bin/sh -c 'test -x /usr/local/bin/wp || (curl ...); exec /usr/local/bin/wp --allow-root "$@"' _
```

**Why:**

- Deterministic across WSL and macOS when the Lando recipe skips tool installation
- No vendored binaries and no extra helper scripts: the logic lives in the Landofile
- Always fetches current stable releases from official sources
- `test -x` guard makes subsequent starts instant (no re-download)

**Trade-off:** Requires network on first use. Build-phase curl remains unreliable on macOS, but runtime curl works.

### Explicit binary paths in tooling

```yaml
wp:
  cmd: /usr/local/bin/wp --allow-root

wp-install:
  cmd:
    - /usr/local/bin/wp core download ...
```

**Why:** Lando tooling commands run in a minimal shell context. Even when `wp` exists, relying on `$PATH` inside multi-step tooling is fragile. Absolute paths match how production Dockerfiles install CLI tools.

### `lando wp-install` instead of `lando install`

**Why:**

- `lando setup`: reserved (Lando internal dependencies)
- `lando install`: reserved (Lando package install)
- `lando wp-install`: the WordPress setup, named so

The name is a usability choice, not a platform one. It avoids confusion on every platform.

### `appserver.run` instead of `build_as_root`

**Why:**

| Approach | WSL | macOS |
|---|---|---|
| Recipe build (default) | Works | Unreliable |
| `build_as_root` + curl | Works sometimes | Failed during build phase |
| `run` + inline curl in Landofile | Works | Works |

`run` executes when the container has network (for other steps) and the project volume is mounted at `/app`. Copying local files is platform-agnostic.

### IDE path placeholder (`__PROJECT_IDE_PATH__`)

**In `lenv new`, `lenv update` and `lenv rebuild`** (`ide_project_path()` in `lib/project.php`):

```php
return is_wsl()
    ? trim(shell_exec('wslpath -w ' . escapeshellarg($projectDir)) ?? $projectDir)
    : $projectDir;
```

**Why:**

- **WSL:** PhpStorm/VS Code on Windows need `\\wsl$\Ubuntu\...` UNC paths for path mappings
- **macOS and Linux:** POSIX path is correct as-is

Same template, different substitution when the Xdebug guide is written.

### Troubleshooting split

| Document | Audience | Updated by |
|---|---|---|
| `docs/platforms.md` (this file) | Lenv developers | By hand, in the repo only |
| `shared/templates/docs/troubleshooting.md` | End users | `lenv rebuild` → projects |

**Why:** WSL-specific Lando host issues are long and change with Docker Desktop updates. They belong in project docs users can refresh. Platform rationale and template design choices belong here.

---

## Platform-specific user issues (not template bugs)

These are real differences users encounter but are outside what templates can fix.

### WSL2 only

- **Lando build engine** downloads a Windows `.exe` on failure (see the troubleshooting guide). `lenv doctor` warns about orphans, and `lenv fix` can clean them up
- **Docker WSL integration** silently disabled after Windows/Docker updates
- **vsock timeouts** between WSL and the Windows host: try `wsl --shutdown` first. If interop stays broken, double-click `scripts/windows/fix-wsl-interop.bat` as Administrator on Windows
- **PATH corruption** if shell config edited via Git Bash instead of WSL terminal
- **Xdebug + VS Code** needs a port proxy on Windows (`192.168.65.254` → WSL). See `shared/php/docs/xdebug.md`

### macOS only

- **Apple Silicon emulation:** `linux/amd64` images run slower. The platform mismatch warnings in Docker's output are expected and harmless
- **Docker Desktop version warnings:** Lando may flag versions it has not tested (4.52 and newer, for example). They usually block nothing
- **Xdebug** connects directly to the host, with no port proxy

### Both platforms

- **LocalWP conflict:** LocalWP and the Lando proxy both bind ports 80 and 443. Not specific to Lenv
- **Stale Lando proxy** after an interrupted `lando start`: `docker rm` and `docker network prune`
- **Keep Lando and Docker Desktop in sync:** run `lando update` after a Docker Desktop update
- **FrankenPHP startup 404:** the appserver may answer 404 for 10 to 30 seconds after `lando start`. Wait and refresh. The `[404]` in `lando start`'s vitals has the same cause

---

## What is identical on all platforms

Once `lando start` completes successfully:

- URLs: `https://{name}.lndo.site`, the database tool at `db.{name}.lndo.site`, Mailpit at `mail.{name}.lndo.site` (dots in `{name}` preserved when using current templates)
- Credentials: `admin` / `admin`
- Commands: `lando wp`, `lando composer`, `lando wp-install`
- Host CLI: `lenv status`, `lenv update`, `lenv rebuild`, `lenv remove`, `lenv doctor`, `lenv fix`, `lenv xdebug`
- Databases: `wordpress` + `wordpress_tests`
- Xdebug: the saved choice (`lenv update`), or `lenv xdebug on/off` at runtime
- Private package auth via `GITHUB_TOKEN` env var

The goal of the runtime-download approach is that **Layer 2 behaves the same everywhere**. Remaining differences are Layer 1 (Lando host) or IDE setup.

---

## Forcing WP-CLI / Composer re-download

Binaries are cached in the container at `/usr/local/bin/wp` and `/usr/local/bin/composer`. To fetch fresh versions:

```bash
lando ssh -s appserver -u root -c "rm -f /usr/local/bin/wp /usr/local/bin/composer"
lando restart
```

Or after `lando rebuild -y`, the next `lando wp` / `lando composer` / `lando start` will download again.

---

## References

- [Lando on WSL](https://docs.lando.dev/install/wsl.html)
- [lando/wordpress#15: WP CLI not installed](https://github.com/lando/wordpress/issues/15)
- [lando/wordpress#102: composer/wp not found](https://github.com/lando/wordpress/issues/102)
- `shared/templates/docs/troubleshooting.md`: the fixes for Layer 1 problems, for users
- `shared/php/docs/xdebug.md`: the IDE setup, including the WSL2 port proxy
