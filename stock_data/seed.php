<?php
// 建立資料庫、第一個帳號與邀請碼（命令列執行）
//   php seed.php                    建庫；還沒有任何帳號時建立 admin（隨機密碼，印在畫面上）＋一組邀請碼
//   php seed.php --demo             另外建立本機開發用的 demo / demo1234（不要在對外的伺服器上用）
//   php seed.php invite             再產生一組邀請碼（由系統產生，不屬於任何人）
//   php seed.php --reset            刪掉舊資料庫重建（會清掉所有資料）
// Windows XAMPP：C:\xampp\php\php.exe C:\xampp\stock_data\seed.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dir = __DIR__;
$configFile = "$dir/config.php";

// 第一次執行：從 config.example.php 複製一份並填入隨機 app_key
if (!is_file($configFile)) {
    $tpl = file_get_contents("$dir/config.example.php");
    $key = base64_encode(random_bytes(32));
    file_put_contents($configFile, str_replace("'app_key' => '',", "'app_key' => '$key',", $tpl));
    echo "已建立 config.php（含隨機 app_key）。\n";
}
$config = require $configFile;
if (empty($config['app_key'])) {
    fwrite(STDERR, "config.php 的 app_key 是空的。請填入：" . base64_encode(random_bytes(32)) . "\n");
    exit(1);
}
date_default_timezone_set($config['timezone'] ?? 'Asia/Taipei');
$now = date('Y-m-d H:i:s');

if (in_array('--reset', $argv, true)) {
    foreach (['', '-wal', '-shm'] as $suffix) {
        @unlink($config['db_path'] . $suffix);
    }
    echo "已刪除舊資料庫。\n";
}

$pdo = new PDO('sqlite:' . $config['db_path'], null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// 舊版（改版前）的資料庫：表的結構不同，不能直接沿用
$old = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name IN ('accounts','daily_candles','memos')")->fetchAll(PDO::FETCH_COLUMN);
if ($old) {
    fwrite(STDERR, "這是改版前的資料庫（有 " . implode('、', $old) . " 表）。請執行 php seed.php --reset 重建。\n");
    exit(1);
}

$pdo->exec('PRAGMA journal_mode = WAL;');
$pdo->exec('PRAGMA foreign_keys = ON;');

// 補欄位：審查 M1 之前建的資料庫沒有 orders.reserved
$hasOrders = $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='orders'")->fetchColumn();
if ($hasOrders) {
    $cols = array_column($pdo->query('PRAGMA table_info(orders)')->fetchAll(), 'name');
    if (!in_array('reserved', $cols, true)) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN reserved INTEGER NOT NULL DEFAULT 0');
        echo "已幫 orders 加上 reserved 欄位（舊的未成交買單圈存視為 0，建議撤單重下）。\n";
    }
}
$pdo->exec(file_get_contents("$dir/schema.sql"));

// 之後用網站共用的函式建帳號（預設自選股、板塊與註冊時一致）
putenv("STOCK_DATA_DIR=$dir");
require dirname(__DIR__) . '/htdocs/stock/api/_bootstrap.php';
require dirname(__DIR__) . '/htdocs/stock/api/_auth.php';

function new_invite(PDO $pdo, string $now, int $days): string
{
    $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
    $pdo->prepare('INSERT INTO invite_codes (code, created_by, expires_at, created_at) VALUES (?, NULL, ?, ?)')
        ->execute([$code, date('Y-m-d H:i:s', strtotime("+$days days")), $now]);
    return $code;
}

if (($argv[1] ?? '') === 'invite') {
    echo "邀請碼：" . new_invite($pdo, $now, (int)($config['invite_days'] ?? 7)) . "（" . ($config['invite_days'] ?? 7) . " 天內有效）\n";
    exit(0);
}

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
echo "資料庫：{$config['db_path']}\n資料表（" . count($tables) . "）：" . implode(', ', $tables) . "\n";

// 產業別（證交所產業代碼）
$sectors = [
    '01' => '水泥工業', '02' => '食品工業', '03' => '塑膠工業', '04' => '紡織纖維', '05' => '電機機械',
    '06' => '電器電纜', '08' => '玻璃陶瓷', '09' => '造紙工業', '10' => '鋼鐵工業', '11' => '橡膠工業',
    '12' => '汽車工業', '14' => '建材營造', '15' => '航運業', '16' => '觀光餐旅', '17' => '金融保險',
    '18' => '貿易百貨', '20' => '其他', '21' => '化學工業', '22' => '生技醫療業', '23' => '油電燃氣業',
    '24' => '半導體業', '25' => '電腦及週邊設備業', '26' => '光電業', '27' => '通信網路業',
    '28' => '電子零組件業', '29' => '電子通路業', '30' => '資訊服務業', '31' => '其他電子業',
    '32' => '文化創意業', '33' => '農業科技業', '34' => '電子商務', '35' => '綠能環保',
    '36' => '數位雲端', '37' => '運動休閒', '38' => '居家生活',
];
$ins = $pdo->prepare('INSERT OR IGNORE INTO sectors (code, name) VALUES (?, ?)');
foreach ($sectors as $code => $name) {
    $ins->execute([(string)$code, $name]);
}

// 常見股票（富果 /intraday/tickers 每天會更新完整清單；這裡先放幾檔讓模擬行情可用）
$syms = [
    ['2330', '台積電', '24', 'EQUITY'], ['2317', '鴻海', '28', 'EQUITY'], ['2454', '聯發科', '24', 'EQUITY'],
    ['2308', '台達電', '28', 'EQUITY'], ['2412', '中華電', '27', 'EQUITY'], ['2881', '富邦金', '17', 'EQUITY'],
    ['2882', '國泰金', '17', 'EQUITY'], ['2603', '長榮', '15', 'EQUITY'], ['2002', '中鋼', '10', 'EQUITY'],
    ['0050', '元大台灣50', '00', 'ETF'], ['0056', '元大高股息', '00', 'ETF'], ['00878', '國泰永續高股息', '00', 'ETF'],
];
$ins = $pdo->prepare('INSERT OR IGNORE INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES (?, ?, ?, ?, ?, ?)');
foreach ($syms as [$s, $n, $ind, $type]) {
    $ins->execute([$s, $n, 'TSE', $ind, $type, $now]);
}

function seed_account(string $username, string $password): bool
{
    return tx(function (PDO $pdo) use ($username, $password) {
        if (username_taken($pdo, $username)) {
            return false;
        }
        create_account($pdo, $username, $password, null);
        return true;
    });
}

$cash = number_format((int)$config['initial_cash']);
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    // 第一個帳號：隨機密碼，不用固定帳密（之後要給朋友用、放到網路上）
    $password = rtrim(strtr(base64_encode(random_bytes(9)), '+/', 'Ab'), '=');
    seed_account('admin', $password);
    echo "已建立帳號 admin，密碼 {$password}（只顯示這一次，請記下來），初始資金 {$cash} 元。\n";
}
if (in_array('--demo', $argv, true)) {
    echo seed_account('demo', 'demo1234')
        ? "已建立開發用帳號 demo / demo1234（只在自己電腦上用，不要放到對外的伺服器）。\n"
        : "帳號 demo 已存在，略過。\n";
}

$open = (int)$pdo->query("SELECT COUNT(*) FROM invite_codes WHERE used_by IS NULL AND expires_at > '$now'")->fetchColumn();
if ($open === 0) {
    echo "邀請碼：" . new_invite($pdo, $now, (int)($config['invite_days'] ?? 7)) . "（給朋友在 register.php 註冊用）\n";
}
