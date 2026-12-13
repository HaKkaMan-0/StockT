<?php
// 測試共用：在暫存資料夾建一個全新的資料庫與 config，不碰 stock_data/。
declare(strict_types=1);

$GLOBALS['TEST_DIR'] = sys_get_temp_dir() . '/stockt_test_' . getmypid() . '_' . bin2hex(random_bytes(3));
mkdir($GLOBALS['TEST_DIR']);
file_put_contents($GLOBALS['TEST_DIR'] . '/config.php', "<?php return ['db_path' => __DIR__ . '/app.sqlite', 'app_key' => '" . base64_encode(random_bytes(32)) . "', 'fugle_base' => 'http://127.0.0.1:9', 'allow_mock' => true, 'force_market_open' => false, 'initial_cash' => 1000000, 'holidays' => ['2027-01-01'], 'twse_holidays_url' => ''];");
putenv('STOCK_DATA_DIR=' . $GLOBALS['TEST_DIR']);

require_once __DIR__ . '/../htdocs/stock/api/_bootstrap.php';
date_default_timezone_set('Asia/Taipei');
db()->exec(file_get_contents(__DIR__ . '/../stock_data/schema.sql'));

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
    foreach (glob($GLOBALS['TEST_DIR'] . '/*') as $f) @unlink($f);
    @rmdir($GLOBALS['TEST_DIR']);
    echo $GLOBALS['FAILS'] ? "\n{$GLOBALS['FAILS']} 項失敗\n" : "\n全部通過\n";
    exit($GLOBALS['FAILS'] ? 1 : 0);
}
