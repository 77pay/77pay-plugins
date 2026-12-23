#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
name="$(basename "$root")"
version="$(sed -n "s/.*\$this->version = '\([^']*\)'.*/\1/p" "$root/$name.php" | head -1)"
out_dir="$root/dist"
mkdir -p "$out_dir"
out="$out_dir/$name-$version.zip"
rm -f "$out"

cd "$root/.."
zip -r "$out" "$name" -x "$name/dist/*" -x "$name/bin/*" -x "*/.DS_Store"

echo "$out"
