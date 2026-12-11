#!/usr/bin/env bash
# Builds perysee.zip as PrestaShop expects it: a perysee/ folder with the module, without the development files.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/perysee"
cp -R "$root/perysee.php" "$root/config.xml" "$root/index.php" "$root/LICENSE.md" "$root/src" "$work/perysee/"
[ -f "$root/logo.png" ] && cp "$root/logo.png" "$work/perysee/"
if command -v zip >/dev/null; then (cd "$work" && zip -qr "$root/perysee.zip" perysee); else (cd "$work" && python3 -m zipfile -c "$root/perysee.zip" perysee); fi
echo "perysee.zip"
