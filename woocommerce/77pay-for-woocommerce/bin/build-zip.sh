#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
name="$(basename "$root")"
version="$(sed -n 's/^ \* Version: *//p' "$root/$name.php" | head -1)"
out_dir="$root/dist"
mkdir -p "$out_dir"
out="$out_dir/$name-$version.zip"
rm -f "$out"

cd "$root/.."
zip -r "$out" "$name" \
  -x "$name/dist/*" \
  -x "$name/bin/*" \
  -x "$name/.git/*" \
  -x "$name/.gitignore" \
  -x "$name/.distignore" \
  -x "$name/languages/*.po" \
  -x "$name/languages/*.pot" \
  -x "*/.DS_Store"

echo "$out"
