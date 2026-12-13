#!/bin/sh
# lando laravel-install [--ui=<choice>] [installer options]
#
# Creates the Laravel app in the project folder with the official installer, then points its
# .env at this Lando environment and runs the migrations. Lenv passes the database, which
# belongs to the environment, and asks how the app draws its screens (--ui, explained in
# .lando/ui/choices.txt). Every other option goes to `laravel new` (tests, Boost, npm...).

set -e

cd /app

if [ -f artisan ]; then
  echo "[lenv] There is already an artisan file here: the Laravel app is installed."
  echo "[lenv] To start over (after an install that stopped halfway, say), delete everything in"
  echo "[lenv] this folder except .lando.yml and .lando/, then run lando laravel-install again."
  exit 1
fi

# --ui: how the app draws its screens. Taken out of the options before they reach the installer.
UI=""
for arg do
  shift
  case "$arg" in
    --ui=*) UI="${arg#--ui=}" ;;
    *) set -- "$@" "$arg" ;;
  esac
done

# A starter kit option given to the installer already answers the question.
KIT=""
case " $* " in
  *" --react "*|*" --vue "*|*" --svelte "*|*" --livewire "*|*" --using="*) KIT="yes" ;;
esac
if [ -z "$UI" ] && [ -n "$KIT" ]; then
  UI="installer"
fi

# In a terminal, explain the choices and ask; without one, the installer decides as before.
if [ -z "$UI" ] && [ -t 0 ]; then
  cat /app/.lando/ui/choices.txt
  printf "Screens [inertia-react]: "
  read -r UI
  UI="${UI:-inertia-react}"
fi

case "$UI" in
  inertia-react) set -- --react "$@" ;;
  inertia-vue) set -- --vue "$@" ;;
  inertia-svelte) set -- --svelte "$@" ;;
  livewire) set -- --livewire "$@" ;;
  # No starter kit: --no-interaction makes the installer skip its starter kit question.
  blade|php-react|spa)
    if [ -n "$KIT" ]; then
      echo "[lenv] --ui=$UI has no starter kit: leave out the starter kit option (--react, --vue, --svelte, --livewire, --using)."
      exit 1
    fi
    set -- --no-interaction "$@"
    ;;
  ""|installer) ;;
  *)
    echo "[lenv] Unknown --ui=$UI. Choose from: inertia-react, inertia-vue, inertia-svelte, livewire, blade, php-react, spa (see .lando/ui/choices.txt)."
    exit 1
    ;;
esac

echo "[lenv] Updating the Laravel installer..."
composer global require laravel/installer --no-interaction --quiet
LARAVEL="$(composer global config bin-dir --absolute 2>/dev/null)/laravel"

# The installer refuses a folder that is not empty, and this one has .lando.yml: create the app
# in a temporary folder, then move it here.
TMP=.lenv-laravel-app
rm -rf "$TMP"
"$LARAVEL" new "$TMP" --database=__DB_CONNECTION__ "$@"

# Nothing of yours is overwritten: when an entry of the new app already exists here, stop
# before moving anything, so the command can run again.
CLASH=""
for item in "$TMP"/* "$TMP"/.[!.]* "$TMP"/..?*; do
  name="${item##*/}"
  if [ -e "$item" ] && { [ -e "$name" ] || [ -L "$name" ]; }; then
    CLASH="$CLASH $name"
  fi
done
if [ -n "$CLASH" ]; then
  echo "[lenv] The new app has these, and they already exist in the project folder:$CLASH"
  echo "[lenv] Move them away and run lando laravel-install again (the new app waits in $TMP/"
  echo "[lenv] and is created again by the next run)."
  exit 1
fi

echo "[lenv] Moving the app to the project folder..."
for item in "$TMP"/* "$TMP"/.[!.]* "$TMP"/..?*; do
  if [ -e "$item" ] || [ -L "$item" ]; then
    mv "$item" .
  fi
done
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

# php-react and spa: an API with Sanctum, and Lenv's example (.lando/ui/apply.php).
if [ "$UI" = "php-react" ] || [ "$UI" = "spa" ]; then
  echo "[lenv] Installing the API (Sanctum) and the $UI example..."
  php artisan install:api --no-interaction
  php /app/.lando/ui/apply.php "$UI"
fi

if [ "$UI" = "php-react" ]; then
  npm install --no-audit --no-fund
  npm install --no-audit --no-fund react react-dom
  npm install --no-audit --no-fund --save-dev @vitejs/plugin-react
  npm run build
fi

if [ "$UI" = "spa" ]; then
  (
    cd frontend
    npm install --no-audit --no-fund react react-dom react-router-dom
    npm install --no-audit --no-fund --save-dev vite @vitejs/plugin-react
    npm run build
  )
fi

php artisan config:clear --quiet
php artisan migrate --force

if [ "$UI" = "php-react" ] || [ "$UI" = "spa" ]; then
  # The test user of the examples: test@example.com / password.
  php artisan db:seed --force
fi

echo ""
echo "[lenv] Laravel is installed: https://__PROJECT_NAME__.lndo.site"
case "$UI" in
  php-react)
    echo "[lenv] Example screen: https://__PROJECT_NAME__.lndo.site/example (API: /api/example)"
    echo "[lenv] API key for /api/example/private: lando artisan example:api-key test@example.com --ability=example:read"
    echo "[lenv] Next: lando composer run dev   (Vite on http://localhost:__VITE_PORT__, queue and logs)"
    ;;
  spa)
    echo "[lenv] The React app is in frontend/. API: https://__PROJECT_NAME__.lndo.site/api"
    echo "[lenv] Next: cd frontend && lando npm run dev   (http://localhost:__VITE_PORT__, log in as test@example.com / password)"
    ;;
  *)
    echo "[lenv] Next: lando composer run dev   (Vite on http://localhost:__VITE_PORT__, queue and logs)"
    ;;
esac
if [ "$LENV_REVERB" = "yes" ]; then
  echo "[lenv]       lando reverb            (WebSockets on wss://reverb.__PROJECT_NAME__.lndo.site)"
fi
