#!/usr/bin/env bash
# Installs the built package on a fresh Joomla site in Docker and opens every screen (admin-smoke.cjs).
# The site and its database are removed at the end. Needs Docker and Playwright.
# usage: build/ci-site.sh <joomla image, e.g. joomla:5.3-php8.1-apache> <expected version, e.g. 5.3> [port]
set -euo pipefail

image=$1; expected=$2; port=${3:-8099}
cd "$(dirname "$0")/.."
id="smxci$$"; site="$id-site"; db="$id-db"; net="$id-net"
# Throwaway password: the site exists only during this run.
pass="Ci-$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')"

cleanup() {
  docker rm -f -v "$site" "$db" >/dev/null 2>&1 || true
  docker network rm "$net" >/dev/null 2>&1 || true
}
trap cleanup EXIT

docker network create "$net" >/dev/null
docker run -d --name "$db" --network "$net" -e MYSQL_ROOT_PASSWORD="$pass" -e MYSQL_DATABASE=joomla \
  -e MYSQL_USER=joomla -e MYSQL_PASSWORD="$pass" mysql:8.0 >/dev/null
for _ in $(seq 1 60); do
  docker exec -e MYSQL_PWD="$pass" "$db" mysql -h127.0.0.1 -ujoomla -e 'SELECT 1' joomla >/dev/null 2>&1 && break
  sleep 2
done

docker run -d --name "$site" --network "$net" -p "127.0.0.1:$port:80" -e JOOMLA_DB_HOST="$db" -e JOOMLA_DB_USER=joomla \
  -e JOOMLA_DB_PASSWORD="$pass" -e JOOMLA_DB_NAME=joomla "$image" >/dev/null
# The image copies Joomla first and starts the web server after that, so an answer means the files are complete.
ready=
for _ in $(seq 1 60); do curl -s -o /dev/null "http://127.0.0.1:$port/" && { ready=1; break; }; sleep 2; done
[ -n "$ready" ] || { echo "The site did not start" >&2; exit 1; }

joomla() { docker exec -u www-data "$site" php "$@"; }

joomla installation/joomla.php install --site-name=CI --admin-user=Admin --admin-username=admin --admin-password="$pass" \
  --admin-email=admin@example.test --db-type=mysqli --db-host="$db" --db-user=joomla --db-pass="$pass" --db-name=joomla \
  --db-prefix=ci_ --db-encryption=0 -n

# The image tag must hold the version it promises, or the check proves nothing.
version=$(joomla -r 'define("_JEXEC", 1); define("JPATH_PLATFORM", 1); require "libraries/src/Version.php"; echo (new Joomla\CMS\Version())->getShortVersion();')
echo "Joomla $version, $(joomla -r 'echo "PHP " . PHP_VERSION;')"
case $version in "$expected".*) ;; *) echo "Expected Joomla $expected" >&2; exit 1 ;; esac

docker cp dist/pkg_smanlaytics.zip "$site:/tmp/package.zip"
joomla cli/joomla.php extension:install --path=/tmp/package.zip
joomla cli/joomla.php config:set debug=true error_reporting=maximum
# Tours and statistics dialogs cover the screens.
docker exec -e MYSQL_PWD="$pass" "$db" mysql -ujoomla joomla \
  -e "UPDATE ci_extensions SET enabled = 0 WHERE type = 'plugin' AND folder = 'system' AND element IN ('guidedtours', 'stats', 'privacyconsent')"
joomla cli/joomla.php scheduler:list >/dev/null

JOOMLA_URL="http://localhost:$port" JOOMLA_USER=admin JOOMLA_PASS="$pass" node tests/e2e/admin-smoke.cjs

if docker logs "$site" 2>&1 | grep -E 'PHP (Deprecated|Warning|Notice|Fatal|Parse)' | grep -i smanlaytics; then
  echo "PHP messages from the extension" >&2; exit 1
fi
echo "Joomla $version: all screens open"
