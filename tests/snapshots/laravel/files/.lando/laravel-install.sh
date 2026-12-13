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
"$LARAVEL" new "$TMP" --database=pgsql "$@"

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
set_env APP_NAME '"fx-laravel"'
set_env APP_URL "https://fx-laravel.lndo.site"
set_env DB_CONNECTION pgsql
set_env DB_HOST database
set_env DB_PORT 5432
set_env DB_DATABASE laravel
set_env DB_USERNAME postgres
set_env DB_PASSWORD ""
set_env MAIL_MAILER smtp
set_env MAIL_HOST mail
set_env MAIL_PORT 1025

php artisan config:clear --quiet
php artisan migrate --force

echo ""
echo "[lenv] Laravel is installed: https://fx-laravel.lndo.site"
echo "[lenv] Next: lando composer run dev   (Vite on http://localhost:5173, queue and logs)"
