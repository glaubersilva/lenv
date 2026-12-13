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
    # The value goes into a sed replacement: \, & and the | delimiter are escaped, so a password
    # of the team's file reaches .env as it is.
    value=$(printf '%s' "$2" | sed -e 's/[\\&|]/\\&/g')
    sed -i -E "s|^#? *$1=.*|$1=$value|" .env
  else
    printf '%s=%s\n' "$1" "$2" >> .env
  fi
}

# The database as Lando runs it, one value per line: the connection, host, port, database, user
# and password. Lando describes its services in LANDO_INFO; in an app with its own .lando.yml,
# the database and its credentials are the team's. Nothing when LANDO_INFO has no database.
lando_database() {
  php -r '
    $info = json_decode((string) getenv("LANDO_INFO"), true);
    $db   = is_array($info) ? ($info["database"] ?? null) : null;
    if (!is_array($db) || !isset($db["creds"])) {
        exit(1);
    }
    $type = (string) ($db["type"] ?? "");
    $connection = strpos($type, "postgres") !== false ? "pgsql" : (strpos($type, "mariadb") !== false ? "mariadb" : "mysql");
    echo implode("\n", [$connection, $db["internal_connection"]["host"] ?? "database", $db["internal_connection"]["port"] ?? "",
        $db["creds"]["database"] ?? "", $db["creds"]["user"] ?? "", $db["creds"]["password"] ?? ""]), "\n";
  ' 2>/dev/null
}

point_env_at_lando() {
  set_env APP_URL "https://__PROJECT_NAME__.lndo.site"

  # The database Lando runs; Lenv's own settings when LANDO_INFO does not say.
  DB_INFO=$(lando_database) || DB_INFO=""
  if [ -n "$DB_INFO" ]; then
    LENV_DB_CONNECTION=$(printf '%s\n' "$DB_INFO" | sed -n 1p)
    LENV_DB_HOST=$(printf '%s\n' "$DB_INFO" | sed -n 2p)
    LENV_DB_PORT=$(printf '%s\n' "$DB_INFO" | sed -n 3p)
    LENV_DB_DATABASE=$(printf '%s\n' "$DB_INFO" | sed -n 4p)
    LENV_DB_USERNAME=$(printf '%s\n' "$DB_INFO" | sed -n 5p)
    LENV_DB_PASSWORD=$(printf '%s\n' "$DB_INFO" | sed -n 6p)
  else
    LENV_DB_CONNECTION=__DB_CONNECTION__ LENV_DB_HOST=database LENV_DB_PORT=__DB_PORT__
    LENV_DB_DATABASE=laravel LENV_DB_USERNAME=__DB_USERNAME__ LENV_DB_PASSWORD="__DB_PASSWORD__"
  fi
  # Laravel 10 and older have no mariadb connection: MariaDB goes through mysql there.
  if [ "$LENV_DB_CONNECTION" = "mariadb" ] && ! grep -q "'mariadb'" config/database.php 2>/dev/null; then
    LENV_DB_CONNECTION=mysql
  fi
  set_env DB_CONNECTION "$LENV_DB_CONNECTION"
  set_env DB_HOST "$LENV_DB_HOST"
  set_env DB_PORT "$LENV_DB_PORT"
  set_env DB_DATABASE "$LENV_DB_DATABASE"
  set_env DB_USERNAME "$LENV_DB_USERNAME"
  set_env DB_PASSWORD "$LENV_DB_PASSWORD"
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
