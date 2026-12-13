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
| **Diagnostic pages** | `lenv-phpinfo.php` and `lenv-xdebuginfo.php` in the web root |

## Options

`lenv new` and `lenv update` ask these, or take them as options (`--php=8.2`).

| Setting | Default | Options | Notes |
|---|---|---|---|
| **PHP** | `8.3` | `8.3`, `8.2`, `8.1`, `8.0`, `7.4` | FrankenPHP requires **8.2+** (its images start at PHP 8.2) |
| **Database** | `mysql:8.0` | `mysql:8.0`, `mysql:5.7`, `mariadb:11.4`, `mariadb:10.6` | Changing it in `lenv update` **destroys data** |
| **Database tool** | `adminer` | `adminer`, `phpmyadmin`, `none` | Always at `http://db.{name}.lndo.site`. A project created before this option keeps phpMyAdmin |
| **Webserver** | `apache` | `apache`, `nginx`, `litespeed`, `frankenphp` | See below |
| **Xdebug** | `off` | `off`, `debug` | `lenv xdebug on/off` at runtime without rebuild |

### Webservers

| Value | How it runs |
|---|---|
| `apache` | Lando `wordpress` recipe (`config.via: apache`) |
| `nginx` | Lando `wordpress` recipe (`config.via: nginx`) |
| `litespeed` | Lando `wordpress` recipe (`config.via: litespeed`) — **experimental** on Lando 3.26.x; Lenv warns before applying |
| `frankenphp` | Custom `type: lando` appserver with `docker/frankenphp/` (Caddy + FrankenPHP) |

Switching to or from **FrankenPHP** replaces `.lando.yml` and adds or removes `docker/`. Other webserver changes replace `.lando.yml` only.

After `lenv update`, run `lando rebuild -y` inside the project. Use `lenv rebuild` first if you need the latest templates from this repo.

## Addresses and credentials (example: `mysite`)

| Service | URL | Credentials |
|---|---|---|
| Site | `https://mysite.lndo.site` | — |
| WP Admin | `https://mysite.lndo.site/wp-admin` | `admin` / `admin` |
| Database tool | `http://db.mysite.lndo.site` | Adminer: server `database`, `admin` / `admin`. phpMyAdmin signs in by itself |
| Mailpit | `http://mail.mysite.lndo.site` | — |

## Known issues

### LiteSpeed on Lando 3.26.x

The Lando `wordpress` recipe lists `litespeed` as a `via` option, but **Lando 3.26.x currently fails** when building a LiteSpeed environment. `lando rebuild` typically ends with:

```
TypeError: Cannot read properties of undefined (reading 'version')
```

`lenv new` and `lenv update` show a warning and ask for confirmation before applying LiteSpeed (default: no). Prefer **apache**, **nginx**, or **frankenphp** unless you have verified LiteSpeed works on your Lando version.

### FrankenPHP — 404 right after `lando start`

FrankenPHP takes a few seconds to become ready after containers start. Until then:

- Opening the site in the browser may return **404**
- `lando start` may report the appserver healthcheck as **`[404]`** in the vitals table

This is a **startup timing issue**, not a broken project. Wait 10–30 seconds and refresh — the site should load normally. If it still fails after a minute, check `lando logs -s appserver`.

## Files

| File | What it is |
|---|---|
| `environment.php` | The definition: questions, rules, templates, files, URLs, how to read an old `.lando.yml` |
| `e2e.php` | The end-to-end checks run by `tests/e2e.php` |
| `templates/.lando.yml` | The recipe template (Apache, Nginx, LiteSpeed) |
| `templates/.lando.frankenphp.yml`, `templates/docker/` | The FrankenPHP appserver |
| `templates/.lando/` | WordPress scripts: `wp-config.php` HTTPS, database credentials, `uopz`, rewrites |
| `templates/README.md`, `templates/docs/` | The project's `.lando/README.md`, `.lando/docs/environment.md` and `.lando/docs/troubleshooting-wordpress.md` |
| `templates/php.ini` | WordPress's lines of the project's `.lando/php.ini` (`uopz.exit`) |

How the HTTPS snippet, the rewrite flush and the dev extensions work is in
[docs/architecture.md](../../docs/architecture.md#wordpress-https-behind-lando-proxy).
