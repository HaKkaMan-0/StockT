<?php
// 證交所個股日 K：請求間隔、被擋時保留已抓到的月份、K 線圖顯示原因：php tests/twse_daily_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_engine.php';

$port = 17000 + getmypid() % 1000;
$counter = $GLOBALS['TEST_DIR'] . '/twse_count';
$start = function (int $ok) use ($port, $counter) {
    @unlink($counter);
    @unlink("$counter.log");
    return proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/fixtures/fake_twse.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null,
        ['FAKE_TWSE_COUNTER' => $counter, 'FAKE_TWSE_OK' => (string)$ok] + getenv());
};
$conf = ['twse_stock_day_url' => "http://127.0.0.1:$port/", 'twse_gap' => 0.3] + $GLOBALS['TEST_CONFIG'];
file_put_contents($GLOBALS['TEST_DIR'] . '/config.php', '<?php return ' . var_export($conf, true) . ';');
// config() 已經讀過一次：這支測試的設定改在子行程用；本行程直接呼叫時用 $runIn
$runIn = function (string $code) {
    $f = $GLOBALS['TEST_DIR'] . '/run.php';
    file_put_contents($f, "<?php\nrequire " . var_export(__DIR__ . '/../htdocs/stock/api/_bootstrap.php', true) . ";\nrequire " . var_export(__DIR__ . '/../htdocs/stock/api/_engine.php', true) . ";\n\$GLOBALS['MARKET_NOW'] = strtotime('2026-12-18 15:00:00 Asia/Taipei');\n" . $code);
    $p = proc_open(['php', $f], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['STOCK_DATA_DIR' => $GLOBALS['TEST_DIR']] + getenv());
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
};

echo "全部成功：第一次只抓最近 3 個月、新的月份先抓、間隔 ≥ twse_gap\n";
$srv = $start(99);
usleep(400000);
$out = $runIn('refresh_twse_daily("2330"); echo json_encode(array_map(fn($t) => local_dt((int)$t)->format("Y-m-d"), db()->query("SELECT ts FROM candles WHERE user_id = 0 AND timeframe = \"D\" ORDER BY ts")->fetchAll(PDO::FETCH_COLUMN)));');
$dates = json_decode((string)(preg_match("/\\[\"[^\\]\\n]*\\]/", $out, $mm) ? $mm[0] : "null"), true); if ($dates === null) echo $out;
check('92 天前（9/17）到今天：9 月的 2、3 號在範圍外，留 10、11、12 月', $dates, ['2026-10-02', '2026-10-03', '2026-11-02', '2026-11-03', '2026-12-02', '2026-12-03']);
$log = array_map(fn($l) => explode(' ', $l), file("$counter.log", FILE_IGNORE_NEW_LINES));
check('請求次數 4', count($log), 4);
check('新的月份先抓（12 月第一個）', substr($log[0][1], 0, 6), '202612');
$gaps = [];
for ($i = 1; $i < count($log); $i++) $gaps[] = (float)$log[$i][0] - (float)$log[$i - 1][0];
check('每次請求間隔至少 0.3 秒（測試設定；正式 1.8 秒）', min($gaps) >= 0.28, true);
proc_terminate($srv);
proc_close($srv);

echo "第 3 次被擋：留下已經抓到的最近 2 個月，不整批丟掉\n";
db()->exec("DELETE FROM candles WHERE user_id = 0");
db()->exec("DELETE FROM app_state WHERE `key` LIKE 'twse:%'");
$srv = $start(2);
usleep(400000);
$out = $runIn('refresh_twse_daily("2330"); echo json_encode(array_map(fn($t) => local_dt((int)$t)->format("Y-m-d"), db()->query("SELECT ts FROM candles WHERE user_id = 0 AND timeframe = \"D\" ORDER BY ts")->fetchAll(PDO::FETCH_COLUMN)));');
$dates = json_decode((string)(preg_match("/\\[\"[^\\]\\n]*\\]/", $out, $mm) ? $mm[0] : "null"), true); if ($dates === null) echo $out;
check('留下 11、12 月', $dates, ['2026-11-02', '2026-11-03', '2026-12-02', '2026-12-03']);
check('被擋後就停（第 3 次之後不再請求）', count(file("$counter.log")), 3);
check('部分成功不算失敗（沒有 dailyerr）', state_get('dailyerr:2330'), null);
proc_terminate($srv);
proc_close($srv);

echo "第一次就被擋：記下原因，K 線 API 回 note\n";
db()->exec("DELETE FROM candles WHERE user_id = 0");
db()->exec("DELETE FROM app_state WHERE `key` LIKE 'twse:%'");
$srv = $start(0);
usleep(400000);
$runIn('refresh_twse_daily("2330");');
check('dailyerr 記下原因', str_contains(state_get('dailyerr:2330')['value'] ?? '', '請求太頻繁'), true);
proc_terminate($srv);
proc_close($srv);
// candles.php 的 note（富果使用者的日 K 用證交所）
db()->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (7, 'fg', 'x', 'x')");
db()->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = 7')->execute([encrypt_secret('GOODKEY0123456789')]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['symbol' => '2330', 'tf' => 'D'];
$f = $GLOBALS['TEST_DIR'] . '/candles_call.php';
file_put_contents($f, "<?php\n\$_SERVER['REQUEST_METHOD']='GET'; \$_SERVER['SCRIPT_NAME']='/stock/api/candles.php'; \$_GET=['symbol'=>'2330','tf'=>'D'];\nsession_id('t" . getmypid() . "'); session_start(); \$_SESSION['uid']=7; session_write_close();\n\$GLOBALS['MARKET_NOW'] = strtotime('2026-12-19 10:00:00 Asia/Taipei');\ninclude " . var_export(__DIR__ . '/../htdocs/stock/api/candles.php', true) . ";\n");
$p = proc_open(['php', '-d', 'session.save_path=' . $GLOBALS['TEST_DIR'], $f], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['STOCK_DATA_DIR' => $GLOBALS['TEST_DIR']] + getenv());
$body = stream_get_contents($pipes[1]);
stream_get_contents($pipes[2]);
proc_close($p);
$j = json_decode(preg_replace('/^[^{]*/s', '', $body), true);
check('日 K 沒資料時 note 說明證交所抓不到', str_contains((string)($j['data']['note'] ?? ''), '證交所日 K 暫時抓不到'), true);
check('candles 是空的', $j['data']['candles'] ?? null, []);

finish();
