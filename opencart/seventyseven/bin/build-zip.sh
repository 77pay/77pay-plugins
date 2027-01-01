#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out_dir="$root/dist"
mkdir -p "$out_dir"
out="$out_dir/seventyseven.ocmod.zip"
rm -f "$out"

cd "$root"
zip -r "$out" install.json admin catalog system -x "*/.DS_Store"

echo "$out"
