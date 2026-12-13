# Sourced by laravel-install.sh and laravel-setup.sh: point the app's .env at this Lando
# environment (the database service, Mailpit, the site address and, with Redis, the recipe's
# cache service). Other lines of .env stay as they are.

# Set KEY=value in .env, replacing the line (commented or not) or adding it.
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
  echo "[lenv] Diagnostic pages: https://__PROJECT_NAME__.lndo.site/lenv-phpinfo.php and /lenv-xdebuginfo.php"
}
