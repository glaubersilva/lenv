#!/bin/sh
# Keep Composer's GitHub credential in step with GITHUB_TOKEN. Run on the first start and on every
# `lando rebuild -y`. With FrankenPHP it is run on every start.
#
# With a token it is stored. Without one, any stored credential is removed. An older Lenv stored an
# empty token here, and a rebuild keeps the container's home, so that empty credential stayed and
# made every download from GitHub fail with "Bad credentials".

command -v composer >/dev/null 2>&1 || exit 0

if [ -n "${GITHUB_TOKEN:-}" ]; then
  composer config -g github-oauth.github.com "$GITHUB_TOKEN"
else
  composer config -g --unset github-oauth.github.com 2>/dev/null || true
fi
