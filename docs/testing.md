# Testing

`lenv` has two layers of tests, both in plain PHP, without Composer. They need only the
`php-cli` that `lenv` itself needs (with the `curl` extension for the end-to-end layer).

| Layer | Command | What it covers | Time |
|---|---|---|---|
| Logic | `php tests/run.php` | What `lenv` writes (templates, fragments, saved choices), the rules between options, reading a `.lando.yml`, the options of every command. No Lando, no Docker | Seconds |
| End to end | `php tests/e2e.php ...` | Real Lando projects: create, start, install, check, change an option, destroy | Minutes to hours |

Run the logic tests on every change. The end-to-end tests are a diagnostic: run them when you
want to validate the tool — after updating Lando or Docker, before a release, when something
looks wrong, or to check one configuration. Nothing runs them automatically.

## Logic tests: `tests/run.php`

```bash
php tests/run.php                     # everything
php tests/run.php --filter=laravel    # tests whose name contains "laravel"
php tests/run.php --update-snapshots  # rewrite tests/snapshots/ on purpose, then review the diff
```

- `tests/unit/*.php` hold the tests, grouped by subject.
- `tests/fixtures/` is frozen: what `lenv` wrote before the reorganization by environment. The
  migration tests start from it (a project in the old format, then `lenv status`, `update`,
  `rebuild`).
- `tests/snapshots/` is what `lenv new` writes now, file by file, plus the terminal transcript.
  When a change alters the output on purpose, rewrite the snapshots and read the diff.
- Commands run in a scratch folder with a `PATH` that has no `lando`, so a test never reaches a
  real Lando app.

## End-to-end tests: `tests/e2e.php`

```bash
php tests/e2e.php smoke                          # a quick check of the basics
php tests/e2e.php pairs                          # every pair of option values at least once
php tests/e2e.php all                            # every valid combination (many hours)
php tests/e2e.php --type=laravel --database=postgres:16 --webserver=nginx --db-tool=pgadmin
php tests/e2e.php smoke --webserver=nginx        # a ready-made set, filtered
php tests/e2e.php pairs --list                   # print the cases without running them
php tests/e2e.php --type=laravel --php=8.3 --installer-args="--vue --pest --npm"
```

The options of `lenv new` are the filter. Options not given vary over every value; a filter
without a set means "every combination that matches", so `--type=wordpress` alone is all of
WordPress. With neither a set nor a filter, the command refuses to run.

The combinations come from the environment definitions (`environments/<name>/environment.php`):
the questions, their options (which may depend on earlier answers) and the rules between them.
A new option enters the tests by itself. Each environment's `e2e.php` lists what stays out
(LiteSpeed, which fails on Lando 3.26) and what is not multiplied (Xdebug).

### What each case checks

| Step | WordPress | Laravel |
|---|---|---|
| create | `lenv new` with the options; the expected files exist | Same |
| start | `lando start` (tried twice: Docker can be slow on a first pull) | Same |
| install | `lando wp-install` | `lando laravel-install --react --phpunit --npm --no-boost` (or `--installer-args`) |
| site | HTTPS with a valid certificate, the login page | HTTPS, `/dashboard` redirects to the login, `/login` opens, `lando artisan test` passes |
| email | Mailpit at `mail.<name>` opens; `wp_mail` and the password reset email arrive (Mailpit search API) | An email sent with `Mail::raw` arrives |
| db-tool | `db.<name>` logs in and shows the app tables (Adminer, phpMyAdmin); with "none" the address answers 404 | Same, plus pgAdmin opens with the server registered |
| vite | | `lando npm run dev`: `http://localhost:5173` answers and the page loads its scripts from it |
| redis | | With Redis: a cached value is in Redis, and a queued job (`cache:clear`) runs |
| reverb | | With Reverb: `lando reverb` starts the server, and a WebSocket handshake through the proxy (`wss://reverb.<name>.lndo.site`, TLS verified) gets Reverb's `connection_established` |
| status | `lenv status` shows the choices | Same |
| xdebug | `lenv xdebug on` / `off` change the runtime state — once per webserver of each environment | Same |
| update | `lenv update` switches the database tool, `lando rebuild -y`, and the site, email and database checks run again — once per webserver of each environment | Same |
| destroy | `lenv remove --yes`; no container, volume or folder left | Same |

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
  on Ctrl-C, and removes the images it built (FrankenPHP).
- One case at a time: the Vite port and the Lando proxy are shared.
- It finds `lando` in `PATH` or at `~/.lando/bin/lando`, and puts its folder in the `PATH` of
  every command it runs (`lenv` itself calls `lando`).
- Logs of the failed cases stay in `tests/e2e-logs/` (ignored by git); the others are deleted.
- At the end it prints a table: every case, every step, passed (✔), failed (✖), not reached
  (-) or not run in that case (·). The exit code is 1 when a case failed.
