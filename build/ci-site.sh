#!/usr/bin/env bash
# Installs the built package on a fresh Joomla site in Docker and opens every screen (admin-smoke.cjs), then
# uninstalls it, checks that nothing is left, and checks that an update from $UPGRADE_FROM ends with the same tables.
# The site and its database are removed at the end. Needs Docker and Playwright.
# usage: [DB_IMAGE=mariadb:11.4] build/ci-site.sh <joomla image, e.g. joomla:5.3-php8.1-apache> <expected version, e.g. 5.3> [port]
set -euo pipefail

# The published version the update is tested from.
upgrade_from=${UPGRADE_FROM:-1.1.11}
db_image=${DB_IMAGE:-mysql:8.0}
client=mysql; case $db_image in mariadb:*) client=mariadb ;; esac
image=$1; expected=$2; port=${3:-8099}
cd "$(dirname "$0")/.."
id="smxci$$"; site="$id-site"; db="$id-db"; net="$id-net"
# Throwaway password: the site exists only during this run.
pass="Ci-$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')"

tmp=$(mktemp)

cleanup() {
  rm -f "$tmp"
  docker rm -f -v "$site" "$db" >/dev/null 2>&1 || true
  docker network rm "$net" >/dev/null 2>&1 || true
}
trap cleanup EXIT

docker network create "$net" >/dev/null
docker run -d --name "$db" --network "$net" -e MYSQL_ROOT_PASSWORD="$pass" -e MYSQL_DATABASE=joomla \
  -e MYSQL_USER=joomla -e MYSQL_PASSWORD="$pass" "$db_image" >/dev/null
for _ in $(seq 1 60); do
  docker exec -e MYSQL_PWD="$pass" "$db" "$client" -h127.0.0.1 -ujoomla -e 'SELECT 1' joomla >/dev/null 2>&1 && break
  sleep 2
done

docker run -d --name "$site" --network "$net" -p "127.0.0.1:$port:80" -e JOOMLA_DB_HOST="$db" -e JOOMLA_DB_USER=joomla \
  -e JOOMLA_DB_PASSWORD="$pass" -e JOOMLA_DB_NAME=joomla "$image" >/dev/null
# The image copies Joomla first and starts the web server after that, so an answer means the files are complete.
ready=
for _ in $(seq 1 60); do curl -s -o /dev/null "http://127.0.0.1:$port/" && { ready=1; break; }; sleep 2; done
[ -n "$ready" ] || { echo "The site did not start" >&2; exit 1; }

joomla() { docker exec -u www-data "$site" php "$@"; }

query() { docker exec -e MYSQL_PWD="$pass" "$db" "$client" -N -ujoomla joomla -e "$1"; }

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
docker exec -e MYSQL_PWD="$pass" "$db" "$client" -ujoomla joomla \
  -e "UPDATE ci_extensions SET enabled = 0 WHERE type = 'plugin' AND folder = 'system' AND element IN ('guidedtours', 'stats', 'privacyconsent')"
joomla cli/joomla.php scheduler:list >/dev/null

JOOMLA_URL="http://localhost:$port" JOOMLA_USER=admin JOOMLA_PASS="$pass" node tests/e2e/admin-smoke.cjs

if docker logs "$site" 2>&1 | grep -E 'PHP (Deprecated|Warning|Notice|Fatal|Parse)' | grep -i smanlaytics; then
  echo "PHP messages from the extension" >&2; exit 1
fi
echo "Joomla $version: all screens open"

schema() {
  query "SELECT table_name, column_name, column_type, collation_name, is_nullable, column_default FROM information_schema.columns
    WHERE table_schema = 'joomla' AND table_name LIKE 'ci\_smanlaytics\_%' ORDER BY 1, 2;
    SELECT table_name, index_name, seq_in_index, column_name, non_unique FROM information_schema.statistics
    WHERE table_schema = 'joomla' AND table_name LIKE 'ci\_smanlaytics\_%' ORDER BY 1, 2, 3"
}
uninstall() {
  joomla cli/joomla.php extension:remove "$(query "SELECT extension_id FROM ci_extensions WHERE element = 'pkg_smanlaytics'")" -n
  left=$(query "SELECT CONCAT('table ', table_name) FROM information_schema.tables WHERE table_schema = 'joomla' AND table_name LIKE '%smanlaytics%'
    UNION ALL SELECT CONCAT('extension ', element) FROM ci_extensions WHERE element LIKE '%smanlaytics%' OR folder = 'smanlaytics'
    UNION ALL SELECT CONCAT('asset ', name) FROM ci_assets WHERE name LIKE '%smanlaytics%'
    UNION ALL SELECT CONCAT('menu ', title) FROM ci_menu WHERE link LIKE '%smanlaytics%'
    UNION ALL SELECT CONCAT('task ', title) FROM ci_scheduler_tasks WHERE type LIKE 'smanlaytics.%'
    UNION ALL SELECT 'events to log' FROM ci_extensions WHERE element = 'com_actionlogs' AND type = 'component' AND params LIKE '%smanlaytics%'")
  left+=$(docker exec "$site" sh -c 'ls -d administrator/components/com_smanlaytics media/com_smanlaytics plugins/smanlaytics plugins/task/smanlaytics 2>/dev/null || true')
  [ -z "$left" ] || { echo "Left after uninstalling: $left" >&2; exit 1; }
}

fresh=$(schema)
[ -n "$fresh" ] || { echo "The tables were not found" >&2; exit 1; }
uninstall

curl -fsSL --retry 3 -o "$tmp" "https://github.com/aboarken/joomla-smanlaytics/releases/download/v$upgrade_from/pkg_smanlaytics-$upgrade_from.zip"
chmod 644 "$tmp" # mktemp makes it readable by its owner only; the web server user reads it
docker cp "$tmp" "$site:/tmp/previous.zip"
joomla cli/joomla.php extension:install --path=/tmp/previous.zip
joomla cli/joomla.php extension:install --path=/tmp/package.zip
diff <(echo "$fresh") <(schema) || { echo "An update from $upgrade_from ends with other tables than a new installation" >&2; exit 1; }
uninstall
echo "Joomla $version: uninstall leaves nothing, update from $upgrade_from gives the same tables"
