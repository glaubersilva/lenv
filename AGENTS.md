# Agent instructions

`lenv` is an abstraction of an abstraction: Docker runs containers, Lando turns a `.lando.yml`
into containers, and lenv writes that `.lando.yml` (plus scripts and docs in `.lando/`) from
recipes tested end to end. Anything lenv writes could be written by hand in Lando; lenv makes it
one command that gives the same tested environment every time.

This file has two parts: **using lenv** from an agent working on some other project (throwaway
environments, one environment per git worktree), and **working on lenv** itself.

---

## Part 1: using lenv from an agent

### Never wait for a prompt

Every question has an option, and `--yes` accepts the default of every question not given. An
option the chosen environment does not ask is refused, so typos fail loudly.

```bash
lenv new --type=wordpress --name=<name> --folder=<folder> --php=8.3 --database=mysql:8.0 --db-tool=adminer --webserver=apache --yes
lenv new --type=laravel --name=<name> --database=postgres:16 --db-tool=adminer --vite-port=5174 --yes
lenv status <folder>
lenv update <folder> --db-tool=phpmyadmin --yes     # then, inside the project: lando rebuild -y
lenv rebuild <folder> --yes                          # then: lando rebuild -y
lenv remove <folder> --yes
```

Inside the project, the app is installed without prompts too:

```bash
lando wp-install                                     # WordPress
lando laravel-install --ui=php-react --pest --npm    # Laravel: --ui is lenv's, the rest goes to `laravel new`
```

`lenv` and the commands above run from the parent folder with the folder name, or from inside
the project without it. Run `lenv` with no command for the full list.

### Find `lando`

In a non-interactive shell `lando` is often not in `PATH`. lenv calls `lando` itself (`remove`,
`status`, `xdebug`), so put it there first:

```bash
command -v lando || export PATH="$HOME/.lando/bin:$PATH"
```

Without it, `lenv remove` deletes the folder and leaves the containers behind.

### Names

The project name is the Lando app name and the hostname: `https://<name>.lndo.site`. Lowercase
letters, digits, hyphens and dots. Make it unique per task or worktree, and recognizable as
yours, e.g. `myapp-wt-fix-login`. Lando drops hyphens and dots for the Docker Compose project
name, so `my-app` and `myapp` collide: do not use two names that differ only by those.

### One environment per git worktree

**A new environment from a tested recipe.** For WordPress, the site folder is the WordPress
root: create it with `lenv new`, run `lando start` and `lando wp-install`, then put the plugin
or theme under test in `wp-content/plugins/<slug>` (clone it there, or copy the worktree in). A
symlink to a folder outside the project is not visible inside the container.

**The settings of a running project, in a worktree.** When the worktree is the app (a Laravel
app, a whole site), reuse the main checkout's lenv files:

```bash
cp -r ../main/.lando.yml ../main/.lando .            # from the worktree root
sed -i 's/^name: .*/name: myapp-wt-fix-login/' .lando.yml
lenv rebuild --yes                                   # rewrites every lenv file with the new name
lando start
```

This was checked: the rebuild puts the new name in every file, and the copy runs next to the
original. The database is not copied: run `lando wp-install` (or import a dump with
`lando db-import dump.sql`) for WordPress, `lando artisan migrate --seed` for Laravel. If the
project commits `.lando.yml`, the rename shows up in `git status`: do not commit it.

**Several Laravel environments at once.** The Vite port is published on the host, so only one
running project can use each port. Give each one its own, from 5173 to 5182:
`lenv new ... --vite-port=5174`, or `lenv update <folder> --vite-port=5174 --yes` and
`lando rebuild -y`. Vite then answers on `http://localhost:5174`. WordPress environments have no
fixed host port and run side by side.

### What is shared

- **The Lando proxy** (ports 80 and 443) serves every running app. `lando poweroff` stops every
  app on the machine, including the human's: never run it while other apps are up.
- **Machine resources.** Each environment is four or more containers. Stop what you are not
  using: `lando stop` inside the project.

### Checking an environment

| What | How |
|---|---|
| The settings and addresses | `lenv status <folder>`, or `lando info` inside the project |
| The site | `https://<name>.lndo.site` (the certificate is trusted after `lenv cert`) |
| Email the app sent | Mailpit's API: `http://mail.<name>.lndo.site/api/v1/search?query=<text>` |
| The database | `http://db.<name>.lndo.site`, or `lando mysql` / `lando psql -d laravel` |
| Tests | `lando composer test` (WordPress plugins), `lando artisan test` (Laravel) |
| Xdebug state | `lenv xdebug status <folder>` |

### Cleaning up

`lenv remove <folder> --yes` runs `lando destroy`, removes the Docker volumes Lando leaves for
services that an update removed, and deletes the folder. Two things stay: images built from a
Dockerfile (FrankenPHP: `docker images --filter label=com.docker.compose.project=<project>`) and
the certificates Lando made, `~/.lando/certs/*.<project>.{crt,key}` (`<project>` is the name
without hyphens and dots). Remove only the ones for names you created.

**Only touch what you created.** Never remove, stop, rebuild or edit a project you did not make.

---

## Part 2: working on lenv

Read [README.md](README.md), [docs/architecture.md](docs/architecture.md) (the organization by
environment, the definitions, the fragments, how to add an environment) and
[docs/testing.md](docs/testing.md) before changing code.

- **Code, comments and docs are in English.** lenv needs only `php-cli` on the host: no
  Composer, no dependencies.
- **`commands/` and `lib/` never name an environment.** They ask the definition in
  `environments/<name>/environment.php`. A test fails otherwise.
- **Write the test first.** What can be tested without Lando goes in `tests/unit/` and runs with
  `php tests/run.php` (seconds); run it after every change. When the output of `lenv new`
  changes on purpose, run `php tests/run.php --update-snapshots` and read the diff in
  `tests/snapshots/`. `tests/fixtures/` is frozen: it is the old format the migration tests start
  from.
- **What needs Lando gets a check in `tests/e2e.php`**, written before the change. It is a
  diagnostic, not a gate: run the cases you touched (a filter such as
  `php tests/e2e.php --type=laravel --webserver=nginx --installer-args="--ui=php-react"`), or
  `smoke`. `pairs` takes over an hour; never run `all` unless asked. Cases run one at a time,
  named `lenv-e2e-<n>`, in a temporary folder, and clean up after themselves. Logs of failed
  cases stay in `tests/e2e-logs/`.
- **An option enters a question's list only after it passes end to end.**
- **Never put Lando, Docker or a browser in `tests/run.php`.**
