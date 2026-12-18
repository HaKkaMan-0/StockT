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
            'db_host' => '127.0.0.1',        // MySQL / MariaDB（XAMPP 預設）
            'db_port' => 3306,
            'db_name' => 'stockt',
            'db_user' => 'root',
            'db_pass' => '',
            'build_id' => '',                // 免安裝版的打包標記（留空＝不檢查）
            'db_lock_wait' => 10,            // tx() 等寫入鎖最多幾秒，等不到丟 DbBusy（測試會調短）
            'app_key' => '',                 // 加密每人富果金鑰用（base64 的 32 bytes）
            'allow_mock' => true,            // 沒填富果金鑰的人用模擬行情
            'daily_source' => 'auto',        // auto / twse / mock
            'timezone' => 'Asia/Taipei',
            'initial_cash' => 1000000,
            'fugle_rate_limit' => 55,        // 每人每分鐘富果 REST 上限（免費 60，留餘裕）
            'force_market_open' => false,    // 只給測試：任何時間都當交易時段
            'invite_days' => 7,              // 邀請碼有效天數
            'invite_max_open' => 5,          // 每人最多同時有幾組未使用的邀請碼
            'ca_file' => '',                 // Windows：CA 憑證檔路徑，同時給 curl 與 WebSocket（審查 S3）；留空會自動找 XAMPP 的 curl-ca-bundle.crt
            'holidays' => [],                // 國定休市日 ['2027-01-01', ...]（審查 S6）
            'fugle_base' => '',              // 測試用：富果 REST 網址改指到假伺服器（平常留空）
            'fugle_ws' => '',                // 測試用：富果 WebSocket 網址
            'twse_holidays_url' => null,     // 測試用：開休市表網址（空字串＝不連網；null＝證交所 OpenAPI）
            'twse_stock_day_all_url' => null, // 測試用：STOCK_DAY_ALL 網址（null＝證交所 OpenAPI）
            'twse_companies_url' => null,    // 測試用：上市公司產業別網址（null＝證交所 OpenAPI）
            'twse_stock_day_url' => null,    // 測試用：證交所個股日成交資訊網址（null＝證交所網站）
            'twse_gap' => null,              // 測試用：證交所網站請求間隔秒數（null＝TWSE_GAP 1.8 秒）
        ];
    }
    return $key === null ? $config : ($config[$key] ?? null);
}

/** 環境沒設定好：給看得懂的說明（API 回 JSON，網頁回一頁說明），不丟 PHP 錯誤堆疊 */
function setup_error(string $title, string $detail): never
{
    setup_page($title, ['<p>' . h($detail) . '</p>'], $detail);
}

/**
 * 說明頁：$blocks 是已經跳脫好的 HTML 段落；$apiText 是 API（JSON）與命令列用的純文字。
 * 不顯示密碼，也不顯示 SQL 錯誤訊息。
 */
function setup_page(string $title, array $blocks, string $apiText, int $status = 500): never
{
    http_response_code($status);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "{$title}：{$apiText}\n");
        exit(1);
    }
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => false, 'error' => "{$title}：{$apiText}"], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="zh-Hant"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h($title) . '</title>'
        . '<body style="font:16px/1.7 system-ui,sans-serif;max-width:680px;margin:48px auto;padding:0 16px;color:#1d2433">'
        . '<h1 style="font-size:22px">' . h($title) . '</h1>' . implode('', $blocks) . '</body></html>';
    exit;
}

// ---------------------------------------------------------------- 資料庫（MySQL / MariaDB）

/** 拿不到資料庫寫入鎖（別的請求還在寫）。不繼承 UserError：背景流程的 catch (UserError) 不能把它當成「這筆做不了」。 */
class DbBusy extends RuntimeException
{
}

/** 連線（$withDb = false：不指定資料庫，給建立資料庫用）。失敗丟 PDOException。 */
function db_connect(bool $withDb = true): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', config('db_host'), (int)config('db_port'));
    if ($withDb) {
        $dsn .= ';dbname=' . config('db_name');
    }
    $pdo = new PDO($dsn, (string)config('db_user'), (string)config('db_pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,   // LIMIT ? 才能綁數字；取回的數字是 int／float
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::ATTR_TIMEOUT => 3,                // 連線逾時（秒）
    ]);
    $pdo->exec("SET time_zone = '+08:00'");   // 目前沒用到 NOW()，保險
    // 固定 sql_mode，不受各台 MySQL 全域設定影響（XAMPP 的 MariaDB 預設比 MySQL 8 寬鬆）
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}

function db(): PDO
{
    if (!isset($GLOBALS['STOCKT_PDO'])) {
        if (!extension_loaded('pdo_mysql')) {
            db_error_page('E1');
        }
        try {
            $pdo = db_connect();
        } catch (PDOException $e) {
            db_setup_error($e);
        }
        $GLOBALS['STOCKT_PDO'] = $pdo;
        if (PHP_SAPI !== 'cli') {
            db_check_ready($pdo);   // 每個網頁請求只檢查一次；命令列（seed.php、worker）不擋
        }
    }
    return $GLOBALS['STOCKT_PDO'];
}

/** 長時間執行的 worker 遇到「MySQL server has gone away」時重連 */
function db_reconnect(): PDO
{
    unset($GLOBALS['STOCKT_PDO']);
    return db();
}

/** MySQL 的錯誤代碼（1045、2002…）；拿不到時回 0 */
function db_error_code(Throwable $e): int
{
    if ($e instanceof PDOException && isset($e->errorInfo[1]) && is_int($e->errorInfo[1])) {
        return $e->errorInfo[1];
    }
    if (preg_match('/\[(\d{4})\]/', $e->getMessage(), $m)) {   // 連線失敗時 errorInfo 是空的，代碼在訊息裡
        return (int)$m[1];
    }
    return (int)$e->getCode();
}

/** 連線失敗：依錯誤代碼顯示說明（§7） */
function db_setup_error(PDOException $e): never
{
    $code = db_error_code($e);
    if (in_array($code, [2002, 2003, 2005, 2006], true)) {
        db_error_page('E2');
    }
    if (in_array($code, [1044, 1045, 1698], true)) {
        db_error_page('E3');
    }
    if ($code === 1049) {
        db_error_page('E4', ['dbMissing' => true]);
    }
    error_log('[stock] 資料庫連線錯誤 ' . $code);
    db_error_page('E5', ['code' => $code]);
}

/** schema 已建立（有 users 表） */
function schema_ready(PDO $pdo): bool
{
    return (bool)$pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
}

/** 連上之後：有沒有表、打包標記對不對（config 有 build_id 時才檢查） */
function db_check_ready(PDO $pdo): void
{
    try {
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if (!$tables) {
            db_error_page('E4', ['empty' => true]);
        }
        $build = (string)config('build_id');
        if ($build !== '') {
            $st = $pdo->prepare('SELECT value FROM app_state WHERE `key` = ?');
            $st->execute(['stockt_build']);
            if ($st->fetchColumn() !== $build) {
                db_error_page('E6');
            }
        } elseif (!in_array('users', $tables, true)) {
            db_error_page('E4');
        }
    } catch (PDOException $e) {
        if (db_error_code($e) === 1146) {   // 表不存在（匯入不完整）
            db_error_page((string)config('build_id') !== '' ? 'E6' : 'E4');
        }
        error_log('[stock] 資料庫檢查錯誤 ' . db_error_code($e));
        db_error_page('E5', ['code' => db_error_code($e)]);
    }
}

/** 從本機開的網頁（只看 REMOTE_ADDR，不看 X-Forwarded-For 之類可以偽造的標頭） */
function is_local_request(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

/** 一鍵建立資料庫可不可以用：免安裝版（有 build_id 和 data/stockt.sql）、從本機開的網頁 */
function db_setup_allowed(): bool
{
    return (string)config('build_id') !== ''
        && is_file(STOCK_DATA_DIR . '/stockt.sql')
        && is_local_request()
        && preg_match('/^[A-Za-z0-9_]{1,64}$/', (string)config('db_name'));
}

/** 資料庫不存在或沒有任何表（只有這時才可以一鍵建立：不會寫進別組的資料庫） */
function db_is_empty_or_missing(PDO $server): bool
{
    $st = $server->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?');
    $st->execute([config('db_name')]);
    return (int)$st->fetchColumn() === 0;
}

/** 按下「建立資料庫」：用 data/stockt.sql 建立 config 的 db_name。成功回 null，失敗回錯誤代碼。 */
function db_run_setup(): ?int
{
    @set_time_limit(120);
    $name = (string)config('db_name');
    $lock = substr('stockt_setup_' . $name, 0, 64);
    try {
        $server = db_connect(false);
        $st = $server->prepare('SELECT GET_LOCK(?, 0)');
        $st->execute([$lock]);
        if ((int)$st->fetchColumn() !== 1) {
            return 0;   // 另一個請求正在建立
        }
        try {
            if (!db_is_empty_or_missing($server)) {
                return 1050;
            }
            $server->exec("CREATE DATABASE IF NOT EXISTS `$name` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = db_connect(true);
            run_sql_file($pdo, STOCK_DATA_DIR . '/stockt.sql', true);
            return null;
        } finally {
            $server->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    } catch (Throwable $e) {
        error_log('[stock] 建立資料庫失敗 ' . db_error_code($e));
        return db_error_code($e) ?: -1;
    }
}

/**
 * 逐句執行 .sql 檔（schema.sql、stockt.sql）。依「行尾分號」切句，略過只有註解的段落。
 * PDO 一次 exec 多句時第二句以後的錯誤可能不報，所以一句一句跑。
 * $skipDbHeader：略過 CREATE DATABASE、USE 開頭的句子（用 config 的資料庫名稱）。
 */
function run_sql_file(PDO $pdo, string $path, bool $skipDbHeader = false): int
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        throw new RuntimeException("讀不到 $path");
    }
    $buf = '';
    $n = 0;
    $run = function (string $sql) use ($pdo, $skipDbHeader, &$n): void {
        $body = trim(preg_replace('/^\s*--.*$/m', '', $sql));
        if ($body === '') {
            return;
        }
        if ($skipDbHeader && preg_match('/^(CREATE\s+DATABASE|USE)\b/i', $body)) {
            return;
        }
        $pdo->exec($sql);
        $n++;
    };
    while (($line = fgets($fh)) !== false) {
        if ($n === 0 && $buf === '') {
            $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
        }
        $buf .= $line;
        if (str_ends_with(rtrim($line), ';')) {
            $run($buf);
            $buf = '';
        }
    }
    fclose($fh);
    if (trim(preg_replace('/^\s*--.*$/m', '', $buf)) !== '') {
        throw new RuntimeException(basename($path) . ' 的結尾不完整（最後一句沒有分號）');
    }
    return $n;
}

/** 說明頁裡的連結與路徑 */
function db_help_vars(): array
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir = realpath(STOCK_DATA_DIR) ?: STOCK_DATA_DIR;
    return [
        'config' => $dir . DIRECTORY_SEPARATOR . 'config.php',
        'sql' => $dir . DIRECTORY_SEPARATOR . 'stockt.sql',
        'pma' => ($https ? 'https' : 'http') . '://' . $host . '/phpmyadmin/',
        'db' => (string)config('db_name'),
    ];
}

/** §7 的說明畫面 E1–E6 */
function db_error_page(string $which, array $o = []): never
{
    $v = db_help_vars();
    $p = fn(string $html) => '<p>' . $html . '</p>';
    $code = fn(string $s) => '<code style="background:#eef1f6;padding:1px 4px;border-radius:3px;overflow-wrap:anywhere">' . h($s) . '</code>';
    $reload = '<a href="">重新整理這一頁</a>';   // 連結（GET），不會跳出「確認重新提交表單」
    $importSteps = function () use ($v, $code): string {
        return '<ol>'
            . '<li>開 phpMyAdmin：<a href="' . h($v['pma']) . '">' . h($v['pma']) . '</a></li>'
            . '<li>點上方的「匯入」。</li>'
            . '<li>按「選擇檔案」（有的瀏覽器顯示「瀏覽…」），選 ' . $code($v['sql']) . '。</li>'
            . '<li>捲到最下面按「匯入」，出現綠色的成功訊息後，回到這一頁重新整理。</li>'
            . '</ol><p>（會建立名稱為「' . h($v['db']) . '」的資料庫。）</p>';
    };
    switch ($which) {
        case 'E1':
            setup_page('PHP 沒有開啟 MySQL 功能', [$p('在 XAMPP Control Panel 的 Apache 那一列按「Config」→「PHP (php.ini)」，找到「;extension=pdo_mysql」（可用 Ctrl+F 搜尋 pdo_mysql），刪掉開頭的分號後存檔，再把 Apache 按 Stop、再按 Start。'), $p('如果前面本來就沒有分號，請把這個畫面截圖給學生。')],
                '請在 XAMPP 的 php.ini 打開 extension=pdo_mysql，再重新啟動 Apache。');
        case 'E2':
            $at = config('db_host') . ':' . (int)config('db_port');
            setup_page('連不到 MySQL', [$p('請在 XAMPP Control Panel 按 MySQL 的 Start，等它變綠色後重新整理這一頁。'), $p('如果 MySQL 不是用 3306 埠，請用記事本打開 ' . $code($v['config']) . '，修改 db_port。（目前設定：' . h($at) . '）')],
                "請在 XAMPP Control Panel 啟動 MySQL 後重新整理。（目前設定：{$at}）");
        case 'E3':
            $user = (string)config('db_user');
            setup_page('MySQL 帳號或密碼不對', [$p('網站用帳號「' . h($user) . '」連 MySQL 被拒絕。請用記事本打開 ' . $code($v['config']) . '，把 db_user 和 db_pass 改成你的 MySQL 帳號密碼，存檔後重新整理。')],
                "網站用帳號「{$user}」連 MySQL 被拒絕，請修改 config.php 的 db_user、db_pass。");
        case 'E4':
            $blocks = [];
            $canSetup = db_setup_allowed() && (($o['dbMissing'] ?? false) || ($o['empty'] ?? false));
            if ($canSetup && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['stockt_setup'])) {
                if (!check_csrf($_POST['csrf'] ?? null)) {
                    $o['failCode'] = 403;
                } else {
                    $fail = db_run_setup();
                    if ($fail === null) {
                        setup_page('資料庫建好了', [$p('<a href="login.php">前往登入</a>')], '資料庫建好了', 200);
                    }
                    $o['failCode'] = $fail;
                }
            }
            if ($canSetup) {
                if (($o['failCode'] ?? null) === 0) {
                    $blocks[] = '<p style="color:#b42318">另一個視窗正在建立資料庫，請稍等幾秒後' . $reload . '。</p>';
                } elseif (isset($o['failCode'])) {
                    $blocks[] = '<p style="color:#b42318">建立失敗（錯誤代碼 ' . h((string)$o['failCode']) . '）。請' . $reload . '，照畫面上的步驟做。</p>';
                }
                $blocks[] = $p('最快的方法：按下方的「建立資料庫」。');
                $blocks[] = '<form method="post" style="margin:16px 0"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
                    . '<button type="submit" name="stockt_setup" value="1" style="font-size:16px;padding:8px 18px">建立資料庫</button>'
                    . '<div style="font-size:14px;color:#555;margin-top:6px">會用 data\\stockt.sql 建立「' . h($v['db']) . '」資料庫。</div></form>';
                $blocks[] = $p('也可以用 phpMyAdmin 匯入：');
            }
            if ((string)config('build_id') === '') {
                // 完整安裝版：沒有 stockt.sql，用 seed.php 建資料庫
                $seed = (realpath(STOCK_DATA_DIR) ?: STOCK_DATA_DIR) . DIRECTORY_SEPARATOR . 'seed.php';
                setup_page('還沒建立資料庫', [
                    $p('請打開「命令提示字元」，執行下面這一行（XAMPP 不是裝在 C:\xampp 的話，php.exe 的路徑跟著改）：'),
                    $p($code('C:\xampp\php\php.exe ' . $seed)),
                    $p('會自動建立「' . h($v['db']) . '」資料庫和管理員帳號，完成後' . $reload . '。'),
                ], '請先執行 stock_data/seed.php 建立資料庫。');
            }
            $blocks[] = $importSteps();
            setup_page('還沒匯入資料庫', $blocks, '請先開網站首頁照說明設定資料庫。');
        case 'E6':
            $db = $v['db'];
            setup_page('資料庫和這份網站對不上', [
                $p('資料庫「' . h($db) . '」不是這份網站附的版本，或上次匯入沒有完成。'),
                $p('如果你也匯入過別組、資料夾同名的作業，「' . h($db) . '」可能是那組的，請不要刪，改做最後一段。'),
                $p('<b>不是別組的：</b>在 phpMyAdmin 左邊點「' . h($db) . '」→ 上方「操作」→「刪除資料庫 (DROP)」→ 按「確定」。刪掉後' . $reload . '，可以直接按「建立資料庫」；或照下面的步驟重新匯入：'),
                $importSteps(),
                $p('<b>是別組的：</b>用記事本打開 ' . $code($v['config']) . '，把 db_name 改成別的名稱（例如 ' . h($db) . '2），存檔後重新整理這一頁，按「建立資料庫」。'),
            ], '請先開網站首頁照說明設定資料庫。');
        default:
            $c = (string)($o['code'] ?? 0);
            setup_page('資料庫發生錯誤', [$p('錯誤代碼 ' . h($c) . '。請把這個畫面截圖給學生。')], "錯誤代碼 {$c}。");
    }
}

/**
 * 在資料庫交易中執行 $fn。先拿具名鎖（GET_LOCK）再開始交易，
 * 保住「同一時間只有一個寫入交易」：下單圈存不重複扣款、撮合與撤單不互搶、網頁順便跑行情不會同一人跑兩次。
 * 鎖名含資料庫名稱：同一台 MySQL 上兩個安裝不會互卡。拿不到鎖丟 DbBusy。
 */
function tx(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) {          // 目前沒有巢狀呼叫；真的有就沿用外層交易
        return $fn($pdo);
    }
    $lock = substr('stockt_tx_' . config('db_name'), 0, 64);
    $st = $pdo->prepare('SELECT GET_LOCK(?, ?)');
    $st->execute([$lock, (int)config('db_lock_wait')]);
    if ((int)$st->fetchColumn() !== 1) {
        throw new DbBusy('資料庫忙碌中');
    }
    try {
        $pdo->beginTransaction();         // 一定要在拿到鎖之後才開始，讀到的才是最新資料
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        try {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        } catch (Throwable $ignored) {
            // 放鎖失敗不能蓋掉原本的例外；連線斷掉時 MySQL 會自動放鎖
        }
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

/** 台北時間的現在（寫入時間一律由 PHP 給，台北時間）。 */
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
        if ($e instanceof DbBusy) {
            json_err('系統忙碌中，請再試一次', 503);
        }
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

// 網頁（非 API、非命令列）：
//   1. 先連資料庫、檢查有沒有匯入（§7）：說明頁要在頁面輸出任何東西之前顯示，不能夾在半頁 HTML 中間
//   2. 資料庫忙碌時給一句話，不丟 PHP 錯誤堆疊。API 由 api_init() 另外處理。
if (PHP_SAPI !== 'cli' && !str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
    db();
    set_exception_handler(function (Throwable $e) {
        if ($e instanceof DbBusy) {
            setup_page('系統忙碌中，請再試一次', ['<p>請稍等幾秒後<a href="">重新整理這一頁</a>。</p>'], '系統忙碌中，請再試一次', 503);
        }
        error_log('[stock] ' . $e);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<p>伺服器錯誤，請重新整理再試一次。</p>';
    });
}
