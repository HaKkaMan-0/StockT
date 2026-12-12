#!/usr/bin/env bash
# 打包「免安裝版」：一個資料夾丟進 XAMPP 的 htdocs、開 Apache 就能用（不用跑任何指令、不用 worker）。
#   - 網站檔案＋data/（config.php、資料庫，data/.htaccess 擋掉瀏覽器；資料庫檔名隨機）
#   - 資料庫已建好：管理員帳號（隨機密碼）、10 組邀請碼
#   - 預設 force_market_open（任何時間都能模擬下單；老師晚上批改也能試）。不要就加 --market-hours
#   - 帳號密碼與邀請碼寫在 dist/<資料夾>-帳號.txt（不放進 zip，另外交給老師）
# 用法：tools/make-portable-zip.sh [資料夾名稱，預設 stockt] [管理員帳號，預設 teacher] [--market-hours]
# 需要：git、php（含 pdo_sqlite）、python3。只打包已 commit 的檔案。
set -euo pipefail
cd "$(dirname "$0")/.."
args=(); hours=0
for a in "$@"; do [ "$a" = "--market-hours" ] && hours=1 || args+=("$a"); done
name="${args[0]:-stockt}"
admin="${args[1]:-teacher}"
[[ "$name" =~ ^[A-Za-z0-9_-]+$ ]] || { echo "資料夾名稱只能用英文、數字、-、_" >&2; exit 1; }

build="dist/build"
site="$build/$name"
rm -rf "$build" && mkdir -p "$site"
git archive HEAD htdocs/stock | tar -x -C "$build"
cp -a "$build/htdocs/stock/." "$site/" && rm -rf "$build/htdocs"

# data/：設定與資料庫
data="$site/data"
mkdir -p "$data"
cat > "$data/.htaccess" <<'HT'
# 設定檔與資料庫：瀏覽器一律不能讀
Require all denied
HT
: > "$data/index.html"
key=$(php -r 'echo base64_encode(random_bytes(32));')
dbname="app-$(php -r 'echo bin2hex(random_bytes(8));').sqlite"
open=$([ $hours = 1 ] && echo false || echo true)
php -r '
  $t = file_get_contents("stock_data/config.example.php");
  $t = str_replace("'"'"'app_key'"'"' => '"'"''"'"',", "'"'"'app_key'"'"' => '"'"'" . $argv[1] . "'"'"',", $t);
  $t = str_replace("__DIR__ . '"'"'/app.sqlite'"'"'", "__DIR__ . '"'"'/" . $argv[2] . "'"'"'", $t);
  $t = str_replace("'"'"'force_market_open'"'"' => false,", "'"'"'force_market_open'"'"' => " . $argv[3] . ",", $t);
  file_put_contents($argv[4], $t);
' "$key" "$dbname" "$open" "$data/config.php"
grep -q "$dbname" "$data/config.php" && grep -q "$key" "$data/config.php" || { echo "config.php 產生失敗" >&2; exit 1; }

out=$(php stock_data/seed.php --data="$data" --yes --admin="$admin")
# 資料庫收乾淨：資料都寫回主檔，不留 -wal、-shm（維持 WAL 模式，網站同時讀寫才不會 database is locked）
php -r '$p = new PDO("sqlite:" . $argv[1]); $p->exec("PRAGMA wal_checkpoint(TRUNCATE)"); if ($p->query("PRAGMA journal_mode")->fetchColumn() !== "wal") exit(1);' "$data/$dbname"
rm -f "$data/$dbname-wal" "$data/$dbname-shm"

password=$(printf '%s\n' "$out" | sed -nE 's/.*已建立管理員 [^，]+，密碼 ([A-Za-z0-9]+)（.*/\1/p')
codes=$(printf '%s\n' "$out" | grep -E '^  [0-9A-F]{10}$' | sed 's/^  //')
[ -n "$password" ] && [ -n "$codes" ] || { echo "seed.php 輸出不如預期：" >&2; printf '%s\n' "$out" >&2; exit 1; }

zip="dist/$name.zip"
rm -f "$zip"
python3 - "$build" "$name" "$zip" <<'PY'
import os, sys, zipfile
build, name, out = sys.argv[1:]
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for root, dirs, files in os.walk(os.path.join(build, name)):
        dirs.sort()
        for f in sorted(files):
            p = os.path.join(root, f)
            z.write(p, os.path.relpath(p, build))
PY

cred="dist/$name-帳號.txt"
{
  echo "StockT 免安裝版（資料夾：$name）"
  echo
  echo "使用方式：把 $name 資料夾整個放進 XAMPP 的 htdocs，啟動 Apache，"
  echo "瀏覽器開 http://localhost/$name/（Apache 用 8080 埠就是 http://localhost:8080/$name/）"
  echo
  echo "管理員帳號：$admin"
  echo "管理員密碼：$password"
  echo "（登入後可在「設定」改密碼；「管理」頁可以產生、停用邀請碼）"
  echo
  echo "邀請碼（每組只能註冊一個帳號，30 天內有效）："
  printf '%s\n' "$codes" | sed 's/^/  /'
  echo
  [ $hours = 1 ] && echo "模擬下單只在台股交易時間（平日 9:00–13:30）。" || echo "任何時間都能模擬下單（設定 force_market_open = true）。"
} > "$cred"
rm -rf "$build"
echo "$zip"
echo "$cred"
