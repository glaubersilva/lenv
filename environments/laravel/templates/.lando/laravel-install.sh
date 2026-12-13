#!/bin/sh
# lando laravel-install [--ui=<choice>] [installer options]
#
# Creates the Laravel app in the project folder with the official installer, then points its
# .env at this Lando environment and runs the migrations. Lenv passes the database, which
# belongs to the environment, and asks how the app draws its screens (--ui, explained in
# .lando/ui/choices.txt). Every other option goes to `laravel new` (tests, Boost, npm...).

set -e

cd /app

# The messages (lenv_step, lenv_note...), set_env and point_env_at_lando, shared with laravel-setup.sh.
. /app/.lando/laravel-env.sh

if [ -f artisan ]; then
  lenv_error "There is already an artisan file here: the Laravel app is installed."
  lenv_error "To start over (after an install that stopped halfway, say), delete everything in"
  lenv_error "this folder except .lando.yml and .lando/, then run lando laravel-install again."
  exit 1
fi

# --ui: how the app draws its screens. Taken out of the options before they reach the installer.
# --boost and --no-boost too: Lenv installs Boost itself, after the app is in place (below).
UI=""
BOOST="yes"
for arg do
  shift
  case "$arg" in
    --ui=*) UI="${arg#--ui=}" ;;
    --boost) BOOST="yes" ;;
    --no-boost) BOOST="" ;;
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

# In a terminal, ask with the arrow-key list of .lando/ui/choices.txt; without one, the installer
# decides as before.
if [ -z "$UI" ] && [ -t 0 ]; then
  CHOICE=$(mktemp)
  php /app/.lando/ui/menu.php "$CHOICE"
  UI=$(cat "$CHOICE")
  rm -f "$CHOICE"
fi

case "$UI" in
  inertia-react) set -- --react "$@" ;;
  inertia-vue) set -- --vue "$@" ;;
  inertia-svelte) set -- --svelte "$@" ;;
  livewire) set -- --livewire "$@" ;;
  # No starter kit: --no-interaction makes the installer skip its starter kit question.
  blade|php-react|spa)
    if [ -n "$KIT" ]; then
      lenv_error "--ui=$UI has no starter kit: leave out the starter kit option (--react, --vue, --svelte, --livewire, --using)."
      exit 1
    fi
    set -- --no-interaction "$@"
    ;;
  ""|installer) ;;
  *)
    lenv_error "Unknown --ui=$UI. Choose from: inertia-react, inertia-vue, inertia-svelte, livewire, blade, php-react, spa (see .lando/ui/choices.txt)."
    exit 1
    ;;
esac

lenv_step "Updating the Laravel installer..."
composer global require laravel/installer --no-interaction --quiet
LARAVEL="$(composer global config bin-dir --absolute 2>/dev/null)/laravel"

# The installer refuses a folder that is not empty, and this one has .lando.yml: create the app
# in a temporary folder, then move it here.
TMP=.lenv-laravel-app
rm -rf "$TMP"
# The installer migrates, and Boost boots the app, inside the temporary folder, before Lenv writes
# .env. Laravel reads a variable of the environment before .env, so these point both at Lando's
# database.
export DB_CONNECTION=__DB_CONNECTION__ DB_HOST=database DB_PORT=__DB_PORT__ DB_DATABASE=laravel \
  DB_USERNAME=__DB_USERNAME__ DB_PASSWORD="__DB_PASSWORD__"
# In a terminal, the installer runs boost:install as a background task, with no terminal to ask
# its questions; with no agent file in the app (a starter kit has none), it fails with "Required".
"$LARAVEL" new "$TMP" --database=__DB_CONNECTION__ "$@" --no-boost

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
  lenv_error "The new app has these, and they already exist in the project folder:$CLASH"
  lenv_error "Move them away and run lando laravel-install again (the new app waits in $TMP/"
  lenv_error "and is created again by the next run)."
  exit 1
fi

echo ""
lenv_step "Moving the app to the project folder..."
for item in "$TMP"/* "$TMP"/.[!.]* "$TMP"/..?*; do
  if [ -e "$item" ] || [ -L "$item" ]; then
    mv "$item" .
  fi
done
rmdir "$TMP"
lenv_note "The app is in the project folder, /app (the folder of .lando.yml on your machine)."
lenv_note "Skip the installer's \"cd $TMP\" above: that was its temporary folder, now gone."


lenv_step "Pointing .env at Lando..."
set_env APP_NAME '"__PROJECT_NAME__"'
point_env_at_lando

# Reverb, when the environment has it: install broadcasting in the app. The browser connects to
# wss://reverb.<name>.lndo.site (the Lando proxy, port 443); the app talks to Reverb inside the
# container, on port 8080.
LENV_REVERB="__REVERB__"
if [ "$LENV_REVERB" = "yes" ]; then
  lenv_step "Installing broadcasting with Reverb..."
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
  lenv_step "Installing the API (Sanctum) and the $UI example..."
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
copy_diagnostic_pages

# The admin user, like WordPress's admin / admin. Laravel logs in with the email, so the login is
# admin@lndo.site. It is verified, so a starter kit's email verification lets it in.
ADMIN=""
if php artisan tinker --execute='$user = App\Models\User::firstOrNew(["email" => "admin@lndo.site"]); $user->forceFill(["name" => "Admin", "password" => Illuminate\Support\Facades\Hash::make("admin"), "email_verified_at" => now()])->save();'; then
  ADMIN="yes"
else
  lenv_note "Could not create the admin user (admin@lndo.site, password admin): see the error above."
fi

# Laravel Boost (AI guidelines, skills and its MCP server), unless --no-boost. In a terminal,
# boost:install asks which agents to set up; without one, it takes the agents it finds in the app.
if [ -n "$BOOST" ]; then
  lenv_step "Installing Laravel Boost..."
  composer require laravel/boost --dev --with-all-dependencies --no-interaction --quiet
  BOOST_FAILED=""
  if [ -t 0 ]; then
    php artisan boost:install || BOOST_FAILED="yes"
  else
    php artisan boost:install --no-interaction || BOOST_FAILED="yes"
  fi
  if [ -n "$BOOST_FAILED" ]; then
    lenv_note "Boost is installed, but not set up: it found no AI agent to configure."
    lenv_note "Set it up in a terminal, where it asks which agents to use: lando artisan boost:install"
  fi
fi

if [ "$UI" = "php-react" ] || [ "$UI" = "spa" ]; then
  # The test user of the examples: test@example.com / password.
  php artisan db:seed --force
fi

echo ""
lenv_ok "Laravel is installed: $(lenv_url https://__PROJECT_NAME__.lndo.site)"
if [ -n "$ADMIN" ]; then
  lenv_say "Admin user: admin@lndo.site, password: admin"
fi
case "$UI" in
  php-react)
    lenv_say "Example screen: $(lenv_url https://__PROJECT_NAME__.lndo.site/example)"
    lenv_say "Its API: $(lenv_url https://__PROJECT_NAME__.lndo.site/api/example)"
    lenv_say "API key for /api/example/private: lando artisan example:api-key test@example.com --ability=example:read"
    lenv_say "Next: lando composer run dev   (keep it running: Vite, the queue and the logs)"
    lenv_note "Vite answers only while lando composer run dev runs: $(lenv_url http://localhost:__VITE_PORT__)"
    ;;
  spa)
    lenv_say "The React app is in frontend/. Its API: $(lenv_url https://__PROJECT_NAME__.lndo.site/api)"
    lenv_say "Next: cd frontend && lando npm run dev   (keep it running; log in as test@example.com, password: password)"
    lenv_note "The React app answers only while lando npm run dev runs in frontend/: $(lenv_url http://localhost:__VITE_PORT__)"
    ;;
  *)
    lenv_say "Next: lando composer run dev   (keep it running: Vite, the queue and the logs)"
    lenv_note "Vite answers only while lando composer run dev runs: $(lenv_url http://localhost:__VITE_PORT__)"
    ;;
esac
if [ "$LENV_REVERB" = "yes" ]; then
  lenv_say "      lando reverb            (WebSockets on wss://reverb.__PROJECT_NAME__.lndo.site)"
fi
