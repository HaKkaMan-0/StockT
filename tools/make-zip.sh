#!/usr/bin/env bash
# 打包交付用的 zip：Git 追蹤的網站檔案、README.md，加上安裝手冊 PDF（不含 .git、tests、config.php、資料庫、金鑰）。
# 用法：先產生 PDF（cd tools && npm install && node make-pdf.js），再 tools/make-zip.sh [commit，預設 HEAD]
#       → dist/StockT-YYYYMMDD.zip
set -euo pipefail
cd "$(dirname "$0")/.."
ref="${1:-HEAD}"
name="StockT-$(date +%Y%m%d)"
pdf="dist/安裝手冊.pdf"
if [ ! -f "$pdf" ] || [ INSTALL.md -nt "$pdf" ]; then
  echo "$pdf 不存在或比 INSTALL.md 舊：先執行 cd tools && npm install && node make-pdf.js" >&2
  exit 1
fi
mkdir -p dist
out="dist/$name.zip"
rm -f "$out"
git archive --format=zip --prefix="$name/" -o "$out" "$ref" -- htdocs stock_data README.md
python3 - "$out" "$pdf" "$name/安裝手冊.pdf" <<'PY'
import sys, zipfile
with zipfile.ZipFile(sys.argv[1], 'a', zipfile.ZIP_DEFLATED) as z:
    z.write(sys.argv[2], sys.argv[3])
PY
# 防呆：不該出現的檔案
bad='config\.php$|\.sqlite|worker\.lock|/tests/|\.git/|INSTALL\.md$'
if python3 -c "import sys,zipfile;[print(n) for n in zipfile.ZipFile(sys.argv[1]).namelist()]" "$out" | grep -Eq "$bad"; then
  echo "zip 裡有不該出現的檔案，停止" >&2
  rm -f "$out"
  exit 1
fi
echo "$out（$(python3 -c "import sys,zipfile;print(len([n for n in zipfile.ZipFile(sys.argv[1]).namelist() if not n.endswith('/')]))" "$out") 個檔案）"
