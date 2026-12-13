#!/usr/bin/env bash
# 打包「免安裝版」：一個資料夾丟進 XAMPP 的 htdocs、開 Apache 就能用（不用跑任何指令、不用 worker、不用網路）。
#   - 網站檔案＋data/（config.php、SQLite 資料庫；data/.htaccess 擋掉瀏覽器；資料庫檔名隨機）
#   - 資料庫已建好：管理員帳號（隨機密碼）、10 組邀請碼、證交所最近一個交易日的全市場收盤（跑馬燈用）
#   - 預設 force_market_open = true（任何時間都能模擬下單；老師晚上批改也能試）
#   - zip 最上層有「給老師的說明.txt」；帳號密碼與邀請碼寫在 dist/<資料夾>-帳號.txt（不放進 zip，另外交給老師）
#
# 用法：tools/make-portable-zip.sh [資料夾名稱，預設 stockt] [管理員帳號，預設 teacher] [選項]
#   --twse-json=檔案       連不到證交所時，用瀏覽器存下來的 STOCK_DAY_ALL JSON
#                          （https://openapi.twse.com.tw/v1/exchangeReport/STOCK_DAY_ALL 另存新檔）
#   --allow-mock-ticker    抓不到證交所收盤也照樣打包（跑馬燈會標「模擬資料」）
#   --market-hours         只有台股交易時間能模擬下單（force_market_open = false）
# 需要：git、php（含 pdo_sqlite、curl）、python3。只打包已 commit 的檔案。
set -euo pipefail
cd "$(dirname "$0")/.."
args=(); hours=0; mockok=0; twsejson=""
for a in "$@"; do
  case "$a" in
    --market-hours) hours=1 ;;
    --allow-mock-ticker) mockok=1 ;;
    --twse-json=*) twsejson="${a#--twse-json=}" ;;
    --*) echo "不認得的選項：$a" >&2; exit 1 ;;
    *) args+=("$a") ;;
  esac
done
name="${args[0]:-stockt}"
admin="${args[1]:-teacher}"
[[ "$name" =~ ^[A-Za-z0-9_-]+$ ]] || { echo "資料夾名稱只能用英文、數字、-、_" >&2; exit 1; }
if [ -n "$twsejson" ]; then
  [ -f "$twsejson" ] || { echo "找不到 $twsejson" >&2; exit 1; }
  twsejson="$(cd "$(dirname "$twsejson")" && pwd)/$(basename "$twsejson")"
fi

build="dist/build"
site="$build/$name"
rm -rf "$build" && mkdir -p "$site"
git archive HEAD htdocs/stock | tar -x -C "$build"
cp -a "$build/htdocs/stock/." "$site/" && rm -rf "$build/htdocs"

# ---------------------------------------------------------------- data/：設定與資料庫
data="$site/data"
mkdir -p "$data"
cat > "$data/.htaccess" <<'HT'
# 設定檔與資料庫：瀏覽器一律不能讀
Require all denied
HT
: > "$data/index.html"
dbname="app-$(php -r 'echo bin2hex(random_bytes(8));').sqlite"
open=$([ $hours = 1 ] && echo false || echo true)
php -- "$dbname" "$open" "$data/config.php" <<'PHP'
<?php
// config.example.php → 免安裝版的 config.php：填入隨機 app_key、隨機資料庫檔名、force_market_open；中文註解保留
[, $dbname, $open, $out] = $argv;
$t = file_get_contents('stock_data/config.example.php');
$key = base64_encode(random_bytes(32));
$rep = [
    "// 由 seed.php 自動複製成 config.php 並填好 app_key。config.php 已列在 .gitignore，不會進 Git。\n" =>
        "// StockT 免安裝版設定檔（用記事本打開，改完存檔，重新整理網頁就生效）。\n"
      . "//\n"
      . "// 可以改的：\n"
      . "//   initial_cash       新帳號的模擬資金（已經註冊的帳號要在「設定」重設模擬帳戶才會套用）\n"
      . "//   invite_days        使用者在設定頁產生的邀請碼幾天有效\n"
      . "//   force_market_open  true = 任何時間都能模擬下單（預設）；false = 只有台股交易時間\n"
      . "//   holidays           國定休市日，例如 '2027-01-01'（force_market_open 為 false 時才有作用）\n"
      . "// 不要改：app_key（改了富果金鑰會解不開）、db_path（改了會找不到資料庫）。其他欄位也建議不要動。\n",
    "    'app_key' => ''," => "    'app_key' => '$key', // 不要改",
    "    'db_path' => __DIR__ . '/app.sqlite'," => "    'db_path' => __DIR__ . '/$dbname', // 不要改",
    "    'force_market_open' => false," => "    'force_market_open' => $open,",
];
foreach ($rep as $a => $b) {
    if (substr_count($t, $a) !== 1) {
        fwrite(STDERR, "config.example.php 找不到要替換的這一段：$a\n");
        exit(1);
    }
    $t = str_replace($a, $b, $t);
}
file_put_contents($out, $t);
PHP
php -l "$data/config.php" >/dev/null

out=$(php stock_data/seed.php --data="$data" --yes --admin="$admin")
password=$(printf '%s\n' "$out" | sed -nE 's/.*已建立管理員 [^，]+，密碼 ([A-Za-z0-9]+)（.*/\1/p')
codes=$(printf '%s\n' "$out" | grep -E '^  [0-9A-F]{10}$' | sed 's/^  //')
[ -n "$password" ] && [ -n "$codes" ] || { echo "seed.php 輸出不如預期：" >&2; printf '%s\n' "$out" >&2; exit 1; }

# ---------------------------------------------------------------- 證交所收盤（跑馬燈；老師電腦不用連網）
if twse=$(php stock_data/seed.php twse --data="$data" ${twsejson:+--twse-json="$twsejson"} 2>&1); then
  tkdate=$(printf '%s\n' "$twse" | sed -nE 's/^證交所收盤：([0-9-]+)，.*/\1/p')
  echo "$twse"
elif [ $mockok = 1 ]; then
  tkdate="（沒有證交所資料，跑馬燈顯示模擬資料）"
  echo "抓不到證交所收盤（$twse），因為有 --allow-mock-ticker 照樣打包" >&2
else
  echo "抓不到證交所收盤：$twse" >&2
  echo "可以用瀏覽器打開 https://openapi.twse.com.tw/v1/exchangeReport/STOCK_DAY_ALL 另存成 JSON，" >&2
  echo "再加上 --twse-json=檔案 重新打包；或加 --allow-mock-ticker 讓跑馬燈用模擬資料。" >&2
  exit 1
fi

# 資料庫收乾淨：資料都寫回主檔，不留 -wal、-shm（維持 WAL 模式，網站同時讀寫才不會 database is locked）
php -r '$p = new PDO("sqlite:" . $argv[1]); $p->exec("PRAGMA wal_checkpoint(TRUNCATE)"); if ($p->query("PRAGMA journal_mode")->fetchColumn() !== "wal") exit(1);' "$data/$dbname"
rm -f "$data/$dbname-wal" "$data/$dbname-shm"

# ---------------------------------------------------------------- 給老師的說明（Windows 記事本：UTF-8 BOM、CRLF）
readme="$build/給老師的說明.txt"
{
  printf '\xEF\xBB\xBF'
  cat <<TXT
StockT 台股看盤與模擬下單（期末專題）

【開啟方式】
1. 把「$name」資料夾整個放進 XAMPP 的 htdocs（例如 C:\\xampp\\htdocs\\$name）。
2. XAMPP Control Panel 啟動 Apache。MySQL 開不開都可以，這個網站沒有用到 MySQL。
3. 瀏覽器開 http://localhost:8080/$name/
   （Apache 用 80 埠的話是 http://localhost/$name/）
4. 帳號密碼在學生另外提供的「$name-帳號.txt」。

【不需要做的事】
- 不用開 phpMyAdmin、不用建資料庫、不用匯入 SQL。
- 不用執行任何指令。

【資料放在哪裡】
- 資料庫是 SQLite，一個檔案，在「$name\\data」資料夾裡，已經建好帳號和資料。
- 設定檔是「$name\\data\\config.php」，用記事本打開，最上面有可以改的項目說明。
- data 資料夾已設定成瀏覽器不能讀取，請和網站放在一起，不要刪除。

【說明】
- 看盤頁的價格是模擬行情（畫面上標「模擬行情」），任何時間都能模擬下單。
- 首頁跑馬燈是臺灣證券交易所的收盤價（$tkdate），打包時已放進資料庫，不需要網路。
- 如果畫面出現「PHP 沒有開啟 SQLite」：用記事本打開 XAMPP 的 php\\php.ini，
  把「;extension=pdo_sqlite」開頭的分號刪掉，存檔後在 XAMPP Control Panel 重新啟動 Apache。
TXT
} | sed 's/$/\r/' > "$readme"
# BOM 放在第一行前面，sed 加的 \r 不影響
[ $hours = 1 ] && sed -i 's/任何時間都能模擬下單。/只有台股交易時間（平日 9:00–13:30）能模擬下單。/' "$readme"

zip="dist/$name.zip"
rm -f "$zip"
python3 - "$build" "$name" "$zip" <<'PY'
import os, sys, zipfile
build, name, out = sys.argv[1:]
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    z.write(os.path.join(build, '給老師的說明.txt'), '給老師的說明.txt')
    for root, dirs, files in os.walk(os.path.join(build, name)):
        dirs.sort()
        for f in sorted(files):
            p = os.path.join(root, f)
            z.write(p, os.path.relpath(p, build))
PY
if python3 -c "import sys,zipfile;[print(n) for n in zipfile.ZipFile(sys.argv[1]).namelist()]" "$zip" | grep -Eq 'sqlite-(wal|shm)$|/tests/|\.git/|stock_data/'; then
  echo "zip 裡有不該出現的檔案，停止" >&2; rm -f "$zip"; exit 1
fi

cred="dist/$name-帳號.txt"
{
  printf '\xEF\xBB\xBF'
  echo "StockT 免安裝版（資料夾：$name）"
  echo
  echo "使用方式：把 $name 資料夾整個放進 XAMPP 的 htdocs，啟動 Apache，"
  echo "瀏覽器開 http://localhost:8080/$name/（Apache 用 80 埠就是 http://localhost/$name/）"
  echo
  echo "管理員帳號：$admin"
  echo "管理員密碼：$password"
  echo "（登入後可在「設定」改密碼；「管理」頁可以產生、停用邀請碼）"
  echo
  echo "邀請碼（每組只能註冊一個帳號，30 天內有效）："
  printf '%s\n' "$codes" | sed 's/^/  /'
  echo
  echo "跑馬燈收盤日期：$tkdate"
  [ $hours = 1 ] && echo "模擬下單只在台股交易時間（平日 9:00–13:30）。" || echo "任何時間都能模擬下單（force_market_open = true）。"
} | sed 's/$/\r/' > "$cred"
rm -rf "$build"
echo "$zip"
echo "$cred"
