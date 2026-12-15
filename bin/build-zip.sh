#!/usr/bin/env bash
# The zip WordPress installs: the plugin in a `resolvena/` folder, without the
# development files listed in .distignore. The same output locally and in CI.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:-$root/build}"
stage="$out/resolvena"

rm -rf "$stage" "$out/resolvena.zip"
mkdir -p "$stage"

rsync -a --exclude-from="$root/.distignore" "$root/" "$stage/"

version="$(sed -n 's/^ \* Version: *\([0-9.]*\).*/\1/p' "$root/resolvena.php")"
stable="$(sed -n 's/^Stable tag: *\([0-9.]*\).*/\1/p' "$root/readme.txt")"
if [ "$version" != "$stable" ]; then
  echo "resolvena.php says $version but readme.txt's Stable tag says $stable" >&2
  exit 1
fi

(cd "$out" && zip -qr resolvena.zip resolvena)
echo "built $out/resolvena.zip (version $version)"
unzip -l "$out/resolvena.zip" | tail -1
