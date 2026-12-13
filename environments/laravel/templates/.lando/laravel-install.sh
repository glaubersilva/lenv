#!/bin/sh
# lando laravel-install [installer options]
#
# Creates the Laravel app in the project folder with the official installer, then points its
# .env at this Lando environment and runs the migrations. Every option goes to `laravel new`
# (starter kit, tests, Boost, npm...); lenv only passes the database, which belongs to the
# environment. Without options, the installer asks its own questions.

set -e

cd /app

if [ -f artisan ]; then
  echo "[lenv] There is already an artisan file here: the Laravel app is installed."
  exit 1
fi

echo "[lenv] Updating the Laravel installer..."
composer global require laravel/installer --no-interaction --quiet
LARAVEL="$(composer global config bin-dir --absolute 2>/dev/null)/laravel"

# The installer refuses a folder that is not empty, and this one has .lando.yml: create the app
# in a temporary folder, then move it here.
TMP=.lenv-laravel-app
rm -rf "$TMP"
"$LARAVEL" new "$TMP" --database=__DB_CONNECTION__ "$@"

echo "[lenv] Moving the app to the project folder..."
find "$TMP" -mindepth 1 -maxdepth 1 -exec mv {} . \;
rmdir "$TMP"

# Set KEY=value in .env, replacing the line (commented or not) or adding it.
set_env() {
  if grep -qE "^#? *$1=" .env; then
    sed -i -E "s|^#? *$1=.*|$1=$2|" .env
  else
    printf '%s=%s\n' "$1" "$2" >> .env
  fi
}

echo "[lenv] Pointing .env at Lando..."
set_env APP_NAME '"__PROJECT_NAME__"'
set_env APP_URL "https://__PROJECT_NAME__.lndo.site"
set_env DB_CONNECTION __DB_CONNECTION__
set_env DB_HOST database
set_env DB_PORT __DB_PORT__
set_env DB_DATABASE laravel
set_env DB_USERNAME __DB_USERNAME__
set_env DB_PASSWORD "__DB_PASSWORD__"
set_env MAIL_MAILER smtp
set_env MAIL_HOST mail
set_env MAIL_PORT 1025

# Redis, when the environment has it (lenv new / lenv update): the recipe's `cache` service.
# The session stays in the database.
LENV_REDIS="__REDIS__"
if [ "$LENV_REDIS" = "yes" ]; then
  set_env REDIS_HOST cache
  set_env CACHE_STORE redis
  set_env QUEUE_CONNECTION redis
fi

# Reverb, when the environment has it: install broadcasting in the app. The browser connects to
# wss://reverb.<name>.lndo.site (the Lando proxy, port 443); the app talks to Reverb inside the
# container, on port 8080.
LENV_REVERB="__REVERB__"
if [ "$LENV_REVERB" = "yes" ]; then
  echo "[lenv] Installing broadcasting with Reverb..."
  # The command installs its npm packages in TTY mode; `script` gives it a terminal when
  # laravel-install runs without one (e.g. from a script).
  script -qec "php artisan install:broadcasting --reverb --no-interaction" /dev/null
  set_env REVERB_SERVER_HOST 0.0.0.0
  set_env REVERB_SERVER_PORT 8080
  set_env REVERB_HOST localhost
  set_env REVERB_PORT 8080
  set_env REVERB_SCHEME http
  set_env VITE_REVERB_HOST reverb.__PROJECT_NAME__.lndo.site
  set_env VITE_REVERB_PORT 443
  set_env VITE_REVERB_SCHEME https
  if [ -d node_modules ]; then
    npm run build
  fi
fi

php artisan config:clear --quiet
php artisan migrate --force

echo ""
echo "[lenv] Laravel is installed: https://__PROJECT_NAME__.lndo.site"
echo "[lenv] Next: lando composer run dev   (Vite on http://localhost:5173, queue and logs)"
if [ "$LENV_REVERB" = "yes" ]; then
  echo "[lenv]       lando reverb            (WebSockets on wss://reverb.__PROJECT_NAME__.lndo.site)"
fi
