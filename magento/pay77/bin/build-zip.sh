#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
version="$(sed -n 's/.*"version": *"\([^"]*\)".*/\1/p' "$root/composer.json" | head -1)"
out_dir="$root/dist"
mkdir -p "$out_dir"
out="$out_dir/pay77-magento-$version.zip"
rm -f "$out"

stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
mkdir -p "$stage/app/code/Pay77/Payment"
(cd "$root" && tar --exclude=dist --exclude=bin --exclude=.DS_Store -cf - .) | tar -xf - -C "$stage/app/code/Pay77/Payment/"

(cd "$stage" && zip -qr "$out" app)

echo "$out"
