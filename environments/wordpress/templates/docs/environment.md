# Environment Configuration

The easiest way to change environment settings is with the CLI:

```bash
lenv update              # from inside the project folder
lenv update mysite.lndo.site   # from the parent directory
```

It asks again for the PHP version, database, database tool, webserver, Redis and Xdebug, with the current
answers as defaults. On a terminal, each question is a list: move with the arrow keys, choose with
Enter. Then it updates `.lando.yml` and tells you to run `lando rebuild -y`.

Other host-side commands:

| Command | Purpose |
|---|---|
| `lenv status [folder]` | Show current PHP, database, database tool, webserver, Redis, and Xdebug settings |
| `lenv update [folder]` | Change PHP, database, database tool, webserver, Redis, or Xdebug setting |
| `lenv rebuild [folder]` | Re-apply Lenv templates; then run `lando rebuild -y` |
| `lenv remove [folder]` | Destroy the Lando app and delete the project folder |
| `lenv doctor [folder]` | Check Docker/Lando/WSL readiness before start |
| `lenv fix [folder]` | WSL2 recovery: clean orphans, `lando update`, then `lando start` |
| `lenv xdebug on/off/status [folder]` | Toggle or inspect runtime Xdebug |

Xdebug defaults to **off** in `lenv new`. Use `lenv update` to change it later.

---

## What `lenv update` changes in `.lando.yml`

Lenv saves every choice as a comment at the top of `.lando.yml`, and sets it in the keys shown
in the sections below:

```yaml
name: mysite
# lenv-type: wordpress
# lenv-php: 8.3
# lenv-database: mysql:8.0
# lenv-db-tool: adminer
# lenv-webserver: apache
# lenv-redis: no
# lenv-xdebug: off
```

`lenv status`, `lenv update` and `lenv rebuild` read the comments, not the keys. If you edit a
key by hand, change its `# lenv-...` comment too: otherwise `lenv status` keeps showing the old
value and the next `lenv update` or `lenv rebuild` puts it back. After any change, run:

```bash
lando rebuild -y
```

---

## PHP version

`lenv update --php=8.2`, which sets the `php` key under `config`:

```yaml
config:
  php: '8.2'   # or '8.1', '8.3', '7.4', etc.
```

Supported versions: `7.4`, `8.0`, `8.1`, `8.2`, `8.3`

Changing the PHP version keeps the data: only the PHP container is rebuilt.

---

## Database

`lenv update --database=mariadb:11.4`, which sets the `database` key under `config`:

```yaml
config:
  database: mysql:8.0
```

### MySQL versions

| Value | Version |
|---|---|
| `mysql:5.7` | MySQL 5.7 |
| `mysql:8.0` | MySQL 8.0 (default) |

### MariaDB (lighter alternative to MySQL)

| Value | Version |
|---|---|
| `mariadb:10.6` | MariaDB 10.6 |
| `mariadb:11.4` | MariaDB 11.4 |

### Data migration warning

Changing the database engine or version **destroys the existing volume** and resets all data. Export first:

```bash
lando wp db export backup.sql
```

Then rebuild and reimport:

```bash
lando rebuild -y
lando wp db import backup.sql
```

---

## Web server

The `wordpress` recipe supports Apache, Nginx, and LiteSpeed via the `via` key under `config`:

```yaml
config:
  via: apache   # default
```

Change interactively:

```bash
lenv update              # from inside the project folder
lenv update mysite.lndo.site   # from the parent directory
```

### Options

| Value | Server |
|---|---|
| `apache` | Apache (default) |
| `nginx` | Nginx |
| `litespeed` | LiteSpeed (experimental) |
| `frankenphp` | FrankenPHP (custom appserver) |

After changing, rebuild:

```bash
lando rebuild -y
```

### Apache vs Nginx

| | Apache | Nginx |
|---|---|---|
| Default | Yes | No |
| `.htaccess` support | Yes | No (rewrites handled by Lando config) |
| Performance (local dev) | Equivalent | Equivalent |

For local development, the choice has no practical impact. Apache is recommended unless you need to match a specific production Nginx configuration.

`lando wp-install` runs `.lando/ensure-wp-rewrites.sh` at the end on **every** webserver: it always flushes rewrite rules with `wp rewrite flush --hard`. When Apache is selected, it also creates `/app/.htaccess` if WP-CLI cannot write it (common in Lando). Without that file on Apache, pretty permalinks and `/wp-json/` REST routes return 404.

### LiteSpeed

Available in `lenv new` and `lenv update`, but **experimental**. The Lando wordpress recipe advertises `via: litespeed`, yet Lando 3.26.x currently fails at `lando rebuild` with:

```
TypeError: Cannot read properties of undefined (reading 'version')
```

Lenv shows a warning and asks for confirmation before applying LiteSpeed. Use `nginx` or `frankenphp` unless you have verified LiteSpeed works on your Lando version.

### FrankenPHP

Select `frankenphp` in `lenv new` or `lenv update`. Lenv scaffolds a custom `type: lando` appserver with:

- `docker/frankenphp/Dockerfile`: the FrankenPHP image, with the PHP extensions WordPress needs
- `docker/dev/Caddyfile`: the web root at `/app`
- `docker/dev/entrypoint.sh`: waits for the database, then starts FrankenPHP

FrankenPHP requires **PHP 8.2+** (dunglas/frankenphp has no image for older PHP). After creating or switching to FrankenPHP:

```bash
lando rebuild -y
lando wp-install
```

Toggle Xdebug at runtime (all webservers):

```bash
lenv xdebug on
lenv xdebug off
lenv xdebug status
```

Set the persistent default with `lenv update`, then `lando rebuild -y`.

**Startup timing:** right after `lando start`, FrankenPHP may answer **404** for 10 to 30 seconds.
Wait and refresh. During the same seconds, `lando start` may list the appserver as `[404]`.

---

## Redis

Redis is off by default. With `lenv update --redis=yes` the project gets a `cache` service (a Redis
server, host `cache`, port 6379) and a `lando redis-enable` command. `lando wp-install` runs it at
the end; on a site that is already installed, run it yourself after `lando rebuild -y`:

```bash
lenv update --redis=yes --yes
lando rebuild -y        # recreates the containers; the database and your files stay
lando redis-enable
lando wp redis status   # Status: Connected
```

`lando redis-enable` sets `WP_REDIS_HOST` and `WP_REDIS_PORT` in `wp-config.php`, installs and
activates the Redis Object Cache plugin and enables its `object-cache.php` drop-in. Run it again
whenever you like: it checks each step. If the plugin could not be downloaded, it tells you and
you run it again.

`lenv update --redis=no` removes the service and the script. The drop-in stays, and it stops
WordPress when it cannot connect. Deactivate the plugin **before** the rebuild, which deletes the
drop-in:

```bash
lenv update --redis=no --yes
lando wp plugin deactivate redis-cache   # deletes wp-content/object-cache.php
lando rebuild -y
```

The plugin and the two constants can stay. If the rebuild already ran, the site answers "Error
establishing a Redis connection": see [troubleshooting-wordpress.md](troubleshooting-wordpress.md).

---

## Project names with dots

Project names can include dots (e.g. `local.mysite`) when a plugin license requires a `local.*` domain. The site URL is always `https://{name}.lndo.site`.

Lenv registers the site's hostname under `proxy:` (`appserver`, or `appserver_nginx` with Nginx), so Lando routes the name with its dots. Use
the URL in this project's `.lando/README.md`. Lando's own hostname drops the dots (`localmysite`
for `local.mysite`).

---

## Full example

```yaml
config:
  webroot: .
  php: '8.3'
  database: mariadb:11.4
  via: nginx
  xdebug: off
```
