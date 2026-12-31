#!/usr/bin/env bash
# Checks that the bundled Chart.js is exactly the published file, and that no npm dependency has a known
# security advisory. Needs npm and access to registry.npmjs.org.
# usage: build/check-dependencies.sh
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
bundled="$root/src/com_smanlaytics/media/js/vendor/chart.umd.min.js"
version=$(sed -n 's/^ \* Chart\.js v\([0-9.]*\)$/\1/p' "$bundled")
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"

npm pack --silent "chart.js@$version" >/dev/null
tar xzf "chart.js-$version.tgz"
cmp package/dist/chart.umd.min.js "$bundled"
echo "Chart.js $version is identical to the published package"

# package.json lists Chart.js in the same version, so the advisory check covers it.
grep -q "\"chart.js\": \"$version\"" "$root/package.json" || { echo "package.json lists another Chart.js version" >&2; exit 1; }
cp "$root/package.json" .
npm install --package-lock-only --ignore-scripts --silent
npm audit
