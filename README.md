# Lenv - local dev environments with Lando.

> **Early development:** Lenv is experimental and under active development. Expect breaking changes, rough edges, and docs that may lag behind the code.

Lenv is short for "Lando environments", and it is **an abstraction of an abstraction**:

| Layer | What it does for you |
|---|---|
| [Docker](https://www.docker.com) | Runs each service (PHP, the web server, the database...) in an isolated container |
| [Lando](https://lando.dev) | Turns one `.lando.yml` into those containers: recipes for WordPress and Laravel, a proxy with HTTPS on `*.lndo.site`, and commands like `lando wp` and `lando artisan` |
| **Lenv** | Writes the `.lando.yml` and the scripts around it for you, from recipes tested end to end |

Everything Lenv writes, you could write by hand in Lando. What Lenv adds is one command that
produces the same tested environment every time: `lenv new` asks what you want (or takes the
answers as options), writes the project folder, and `lando start` brings it up, with HTTPS,
email capture, a database tool and Xdebug ready.

That makes it as useful to AI agents as to people. An agent can create a throwaway environment
for one task, or one isolated site per git worktree when several agents work on the same project
in parallel, and remove it afterwards. [AGENTS.md](AGENTS.md) explains how.

## Environments

| Environment | What you get | Install the app with | Docs |
|---|---|---|---|
| **WordPress** | Lando's `wordpress` recipe with Apache, Nginx or LiteSpeed, or a FrankenPHP appserver; MySQL or MariaDB; optional Redis object cache | `lando wp-install` | [environments/wordpress/README.md](environments/wordpress/README.md) |
| **Laravel PHP** | Lando's `laravel` recipe with Apache or Nginx, Node for Vite, PostgreSQL, MySQL or MariaDB, optional Redis and Reverb | `lando laravel-install` (`--ui` picks the screens; the other options go to the Laravel installer) | [environments/laravel/README.md](environments/laravel/README.md) |

`lenv new` asks the type first (WordPress by default). Each environment is a folder in
[`environments/`](environments/); adding one is described in
[docs/architecture.md](docs/architecture.md#adding-an-environment).

## What every environment includes

| Component | Description |
|---|---|
| **HTTPS** | `https://<name>.lndo.site`, with a certificate the host trusts after `lenv cert` |
| **Mailpit** | Captures every email the app sends, at `http://mail.<name>.lndo.site` |
| **Database tool** | Adminer (default), phpMyAdmin (MySQL and MariaDB) or pgAdmin (PostgreSQL), or none. Always at `http://db.<name>.lndo.site` |
| **Xdebug** | Off by default; `lenv xdebug on/off` at runtime, or `lenv update` for the default |
| **IDE integration** | `PHP_IDE_CONFIG` and path mappings pre-configured for PhpStorm / VS Code |
| **Project docs** | `.lando/README.md` with the URLs, credentials and commands, and `.lando/docs/` with troubleshooting and Xdebug guides |

Lenv keeps its own files in `.lando/` (README, guides and scripts), so the project root stays
yours. The two diagnostic pages (`lenv-phpinfo.php`, `lenv-xdebuginfo.php`) must be in the web
root: WordPress gets them in the project root, and Laravel's scripts copy them into `public/`.
They answer only inside Lando (`LANDO=ON`): a copy committed by mistake answers 404 in
production.

Project names can include dots (e.g. `local.mysite`) when a plugin requires a `local.*` domain for licensing.

## Requirements

- [PHP CLI](https://www.php.net). The `lenv` script is a PHP script, so the host needs only `php-cli`; WordPress, Laravel and their tools run inside Lando containers:
  - Ubuntu / Debian / Mint: `sudo apt install php-cli`
  - Fedora: `sudo dnf install php-cli`
  - macOS (Homebrew): `brew install php`
- [Docker Desktop](https://www.docker.com/products/docker-desktop/)
- [Lando](https://lando.dev)

**Windows:** WSL2 with **Ubuntu** and Docker Desktop WSL integration enabled (Settings → Resources → WSL Integration). If WSL ↔ Windows interop breaks (`UtilAcceptVsock`), see [`scripts/windows/`](scripts/windows/) and each project's `.lando/docs/troubleshooting.md`.

> **Troubleshooting:** if `lenv` fails with ``/usr/bin/env: ‘php’: No such file or directory``, PHP is not installed on the host: see [Requirements](#requirements).

## Setup

> **Note:** `~/Dev/tools/lenv` below is an example install path. Clone the repo wherever you prefer, then use that same path in the `PATH` line in the next step.

**1. Clone the repository:**

```bash
git clone https://github.com/glaubersilva/lenv.git ~/Dev/tools/lenv
```

**2. Add `lenv` to your PATH:**

```bash
# zsh (default on macOS, common on Ubuntu)
echo 'export PATH="$HOME/Dev/tools/lenv:$PATH"' >> ~/.zshrc
source ~/.zshrc

# bash
echo 'export PATH="$HOME/Dev/tools/lenv:$PATH"' >> ~/.bashrc
source ~/.bashrc
```

Not sure which shell you use? Run `echo $SHELL`: it says `/bin/zsh` or `/bin/bash`.

> **Warning (Windows + WSL2):** Edit `~/.zshrc` or `~/.bashrc` **from inside your WSL terminal**, not via Git Bash (`echo` via `wsl -e sh -c "..."` or similar). Git Bash expands `$PATH` at write time and injects the entire Windows PATH into the file, corrupting the variable and breaking tools like `lando` that depend on it.

## Quick start

### A new project

```bash
lenv new                  # asks the type (WordPress or Laravel PHP), the name and the settings
cd mysite.lndo.site
lando start
lando wp-install          # WordPress
lando laravel-install     # Laravel PHP: asks how the app draws its screens, then runs the Laravel installer
```

Then open `https://mysite.lndo.site`. If `lando start` fails on WSL2 (especially after a Docker
Desktop update), run `lenv doctor` then `lenv fix`.

On a terminal, questions with fixed options are lists: move with ↑/↓ (or j/k), choose with Enter.
Yes/no questions also take y or n. The name and the folder are typed.

For Laravel, `lando laravel-install` first asks how the app draws its screens, with each choice
explained: **Inertia with React** (the form of Laravel's own starter kits, and the default), Vue
or Svelte, Livewire, Blade, **PHP pages with a React app mounted** (like plugin screens in the
WordPress admin) or a **separate React app over a JSON API**. `--ui=<choice>` answers it, and the
other options go to the Laravel installer: `lando laravel-install --ui=inertia-react --pest --npm`.
See
[environments/laravel/README.md](environments/laravel/README.md#screens-how-the-app-draws-them).

### An existing Laravel app

Clone the app where your sites are, into a folder named after the site, and run Lenv from inside
it:

```bash
cd ~/Dev/sites
git clone <repository> myapp.lndo.site
cd myapp.lndo.site
lenv new --existing --yes
lando start
lando laravel-setup       # dependencies, .env pointed at Lando, app key, front end build, migrations
```

Then open `https://myapp.lndo.site`. Lenv takes the name from the folder (`myapp.lndo.site` gives
`myapp`) and the settings from the app's files. For PHP, the database and the webserver, the app's
own `.lando.yml` comes first, then `composer.json` and `.env.example`. Node comes from `.nvmrc` or
`package.json`. Lenv prints each setting and the file it came from.

The same commands work with or without a `.lando.yml` in the repository. What changes is where
Lenv writes its Lando settings:

| The repository has | Lenv writes |
|---|---|
| No `.lando.yml` | `.lando.yml` and `.lando/` |
| Its own `.lando.yml` (the team's), with the `laravel`, `lamp` or `lemp` recipe | `.lando.local.yml` and `.lando/`. Lando reads `.lando.local.yml` after `.lando.yml`. Lenv never edits the team's `.lando.yml`, and the settings in it stay in effect unless you override one. After a `git pull` that changes the team's `.lando.yml`, run `lenv rebuild` and `lando rebuild -y` |

Older Laravel versions, local overrides, and a `.lando.yml` that Lenv cannot add to are covered in
[environments/laravel/README.md](environments/laravel/README.md#an-existing-laravel-app).

### Keeping Lenv's files out of git

If you do not want Lenv's files in the repository, list them in `.git/info/exclude`. It works like
`.gitignore`, with the same syntax, but stays in your clone: the files leave `git status` without
a change to the project's `.gitignore`. Run the line for your case from the project folder:

| Project | Command |
|---|---|
| New WordPress project | `printf '.lando.yml\n.lando/\nlenv-phpinfo.php\nlenv-xdebuginfo.php\n' >> .git/info/exclude` |
| New Laravel project, or an existing app without `.lando.yml` | `printf '.lando.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n' >> .git/info/exclude` |
| Existing app with its own `.lando.yml` | `printf '.lando.local.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n' >> .git/info/exclude` |

`lenv new` prints the right line at the end, too. `.git/info/exclude` cannot hide a file that git
already tracks. The team's `.lando.yml` is tracked, so it is on none of these lines.

### Options instead of questions

Every question can be answered as an option, for scripts and AI agents:

```bash
lenv new --type=laravel --name=myapp --database=postgres:16 --db-tool=pgadmin --redis=yes --yes
lenv update myapp.lndo.site --db-tool=adminer --yes
lenv remove myapp.lndo.site --yes
```

`--yes` accepts the default of every question that was not given. An option the chosen
environment does not ask is refused.

## Upgrading a project from an older Lenv

Run `lenv rebuild` in the project (it lists what changes and asks first), then `lando rebuild -y`:

- **Email:** MailHog becomes Mailpit, and its address changes once more, from
  `mailhog.<name>.lndo.site` to `mail.<name>.lndo.site`.
- **Database tool:** the project keeps phpMyAdmin, now at `db.<name>.lndo.site`
  (`phpmyadmin.<name>.lndo.site` stops answering). Switch to Adminer with
  `lenv update --db-tool=adminer`.
- **Files:** Lenv's README and guides are now written to `.lando/README.md` and `.lando/docs/`.
  The old `README.md` and `docs/` in the project root are left as they are; delete them by hand
  if you did not edit them.
- **Settings:** the choices are saved as `# lenv-...` comments at the top of `.lando.yml`.
- **Nginx:** the site hostname now goes to the container that serves HTTP, which fixes
  intermittent 502 errors.
- **Diagnostic pages:** `lenv rebuild` does not rewrite `lenv-phpinfo.php` and
  `lenv-xdebuginfo.php` in the project root. The current pages answer only inside Lando; to get
  them, copy them from `shared/php/` in the Lenv folder.
- Custom edits in `.lando.yml` are lost.

## CLI commands

Most project commands accept an optional `[folder]` argument. Run them **from inside the project** (where `.lando.yml` lives) or **from the parent directory** with the folder name:

```bash
lenv status                  # from inside the project folder
lenv status mysite.lndo.site # from the parent directory
```

| Command | What it does |
|---|---|
| `lenv new` | Create an environment: the type, the name, the folder and the environment's settings. With `--existing`, add Lenv to an app that already exists (Laravel) |
| `lenv status [folder]` | Show the type, the addresses, the settings and the runtime Xdebug state |
| `lenv update [folder]` | Change the settings of a project (not its type); then `lando rebuild -y` |
| `lenv rebuild [folder]` | Rewrite Lenv's Landofile and `.lando/` from the current templates, keeping the settings; then `lando rebuild -y`. Lenv's Landofile is `.lando.yml`, or `.lando.local.yml` in an app with its own `.lando.yml` |
| `lenv remove [folder]` | `lando destroy`, what it leaves (Docker volumes, built images, Lando certificates), and the project folder. For an app added with `lenv new --existing`, only Lenv's files: the folder stays. Asks first (default: no) |
| `lenv doctor [folder]` | Check Docker, Lando, the Lando plugins Lenv needs, and WSL2 interop |
| `lenv fix [folder]` | WSL2 recovery: clean orphans, `lando update`, then `lando start` |
| `lenv cert [status]` | Trust the Lando CA so `https://*.lndo.site` is valid HTTPS |
| `lenv xdebug <on\|off\|status> [folder]` | Toggle or inspect Xdebug in the running container |

### `lenv cert [status]`

Install the Lando CA (`~/.lando/certs/LandoCA.crt`) into the host system trust store so browsers treat `https://*.lndo.site` as valid HTTPS instead of showing the **"not secure"** warning.

```bash
lenv cert            # installs the CA (prompts for sudo password)
lenv cert status     # check whether the CA is already trusted
```

Supported platforms and what the command does:

| Platform | Method |
|---|---|
| Debian / Ubuntu / Mint | Copy to `/usr/local/share/ca-certificates/` + `update-ca-certificates` + add to the browser NSS database |
| Arch / Manjaro | Copy to `/etc/ca-certificates/trust-source/anchors/` + `trust extract-compat` + add to the browser NSS database |
| Fedora / RHEL / CentOS | Copy to `/etc/pki/ca-trust/source/anchors/` + `update-ca-trust` + add to the browser NSS database |
| openSUSE | Copy to `/etc/pki/trust/anchors/` + `update-ca-certificates` + add to the browser NSS database |
| macOS | `security add-trusted-cert` into the System keychain |
| WSL2 | Prints instructions. Browsers read the **Windows** certificate store, which Lando fills automatically |

On Linux, Chromium and Edge do **not** read `/etc/ssl/certs`: they use the NSS database (`~/.pki/nssdb`). `lenv cert` adds the CA there too (via `certutil`), so Chromium and Edge trust Lando sites after a browser restart.

> **Firefox** keeps its own certificate store. Even after `lenv cert`, import `LandoCA.crt` manually under Settings → Privacy & Security → Certificates → View Certificates → Authorities. The command prints these steps.

### `lenv doctor [folder]`

Check host and project readiness: Docker, Lando version, the Lando plugins the shared services need (`@lando/mailpit`, `@lando/phpmyadmin`), PowerShell/wslvar on WSL2, and orphan `.exe` files (a warning, not an error). Run this when `lando start` fails with *Could not automatically start Docker* even though Docker Desktop is running.

### `lenv fix [folder]`

WSL2 recovery. Use it when `lando start` fails or after a Docker Desktop update, not instead of `lando start` every day. Before `lando start`, it:

1. Removes orphan build-engine `.exe` files from the project root (WSL2 only)
2. Verifies Docker responds and blocks if WSL ↔ Windows interop is broken
3. On WSL2, runs `lando update` to sync with Docker Desktop
4. Runs `lando start`

Pair with `lenv doctor` to diagnose first. For normal starts, use `lando start` directly.

### `lenv xdebug <on|off|status> [folder]`

Toggle or inspect Xdebug in the running container without rebuilding. Wraps `lando xdebug-on` / `lando xdebug-off`.

```bash
lenv xdebug on                      # from inside the project folder
lenv xdebug status mysite.lndo.site # from the parent directory
```

Requires `lando start` to be running. To change the default for new containers, use `lenv update` and run `lando rebuild -y`.

## Testing

`php tests/run.php` checks the logic in seconds, without Lando. `php tests/e2e.php smoke` (or
`pairs`, or a filter such as `--type=laravel --webserver=nginx`) creates real environments,
checks them and destroys them. See [tests/README.md](tests/README.md).

## Documentation

- [environments/wordpress/README.md](environments/wordpress/README.md) and [environments/laravel/README.md](environments/laravel/README.md): the options, addresses and known issues of each environment
- [docs/architecture.md](docs/architecture.md): the repository layout, environment definitions, fragments, and how to add an environment
- [docs/platforms.md](docs/platforms.md): the differences between WSL and macOS, and why the templates are built the way they are
- [tests/README.md](tests/README.md): the two layers of tests
- [AGENTS.md](AGENTS.md), for AI agents: environments without prompts, one per git worktree, cleaning up, and working on Lenv itself

Each generated project also includes `.lando/README.md` and `.lando/docs/` with troubleshooting, Xdebug setup and environment configuration.
