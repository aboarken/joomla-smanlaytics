#!/usr/bin/env bash
# Downloads the check tools and Joomla source trees into <folder>, pinned by version and checksum.
# usage: build/ci-tools.sh <folder> <phpunit10|phpunit12|phpstan|phpcs|joomla53|joomla5|joomla6>...
set -euo pipefail

dir=$1; shift
mkdir -p "$dir"

fetch() { # file url sha256
  [ -f "$dir/$1" ] || curl -fsSL --retry 3 -o "$dir/$1" "$2"
  echo "$3  $dir/$1" | sha256sum -c -
}

joomla() { # folder version sha256
  fetch "$1.zip" "https://github.com/joomla/joomla-cms/releases/download/$2/Joomla_$2-Stable-Full_Package.zip" "$3"
  [ -d "$dir/$1/libraries" ] || { mkdir -p "$dir/$1"; unzip -q "$dir/$1.zip" -d "$dir/$1"; }
}

for tool in "$@"; do
  case $tool in
    phpunit10) fetch phpunit10.phar https://phar.phpunit.de/phpunit-10.5.67.phar 0635a0a340df88ea3a2c4e726a0df14160fbb542550a36cbda70921dbd756f95 ;;
    phpunit12) fetch phpunit12.phar https://phar.phpunit.de/phpunit-12.5.50.phar 8992d931a6f4bdf9b7ed6794f048c7279a55f0480793cf706b18bed7cae1377c ;;
    phpstan) fetch phpstan.phar https://github.com/phpstan/phpstan/releases/download/2.4.0/phpstan.phar 1c11abdb3f030d51decea6c533be6d1f7145c672a06bb1213e466857c2a57b76 ;;
    phpcs) fetch phpcs.phar https://github.com/PHPCSStandards/PHP_CodeSniffer/releases/download/3.13.6/phpcs.phar aed4148cee26285a73e694a98d4675b84f81ef86b2581f811d3c402c0d3d7d23 ;;
    joomla53) joomla joomla53 5.3.4 1643df8d1e847a70956bf558b9b5bbaaae157af2422e88977d67580d2184f1c0 ;;
    joomla5) joomla joomla5 5.4.12 d810c9f98449517d0cd6ffc377fe844a63951fdeea3204686e3430cec3968432 ;;
    joomla6) joomla joomla6 6.2.2 1866010a481cd5c089ab14c839849dcc345427343f0b372ad402a92a23ef6263 ;;
    *) echo "Unknown tool: $tool" >&2; exit 2 ;;
  esac
done
