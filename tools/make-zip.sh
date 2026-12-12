#!/usr/bin/env bash
# 打包交付用的 zip：只放 Git 追蹤的網站檔案與文件（不含 .git、tests、config.php、資料庫、金鑰）。
# 用法：tools/make-zip.sh [commit，預設 HEAD]  → dist/StockT-YYYYMMDD.zip
set -euo pipefail
cd "$(dirname "$0")/.."
ref="${1:-HEAD}"
name="StockT-$(date +%Y%m%d)"
mkdir -p dist
out="dist/$name.zip"
rm -f "$out"
git archive --format=zip --prefix="$name/" -o "$out" "$ref" -- htdocs stock_data README.md INSTALL.md
# 防呆：不該出現的檔案
if unzip -l "$out" | grep -Eq 'config\.php$|\.sqlite|worker\.lock|/tests/|\.git/'; then
  echo "zip 裡有不該出現的檔案，停止" >&2
  unzip -l "$out" | grep -E 'config\.php$|\.sqlite|worker\.lock|/tests/|\.git/' >&2
  rm -f "$out"
  exit 1
fi
echo "$out（$(unzip -l "$out" | tail -1 | awk '{print $2}') 個檔案）"
