<?php
// 共用初始化：讀 config、開 PDO、session、CSRF、JSON 回應。
// 頁面（login.php、index.php）與所有 API 都會 require 這支。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// stock_data 放在 htdocs 外面：C:\xampp\htdocs\stock\api → C:\xampp\stock_data
// 測試時可用環境變數 STOCK_DATA_DIR 指到別的資料夾。
define('STOCK_DATA_DIR', getenv('STOCK_DATA_DIR') ?: dirname(__DIR__, 3) . '/stock_data');

function config(?string $key = null)
{
    static $config = null;
    if ($config === null) {
        $file = STOCK_DATA_DIR . '/config.php';
        if (!is_file($file)) {
            throw new RuntimeException('找不到 stock_data/config.php，請先複製 config.example.php');
        }
        $config = require $file;
        $config += [
            'fugle_api_key' => '',
            'market_source' => 'auto',
            'daily_source' => 'auto',
            'timezone' => 'Asia/Taipei',
            'initial_cash' => 1000000,
            'fugle_rate_limit' => 55,
            'force_market_open' => false,
        ];
    }
    return $key === null ? $config : ($config[$key] ?? null);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . config('db_path'), null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
    }
    return $pdo;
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

/** 台北時間的現在（SQLite 的 CURRENT_TIMESTAMP 是 UTC，所以寫入時間一律由 PHP 給）。 */
function now_local(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(config('timezone'))))->format('Y-m-d H:i:s');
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

/**
 * API 入口：檢查登入（401）、POST 檢查 CSRF（403），回傳 user_id。
 * 讀完 session 就關掉，避免輪詢請求互相等 session 鎖。
 */
function api_init(): int
{
    date_default_timezone_set(config('timezone'));
    set_exception_handler(function (Throwable $e) {
        if ($e instanceof UserError) {
            json_err($e->getMessage(), 400);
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
