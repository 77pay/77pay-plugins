#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
version="$(sed -n 's:.*<version>\([^<]*\)</version>.*:\1:p' "$root/pay77.xml" | head -1)"
out_dir="$root/dist"
mkdir -p "$out_dir"
out="$out_dir/plg_vmpayment_pay77-$version.zip"
rm -f "$out"

cd "$root"
zip -qr "$out" pay77.php pay77.script.php pay77.xml pay77 language -x "*/.DS_Store"

echo "$out"
