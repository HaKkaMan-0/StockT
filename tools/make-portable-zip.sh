#!/usr/bin/env bash
# 打包「免安裝版」（給老師）：資料夾丟進 XAMPP 的 htdocs、啟動 Apache 和 MySQL、在 phpMyAdmin 匯入 stockt.sql 就能用
# （不用跑任何指令、不用 worker、不用網路）。
#   - 網站檔案＋data/（config.php、stockt.sql；data/.htaccess 擋掉瀏覽器）
#   - stockt.sql：建立資料庫＋資料表＋管理員帳號（隨機密碼）、10 組邀請碼（預設 90 天）、證交所最近一個交易日的全市場收盤
#     最後一句是打包標記（build id，也寫在 config.php）：網站比對兩者，匯入不完整或匯入到別的版本會顯示說明
#   - 資料庫名稱由資料夾名產生（stockt → stockt；group3 → stockt_group3），可用 --db= 指定
#   - 預設 force_market_open = true（任何時間都能模擬下單；老師晚上批改也能試）
#   - zip 最上層有「給老師的說明.txt」；帳號密碼與邀請碼寫在 dist/<資料夾>-帳號.txt（不放進 zip，另外交給老師）
#
# 用法：tools/make-portable-zip.sh [資料夾名稱，預設 stockt] [管理員帳號，預設 teacher] [選項]
#   --twse-json=檔案       連不到證交所時，用瀏覽器存下來的 STOCK_DAY_ALL JSON
#                          （https://openapi.twse.com.tw/v1/exchangeReport/STOCK_DAY_ALL 另存新檔）
#   --allow-mock-ticker    抓不到證交所收盤也照樣打包（跑馬燈會標「模擬資料」）
#   --market-hours         只有台股交易時間能模擬下單（force_market_open = false）
#   --db=名稱              資料庫名稱（英文小寫、數字、底線，最多 64 字）
#   --invite-days=天數     10 組邀請碼的有效天數（預設 90）
# 打包時用的 MySQL／MariaDB：環境變數 STOCKT_BUILD_HOST／_PORT／_USER／_PASS（預設 127.0.0.1:3306、root、空密碼）。
# 會建一個暫存資料庫 stockt_build_<隨機>，結束時（成功或失敗）一定刪掉。
# 需要：git、php（含 pdo_mysql、curl）、python3、可連線的 MySQL／MariaDB。只打包已 commit 的檔案。
set -euo pipefail
cd "$(dirname "$0")/.."
args=(); hours=0; mockok=0; twsejson=""; dbopt=""; invdays=90
for a in "$@"; do
  case "$a" in
    --market-hours) hours=1 ;;
    --db=*) dbopt="${a#--db=}" ;;
    --invite-days=*) invdays="${a#--invite-days=}" ;;
    --allow-mock-ticker) mockok=1 ;;
    --twse-json=*) twsejson="${a#--twse-json=}" ;;
    --*) echo "不認得的選項：$a" >&2; exit 1 ;;
    *) args+=("$a") ;;
  esac
done
name="${args[0]:-stockt}"
admin="${args[1]:-teacher}"
[[ "$name" =~ ^[A-Za-z0-9_-]+$ ]] || { echo "資料夾名稱只能用英文、數字、-、_" >&2; exit 1; }
[[ "$invdays" =~ ^[0-9]+$ ]] && [ "$invdays" -ge 1 ] && [ "$invdays" -le 365 ] || { echo "--invite-days 要是 1–365" >&2; exit 1; }
# 資料庫名稱（D2）：資料夾名轉小寫、只留 [a-z0-9_]，不是 stockt 開頭就加 stockt_，最多 64 字
if [ -n "$dbopt" ]; then
  db="$dbopt"
else
  db=$(printf '%s' "$name" | tr 'A-Z' 'a-z' | tr -cd 'a-z0-9_')
  [[ "$db" == stockt* ]] || db="stockt_$db"
fi
db="${db:0:64}"
[[ "$db" =~ ^[a-z0-9_]+$ ]] || { echo "資料庫名稱只能用英文小寫、數字、底線：$db" >&2; exit 1; }
if [ -n "$twsejson" ]; then
  [ -f "$twsejson" ] || { echo "找不到 $twsejson" >&2; exit 1; }
  twsejson="$(cd "$(dirname "$twsejson")" && pwd)/$(basename "$twsejson")"
fi

build="dist/build"
site="$build/$name"
rm -rf "$build" && mkdir -p "$site"
git archive HEAD htdocs/stock | tar -x -C "$build"
cp -a "$build/htdocs/stock/." "$site/" && rm -rf "$build/htdocs"

# ---------------------------------------------------------------- 暫存資料庫（結束時一定 DROP）
export BH="${STOCKT_BUILD_HOST:-127.0.0.1}" BP="${STOCKT_BUILD_PORT:-3306}" BU="${STOCKT_BUILD_USER:-root}" BPW="${STOCKT_BUILD_PASS:-}"
tmpdb="stockt_build_$(php -r 'echo bin2hex(random_bytes(4));')"
tmpconf=$(mktemp -d)
sqlx() { php -r '$p = new PDO("mysql:host=" . getenv("BH") . ";port=" . getenv("BP") . ";charset=utf8mb4", getenv("BU"), getenv("BPW"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $p->exec($argv[1]);' "$1"; }
cleanup() { sqlx "DROP DATABASE IF EXISTS \`$tmpdb\`" || echo "暫存資料庫 $tmpdb 沒刪掉，請手動刪除" >&2; rm -rf "$tmpconf"; }
trap cleanup EXIT
sqlx "SELECT 1" || { echo "連不到打包用的 MySQL（$BH:$BP，帳號 $BU）。設定 STOCKT_BUILD_HOST／_PORT／_USER／_PASS" >&2; exit 1; }

# ---------------------------------------------------------------- data/：設定檔
data="$site/data"
mkdir -p "$data"
cat > "$data/.htaccess" <<'HT'
# 設定檔與資料庫檔：瀏覽器一律不能讀
Require all denied
HT
: > "$data/index.html"
open=$([ $hours = 1 ] && echo false || echo true)
appkey=$(php -r 'echo base64_encode(random_bytes(32));')
buildid=$(php -r 'echo bin2hex(random_bytes(12));')
# config.example.php → config.php：$4=1 是給老師的那份（XAMPP 預設帳密、正式名稱、build_id、說明檔頭）；
# $4=0 是打包時連暫存資料庫用的（build_id 留空：seed.php 一律不寫打包標記）
mkconf() {
php -- "$1" "$2" "$3" "$4" "$appkey" "$open" <<'PHP'
<?php
[, $out, $dbname, $build, $final, $key, $open] = $argv;
$t = file_get_contents('stock_data/config.example.php');
$q = fn(string $s) => var_export($s, true);
$rep = [
    "    'app_key' => ''," => "    'app_key' => '$key', // 不要改",
    "    'force_market_open' => false," => "    'force_market_open' => $open,",
    "    'build_id' => '',           // 不要改：用來確認資料庫是這份網站附的版本（完整安裝版留空，不檢查）" =>
        "    'build_id' => " . $q($build) . ", // 不要改：用來確認資料庫是這份網站附的版本",
    "    'db_name' => 'stockt',      // 資料庫名稱（seed.php 會自動建立）" =>
        "    'db_name' => " . $q($dbname) . ",      // 要跟 stockt.sql 建立的資料庫名稱一樣（預設 {$dbname}）",
];
if ($final === '1') {
    $rep["// 由 seed.php 自動複製成 config.php 並填好 app_key。config.php 已列在 .gitignore，不會進 Git。\n"] =
        "// StockT 免安裝版設定檔（用記事本打開，改完存檔，重新整理網頁就生效）。\n"
      . "//\n"
      . "// 可以改的：\n"
      . "//   db_host、db_port、db_name、db_user、db_pass  資料庫（MySQL / MariaDB）：你的 MySQL 帳密跟 XAMPP 預設不同時，只要改這幾行\n"
      . "//   initial_cash       新帳號的模擬資金（已經註冊的帳號要在「設定」重設模擬帳戶才會套用）\n"
      . "//   invite_days        使用者在設定頁產生的邀請碼幾天有效\n"
      . "//   force_market_open  true = 任何時間都能模擬下單（預設）；false = 只有台股交易時間\n"
      . "//   holidays           國定休市日，例如 '2027-01-01'（force_market_open 為 false 時才有作用）\n"
      . "// 不要改：app_key（改了富果金鑰會解不開）、build_id（改了網站會認不得資料庫）。其他欄位也建議不要動。\n";
} else {
    $rep["    'db_host' => '127.0.0.1',"] = "    'db_host' => " . $q(getenv('BH')) . ",";
    $rep["    'db_port' => 3306,"] = "    'db_port' => " . (int)getenv('BP') . ",";
    $rep["    'db_user' => 'root',"] = "    'db_user' => " . $q(getenv('BU')) . ",";
    $rep["    'db_pass' => '',"] = "    'db_pass' => " . $q(getenv('BPW')) . ",";
}
foreach ($rep as $a => $b) {
    if (substr_count($t, $a) !== 1) {
        fwrite(STDERR, "config.example.php 找不到要替換的這一段：$a\n");
        exit(1);
    }
    $t = str_replace($a, $b, $t);
}
file_put_contents($out, $t);
PHP
php -l "$1" >/dev/null
}
mkconf "$data/config.php" "$db" "$buildid" 1
mkconf "$tmpconf/config.php" "$tmpdb" "" 0

# ---------------------------------------------------------------- 暫存資料庫：帳號、邀請碼
out=$(php stock_data/seed.php --data="$tmpconf" --yes --admin="$admin" --invite-days="$invdays")
password=$(printf '%s\n' "$out" | sed -nE 's/.*已建立管理員 [^，]+，密碼 ([A-Za-z0-9]+)（.*/\1/p')
codes=$(printf '%s\n' "$out" | grep -E '^  [0-9A-F]{10}$' | sed 's/^  //')
expires=$(printf '%s\n' "$out" | sed -nE 's/^邀請碼（每組只能用一次，到 ([0-9-]+ [0-9:]+) 前有效）：$/\1/p')
[ -n "$password" ] && [ -n "$codes" ] && [ -n "$expires" ] || { echo "seed.php 輸出不如預期：" >&2; printf '%s\n' "$out" >&2; exit 1; }

# ---------------------------------------------------------------- 證交所收盤（跑馬燈；老師電腦不用連網）
if twse=$(php stock_data/seed.php twse --data="$tmpconf" ${twsejson:+--twse-json="$twsejson"} 2>&1); then
  tkdate=$(printf '%s\n' "$twse" | sed -nE 's/^證交所收盤：([0-9-]+)，.*/\1/p')
  echo "$twse"
elif [ $mockok = 1 ]; then
  tkdate="沒有證交所資料，跑馬燈顯示模擬資料"
  echo "抓不到證交所收盤（$twse），因為有 --allow-mock-ticker 照樣打包" >&2
else
  echo "抓不到證交所收盤：$twse" >&2
  echo "可以用瀏覽器打開 https://openapi.twse.com.tw/v1/exchangeReport/STOCK_DAY_ALL 另存成 JSON，" >&2
  echo "再加上 --twse-json=檔案 重新打包；或加 --allow-mock-ticker 讓跑馬燈用模擬資料。" >&2
  exit 1
fi

# ---------------------------------------------------------------- stockt.sql：先驗證（暫存名稱匯出→匯入→比對→登入），通過才產生正式那份
STOCKT_VERIFY_PASS="$password" php tools/export-sql.php --data="$tmpconf" --verify --login="$admin"
php tools/export-sql.php --data="$tmpconf" --db-name="$db" --build-id="$buildid" --out="$data/stockt.sql"
size=$(wc -c < "$data/stockt.sql")
[ "$size" -lt 20000000 ] || { echo "stockt.sql 有 $size bytes，太接近 phpMyAdmin 的上傳上限（XAMPP 預設 40MB）" >&2; exit 1; }
tail -n 1 "$data/stockt.sql" | grep -q "stockt_build', '$buildid'" || { echo "stockt.sql 最後一句不是打包標記" >&2; exit 1; }

# ---------------------------------------------------------------- 給老師的說明（Windows 記事本：UTF-8 BOM、CRLF）
readme="$build/給老師的說明.txt"
{
  printf '\xEF\xBB\xBF'
  cat <<TXT
StockT 台股看盤與模擬下單（期末專題）

【開啟方式】
1. 把「$name」資料夾整個放進 XAMPP 的 htdocs（例如 C:\\xampp\\htdocs\\$name）。
2. XAMPP Control Panel 啟動 Apache 和 MySQL。
   以下網址以 Apache 用 8080 埠為例；用 80 埠的話，網址拿掉「:8080」。
3. 匯入資料庫（只要做一次）：
   (1) 瀏覽器開 http://localhost:8080/phpmyadmin/
   (2) 點上方的「匯入」
   (3) 按「選擇檔案」（有的瀏覽器顯示「瀏覽…」），
       選第 1 步資料夾裡的 data\\stockt.sql
       （例如 C:\\xampp\\htdocs\\$name\\data\\stockt.sql）
   (4) 捲到最下面按「匯入」，出現綠色的成功訊息即可
   會建立一個名為「$db」的資料庫，帳號和資料都已經在裡面。
4. 瀏覽器開 http://localhost:8080/$name/
5. 帳號密碼在學生另外提供的「$name-帳號.txt」。

【MySQL 有設密碼的話】
- 用記事本打開第 1 步資料夾裡的 data\\config.php
  （例如 C:\\xampp\\htdocs\\$name\\data\\config.php），
  把 'db_pass' => '' 的引號裡填上密碼，存檔後重新整理網頁。
- 帳號不是 root 的話，同一個檔案改 'db_user'。

【匯入時出現 #1050 或「already exists」】
- 代表之前匯入過，直接做第 4 步。
- 如果網頁顯示「資料庫和這份網站對不上」，照網頁上的步驟做。
  「$db」若是別組作業的資料庫，請不要刪，照網頁說明改名即可。

【想換資料庫名稱的話】
- 最簡單：只改 config.php 的 'db_name'，存檔後開網站，按網頁上的「建立資料庫」。
- 要用 phpMyAdmin 匯入的話，stockt.sql 開頭幾行裡所有的「$db」也要改成同一個名稱。
- 一般不需要改。

【補充】
- 看盤頁的價格是模擬行情（畫面上標「模擬行情」），任何時間都能模擬下單。
- 首頁跑馬燈是臺灣證券交易所的收盤價（$tkdate），打包時已放進資料庫，不需要網路。
- data 資料夾已設定成瀏覽器不能讀取，請和網站放在一起，不要刪除。
- 網頁如果顯示「連不到 MySQL」「還沒匯入資料庫」等訊息，照畫面上的步驟做即可。
  沒有先匯入的話，網頁上也有「建立資料庫」按鈕可以直接建立。
TXT
} | sed 's/$/\r/' > "$readme"
# BOM 放在第一行前面，sed 加的 \r 不影響
[ $hours = 1 ] && sed -i 's/任何時間都能模擬下單。/只有台股交易時間（平日 9:00–13:30）能模擬下單。/' "$readme"
# 沒有證交所資料（--allow-mock-ticker）：跑馬燈那一行整行換掉，不要寫成「證交所的收盤價（沒有證交所資料）」
[ -z "$(printf '%s' "$tkdate" | grep -E '^[0-9]{4}-')" ] && sed -i 's/^- 首頁跑馬燈是臺灣證券交易所的收盤價.*$/- 首頁跑馬燈是模擬資料（打包時抓不到證交所收盤）。\r/' "$readme"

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
names=$(python3 -c "import sys,zipfile;[print(n) for n in zipfile.ZipFile(sys.argv[1]).namelist()]" "$zip")
[ "$(printf '%s\n' "$names" | grep -c 'stockt\.sql$')" = 1 ] || { echo "zip 裡的 stockt.sql 不是剛好一份，停止" >&2; rm -f "$zip"; exit 1; }
if printf '%s\n' "$names" | grep -Eq '\.sqlite|/tests/|\.git/|stock_data/'; then
  echo "zip 裡有不該出現的檔案，停止" >&2; rm -f "$zip"; exit 1
fi

cred="dist/$name-帳號.txt"
{
  printf '\xEF\xBB\xBF'
  echo "StockT 免安裝版（資料夾：$name）"
  echo
  echo "使用方式：照 zip 最上層的「給老師的說明.txt」放好 $name 資料夾、啟動 Apache 和 MySQL、"
  echo "在 phpMyAdmin 匯入資料庫（$name\\data\\stockt.sql），"
  echo "瀏覽器開 http://localhost:8080/$name/（Apache 用 80 埠就是 http://localhost/$name/），再用下面的帳號登入。"
  echo
  echo "資料庫名稱：$db"
  echo
  echo "管理員帳號：$admin"
  echo "管理員密碼：$password"
  echo "（登入後可在「設定」改密碼；「管理」頁可以產生、停用邀請碼）"
  echo
  echo "邀請碼（每組只能註冊一個帳號，有效到 ${expires:0:16} 為止）："
  printf '%s\n' "$codes" | sed 's/^/  /'
  echo
  echo "跑馬燈收盤日期：$tkdate"
  [ $hours = 1 ] && echo "模擬下單只在台股交易時間（平日 9:00–13:30）。" || echo "任何時間都能模擬下單（force_market_open = true）。"
} | sed 's/$/\r/' > "$cred"
rm -rf "$build"
echo "$zip"
echo "$cred"
