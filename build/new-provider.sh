#!/usr/bin/env bash
# Creates the skeleton of a provider plugin from the Threads plugin and registers it in the package,
# the installer's list of bundled plugins and the test autoloader.
# Usage: build/new-provider.sh <key> <ClassName> "<Display name>" "<description>"
set -euo pipefail
key=$1; class=$2; label=$3; desc=$4
root=$(cd "$(dirname "$0")/.." && pwd)
src="$root/src/plugins/smanlaytics/threads"
dst="$root/src/plugins/smanlaytics/$key"
[ -e "$dst" ] && { echo "$dst exists" >&2; exit 1; }
mkdir -p "$dst"/{services,src/Extension,src/Provider,language/en-GB}
sed "s/threads/$key/g; s/Threads/$class/g; s/THREADS/${key^^}/g" "$src/threads.xml" > "$dst/$key.xml"
sed "s/threads/$key/g; s/Threads/$class/g" "$src/services/provider.php" > "$dst/services/provider.php"
sed "s/threads/$key/g; s/ThreadsProvider/${class}Provider/g; s/Threads/$class/g" "$src/src/Extension/Threads.php" > "$dst/src/Extension/$class.php"
printf '; Smanlaytics - Social Media Analytics\n; (C) 2026 Smanlaytics Project\n; License GNU General Public License version 2 or later; see LICENSE.txt\n\nPLG_SMANLAYTICS_%s="Social Media Analytics - %s"\nPLG_SMANLAYTICS_%s_XML_DESCRIPTION="%s"\n' "${key^^}" "$label" "${key^^}" "$desc" > "$dst/language/en-GB/plg_smanlaytics_$key.sys.ini"
cp "$dst/language/en-GB/plg_smanlaytics_$key.sys.ini" "$dst/language/en-GB/plg_smanlaytics_$key.ini"
php -r '
[$_, $root, $key, $class] = $argv;
$p = "$root/src/pkg_smanlaytics.xml"; $s = file_get_contents($p);
$s = str_replace("\t</files>", "\t\t<file type=\"plugin\" id=\"$key\" group=\"smanlaytics\">plg_smanlaytics_$key.zip</file>\n\t</files>", $s);
file_put_contents($p, $s);
$p = "$root/src/script.php"; $s = file_get_contents($p);
$s = preg_replace("/(BUNDLED_PLUGINS = \[[^\]]*,\n)(\s*)\]/", "$1$2    \x27$key\x27,\n$2]", $s, 1);
file_put_contents($p, $s);
$p = "$root/tests/phpstan-bootstrap.php"; $s = file_get_contents($p);
$line = sprintf("        %-58s => \x27/src/plugins/smanlaytics/%s/src/\x27,\n", "\x27Smanlaytics\\\\\\\\Plugin\\\\\\\\Smanlaytics\\\\\\\\$class\\\\\\\\\x27", $key);
$s = preg_replace("/(\x27\/src\/plugins\/smanlaytics\/threads\/src\/\x27,\n)/", "$1$line", $s, 1);
file_put_contents($p, $s);
' "$root" "$key" "$class"
echo "Created $dst"
