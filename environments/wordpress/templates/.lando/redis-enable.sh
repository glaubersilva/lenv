#!/bin/sh
# Connect WordPress to the Redis service (`cache`): the Redis Object Cache plugin and its
# object-cache.php drop-in. Run by `lando wp-install` and on its own as `lando redis-enable`.
# Safe to run again: every step checks whether it already happened.
#
# The plugin comes from wordpress.org. A download that fails is the one thing that can go wrong
# on a healthy environment, so it says what to run once the network is back, and exits 1.

# LENV_WP is for the tests; in the container it is always WP-CLI.
wp() {
  "${LENV_WP:-/usr/local/bin/wp}" --allow-root --path=/app "$@"
}

if ! wp core is-installed 2>/dev/null; then
  echo "! WordPress is not installed yet. Run: lando wp-install" >&2
  exit 1
fi

echo "[lenv] Pointing WordPress at Redis (host cache, port 6379)..."
wp config set WP_REDIS_HOST cache
wp config set WP_REDIS_PORT 6379 --raw

if ! wp plugin is-installed redis-cache 2>/dev/null; then
  echo "[lenv] Installing the Redis Object Cache plugin..."
  if ! wp plugin install redis-cache; then
    echo "! redis-cache could not be downloaded. Run 'lando redis-enable' to try again." >&2
    exit 1
  fi
fi

wp plugin activate redis-cache
wp redis enable
