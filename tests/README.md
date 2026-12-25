# Testing

Lenv has two layers of tests, both in plain PHP, without Composer. They need only the
`php-cli` that Lenv itself needs (with the `curl` extension for the end-to-end layer). Run the
commands below from the Lenv folder, the one that holds `tests/`.

| Layer | Command | What it covers | Time |
|---|---|---|---|
| Logic | `php tests/run.php` | What Lenv writes (templates, fragments, saved choices), the rules between options, reading a Landofile, the options of every command, what `lenv remove` deletes, the scripts that run in the container, the arrow-key lists. No Lando, no Docker | Seconds |
| End to end | `php tests/e2e.php ...` | Real Lando projects: create, start, install, check, change an option, destroy | Minutes to hours |

Run the logic tests on every change. The end-to-end tests are a diagnostic. Run them to check
the tool after updating Lando or Docker, before a release, when something looks wrong, or for
one configuration. Nothing runs them automatically.

## Logic tests: `tests/run.php`

```bash
php tests/run.php                     # everything
php tests/run.php --filter=laravel    # tests whose name contains "laravel"
php tests/run.php --update-snapshots  # rewrite tests/snapshots/ on purpose, then review the diff
```

- `tests/unit/*.php` hold the tests, grouped by subject.
- The scripts that run inside the container (`laravel-install.sh`, `.lando/ui/apply.php`, the
  wp-config HTTPS script) are run for real, in a scratch folder with fake `composer`, `laravel`,
  `php` and `npm` (`tests/unit/install.php`, `tests/unit/screens.php`).
- The arrow-key lists run in a real pseudo-terminal, made by util-linux `script`
  (`tests/unit/select.php`, and the screens menu in `tests/unit/install.php`). The tests type the
  keys into it. The `script` of macOS takes other options, so these tests fail there.
- `tests/fixtures/` is frozen: what Lenv wrote before the reorganization by environment. The
  migration tests start from it (a project in the old format, then `lenv status`, `update`,
  `rebuild`).
- `tests/snapshots/` is what `lenv new` writes now, file by file, plus the terminal transcript.
  When a change alters the output on purpose, rewrite the snapshots and read the diff.
- Commands run in a scratch folder, with a `PATH` that has no `lando` and starts with a fake
  `docker`, and with an empty `HOME`, so a test never reaches a real Lando app, a real Docker
  object or `~/.lando`. A test that needs an answer from `lando` or `docker` uses `fake_bin()`
  (`tests/lib.php`), which also records the calls.

## End-to-end tests: `tests/e2e.php`

```bash
php tests/e2e.php smoke                          # a quick check of the basics
php tests/e2e.php pairs                          # every pair of option values at least once
php tests/e2e.php all                            # every valid combination (many hours)
php tests/e2e.php --type=laravel --database=postgres:16 --webserver=nginx --db-tool=pgadmin
php tests/e2e.php smoke --webserver=nginx        # a ready-made set, filtered
php tests/e2e.php pairs --list                   # print the cases without running them
php tests/e2e.php --type=laravel --php=8.3 --installer-args="--vue --pest --npm"
php tests/e2e.php --type=laravel --webserver=nginx --installer-args="--ui=php-react --pest"
```

The options of `lenv new` are the filter. Options not given vary over every value; a filter
without a set means "every combination that matches", so `--type=wordpress` alone is all of
WordPress. With neither a set nor a filter, the command refuses to run.

The combinations come from the environment definitions (`environments/<name>/environment.php`):
the questions, their options (which may depend on earlier answers) and the rules between them.
A new option enters the tests by itself. Each environment's `e2e.php` lists what stays out
(LiteSpeed, which fails on Lando 3.26) and what is not multiplied (Xdebug). The legacy options of
an existing Laravel app (`lenv new --existing`) are not in the combinations: the cases install a
new app, which cannot run on them. They were checked by hand, and the logic tests cover how they
are offered, how `lando laravel-setup` prepares an app, and the `.lando.local.yml` of an app with
its own `.lando.yml` (`tests/unit/overlay.php`).

The screen choice of a Laravel case comes from `--installer-args` (`--ui=<choice>`, or a
starter kit option; the default is `--react --phpunit --npm --no-boost`). When Chrome is on the
machine (`google-chrome` or `chromium`), the `screens` and `vite` steps also render the page
headless and look for the data React put there; without Chrome they skip that part.

### What each case checks

| Step | WordPress | Laravel |
|---|---|---|
| create | `lenv new` with the options; the expected files exist | Same |
| start | `lando start` (tried twice: Docker can be slow on a first pull) | Same |
| install | `lando wp-install` | `lando laravel-install --react --phpunit --npm --no-boost` (or `--installer-args`) |
| site | HTTPS with a valid certificate, the login page, its assets linked over `https://` (the wp-config HTTPS snippet), and the two diagnostic pages | HTTPS, `/up` opens (a route other than the home page), the two diagnostic pages, `lando artisan test` passes; with a starter kit, `/dashboard` redirects to the login and `/login` opens |
| email | Mailpit at `mail.<name>` opens; `wp_mail` and the password reset email arrive (Mailpit search API) | An email sent with `Mail::raw` arrives |
| db-tool | `db.<name>` logs in and shows the app tables (Adminer, phpMyAdmin); with "none" the address answers 404 | Same, plus pgAdmin opens with the server registered |
| screens | | `--ui=php-react`: `/example` is the React page with its built bundle, `/api/example` answers, Chrome shows the API data on the page, and `/api/example/private` answers an API key with `example:read` (200), refuses one without it (403) and refuses nothing at all (401); the session door is the app's own `tests/Feature/ExampleApiTest.php`, which must pass its 4 tests. `--ui=spa`: `/api/example` answers another origin (CORS), `POST /api/login` gives a token, `/api/user` answers with it and 401 without it, and `frontend/dist/` was built |
| vite | | `lando npm run dev`: `http://localhost:5173` answers and the page loads its scripts from it. With `--ui=spa`, the frontend's dev server answers there and Chrome shows the API data |
| composer | `lando composer install` in a probe folder works with no GitHub token, and `vendor/` belongs to the host user. Skipped with FrankenPHP, whose container runs as root | |
| redis | With Redis: `wp redis status` says Connected, a value cached by one WP-CLI process is there for the next, it is in Redis, and a second `lando wp-install` leaves Redis connected | With Redis: a cached value is in Redis, and a queued job (`cache:clear`) runs |
| reverb | | With Reverb: `lando reverb` starts the server, and a WebSocket handshake through the proxy (`wss://reverb.<name>.lndo.site`, TLS verified) gets Reverb's `connection_established` |
| status | `lenv status` shows the choices | Same |
| xdebug | `lenv xdebug on` and `off` change the runtime state. Once per webserver of each environment | Same |
| update | `lenv update` switches the database tool, `lando rebuild -y`, and the site, email and database checks run again. Once per webserver of each environment | Same |
| destroy | `lenv remove --yes`; no container, volume, built image, certificate or folder left | Same |

The migration case starts from `tests/fixtures/apache` (MailHog and phpMyAdmin on their old
addresses): the old addresses answer, `lenv rebuild` brings it up to date (Mailpit on `mail.`,
phpMyAdmin on `db.`), the old addresses stop answering, the root `README.md` and `docs/` stay
as they were, and `lenv update` switches phpMyAdmin to Adminer.

### The ready-made sets

| Set | What it runs |
|---|---|
| `smoke` | One path per environment and webserver, plus the migration case |
| `pairs` | Every pair of values of two options appears at least once, plus the migration case. Built greedily and deterministically from the full set |
| `all` | Every valid combination |

`--list` prints the cases and their count without running anything.

### How it stays safe

- Projects are named `lenv-e2e-<n>` and live in a temporary folder (`/tmp/lenv-e2e-<time>`),
  never in your sites folder. The run only destroys what it created, also when a check fails or
  on Ctrl-C. The `destroy` step fails when `lenv remove` leaves a container, a volume, a built
  image (FrankenPHP) or a Lando certificate; the run then removes them itself.
- One case at a time: the Vite port and the Lando proxy are shared.
- It finds `lando` in `PATH` or at `~/.lando/bin/lando`, like Lenv itself.
- Logs of the failed cases stay in `tests/e2e-logs/` (ignored by git); the others are deleted.
- At the end it prints a table: every case, every step, passed (✔), failed (✖), not reached
  (-) or not run in that case (·). The exit code is 1 when a case failed.
