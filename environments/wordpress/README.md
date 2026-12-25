# WordPress environment

Lando's `wordpress` recipe with Apache, Nginx or LiteSpeed, or a custom FrankenPHP appserver.

```bash
lenv new --type=wordpress      # or press Enter at the first question: WordPress is the default
cd mysite.lndo.site
lando start
lando wp-install               # downloads WordPress, creates wp-config.php, installs, sets permalinks
```

## What the project includes

| Component | Description |
|---|---|
| **WordPress** | Core installed by `lando wp-install`, pretty permalinks, `WP_DEBUG` on |
| **Database** | MySQL or MariaDB, plus a `wordpress_tests` database for PHPUnit (`admin` / `admin`) |
| **WP-CLI & Composer** | `lando wp` and `lando composer` run inside the container with the project's PHP |
| **Dev PHP extensions** | `uopz` (plugin test suites), Git `safe.directory` for WSL bind mounts |
| **HTTPS behind the proxy** | `wp-config.php` trusts `X-Forwarded-Proto`, so assets load over HTTPS |
| **Diagnostic pages** | `lenv-phpinfo.php` and `lenv-xdebuginfo.php` in the web root. They answer only inside Lando (`LANDO=ON`): a copy committed by mistake answers 404 in production |

## What a project looks like

The project folder is the WordPress root, served as it is. Right after `lenv new` it has only
Lenv's files; `lando wp-install` downloads WordPress into it. A project after `lando wp-install`
with Apache, checked on 2026-12-13. `<- Lenv` marks what Lenv adds; the rest is WordPress.

```
mysite.lndo.site/
  .lando.yml              <- Lenv: the Lando environment (PHP, webserver, database, Mailpit, tools)
  .lando/                 <- Lenv: scripts, php.ini, the project README and guides (table below)
  lenv-phpinfo.php        <- Lenv: diagnostic page, https://mysite.lndo.site/lenv-phpinfo.php
  lenv-xdebuginfo.php     <- Lenv: diagnostic page for Xdebug
  docker/                 <- Lenv, with FrankenPHP only: the Dockerfile, the Caddyfile, the entrypoint
  wp-admin/               WordPress core: the admin
  wp-includes/            WordPress core: the libraries
  wp-content/             yours: plugins/, themes/, uploads/
  wp-config.php           made by lando wp-install <- with Lenv's HTTPS snippet at the top
  .htaccess               <- written by lando wp-install with Apache: the rewrite rules
  index.php               WordPress core, with wp-login.php, wp-cron.php, xmlrpc.php and the other wp-*.php
```

Your plugin or theme goes in `wp-content/plugins/<slug>` or `wp-content/themes/<slug>`, cloned
there. It is its own git repository, and Lenv's files are outside it. If the whole site is a git
repository, keep Lenv's files out of it on this machine only, without changing its `.gitignore`
(`lenv new` prints this line, with `docker/` for FrankenPHP):

```bash
printf '.lando.yml\n.lando/\nlenv-phpinfo.php\nlenv-xdebuginfo.php\n' >> .git/info/exclude
```

`.git/info/exclude` works like `.gitignore` (same syntax), but stays in your clone.

What Lenv and Lando add, beyond WordPress:

| What | Where | From |
|---|---|---|
| The environment: PHP, webserver, database, Mailpit, the database tool | `.lando.yml` | Lenv writes it, Lando reads it |
| `lando wp-install`, `lando wp` and `lando composer` | The `tooling` of `.lando.yml` | Lenv |
| The database user `admin` / `admin` and the `wordpress_tests` database | `.lando/ensure-db-creds.sh` | Lenv, run on start and by `lando wp-install` |
| `uopz` for plugin test suites, and Git `safe.directory` | `.lando/ensure-dev-extensions.sh` | Lenv, run on start |
| Composer's GitHub credential: `GITHUB_TOKEN` when set, none when not | `.lando/ensure-composer-auth.sh` | Lenv, run on the first start and on `lando rebuild -y` (FrankenPHP: on every start) |
| HTTPS behind Lando's proxy | `.lando/install-wp-config-https.php`, which edits `wp-config.php` | Lenv, run by `lando wp-install` |
| The rewrite rules (and `.htaccess` with Apache) | `.lando/ensure-wp-rewrites.sh` | Lenv, run by `lando wp-install` |
| With Redis: the object cache | The `cache` service of `.lando.yml`, and `.lando/redis-enable.sh` (`lando redis-enable`), which installs and enables the Redis Object Cache plugin | Lenv, run by `lando wp-install` |
| PHP settings and the Xdebug toggles | `.lando/php.ini`, `xdebug-on.sh`, `xdebug-off.sh` | Lenv |
| Adminer's password plugin | `.lando/adminer-password.php` | Lenv, with Adminer |
| The project's README and guides | `.lando/README.md`, `.lando/docs/` | Lenv |
| The diagnostic pages | `lenv-phpinfo.php`, `lenv-xdebuginfo.php` | Lenv, in the root because they must be served. `lenv new` writes them; `lenv rebuild` leaves them as they are. In a project made by an older Lenv, copy the current ones from `shared/php/` in the Lenv folder: they answer 404 outside Lando |
| Containers, volumes and certificates | Outside the folder: Docker, and `~/.lando` | Lando |

## Options

`lenv new` and `lenv update` ask these, or take them as options (`--php=8.2`).

| Setting | Default | Options | Notes |
|---|---|---|---|
| **PHP** | `8.3` | `8.3`, `8.2`, `8.1`, `8.0`, `7.4` | FrankenPHP requires **8.2+** (its images start at PHP 8.2) |
| **Database** | `mysql:8.0` | `mysql:8.0`, `mysql:5.7`, `mariadb:11.4`, `mariadb:10.6` | Changing it in `lenv update` **destroys data** |
| **Database tool** | `adminer` | `adminer`, `phpmyadmin`, `none` | Always at `http://db.{name}.lndo.site`. A project created before this option keeps phpMyAdmin |
| **Webserver** | `apache` | `apache`, `nginx`, `litespeed`, `frankenphp` | See below |
| **Redis** | `no` | `no`, `yes` | A `cache` service (host `cache`, port 6379) and `lando redis-enable`, which connects WordPress to it with the Redis Object Cache plugin. See below |
| **Xdebug** | `off` | `off`, `debug` | `lenv xdebug on/off` at runtime without rebuild |

### Webservers

| Value | How it runs |
|---|---|
| `apache` | Lando `wordpress` recipe (`config.via: apache`) |
| `nginx` | Lando `wordpress` recipe (`config.via: nginx`) |
| `litespeed` | Lando `wordpress` recipe (`config.via: litespeed`). **Experimental** on Lando 3.26.x: Lenv warns before applying it |
| `frankenphp` | Custom `type: lando` appserver with `docker/frankenphp/` (Caddy + FrankenPHP) |

Switching to or from **FrankenPHP** replaces `.lando.yml` and adds or removes `docker/`. Other webserver changes replace `.lando.yml` only.

### Redis

Lando's `wordpress` recipe ignores the `cache:` key (the Laravel recipe honors it), so Lenv adds a plain `cache` service of type `redis` to the Landofile, with every webserver. A service alone does nothing for WordPress: it also needs the Redis Object Cache plugin and its `object-cache.php` drop-in. `lando redis-enable` does that, and `lando wp-install` runs it at the end when Redis is on:

1. `wp config set WP_REDIS_HOST cache` and `WP_REDIS_PORT 6379` in `wp-config.php`;
2. installs and activates the `redis-cache` plugin from wordpress.org;
3. `wp redis enable`, which writes the drop-in.

It is safe to run again. When the download fails, it says so and exits 1: `lando wp-install` goes on and prints that Redis is not enabled yet, and `lando redis-enable` retries it.

To add Redis to a site that already exists: `lenv update --redis=yes --yes`, then `lando rebuild -y` (it recreates the containers and keeps the database and the files), then `lando redis-enable`.

`lenv update --redis=no` removes the service and `.lando/redis-enable.sh`. The drop-in stays in the site, and it stops WordPress when it cannot connect. So `lenv update` says to run `lando wp plugin deactivate redis-cache` before the `lando rebuild -y`: deactivating the plugin deletes the drop-in. After the rebuild no `lando wp` command runs, and the way out is to delete `wp-content/object-cache.php`. The plugin and the two `wp-config.php` constants can stay.

`lando wp-install` writes the two constants right after it creates `wp-config.php`, and `lando redis-enable` writes them before it loads WordPress. A second `lando wp-install` rewrites `wp-config.php` while the drop-in of the first one is still there, and without the constants the drop-in tries `127.0.0.1`. The project's `troubleshooting-wordpress.md` has the entry for "Error establishing a Redis connection".

After `lenv update`, run `lando rebuild -y` inside the project. Use `lenv rebuild` first if you need the latest templates from this repo.

## Addresses and credentials (example: `mysite`)

| Service | URL | Credentials |
|---|---|---|
| Site | `https://mysite.lndo.site` | None |
| WP Admin | `https://mysite.lndo.site/wp-admin` | `admin` / `admin` |
| Database tool | `http://db.mysite.lndo.site` | Adminer: server `database`, `admin` / `admin`. phpMyAdmin signs in by itself |
| Mailpit | `http://mail.mysite.lndo.site` | None |

## Changing the WordPress version

Lenv has no command for it: WP-CLI, which `lando wp` runs in the container, moves WordPress to any
version, older ones included. A plugin would do the same through the admin, but it also changes
the site you are testing.

```bash
lando wp core version                          # the version now
lando wp db export before-6.4.3.sql            # the database first: the code goes back, the database does not
lando wp core update --version=6.4.3 --force   # any version; --force allows an older one
lando wp core update-db                        # after moving to a newer version
```

**The active theme stays.** A default theme needs the WordPress it came with: after moving 7.2 to
6.4.3, the site answered 500, because Ipsum, 7.2's default theme, requires 7.2. Activate a theme
the older version runs:

```bash
lando wp theme activate twentytwentyfour --skip-themes   # --skip-themes: the broken theme is not loaded
```

**Going back.** `lando wp core update` (or `--version=` the one you had), then
`lando wp db import before-6.4.3.sql`: the database, the active theme included, is as it was. An
older WordPress may not read a database a newer one has updated, which is why the export comes
first. Checked on 2026-12-13: 7.2 to 6.4.3 and back, on PHP 8.3.

The export is written to the project folder. If the site is a git repository, keep it out of git
or delete it when you are done.

Plugins and themes take a version the same way:
`lando wp plugin install <slug> --version=<version> --force` (or `theme install`). The WP Rollback
plugin does it from the admin, when you prefer that.

## Known issues

### LiteSpeed on Lando 3.26.x

The Lando `wordpress` recipe lists `litespeed` as a `via` option, but **Lando 3.26.x currently fails** when building a LiteSpeed environment. `lando rebuild` typically ends with:

```
TypeError: Cannot read properties of undefined (reading 'version')
```

`lenv new` and `lenv update` show a warning and ask for confirmation before applying LiteSpeed (default: no). Prefer **apache**, **nginx**, or **frankenphp** unless you have verified LiteSpeed works on your Lando version.

### `lando composer` runs as the app user, except with FrankenPHP

With Apache and Nginx, `lando composer` runs as the app user, so the files it writes in the project belong to you. A project made before that change ran it as `root`: `lenv rebuild` and `lando rebuild -y` fix it (see `troubleshooting-wordpress.md`, "`lando composer` says `Bad credentials`"). The FrankenPHP container runs as `root`, so there `lando composer` still writes `root`-owned files. The end-to-end test checks the owner of what Composer wrote, for every webserver but FrankenPHP.

### FrankenPHP: 404 right after `lando start`

FrankenPHP takes a few seconds to become ready after the containers start. Until then:

- the site may answer **404** in the browser;
- `lando start` may list the appserver URLs as **`[404]`** in its vitals table.

The project is not broken. Wait 10 to 30 seconds and refresh: the site loads. If it still answers
404 after a minute, check `lando logs -s appserver`.

## Files

| File | What it is |
|---|---|
| `environment.php` | The definition: questions, rules, templates, files, URLs, how to read an old `.lando.yml` |
| `e2e.php` | The end-to-end checks run by `tests/e2e.php` |
| `templates/.lando.yml` | The recipe template (Apache, Nginx, LiteSpeed) |
| `templates/.lando.frankenphp.yml`, `templates/docker/` | The FrankenPHP appserver |
| `templates/.lando/` | WordPress scripts: `wp-config.php` HTTPS, database credentials, `uopz`, rewrites, and (with Redis) `redis-enable.sh` |
| `templates/README.md`, `templates/docs/` | The project's `.lando/README.md`, `.lando/docs/environment.md` and `.lando/docs/troubleshooting-wordpress.md` |
| `templates/php.ini` | WordPress's lines of the project's `.lando/php.ini` (`uopz.exit`) |

How the HTTPS snippet, the rewrite flush and the dev extensions work is in
[docs/architecture.md](../../docs/architecture.md#wordpress-https-behind-lando-proxy).
