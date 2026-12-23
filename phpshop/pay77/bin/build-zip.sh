#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
version="$(sed -n 's#.*<version>\(.*\)</version>.*#\1#p' "$root/phpshop/modules/pay77/install/module.xml" | head -1)"
out_dir="$root/dist"
mkdir -p "$out_dir"

build() {
  local charset="$1"
  local stage="$out_dir/stage-$charset"
  local out="$out_dir/pay77-phpshop-$version-$charset.zip"
  rm -rf "$stage" "$out"
  mkdir -p "$stage"
  cp -R "$root/phpshop" "$root/UserFiles" "$stage/"
  find "$stage" -name .DS_Store -delete
  if [ "$charset" = "cp1251" ]; then
    find "$stage" -type f \( -name '*.php' -o -name '*.ini' -o -name '*.xml' -o -name '*.tpl' -o -name '*.sql' \) | while read -r f; do
      iconv -f utf-8 -t cp1251 "$f" > "$f.tmp"; mv "$f.tmp" "$f"
    done
    sed -i.bak 's/encoding="utf-8"/encoding="windows-1251"/' "$stage/phpshop/modules/pay77/install/module.xml"
    rm "$stage/phpshop/modules/pay77/install/module.xml.bak"
  fi
  (cd "$stage" && zip -qr "$out" phpshop UserFiles)
  rm -rf "$stage"
  echo "$out"
}

build utf8
build cp1251
