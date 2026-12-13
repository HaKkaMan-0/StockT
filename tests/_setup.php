<?php
// 測試共用：建一個全新的 MySQL 測試資料庫，config 放在暫存資料夾，不碰 stock_data/。
declare(strict_types=1);

// MySQL / MariaDB：環境變數 STOCKT_TEST_HOST／_PORT／_USER／_PASS（預設 127.0.0.1:3306、root、空密碼）。
// 每支測試建一個 stockt_test_<pid>_<隨機> 資料庫，結束時（含中途出錯）DROP 掉。
$GLOBALS['TEST_DIR'] = sys_get_temp_dir() . '/stockt_test_' . getmypid() . '_' . bin2hex(random_bytes(3));
$GLOBALS['TEST_DB'] = 'stockt_test_' . getmypid() . '_' . bin2hex(random_bytes(3));
mkdir($GLOBALS['TEST_DIR']);
$GLOBALS['TEST_DB_CONF'] = [
    'db_host' => getenv('STOCKT_TEST_HOST') ?: '127.0.0.1',
    'db_port' => (int)(getenv('STOCKT_TEST_PORT') ?: 3306),
    'db_user' => getenv('STOCKT_TEST_USER') ?: 'root',
    'db_pass' => getenv('STOCKT_TEST_PASS') ?: '',
];
$GLOBALS['TEST_CONFIG'] = $GLOBALS['TEST_DB_CONF'] + ['db_name' => $GLOBALS['TEST_DB'], 'app_key' => base64_encode(random_bytes(32)), 'fugle_base' => 'http://127.0.0.1:9', 'allow_mock' => true, 'force_market_open' => false, 'initial_cash' => 1000000, 'holidays' => ['2027-01-01'], 'twse_holidays_url' => '', 'db_lock_wait' => 2];
file_put_contents($GLOBALS['TEST_DIR'] . '/config.php', '<?php return ' . var_export($GLOBALS['TEST_CONFIG'], true) . ';');
putenv('STOCK_DATA_DIR=' . $GLOBALS['TEST_DIR']);

/** 不指定資料庫的連線（建立、刪除測試資料庫用） */
function test_server(): PDO
{
    $c = $GLOBALS['TEST_DB_CONF'];
    return new PDO("mysql:host={$c['db_host']};port={$c['db_port']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
test_server()->exec("CREATE DATABASE `{$GLOBALS['TEST_DB']}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
register_shutdown_function(function () {
    try {
        test_server()->exec("DROP DATABASE IF EXISTS `{$GLOBALS['TEST_DB']}`");
    } catch (Throwable $e) {
        fwrite(STDERR, "刪不掉測試資料庫 {$GLOBALS['TEST_DB']}：{$e->getMessage()}\n");
    }
    foreach (glob($GLOBALS['TEST_DIR'] . '/*') ?: [] as $f) @unlink($f);
    @rmdir($GLOBALS['TEST_DIR']);
});

require_once __DIR__ . '/../htdocs/stock/api/_bootstrap.php';
date_default_timezone_set('Asia/Taipei');
run_sql_file(db(), __DIR__ . '/../stock_data/schema.sql');

$GLOBALS['FAILS'] = 0;
function check(string $name, $got, $want): void
{
    $ok = is_float($want) ? is_numeric($got) && abs($got - $want) < 1e-6 : $got === $want;
    echo ($ok ? "  ok  " : "  FAIL") . "  $name" . ($ok ? '' : '：得到 ' . var_export($got, true) . '，預期 ' . var_export($want, true)) . "\n";
    if (!$ok) $GLOBALS['FAILS']++;
}
function throws(string $name, callable $fn, string $contains = ''): void
{
    try {
        $fn();
        check($name . '（應該失敗）', 'no error', 'UserError');
    } catch (UserError $e) {
        check($name, $contains === '' || str_contains($e->getMessage(), $contains), true);
    }
}
function finish(): void
{
    echo $GLOBALS['FAILS'] ? "\n{$GLOBALS['FAILS']} 項失敗\n" : "\n全部通過\n";
    exit($GLOBALS['FAILS'] ? 1 : 0);
}
