# __PROJECT_NAME__: local WordPress environment

Isolated WordPress development environment for **__PROJECT_NAME__**, created by
[Lenv](https://github.com/glaubersilva/lenv). This file and `.lando/docs/` belong to Lenv:
`lenv rebuild` rewrites them. The project root is yours.

## Requirements

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) installed and running
- [Lando](https://lando.dev) installed

**Windows:** WSL2 is required. The recommended distro is **Ubuntu**. After installing Docker Desktop, enable WSL integration:
Docker Desktop → Settings → Resources → WSL Integration → enable Ubuntu.

> This setup is used on **Windows with WSL2 (Ubuntu)**, **macOS** and **native Linux**.

## URLs

| Service    | URL                                       | Credentials                     |
|------------|-------------------------------------------|---------------------------------|
| Site       | https://__PROJECT_NAME__.lndo.site             | None                            |
| WP Admin   | https://__PROJECT_NAME__.lndo.site/wp-admin    | admin / admin                   |
| DB tool    | http://db.__PROJECT_NAME__.lndo.site           | Adminer: server `database`, admin / admin. phpMyAdmin signs in by itself |
| Mailpit    | http://mail.__PROJECT_NAME__.lndo.site         | None                            |
| PHP info   | https://__PROJECT_NAME__.lndo.site/lenv-phpinfo.php | None. Answers only inside Lando |
| Xdebug info | https://__PROJECT_NAME__.lndo.site/lenv-xdebuginfo.php | None. Answers only inside Lando |

## Documentation

The guides are in `.lando/docs/`, next to this file:

- [docs/troubleshooting.md](docs/troubleshooting.md): Lando and Docker problems (`lando start`, the proxy, WSL2) and messages that are not failures
- [docs/troubleshooting-wordpress.md](docs/troubleshooting-wordpress.md): WordPress problems (database access, `/wp-json/`, `uopz`, Composer, Redis, FrankenPHP)
- [docs/xdebug.md](docs/xdebug.md): Xdebug setup for PhpStorm, VS Code and WSL2
- [docs/environment.md](docs/environment.md): changing the PHP version, the database and the web server

---

## First time setup

**1. Start the environment:**
```bash
lando start
```

> Having trouble on WSL2? Run `lenv doctor`, then `lenv fix` (cleans orphan `.exe` files, syncs Lando with Docker Desktop, and retries `lando start`). See [docs/troubleshooting.md](docs/troubleshooting.md).

**2. Install WordPress:**
```bash
lando wp-install
```
This downloads WordPress core, creates `wp-config.php`, installs WordPress, sets up permalinks, and creates the `wordpress_tests` database.

> **Note:** `lando setup` and `lando install` are Lando's own commands, not WordPress setup. Use `lando wp-install`.

**3. Verify the site is working:**

Open https://__PROJECT_NAME__.lndo.site. It loads with the default WordPress theme.

**4. Clone the repositories into `wp-content/plugins/` or `wp-content/themes/`:**
```bash
cd wp-content/plugins
git clone <repo-url> <folder-name>
cd <folder-name>
```

Install PHP dependencies with **`lando composer`** (inside the container), not the host's `composer`:

```bash
lando composer install
```

> **Always use `lando composer`.** Many plugin test suites require PHP extensions (e.g. `uopz`) that Lenv installs in the container but are usually missing on the host. Running `composer install` on the host can fail with missing extensions, Git "dubious ownership" errors on WSL, or the wrong PHP version.

If the repo uses Git submodules or has nested packages (e.g. a `common/` folder with its own `composer.json`), install in each directory:

```bash
git submodule update --init --recursive   # only if the repo uses submodules
cd common && lando composer install && cd ..
lando composer install
```

**5. Activate plugins/themes:**
```bash
lando wp plugin activate <plugin-name>
lando wp theme activate <theme-name>
```

---

## Databases

Two databases are created by `lando wp-install`:

| Field | Main | Tests |
| --- | --- | --- |
| **Name** | `wordpress` | `wordpress_tests` |
| **User** | `admin` | `admin` |
| **Password** | `admin` | `admin` |
| **Host (inside container)** | `database` | `database` |

> The host `database` is used in `wp-config.php` and any PHP code running inside the container.

**Connecting from an external tool** (TablePlus, DBeaver, etc.):
```
Host:     127.0.0.1
Port:     run `lando info` to get the exposed port
User:     admin
Password: admin
Database: wordpress        (or wordpress_tests)
```

Or use the database tool at http://db.__PROJECT_NAME__.lndo.site, with no port to look up. With Adminer, log in to server `database` as `admin` / `admin`. Change the tool (Adminer, phpMyAdmin or none) with `lenv update`.

---

## Xdebug

Xdebug is **off by default** (`lenv new` asks for `off` or `debug`). Change the persistent setting with:

```bash
lenv update
lando rebuild -y
```

Toggle at runtime **without rebuild** (any webserver):

```bash
lenv xdebug on
lenv xdebug off
lenv xdebug status
```

The setting is saved as a Lenv comment at the top of `.lando.yml`, which is what `lenv status`,
`lenv update` and `lenv rebuild` read:

```yaml
# lenv-xdebug: off     # default
# lenv-xdebug: debug   # enabled after lando rebuild -y
```

From it, Lenv sets `config.xdebug` with Apache, Nginx and LiteSpeed, and `LENV_XDEBUG` with
FrankenPHP. FrankenPHP images include the Xdebug extension at build time; `off` disables it on
container start. Use `lenv xdebug status` if configured and runtime do not match.

> See [docs/xdebug.md](docs/xdebug.md) for IDE setup (PhpStorm, VS Code, WSL2).

---

## Private packages (npm and Composer)

Some packages are hosted in private GitHub registries and require a GitHub token.

### Creating the token

1. Go to https://github.com/settings/tokens → **Generate new token (classic)**
2. Select scopes: `repo` and `read:packages`

### npm

Add to `~/.zshrc`: `export NPM_TOKEN=ghp_xxxxxxxxxxxx`

npm runs on the host and reads it from your shell, for a plugin whose `.npmrc` references `${NPM_TOKEN}`.

### Composer

Add to `~/.zshrc`: `export GITHUB_TOKEN=ghp_xxxxxxxxxxxx`

Then run `lando rebuild -y`: the rebuild gives the token to Composer (`composer config -g github-oauth.github.com`). A `lando restart` does that only with FrankenPHP.

> Both tokens can be the same if it has both `repo` and `read:packages` scopes.

---

## Git

A plugin or theme cloned into `wp-content/` is its own repository, and Lenv's files are outside it.
If the whole site is a git repository, keep Lenv's files out of it on this machine only, without
changing its `.gitignore`:

```bash
printf '.lando.yml\n.lando/\nlenv-phpinfo.php\nlenv-xdebuginfo.php\n' >> .git/info/exclude
```

With FrankenPHP, add `docker/` too. `.git/info/exclude` works like `.gitignore`, but stays in your
clone.

---

## Lenv commands

Run these **on the host** to change the project's configuration (see [docs/environment.md](docs/environment.md)). Most commands take an optional `[folder]`: run them inside the project, or pass the folder name from the parent directory (`lenv status __PROJECT_NAME__.lndo.site`).

| Command              | Description                                           |
|----------------------|-------------------------------------------------------|
| `lenv status`        | Show current project configuration                    |
| `lenv update`        | Change PHP, database, database tool, webserver, Redis, or Xdebug |
| `lenv rebuild`       | Re-apply Lenv templates; then run `lando rebuild -y`  |
| `lenv remove`        | Destroy the Lando app and delete this project folder  |
| `lenv doctor`        | Check Docker/Lando/WSL readiness before start         |
| `lenv fix`           | WSL2 recovery: clean orphans, `lando update`, then `lando start` |
| `lenv cert`          | Trust the Lando CA in the system store so HTTPS has no browser warning |
| `lenv xdebug on`     | Enable Xdebug in the running container (no rebuild)   |
| `lenv xdebug off`    | Disable Xdebug in the running container (no rebuild)  |
| `lenv xdebug status` | Show configured vs runtime Xdebug state               |

## Lando commands

Run these **inside the project folder** (day-to-day development):

| Command                    | Description                                                      |
|----------------------------|------------------------------------------------------------------|
| `lando start`              | Start this environment's services                                |
| `lando stop`               | Stop this environment's services (keeps containers)              |
| `lando restart`            | Restart this environment's services                              |
| `lando rebuild`            | Rebuild the environment; run it after changing `.lando.yml`      |
| `lando poweroff`           | Stop **all** running Lando environments on the machine           |
| `lando info`               | Show service info and URLs                                       |
| `lando logs`               | Show container logs                                              |
| `lando ssh`                | Open a shell inside the appserver container                      |
| `lando composer <command>` | Run Composer inside the container, e.g. `lando composer install` |
| `lando wp <command>`       | Run WP-CLI, e.g. `lando wp plugin list`                          |
| `lando wp-install`         | Download and install WordPress (run once after first `lando start`) |

