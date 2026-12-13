<?php
// 共用初始化：讀 config、開 PDO、session、CSRF、JSON 回應。
// 頁面（login.php、index.php）與所有 API 都會 require 這支。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// 資料夾（config.php 與資料庫）：
//   1. 網站資料夾裡的 data/（免安裝版：整個資料夾丟進 htdocs 就能用；data/.htaccess 擋掉瀏覽器）
//   2. htdocs 外面的 stock_data：C:\xampp\htdocs\stock\api → C:\xampp\stock_data
// 測試時可用環境變數 STOCK_DATA_DIR 指到別的資料夾。
define('STOCK_DATA_DIR', getenv('STOCK_DATA_DIR') ?: (is_file(dirname(__DIR__) . '/data/config.php') ? dirname(__DIR__) . '/data' : dirname(__DIR__, 3) . '/stock_data'));

function config(?string $key = null)
{
    static $config = null;
    if ($config === null) {
        $file = STOCK_DATA_DIR . '/config.php';
        if (!is_file($file)) {
            setup_error('找不到設定檔 config.php', '網站資料夾裡沒有 data/config.php，htdocs 外面也沒有 stock_data/config.php。免安裝版請確認 data 資料夾有一起複製；完整安裝版請先執行 stock_data/seed.php。');
        }
        $config = require $file;
        $config += [
            'app_key' => '',                 // 加密每人富果金鑰用（base64 的 32 bytes）
            'allow_mock' => true,            // 沒填富果金鑰的人用模擬行情
            'daily_source' => 'auto',        // auto / twse / mock
            'timezone' => 'Asia/Taipei',
            'initial_cash' => 1000000,
            'fugle_rate_limit' => 55,        // 每人每分鐘富果 REST 上限（免費 60，留餘裕）
            'force_market_open' => false,    // 只給測試：任何時間都當交易時段
            'invite_days' => 7,              // 邀請碼有效天數
            'invite_max_open' => 5,          // 每人最多同時有幾組未使用的邀請碼
            'ca_file' => '',                 // Windows：CA 憑證檔路徑，同時給 curl 與 WebSocket（審查 S3）
            'holidays' => [],                // 國定休市日 ['2027-01-01', ...]（審查 S6）
            'fugle_base' => '',              // 測試用：富果 REST 網址改指到假伺服器（平常留空）
            'fugle_ws' => '',                // 測試用：富果 WebSocket 網址
            'twse_holidays_url' => null,     // 測試用：開休市表網址（空字串＝不連網；null＝證交所 OpenAPI）
        ];
    }
    return $key === null ? $config : ($config[$key] ?? null);
}

/** 環境沒設定好：給看得懂的說明（API 回 JSON，網頁回一頁說明），不丟 PHP 錯誤堆疊 */
function setup_error(string $title, string $detail): never
{
    http_response_code(500);
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/') || PHP_SAPI === 'cli') {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "{$title}：{$detail}\n");
            exit(1);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => "{$title}：{$detail}"], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="zh-Hant"><meta charset="utf-8"><title>' . htmlspecialchars($title) . '</title>'
        . '<body style="font:16px/1.7 system-ui,sans-serif;max-width:640px;margin:48px auto;padding:0 16px">'
        . '<h1 style="font-size:22px">' . htmlspecialchars($title) . '</h1><p>' . htmlspecialchars($detail) . '</p></body></html>';
    exit;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        if (!extension_loaded('pdo_sqlite')) {
            setup_error('PHP 沒有開啟 SQLite', '請用記事本打開 XAMPP 的 php\\php.ini，找到 ;extension=pdo_sqlite 這一行，刪掉開頭的分號後存檔，再到 XAMPP Control Panel 把 Apache 按 Stop、Start 重新啟動。');
        }
        $pdo = new PDO('sqlite:' . config('db_path'), null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        // WAL：讀寫可以同時進行（看盤頁同時有好幾個請求，網頁順便跑行情時也要寫）。設定會存在資料庫檔，只有第一次真的切換
        if (strtolower((string)$pdo->query('PRAGMA journal_mode')->fetchColumn()) !== 'wal') {
            $pdo->exec('PRAGMA journal_mode = WAL;');
        }
        $pdo->exec('PRAGMA foreign_keys = ON;');
    }
    return $pdo;
}

/**
 * 舊資料庫補欄位（schema.sql 用 CREATE TABLE IF NOT EXISTS，不會改既有的表）。seed.php 與 worker.php 啟動時都會跑。
 * 回傳補上的欄位清單。
 */
function migrate_schema(PDO $pdo): array
{
    $add = [
        ['orders', 'reserved', 'INTEGER NOT NULL DEFAULT 0'],   // 審查 M1
        ['quote_cache', 'trade_date', 'TEXT'],                  // 審查 S6：報價是哪一天的
        ['daily_value', 'change', 'REAL'],                     // 首頁跑馬燈：漲跌價差
        ['users', 'is_admin', 'INTEGER NOT NULL DEFAULT 0'],   // 管理員（老師）
        ['invite_codes', 'disabled_at', 'TEXT'],               // 管理員停用邀請碼
        ['daily_value', 'ex_mark', 'INTEGER NOT NULL DEFAULT 0'], // 除權息（儀表板熱力圖）
    ];
    $done = [];
    // 後來新增的表：舊資料庫直接建（和 schema.sql 同一段）
    $pdo->exec(<<<'SQL'
-- 往前載入更久遠的 K 線：前端要更早的資料而資料庫不夠時記一筆，worker 依額度分段去抓
CREATE TABLE IF NOT EXISTS history_requests (
  user_id INTEGER NOT NULL,
  symbol TEXT NOT NULL,
  timeframe TEXT NOT NULL,                         -- 實際存的刻度：1 / 5 / 15 / 60 / D
  before_ts INTEGER NOT NULL,                      -- 要這個時間（unix 秒）以前的資料
  requested_at INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'done')),
  PRIMARY KEY (user_id, symbol, timeframe, before_ts)
);

-- 儀表板 d-equity：每個交易日收盤後（14:35 後）每人一筆資產快照
CREATE TABLE IF NOT EXISTS equity_snapshots (
  user_id INTEGER NOT NULL REFERENCES users(id),
  date TEXT NOT NULL,                              -- 交易日 YYYY-MM-DD（台北）
  equity INTEGER NOT NULL,                         -- cash + market_value（同 account_summary）
  cash INTEGER NOT NULL,
  market_value INTEGER NOT NULL,
  realized INTEGER NOT NULL,
  unrealized INTEGER NOT NULL,
  positions INTEGER NOT NULL,                      -- 持股檔數
  partial INTEGER NOT NULL DEFAULT 0,              -- 有幾檔不是用當天收盤價
  created_at TEXT NOT NULL,
  PRIMARY KEY (user_id, date)
);

-- 繪圖：每位使用者 × 每檔股票，用時間與價格定位，不分刻度
CREATE TABLE IF NOT EXISTS drawings (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL,
  symbol TEXT NOT NULL,
  name TEXT NOT NULL,                              -- segment / horizontalStraightLine / stRect / fibonacciLine / stDateRange
  points TEXT NOT NULL,                            -- JSON [{timestamp(毫秒), value}]
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_drawings_user_symbol ON drawings(user_id, symbol);
SQL);
    foreach ($add as [$table, $col, $def]) {
        $exists = $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='$table'")->fetchColumn();
        if (!$exists) {
            continue; // 新資料庫：等 schema.sql 建表
        }
        $cols = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        if (!in_array($col, $cols, true)) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
            $done[] = "$table.$col";
        }
    }
    return $done;
}

/**
 * 在 SQLite 寫入交易中執行 $fn。用 BEGIN IMMEDIATE 先拿寫入鎖，
 * 避免輪詢撮合與下單同時改同一筆資料。
 */
function tx(callable $fn)
{
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $fn($pdo);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('stocksess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf(?string $token): bool
{
    start_session();
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function current_user_id(): ?int
{
    start_session();
    return isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null;
}

// ---------------------------------------------------------------- 富果金鑰加密（AES-256-GCM）

function app_key(): string
{
    $key = base64_decode((string)config('app_key'), true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('config.php 的 app_key 沒設定或格式不對（執行 seed.php 會自動產生）');
    }
    return $key;
}

function encrypt_secret(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) {
        throw new RuntimeException('加密失敗，請確認 PHP 已開啟 openssl 擴充');
    }
    return base64_encode($iv . $tag . $ct);
}

function decrypt_secret(?string $enc): ?string
{
    if ($enc === null || $enc === '') {
        return null;
    }
    $raw = base64_decode($enc, true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

/** 台北時間的現在（SQLite 的 CURRENT_TIMESTAMP 是 UTC，所以寫入時間一律由 PHP 給）。 */
function now_local(): string
{
    // 測試時可設 $GLOBALS['MARKET_NOW'] 固定時間（與 _market.php 的 now_ts() 一致）
    return (new DateTimeImmutable('@' . ($GLOBALS['MARKET_NOW'] ?? time())))->setTimezone(new DateTimeZone(config('timezone')))->format('Y-m-d H:i:s');
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_ok($data = null): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function json_err(string $msg, int $code = 400): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

/** 使用者看得到的錯誤（訊息可直接顯示）。 */
class UserError extends RuntimeException
{
}

/** 使用者看得懂的錯誤，但不是 400（例：404 沒有這一天的資料） */
class HttpError extends UserError
{
    public function __construct(string $message, int $status)
    {
        parent::__construct($message, $status);
    }
}

/**
 * API 入口：檢查登入（401）、POST 檢查 CSRF（403），回傳 user_id。
 * 讀完 session 就關掉，避免輪詢請求互相等 session 鎖。
 */
function api_init(): int
{
    date_default_timezone_set(config('timezone'));
    set_exception_handler(function (Throwable $e) {
        if ($e instanceof UserError) {
            json_err($e->getMessage(), $e instanceof HttpError ? $e->getCode() : 400);
        }
        error_log('[stock] ' . $e);
        json_err('伺服器錯誤：' . $e->getMessage(), 500);
    });

    $uid = current_user_id();
    if ($uid === null) {
        session_write_close();
        json_err('未登入', 401);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !check_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        session_write_close();
        json_err('CSRF token 錯誤，請重新整理頁面', 403);
    }
    session_write_close();
    // 沒有常駐 worker 時，由這個人的請求順便更新他的行情與撮合（_engine.php）
    if (config('inline_engine') !== false) {
        require_once __DIR__ . '/_engine.php';
        engine_inline_tick($uid);
    }
    return $uid;
}

/** POST 參數：支援 JSON body 與一般表單。 */
function input(): array
{
    static $data = null;
    if ($data === null) {
        $data = $_POST;
        $ct = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($ct, 'application/json') !== false) {
            $json = json_decode(file_get_contents('php://input') ?: '', true);
            $data = is_array($json) ? $json : [];
        }
    }
    return $data;
}

function require_method(string ...$methods): string
{
    $m = $_SERVER['REQUEST_METHOD'];
    if (!in_array($m, $methods, true)) {
        json_err('不支援的請求方法', 405);
    }
    return $m;
}

/** 台股代號：4~6 位數字，可能帶一個英文字母（例如 00981A、2881A）。 */
function valid_symbol($s): string
{
    $s = strtoupper(trim((string)$s));
    if (!preg_match('/^[0-9]{4,6}[A-Z]?$/', $s)) {
        throw new UserError('股票代號格式不正確');
    }
    return $s;
}
