#!/bin/sh
# lando laravel-setup
#
# Sets up a Laravel app that already existed (lenv new --existing): its PHP dependencies, a .env
# pointed at this Lando environment, the app key, the front end build and the migrations. Only
# the lines Lando needs change in .env; the rest stays as it is. Safe to run again.

set -e

cd /app

# The messages (lenv_step, lenv_note...), set_env and point_env_at_lando, shared with laravel-install.sh.
. /app/.lando/laravel-env.sh

if [ ! -f artisan ]; then
  lenv_error "There is no Laravel app here (no artisan file). For a new app, run lando laravel-install."
  exit 1
fi

lenv_step "Installing the PHP dependencies..."
composer install --no-interaction

if [ ! -f .env ]; then
  if [ -f .env.example ]; then
    cp .env.example .env
    lenv_say "Created .env from .env.example."
  else
    : > .env
  fi
fi

lenv_step "Pointing .env at Lando (the database, Mailpit, APP_URL)..."
point_env_at_lando

if ! grep -qE "^APP_KEY=.+" .env; then
  php artisan key:generate
fi

php artisan config:clear --quiet
php artisan migrate --force
copy_diagnostic_pages

# The front end comes last: the app runs without its build, and a failure here is reported at the
# end without stopping the rest.
front_end() {
  # npm reads either lock file with `npm ci`. With --no-package-lock it reads neither.
  if [ -f package-lock.json ] || [ -f npm-shrinkwrap.json ]; then
    npm ci || return 1
  else
    # The app versions no lock file, so setup does not create one: a new file would show up in
    # git status, and a worktree with one is not clean.
    npm install --no-package-lock || return 1
  fi
  # Vite apps build with "build"; Laravel Mix apps with "production".
  if grep -q '"build"' package.json; then
    npm run build || return 1
  elif grep -q '"production"' package.json; then
    npm run production || return 1
  fi
}

BUILD_FAILED=""
if [ -f package.json ]; then
  lenv_step "Installing and building the front end..."
  # A Laravel Mix lock may pin a webpack older than 5.61, which hashes with md4: Node 17 and newer
  # refuse it (ERR_OSSL_EVP_UNSUPPORTED) unless the legacy OpenSSL provider is on.
  if grep -q '"laravel-mix"' package.json; then
    NODE_OPTIONS="${NODE_OPTIONS:+$NODE_OPTIONS }--openssl-legacy-provider"
    export NODE_OPTIONS
  fi
  if ! front_end; then
    BUILD_FAILED="yes"
  fi
fi

# Variables that the app's config files read with no default and .env does not set: the app may
# fail where it uses them (a null API key, say). Their values come from the team, never from the
# repository. Laravel's own config files are left out: their variables without a default are
# optional (another cache store, another log channel).
LARAVEL_CONFIG="app auth broadcasting cache cors database filesystems hashing logging mail queue sanctum session view"
if [ -d config ]; then
  FILES=""
  for file in config/*.php; do
    name=$(basename "$file" .php)
    case " $LARAVEL_CONFIG " in
      *" $name "*) ;;
      *) FILES="$FILES $file" ;;
    esac
  done
  MISSING=""
  for key in $(cat /dev/null $FILES | grep -oE "env\('[A-Z0-9_]+'[[:space:]]*\)" | sed -E "s/env\('([A-Z0-9_]+)'.*/\1/" | sort -u); do
    grep -qE "^$key=" .env || MISSING="$MISSING $key"
  done
  if [ -n "$MISSING" ]; then
    echo ""
    lenv_note "config/ reads these with no default, and .env does not set them. Ask the team for the values:"
    for key in $MISSING; do
      lenv_note "  $key"
    done
  fi
fi

echo ""
if [ -n "$BUILD_FAILED" ]; then
  lenv_note "The front end build failed (above). The app runs, without its compiled styles and scripts."
  lenv_note "An old build may need an older Node: lenv update --node=18 (or 20, 22), lando rebuild -y,"
  lenv_note "then lando laravel-setup again."
  exit 1
fi
lenv_ok "The app is set up: $(lenv_url https://__PROJECT_NAME__.lndo.site)"
lenv_say "Tests: lando artisan test"
lenv_say "Emails: $(lenv_url http://mail.__PROJECT_NAME__.lndo.site)"
