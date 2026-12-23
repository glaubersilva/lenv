# Troubleshooting WordPress

Problems of the WordPress environment itself. For Lando, Docker and WSL2 problems (`lando start`
fails, the proxy, the "not secure" warning), see [troubleshooting.md](troubleshooting.md).

---

## FrankenPHP: 404 right after `lando start`

Symptom: right after `lando start`, a FrankenPHP site answers **404** in the browser, or `lando start`
lists it as `[404]` in its vitals table.

**Cause:** FrankenPHP takes a few seconds to become ready. The project is not broken.

**Fix:** Wait 10 to 30 seconds and refresh. If it still answers 404 after a minute:

```bash
lando logs -s appserver
```

---

## Database `1045 Access denied` after `lando rebuild`

Symptom: `lando wp-install`, phpMyAdmin healthcheck, or `lando start` fails with:

```
Access denied for user 'admin'@'...' (using password: YES)
```

**Cause:** The MySQL **data volume persisted** from an older setup (often with Lando's default user `wordpress`, not `admin`). Changing `services.database.creds` in `.lando.yml` does not update users inside an existing volume.

**Fix:** Current Lenv templates run `.lando/ensure-db-creds.sh` on appserver start and at the beginning of `lando wp-install` to create/sync the `admin` user. After `lenv rebuild`, run:

```bash
lando rebuild -y
lando wp-install
```

If the script is missing from an older project, run `lenv rebuild` to sync `.lando/ensure-db-creds.sh`, then rebuild Lando again.

---

## `/wp-json/` returns 404 or REST API "not a valid JSON response"

Symptom: plugins or the block editor fail with **The response is not a valid JSON response**, or `https://{project}.lndo.site/wp-json/` returns **404** HTML.

**Cause:** WordPress pretty permalinks are set (`/%postname%/`) but Apache has no `.htaccess` rewrite rules. WP-CLI's `rewrite flush --hard` often warns that it cannot regenerate `.htaccess` inside Lando.

**Fix:** Current Lenv templates run `.lando/ensure-wp-rewrites.sh` at the end of `lando wp-install`. After `lenv rebuild`, either re-run install steps or run the script once:

```bash
lenv rebuild
lando rebuild -y
lando ssh -s appserver -c "/bin/sh /app/.lando/ensure-wp-rewrites.sh"
```

Confirm `https://{project}.lndo.site/wp-json/` returns JSON (HTTP 200).

---

## `composer install` fails: missing `ext-uopz` or Git dubious ownership

Symptom: inside a cloned plugin (e.g. The Events Calendar), `lando composer install` or host `composer install` fails with:

```
fatal: detected dubious ownership in repository at '/app/wp-content/plugins/...'
```

and/or:

```
slope-it/clock-mock requires ext-uopz >=6.1.1 -> it is missing from your system
```

**Cause:**

- Plugin test dependencies require the **`uopz`** PHP extension. Lenv installs it in the container, not on the host.
- On WSL, Git repos bind-mounted from the host have different ownership inside the container.

**Fix:**

1. Use **`lando composer install`**, never host `composer` inside plugin folders.
2. Sync the latest Lenv templates and rebuild:

```bash
lenv rebuild
lando rebuild -y
```

On the **first start** after rebuild, Lenv runs `.lando/ensure-dev-extensions.sh`, which compiles `uopz` once (may take ~1 minute) and configures Git `safe.directory`.

Verify:

```bash
lando php -m | grep uopz
```

If the script is missing from an older project, `lenv rebuild` copies `.lando/ensure-dev-extensions.sh` into the project.

---

## `lando composer` says `Bad credentials`, or leaves files owned by root

Symptom: `lando composer install` fails on every download from GitHub with:

```
Could not authenticate against github.com ... Bad credentials
```

or it works, and the `vendor/` folder it wrote belongs to `root`, so your editor, `git` and `rm` cannot change it.

**Cause:** A project made by an older Lenv ran `lando composer` as `root` and stored an empty `GITHUB_TOKEN` as Composer's GitHub credential. The container's home is kept across rebuilds, so the empty credential stayed.

**Fix:**

```bash
lenv rebuild
lando rebuild -y
```

`lando composer` now runs as the app user. `.lando/ensure-composer-auth.sh` stores `GITHUB_TOKEN` when it is set and removes any stored credential when it is not. It runs on the first start and on every `lando rebuild -y`, so run `lando rebuild -y` after you set or change the token. With FrankenPHP it runs on every start.

FrankenPHP is the exception for the owner of the files: its container runs as root, so `lando composer` there still writes as root.

Files that are already owned by root stay that way. Take them back once:

```bash
sudo chown -R "$USER": path/to/plugin/vendor
```

---

## Every page says `Error establishing a Redis connection`

Symptom: the site answers 500 with that message, and so does every `lando wp ...` command.

**Cause:** The Redis Object Cache drop-in (`wp-content/object-cache.php`) stops WordPress when it cannot connect. It is in the site, and one of these is true:

- Redis was turned off (`lenv update --redis=no`, then `lando rebuild -y`) with the drop-in still there.
- `wp-config.php` lost `WP_REDIS_HOST` and `WP_REDIS_PORT`, so the drop-in tries `127.0.0.1`.
- The `cache` service is not running.

**Fix:** With Redis on in `lenv status`, run:

```bash
lando start
lando redis-enable
```

`lando redis-enable` writes the two constants again before it loads WordPress.

With Redis off, delete the drop-in. The site then runs without an object cache:

```bash
rm wp-content/object-cache.php
```

---

## Admin fatal: `call_user_func(): function "die" not found`

Symptom: a WordPress **admin** page fatals after installing plugin dependencies or enabling `uopz`:

```text
PHP Fatal error: call_user_func(): Argument #1 ($callback) must be a valid callback,
function "die" not found or invalid function name
```

Stack traces often mention a plugin helper such as `tribe_exit()`. StellarWP plugins (The Events Calendar and its family) use it to redirect while the admin loads.

**Cause:** Lenv installs the **`uopz`** extension (for `composer install` / plugin test suites). By default **`uopz.exit=0`**, which disables PHP `exit`/`die`. Code that calls `exit()` after a redirect is blocked, falls through to `call_user_func('die')`, and fatals because `die` is not callable under uopz.

**Fix:** Lenv writes `uopz.exit=1` to `.lando/php.ini`. In a project made by an older Lenv, sync the templates and restart:

```bash
lenv rebuild
lando rebuild -y
lando restart -s appserver
```

Or add manually to `.lando/php.ini`:

```ini
uopz.exit=1
```

Verify:

```bash
lando php -i | grep uopz.exit    # should show => 1 => 1
```

**Note:** When `xdebug: off` in `.lando.yml`, `.lando/php.ini` still contains `uopz.exit` but not Xdebug directives. Enable Xdebug at runtime with `lenv xdebug on` (see [xdebug.md](xdebug.md)), or set `xdebug: debug` in `lenv update` and `lando rebuild -y`.
