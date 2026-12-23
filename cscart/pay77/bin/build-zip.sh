#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
version="$(sed -n 's:.*<version>\([^<]*\)</version>.*:\1:p' "$root/app/addons/pay77/addon.xml" | head -1)"
out_dir="$root/dist"
mkdir -p "$out_dir"
out="$out_dir/pay77-cscart-$version.zip"
rm -f "$out"

cd "$root"
zip -qr "$out" app design var -x "*/.DS_Store"

echo "$out"
