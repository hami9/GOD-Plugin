#!/usr/bin/env bash
# Start the disposable WordPress stack, install WP + the plugin, lint, and run tests.
#   bash tests/run-tests.sh            # all tests
#   bash tests/run-tests.sh schema     # only tests/integration/*schema*.php
#   KEEP=1 bash tests/run-tests.sh     # leave the stack running afterwards
set -euo pipefail
cd "$(dirname "$0")/docker"
export COMPOSE_PROJECT_NAME=godseo-tests
export MSYS_NO_PATHCONV=1

dc() { docker compose "$@"; }
wp() { dc exec -T cli wp --path=/var/www/html "$@"; }

echo "== PHP lint"
dc run --rm --no-deps -T --entrypoint sh cli -c \
  'find /var/www/html/wp-content/plugins/god-seo -name "*.php" -not -path "*/tests/docker/*" -print0 | xargs -0 -n1 php -l | grep -v "^No syntax errors" || true' \
  | tee /dev/stderr | grep -q "Parse error" && { echo "Lint failed"; exit 1; }

echo "== Starting stack"
dc up -d --wait db wordpress cli >/dev/null

for i in $(seq 1 30); do
  wp core version >/dev/null 2>&1 && break
  sleep 2
done

if ! wp core is-installed >/dev/null 2>&1; then
  wp core install --url=http://localhost:8089 --title="GOD Test" --admin_user=admin \
    --admin_password="$(head -c 18 /dev/urandom | base64)" --admin_email=admin@example.test --skip-email >/dev/null
  wp rewrite structure '/%postname%/' >/dev/null
fi

wp plugin activate god-seo >/dev/null
echo "== Running tests"
set +e
wp eval-file wp-content/plugins/god-seo/tests/run.php "${1:-}"
code=$?
set -e

echo "== PHP warnings/errors from plugin (debug.log)"
dc exec -T wordpress sh -c 'test -f /var/www/html/wp-content/debug.log && grep -i "god-seo" /var/www/html/wp-content/debug.log | tail -20 || true'

if [ -z "${KEEP:-}" ]; then dc down -v >/dev/null 2>&1; fi
exit $code
