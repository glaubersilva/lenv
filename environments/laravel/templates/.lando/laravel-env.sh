# Sourced by laravel-install.sh and laravel-setup.sh: point the app's .env at this Lando
# environment (the database service, Mailpit, the site address and, with Redis, the recipe's
# cache service). Other lines of .env stay as they are.

# Set KEY=value in .env, replacing the line (commented or not) or adding it.
# Lenv's messages, set apart from the output of the installer, Composer and npm. On a terminal
# (and without NO_COLOR) the [lenv] tag is cyan; a step is bold, a note to read is yellow, an
# error red and the result green, and an address is a link you can click. Without a terminal
# they are plain text.
LENV_LINKS=""
if [ -t 1 ] && [ -z "${NO_COLOR:-}" ]; then
  LENV_LINKS="yes"
  LENV_TAG=$(printf '\033[1;36m[lenv]\033[0m')
  LENV_BOLD=$(printf '\033[1m'); LENV_YELLOW=$(printf '\033[1;33m')
  LENV_RED=$(printf '\033[1;31m'); LENV_GREEN=$(printf '\033[1;32m'); LENV_RESET=$(printf '\033[0m')
else
  LENV_TAG="[lenv]"; LENV_BOLD=""; LENV_YELLOW=""; LENV_RED=""; LENV_GREEN=""; LENV_RESET=""
fi
lenv_say()   { echo "$LENV_TAG $*"; }
lenv_step()  { echo "$LENV_TAG ${LENV_BOLD}$*${LENV_RESET}"; }
lenv_note()  { echo "$LENV_TAG ${LENV_YELLOW}$*${LENV_RESET}"; }
lenv_error() { echo "$LENV_TAG ${LENV_RED}$*${LENV_RESET}"; }
lenv_ok()    { echo "$LENV_TAG ${LENV_GREEN}$*${LENV_RESET}"; }
# An address, as a terminal hyperlink (OSC 8) on a terminal. Keep it whole and away from
# punctuation, so a terminal that finds links by itself opens the right one too.
lenv_url() {
  if [ -n "$LENV_LINKS" ]; then
    printf '\033]8;;%s\033\\%s\033]8;;\033\\' "$1" "$1"
  else
    printf '%s' "$1"
  fi
}

set_env() {
  if grep -qE "^#? *$1=" .env; then
    sed -i -E "s|^#? *$1=.*|$1=$2|" .env
  else
    printf '%s=%s\n' "$1" "$2" >> .env
  fi
}

point_env_at_lando() {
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

  # Redis, when the environment has it (lenv new / lenv update). The session stays where it is.
  if [ "__REDIS__" = "yes" ]; then
    set_env REDIS_HOST cache
    # Laravel 10 and older call the cache key CACHE_DRIVER; newer apps, CACHE_STORE.
    if grep -qE "^#? *CACHE_DRIVER=" .env; then
      set_env CACHE_DRIVER redis
    else
      set_env CACHE_STORE redis
    fi
    set_env QUEUE_CONNECTION redis
  fi
}

# Lenv's diagnostic pages, copied from .lando/ into public/, the web root. They answer only inside
# Lando (LANDO=ON), and .git/info/exclude keeps them out of git.
copy_diagnostic_pages() {
  [ -d public ] || return 0
  cp .lando/lenv-phpinfo.php .lando/lenv-xdebuginfo.php public/
  lenv_say "Diagnostic pages: $(lenv_url https://__PROJECT_NAME__.lndo.site/lenv-phpinfo.php) and $(lenv_url https://__PROJECT_NAME__.lndo.site/lenv-xdebuginfo.php)"
}
