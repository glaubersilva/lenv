# Agent instructions

Lenv is an abstraction of an abstraction: Docker runs containers, Lando turns a `.lando.yml`
into containers, and Lenv writes that `.lando.yml` (plus scripts and docs in `.lando/`) from
recipes tested end to end. Anything Lenv writes could be written by hand in Lando; Lenv makes it
one command that gives the same tested environment every time.

This file has two parts: **using Lenv** from an agent working on some other project (throwaway
environments, one environment per git worktree), and **working on Lenv** itself.

---

## Part 1: using Lenv from an agent

### Never wait for a prompt

Every question has an option, and `--yes` accepts the default of every question not given. An
option the chosen environment does not ask is refused, so typos fail loudly.

```bash
lenv new --type=wordpress --name=<name> --folder=<folder> --php=8.3 --database=mysql:8.0 --db-tool=adminer --webserver=apache --yes
lenv new --type=laravel --name=<name> --database=postgres:16 --db-tool=adminer --vite-port=5174 --yes
lenv status <folder>
lenv update <folder> --db-tool=phpmyadmin --yes     # then, inside the project: lando rebuild -y
lenv rebuild <folder> --yes                          # then: lando rebuild -y
lenv remove <folder> --yes                           # exits with an error when it could not finish
```

Inside the project, the app is installed without prompts too:

```bash
lando wp-install                                     # WordPress
lando laravel-install --ui=inertia-react --pest --npm  # Laravel: --ui is Lenv's, the rest goes to `laravel new`
```

`lenv` and the commands above run from the parent folder with the folder name, or from inside
the project without it. Run `lenv` with no command for the full list.

### Find `lando`

In a non-interactive shell `lando` is often not in `PATH`. Lenv finds it by itself, in `PATH` or
at `~/.lando/bin/lando`. Your own `lando start`, `lando wp-install` and the like need it in
`PATH`:

```bash
command -v lando || export PATH="$HOME/.lando/bin:$PATH"
```

When there is no `lando` in either place, or `lando destroy` fails, `lenv remove` stops and
deletes nothing.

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
app, a whole site), reuse the main checkout's Lenv files:

```bash
cp -r ../main/.lando.yml ../main/.lando .            # from the worktree root; skip when the repo commits them
sed -i 's/^name: .*/name: myapp-wt-fix-login/' .lando.yml
lenv rebuild --yes                                   # rewrites every Lenv file with the new name
lenv update --vite-port=5174 --yes                   # Laravel only: a Vite port no running project uses
lando start
```

Set the Vite port **before** the first `lando start`: with the port of the main checkout, which
is running, the start fails with "port is already allocated", and from then on a new port needs
`lando rebuild -y`, not `lando start`.

Nothing of the app that git ignores is in a new worktree. The database is not copied either:

- **WordPress:** `lando wp-install`, or import a dump with `lando db-import dump.sql`.
- **Laravel:** copy `.env` and point it at the new name, then install and migrate:

  ```bash
  cp ../main/.env .
  sed -i -e 's|^APP_NAME=.*|APP_NAME="myapp-wt-fix-login"|' \
         -e 's|^APP_URL=.*|APP_URL=https://myapp-wt-fix-login.lndo.site|' .env
  lando composer install
  lando npm install && lando npm run build
  lando artisan migrate --seed
  ```

  With Reverb, also set `VITE_REVERB_HOST=reverb.myapp-wt-fix-login.lndo.site`.
  `lando laravel-install` is for a folder without an app; it refuses a folder that has `artisan`.

This was checked with a Laravel app (`--ui=php-react`) and a worktree of it running side by
side, each with its own site, database and Vite port. If the project commits `.lando.yml` and
`.lando/`, the new name shows up in `git status`: do not commit it.

**Lenv's files and git.** When the project folder is a git repository (a Laravel app, a whole
site), keep Lenv's files out of it with the line `lenv new` prints, e.g.
`printf '.lando.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n' >> .git/info/exclude` for a new Laravel project. It stays in the clone and leaves the
project's `.gitignore` alone; never commit Lenv's files to a project that did not ask for them.

**Several Laravel environments at once.** The Vite port is published on the host, so only one
running project can use each port. Give each one its own, from 5173 to 5182:
`lenv new ... --vite-port=5174`, or `lenv update <folder> --vite-port=5174 --yes` and
`lando rebuild -y`. Vite then answers on `http://localhost:5174`. WordPress environments have no
fixed host port and run side by side.

### An existing Laravel app, old ones included

For a Laravel repository someone asks you to run (a cloned app, often an old one), the
environment follows what the app asks for, not Lenv's defaults:

```bash
cd <sites-folder>                       # e.g. ~/Dev/sites, where the other projects are
git clone <repository> <name>.lndo.site # the clone IS the project folder (or keep its own name and pass --folder=)
cd <name>.lndo.site
lenv new --existing --yes               # the name comes from the folder, the type is Laravel
printf '<the line lenv new prints>' >> .git/info/exclude
lando start
lando laravel-setup
lando artisan test
```

- **Where the clone goes.** `lenv new --existing` never moves, copies or deletes the clone: it
  writes into the current directory when you run it from inside the clone, or into
  `<name>.lndo.site` (or `--folder=`) of the current directory. Clone it first; the whole
  repository is the project root.
- **What it writes.** `.lando.yml` and `.lando/` in an app without Lando files. In an app with its
  own `.lando.yml` (the team's, tracked by git), `.lando.local.yml` and `.lando/`: Lando reads
  `.lando.local.yml` after `.lando.yml`, and Lenv never touches the team's file. Copy the
  `.git/info/exclude` line `lenv new` prints; it names the right files.
- **Read what Lenv suggests.** `lenv new --existing` prints what the app asks for (PHP, database,
  webserver, Xdebug, Node, Redis) and where each value came from: the app's own `.lando.yml`,
  `composer.json`, `composer.lock`, `.env.example`, `.nvmrc`. With `--yes` those are the answers.
  Check them against the app's CI (`.github/workflows/`) and its README, and give an option
  (`--php=8.0`, `--database=mysql:5.7`, `--node=18`) where they disagree.
- **Old versions are there.** For an existing app Lenv offers PHP 7.4 to 8.4, MySQL 5.7 and
  MariaDB 10.6 besides the usual databases, and Node 18 to 24. They are legacy options: the
  end-to-end tests do not cover them. When the app needs a version Lenv does not offer, Lenv says
  so and uses the closest one; tell the human.
- **An app with its own `.lando.yml`** is the team's setup, and its settings stay the team's:
  `.lando.local.yml` sets only what the team's file does not, and services or tools the team
  already has (its own mail catcher, say) stay the team's. After a `git pull` that changes the
  team's file, run `lenv rebuild` and `lando rebuild -y`: Lenv follows it. A different PHP or
  database through `lenv update` is a local override; Lenv warns, and you tell the human. Never
  edit or commit the team's `.lando.yml`.
- **`--replace-lando-file`** replaces the team's file with Lenv's (Lenv keeps a copy in
  `.lando/original.lando.yml`): only when asked, or when Lenv refuses the team's file (a recipe
  other than `laravel`, `lamp` or `lemp`). Never commit `.lando.yml` afterwards. When the team's
  file changed in git since, `lenv rebuild` and `lenv update` stop and wait for a yes typed on the
  terminal: hand that to the human.
- **`lando laravel-setup`** installs the dependencies, points `.env` at Lando, generates the key,
  builds the front end and migrates. It lists the variables `config/` reads with no default that
  `.env` does not set: ask the human for those values, never invent them.
- **Never run `lando laravel-install`** in an existing app (it refuses a folder with `artisan`).

The details are in
[environments/laravel/README.md#an-existing-laravel-app](environments/laravel/README.md#an-existing-laravel-app).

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

`lenv remove <folder> --yes` runs `lando destroy`, removes what it leaves (the Docker volumes of
services an update removed, the images built from a Dockerfile, the certificates in
`~/.lando/certs`) and deletes the folder. A symbolic link inside the folder is removed as a
link; what it points at stays. The command exits with an error, and says what is left, when it
could not finish: check the exit code. To confirm nothing is left (`<project>` is the name
without hyphens and dots):

```bash
docker ps -aq --filter label=com.docker.compose.project=<project>
docker volume ls -q --filter label=com.docker.compose.project=<project>
```

For an app added with `lenv new --existing`, `lenv remove` keeps the folder: it removes only
Lenv's files (`.lando.local.yml` included), leaves the team's `.lando.yml`, and puts it back after
`--replace-lando-file`.

**Only touch what you created.** Never remove, stop, rebuild or edit a project you did not make.

---

## Part 2: working on Lenv

Read [README.md](README.md), [docs/architecture.md](docs/architecture.md) (the organization by
environment, the definitions, the fragments, how to add an environment) and
[docs/testing.md](docs/testing.md) before changing code.

- **Code, comments and docs are in English.** Lenv needs only `php-cli` on the host: no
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
- **An option enters a question's list only after it passes end to end.** The one exception is
  a legacy option, offered only for an existing app (`lenv new --existing`) because a new app
  cannot run on it: it is checked by hand once, on a real app, and its note says it is legacy.
- **Never put Lando, Docker or a browser in `tests/run.php`.** Every Lenv run there gets a fake
  `docker`, no `lando` and an empty `HOME`; a test that needs an answer from `lando` or `docker`
  builds it with `fake_bin()` (`tests/lib.php`). The scripts that run inside the container are
  run for real, in a scratch folder with fake commands (`tests/unit/install.php`).
