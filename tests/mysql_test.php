<?php
// MySQL／MariaDB 專屬：大小寫、BIGINT、保留字欄位、併發下單與 DbBusy、LIMIT ?、自選股、
// stockt.sql 匯出匯入、錯誤畫面 E2–E6、一鍵建立資料庫（mysql-migration.md §10）：php tests/mysql_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_auth.php';
require __DIR__ . '/../htdocs/stock/api/_admin.php';
require __DIR__ . '/../htdocs/stock/api/_trade.php';
require __DIR__ . '/../htdocs/stock/api/_history.php';
require __DIR__ . '/../htdocs/stock/api/_ticker.php';
require __DIR__ . '/../htdocs/stock/api/_engine.php';
require __DIR__ . '/../htdocs/stock/api/_drawings.php';

$pdo = db();
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei'); // 週三盤中
run_sql_file($pdo, __DIR__ . '/../stock_data/schema.sql');               // 重複執行不出錯（IF NOT EXISTS）
$pdo->exec("INSERT INTO sectors (code, name) VALUES ('24', '半導體業'), ('15', '航運業')");
$pdo->exec("INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES
            ('2330', '台積電', 'TSE', '24', 'EQUITY', 'x'), ('2454', '聯發科', 'TSE', '24', 'EQUITY', 'x'),
            ('2603', '長榮', 'TSE', '15', 'EQUITY', 'x'), ('0050', '元大台灣50', 'TSE', '00', 'ETF', 'x')");
$extraDbs = [];
register_shutdown_function(function () use (&$extraDbs) {
    foreach ($extraDbs as $d) {
        test_server()->exec("DROP DATABASE IF EXISTS `$d`");
    }
});

echo "1. 帳號不分大小寫\n";
$codes = admin_create_invites(null, 5, 30)['codes'];
$josh = register_user($codes[0], 'Josh', 'abcd1234');
throws('josh 不能再註冊', fn() => register_user($codes[1], 'josh', 'abcd1234'), '已經有人用');
$st = $pdo->prepare('SELECT id FROM users WHERE username = ?');
$st->execute(['JOSH']);
check('JOSH 查得到 Josh（登入用的查詢）', $st->fetchColumn(), $josh);
check('lastInsertId 轉成 int', is_int($josh), true);

echo "2. BIGINT：成交值超過 INT\n";
store_stock_day_all([['date' => '2026-12-08', 'symbol' => '2330', 'name' => '台積電', 'open' => 1065.0, 'high' => 1085.0, 'low' => 1060.0, 'close' => 1080.0, 'volume' => 30000, 'trade_value' => 33630782614, 'change' => 15.0, 'ex_mark' => 0],
                     ['date' => '2026-12-08', 'symbol' => '2454', 'name' => '聯發科', 'open' => 1500.0, 'high' => 1520.0, 'low' => 1490.0, 'close' => 1510.0, 'volume' => 3000, 'trade_value' => 4512345678, 'change' => -10.0, 'ex_mark' => 0],
                     ['date' => '2026-12-08', 'symbol' => '2603', 'name' => '長榮', 'open' => 190.0, 'high' => 192.0, 'low' => 189.0, 'close' => 190.5, 'volume' => 20000, 'trade_value' => 3800000000, 'change' => -1.5, 'ex_mark' => 0],
                     ['date' => '2026-12-08', 'symbol' => '0050', 'name' => '元大台灣50', 'open' => 196.0, 'high' => 197.0, 'low' => 195.0, 'close' => 196.35, 'volume' => 9000, 'trade_value' => 1800000000, 'change' => 0.0, 'ex_mark' => 1]]);
check('trade_value 33630782614 讀回相同', $pdo->query("SELECT trade_value FROM daily_value WHERE symbol = '2330'")->fetchColumn(), 33630782614);
check('浮點數取回是 float', $pdo->query("SELECT close FROM daily_value WHERE symbol = '0050'")->fetchColumn(), 196.35);

echo "3. 保留字欄位 change、key\n";
$t = ticker_items();
check('跑馬燈讀到證交所收盤（不是模擬）', [$t['source'], $t['date']], ['twse', '2026-12-08']);
$tsmc = array_values(array_filter($t['items'], fn($i) => $i[0] === '2330'))[0] ?? null;
check('跑馬燈 2330 漲跌用 change 推回（1065 → 1080）', $tsmc[3] ?? null, '1.41%');
$real = mock_real_closes('2330');
check('mock_real_closes 非空（沒有被 try/catch 吞成空陣列）', $real['2026-12-08'] ?? null, 1080.0);
check('mock_real_closes 用 change 回推前一天', $real['2026-12-07'] ?? $real['2026-12-05'] ?? null, 1065.0);
state_set('mysql_test', 'v1');
state_set('mysql_test', 'v2');
check('app_state 寫入覆寫（REPLACE INTO `key`）', state_get('mysql_test')['value'], 'v2');

echo "3b. 最長的合法輸入寫得進去（strict 模式超長會直接報錯）\n";
$long = register_user($codes[2], str_repeat('a', 20), 'abcd1234');
check('20 字帳號', $pdo->query("SELECT username FROM users WHERE id = $long")->fetchColumn(), str_repeat('a', 20));
$pdo->exec("INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES ('00981A', '主動統一台股增長', 'TSE', '00', 'ETF', 'x')");
$pdo->prepare('INSERT INTO watchlist (user_id, symbol, sort, added_at) VALUES (?, ?, 99, ?)')->execute([$long, valid_symbol('00981a'), now_local()]);
check('7 字代號（自選股）', $pdo->query("SELECT symbol FROM watchlist WHERE user_id = $long AND sort = 99")->fetchColumn(), '00981A');
write_quote($long, '00981A', ['price' => 10.0, 'prev_close' => 10.0, 'open' => 10.0, 'trade_date' => '2026-12-09',
    'bids' => [['price' => 9.99, 'size' => 10]], 'asks' => [['price' => 10.0, 'size' => 10]]], 'mock');
$o = place_order($long, '00981A', 'B', 'LIMIT', 9.9, 1000, read_quote($long, '00981A'));
check('7 字代號（下單）', $o['symbol'], '00981A');
$dr = create_drawing($long, '00981A', 'horizontalStraightLine', [['timestamp' => 1796400000000, 'value' => 10.5]]);
check('最長的圖形名稱 horizontalStraightLine', list_drawings($long, '00981A')[0]['name'] ?? null, 'horizontalStraightLine');
throws('超過 20 字的帳號被程式擋下（不是 SQL 錯誤）', fn() => register_user($codes[3], str_repeat('b', 21), 'abcd1234'), '3 到 20');

echo "4. 併發下單：金額只夠一筆，只圈存一筆\n";
$pdo->prepare('UPDATE sim_accounts SET cash = 150000 WHERE user_id = ?')->execute([$josh]);
write_quote($josh, '2603', ['price' => 100.0, 'prev_close' => 100.0, 'open' => 100.0, 'trade_date' => '2026-12-09',
    'bids' => [['price' => 99.9, 'size' => 10]], 'asks' => [['price' => 100.0, 'size' => 10]]], 'mock');
$child = $GLOBALS['TEST_DIR'] . '/place.php';
file_put_contents($child, '<?php
require ' . var_export(__DIR__ . '/../htdocs/stock/api/_bootstrap.php', true) . ';
require ' . var_export(__DIR__ . '/../htdocs/stock/api/_trade.php', true) . ';
$GLOBALS["MARKET_NOW"] = ' . $GLOBALS['MARKET_NOW'] . ';
while (microtime(true) < (float)$argv[1]) usleep(1000);
try { place_order(' . $josh . ', "2603", "B", "LIMIT", 95.0, 1000, read_quote(' . $josh . ', "2603")); echo "ok"; }
catch (UserError $e) { echo "no"; }');
$go = microtime(true) + 0.8;
$procs = [];
for ($i = 0; $i < 6; $i++) {
    $procs[] = proc_open(['php', $child, (string)$go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['STOCK_DATA_DIR' => $GLOBALS['TEST_DIR']] + getenv());
    $outs[] = $pipes;
}
$res = [];
foreach ($procs as $i => $p) {
    $res[] = stream_get_contents($outs[$i][1]) . stream_get_contents($outs[$i][2]);
    proc_close($p);
}
sort($res);
check('6 個子行程同時下單：1 筆成功、5 筆可用現金不足', $res, ['no', 'no', 'no', 'no', 'no', 'ok']);
check('只圈存一筆', $pdo->query("SELECT COUNT(*) FROM orders WHERE user_id = $josh AND status = 'PENDING'")->fetchColumn(), 1);
check('圈存不超過現金', reserved_cash($josh) <= 150000, true);

echo "4b. DbBusy：拿不到鎖不會把 history_requests 標成完成\n";
$other = db_connect();
$lk = $other->prepare('SELECT GET_LOCK(?, 0)');
$lk->execute([substr('stockt_tx_' . config('db_name'), 0, 64)]);
check('另一個連線拿到寫入鎖', (int)$lk->fetchColumn(), 1);
$t0 = microtime(true);
try {
    tx(fn() => null);
    check('tx() 應該丟 DbBusy', 'no error', 'DbBusy');
} catch (DbBusy $e) {
    check('tx() 等 db_lock_wait 秒後丟 DbBusy', microtime(true) - $t0 >= 1.5, true);
}
check('DbBusy 不是 UserError（背景流程的 catch (UserError) 接不到）', is_subclass_of('DbBusy', 'UserError'), false);
request_history($josh, '2330', 'D', strtotime('2026-01-01 00:00:00 Asia/Taipei'));
$feed = new UserFeed($josh, null, true);
$serve = new ReflectionMethod($feed, 'serveHistory');
$serve->setAccessible(true);
try {
    $serve->invoke($feed);
    check('serveHistory 應該丟 DbBusy', 'no error', 'DbBusy');
} catch (DbBusy $e) {
    check('serveHistory 把 DbBusy 往外丟', true, true);
}
check('history_request 還是 pending', $pdo->query("SELECT status FROM history_requests WHERE user_id = $josh")->fetchColumn(), 'pending');
check('pending_history（LIMIT ?）', count(pending_history($josh, 1)), 1);
$other->exec('DO RELEASE_LOCK(' . $other->quote(substr('stockt_tx_' . config('db_name'), 0, 64)) . ')');
check('放鎖後 tx() 正常', tx(fn() => 42), 42);
engine_inline_tick($josh);
$at = state_get("inline:$josh")['at'] ?? null;
check('inline 引擎有鎖時正常跑（寫 inline 狀態）', $at !== null, true);
$lk->execute([substr('stockt_tx_' . config('db_name'), 0, 64)]);
$GLOBALS['MARKET_NOW'] += 10;
engine_inline_tick($josh);   // 不能丟例外（拿不到鎖時直接 return，不讓整個 API 回 503）
check('inline 引擎拿不到鎖：不丟例外、不寫狀態', state_get("inline:$josh")['at'] ?? null, $at);
// 證交所收盤匯入遇到 DbBusy：不能當成證交所失敗而等 30 分鐘
$day = $GLOBALS['TEST_DIR'] . '/day_all.json';
$rowsJson = [];
foreach (['2330' => '1,080.00', '2454' => '1,510.00', '2603' => '190.50', '0050' => '196.35'] as $c => $px) {
    $rowsJson[] = ['Date' => '1151209', 'Code' => (string)$c, 'Name' => 'x', 'ClosingPrice' => $px, 'TradeValue' => '900', 'TradeVolume' => '1000', 'Change' => '+1.0'];
}
file_put_contents($day, json_encode($rowsJson));
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 15:00:00 Asia/Taipei');
file_put_contents($GLOBALS['TEST_DIR'] . '/empty.json', '[]');
// 子行程用的 config：證交所網址改指到本機檔案（不連網）
$conf = ['twse_stock_day_all_url' => 'file://' . $day, 'twse_companies_url' => 'file://' . $GLOBALS['TEST_DIR'] . '/empty.json'] + $GLOBALS['TEST_CONFIG'];
file_put_contents($GLOBALS['TEST_DIR'] . '/config.php', '<?php return ' . var_export($conf, true) . ';');
$child2 = $GLOBALS['TEST_DIR'] . '/dayall.php';
file_put_contents($child2, '<?php
require ' . var_export(__DIR__ . '/../htdocs/stock/api/_bootstrap.php', true) . ';
require ' . var_export(__DIR__ . '/../htdocs/stock/api/_engine.php', true) . ';
$GLOBALS["MARKET_NOW"] = ' . $GLOBALS['MARKET_NOW'] . ';
daily_stock_day_all();
$s = state_get("stock_day_all");
echo $s === null ? "none" : $s["value"];');
$runDayAll = function () use ($child2) {
    $p = proc_open(['php', $child2], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['STOCK_DATA_DIR' => $GLOBALS['TEST_DIR']] + getenv());
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    return trim((string)preg_replace('/^.*\n/s', '', $out));
};
check('拿不到鎖：STOCK_DAY_ALL 狀態被清掉（下一輪重試，不是 trying）', $runDayAll(), 'none');
check('拿不到鎖：沒有寫進收盤', (int)$pdo->query("SELECT COUNT(*) FROM daily_value WHERE date = '2026-12-09'")->fetchColumn(), 0);
$other->exec('DO RELEASE_LOCK(' . $other->quote(substr('stockt_tx_' . config('db_name'), 0, 64)) . ')');
check('放鎖後下一輪：匯入完成', $runDayAll(), '2026-12-09');
check('放鎖後：收盤寫進去', (int)$pdo->query("SELECT COUNT(*) FROM daily_value WHERE date = '2026-12-09'")->fetchColumn(), 4);
$pdo->exec("DELETE FROM daily_value WHERE date = '2026-12-09'");
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei');

echo "5. 每個 LIMIT ? 都跑一次\n";
$pdo->exec("INSERT INTO candles (user_id, symbol, timeframe, ts, open, high, low, close, volume) VALUES
            (0, '2330', 'D', 1796400000, 1, 1, 1, 1, 1), (0, '2330', 'D', 1796486400, 2, 2, 2, 2, 2), (0, '2330', 'D', 1796572800, 3, 3, 3, 3, 3)");
$pdo->exec("DELETE FROM user_sectors WHERE user_id = $josh");
$pdo->exec("INSERT INTO user_sectors (user_id, industry_code, sort) VALUES ($josh, '24', 0), ($josh, '15', 1)");
check('sector_representatives（LIMIT ? 兩句）', sector_representatives($josh, 1), [['code' => '24', 'symbols' => ['2330']], ['code' => '15', 'symbols' => ['2603']]]);
$pdo->exec("DELETE FROM daily_value");
check('sector_representatives 沒有收盤資料時用代號排序', sector_representatives($josh, 1)[0]['symbols'] ?? null, ['2330']);
check('read_candles 日 K（LIMIT ?）', count(read_candles(0, '2330', 'D')) >= 3, true);
check('read_candles_before（LIMIT ?）', count(read_candles_before(0, '2330', 'D', 1796572800 * 1000)) >= 1, true);
check('admin_invites（LIMIT ?）', count(admin_invites(2)), 2);
$pdo->exec("INSERT INTO daily_value (date, symbol, trade_value, close, `change`) VALUES ('2026-12-08', '2330', 9, 1080, 15), ('2026-12-08', '2603', 8, 190.5, -1.5)");
check('ticker_items 依追蹤板塊（LIMIT ?）', count(ticker_items()['items']) >= 2, true);
$pdo->exec('DELETE FROM user_sectors');
check('ticker_items 依成交值（LIMIT ?）', count(ticker_items()['items']) >= 2, true);

echo "6. 自選股重複加入、排序\n";
echo "  （HTTP 版在下面伺服器啟動後測）\n";

echo "7. 匯出 stockt.sql、匯入、打包標記\n";
$pdo->prepare('INSERT INTO positions (user_id, symbol, qty_shares, avg_cost) VALUES (?, ?, ?, ?)')->execute([$josh, '2330', 3000, 1080.0 / 3 + 0.1234567890123]);
$pdo->exec("INSERT INTO app_state (`key`, value, updated_at) VALUES ('stockt_build', 'old', 1)");   // 匯出時要排除
$dir = $GLOBALS['TEST_DIR'] . '/site';
mkdir($dir);
$build = bin2hex(random_bytes(8));
$name1 = $GLOBALS['TEST_DB'] . '_a';
$name2 = $GLOBALS['TEST_DB'] . '_b';
$name3 = $GLOBALS['TEST_DB'] . '_c';
$extraDbs = [$name1, $name2, $name3, $GLOBALS['TEST_DB'] . '_x'];
$php = fn(array $args, array $env = []) => (function () use ($args, $env) {
    $p = proc_open(array_merge(['php'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + getenv());
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    return [proc_close($p), $out];
})();
[$rc, $out] = $php([__DIR__ . '/../tools/export-sql.php', '--data=' . $GLOBALS['TEST_DIR'], '--verify', '--login=Josh'], ['STOCKT_VERIFY_PASS' => 'abcd1234']);
check('export-sql --verify 通過（匯出→匯入→每列相同→登入）', [$rc, str_contains($out, '驗證通過')], [0, true]);
[$rc] = $php([__DIR__ . '/../tools/export-sql.php', '--data=' . $GLOBALS['TEST_DIR'], '--verify', '--login=Josh'], ['STOCKT_VERIFY_PASS' => 'wrong']);
check('--verify 密碼不對會失敗', $rc, 1);
[$rc, $out] = $php([__DIR__ . '/../tools/export-sql.php', '--data=' . $GLOBALS['TEST_DIR'], "--db-name=$name1", "--build-id=$build", "--out=$dir/stockt.sql"]);
check('export-sql 產生 stockt.sql', $rc, 0);
$sql = file_get_contents("$dir/stockt.sql");
$lines = explode("\n", rtrim($sql));
check('最後一句是打包標記', (bool)preg_match("/^REPLACE INTO app_state \\(`key`, value, updated_at\\) VALUES \\('stockt_build', '$build', \\d+\\);$/", end($lines)), true);
check('舊的 stockt_build 列沒有被匯出', substr_count($sql, "'stockt_build'"), 1);
check('CREATE TABLE 不帶 IF NOT EXISTS', [str_contains($sql, 'IF NOT EXISTS users'), str_contains($sql, "CREATE TABLE users (")], [false, true]);
$srv = test_server();
run_sql_file($srv, "$dir/stockt.sql");
$imp = db_connect(false);
$imp->exec("USE `$name1`");
check('匯入後 avg_cost 完全相等', $imp->query("SELECT avg_cost FROM positions WHERE symbol = '2330'")->fetchColumn(), $pdo->query("SELECT avg_cost FROM positions WHERE symbol = '2330'")->fetchColumn());
check('匯入後 trade_value、change 相同', $imp->query("SELECT CONCAT(trade_value, '/', `change`) FROM daily_value WHERE symbol = '2603'")->fetchColumn(), '8/-1.5');
check('匯入後打包標記相符', $imp->query("SELECT value FROM app_state WHERE `key` = 'stockt_build'")->fetchColumn(), $build);
try {
    run_sql_file($srv, "$dir/stockt.sql");
    check('重複匯入應該報 1050', 'no error', 1050);
} catch (PDOException $e) {
    check('重複匯入報 #1050（already exists）', db_error_code($e), 1050);
}
file_put_contents("$dir/bad.sql", "SELECT 1;\nSELECT 2");
try {
    run_sql_file($srv, "$dir/bad.sql");
    check('結尾不完整要報錯', 'no error', 'error');
} catch (RuntimeException $e) {
    check('run_sql_file：結尾沒有分號就報錯', str_contains($e->getMessage(), '不完整'), true);
}
$schemaComments = implode("\n", array_filter(explode("\n", file_get_contents(__DIR__ . '/../stock_data/schema.sql')), fn($l) => str_contains($l, '--')));
check('schema.sql 的註解沒有半形分號', preg_match('/--[^\n]*;/', $schemaComments), 0);

echo "8–9. 錯誤畫面、一鍵建立（HTTP）\n";
$base = $GLOBALS['TEST_CONFIG'];
$writeConf = function (array $over) use ($dir, $base) {
    file_put_contents("$dir/config.php", '<?php return ' . var_export($over + $base, true) . ';');
};
$port = 19000 + getmypid() % 1000;
$proc = proc_open(['php', '-S', "127.0.0.1:$port", '-t', __DIR__ . '/../htdocs'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['STOCK_DATA_DIR' => $dir] + getenv());
usleep(400000);
$cookie = "$dir/cookie.txt";
$http = function (string $method, string $path, $post = null, array $headers = []) use ($port, $cookie) {
    $ch = curl_init("http://127.0.0.1:$port/stock/$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
    if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, (string)$body];
};
$title = fn(string $html) => preg_match('#<h1[^>]*>(.*?)</h1>#u', $html, $m) ? $m[1] : null;

$writeConf(['db_name' => $name1, 'build_id' => $build]);
[$code, $body] = $http('GET', 'home.php');
check('匯入完整：首頁 200、沒有說明頁', [$code, str_contains($body, '<h1 style="font-size:22px">')], [200, false]);
$writeConf(['db_name' => $name1, 'build_id' => $build, 'db_pass' => 'Secret-pw-9']);
[$code, $body] = $http('GET', 'home.php');
check('E3 密碼錯：標題', [$code, $title($body)], [500, 'MySQL 帳號或密碼不對']);
check('E3 畫面不出現密碼', str_contains($body, 'Secret-pw-9'), false);
$writeConf(['db_name' => $name1, 'build_id' => $build, 'db_port' => 1, 'db_pass' => 'Secret-pw-9']);
[, $body] = $http('GET', 'home.php');
check('E2 連不到 MySQL', $title($body), '連不到 MySQL');
check('E2 畫面不出現密碼', str_contains($body, 'Secret-pw-9'), false);
$writeConf(['db_name' => $name1, 'build_id' => 'ffffffffffffffff']);
[, $body] = $http('GET', 'home.php');
check('E6 打包標記不符', $title($body), '資料庫和這份網站對不上');
[$code, $body] = $http('GET', 'api/status.php');
check('API 也回 JSON（未登入先回 401）', $code, 401);
// 有表但沒有標記
test_server()->exec("CREATE DATABASE `$name2` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$c2 = db_connect(false);
$c2->exec("USE `$name2`");
run_sql_file($c2, __DIR__ . '/../stock_data/schema.sql');
$writeConf(['db_name' => $name2, 'build_id' => $build]);
[, $body] = $http('GET', 'home.php');
check('E6 有表但沒有標記', $title($body), '資料庫和這份網站對不上');
check('E6 不出現建立資料庫按鈕（有表就不寫入）', str_contains($body, '建立資料庫</button>'), false);
// 截掉最後幾句再匯入
$cut = implode("\n", array_slice($lines, 0, -3)) . "\n";
file_put_contents("$dir/cut.sql", str_replace("`$name1`", "`$name3`", $cut));
run_sql_file(test_server(), "$dir/cut.sql");
$writeConf(['db_name' => $name3, 'build_id' => $build]);
[, $body] = $http('GET', 'home.php');
check('匯入中斷（沒有最後一句）→ E6', $title($body), '資料庫和這份網站對不上');
// 沒有資料庫 → E4 ＋ 一鍵建立
$name4 = $GLOBALS['TEST_DB'] . '_x';
$writeConf(['db_name' => $name4, 'build_id' => $build]);
[$code, $body] = $http('GET', 'home.php');
check('E4 資料庫不存在', [$code, $title($body)], [500, '還沒匯入資料庫']);
// 非本機（從 127.0.0.2 連線，REMOTE_ADDR 不是 127.0.0.1／::1）：沒有按鈕，POST 也不建立
$ch = curl_init("http://127.0.0.1:$port/stock/home.php");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_INTERFACE => '127.0.0.2', CURLOPT_POSTFIELDS => 'stockt_setup=1&csrf=x']);
$remote = (string)curl_exec($ch);
curl_close($ch);
check('非本機：沒有建立資料庫按鈕', [str_contains($remote, '還沒匯入資料庫'), str_contains($remote, '建立資料庫</button>')], [true, false]);
check('非本機 POST：資料庫沒有被建立', (int)test_server()->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$name4'")->fetchColumn(), 0);
check('E4 有建立資料庫按鈕', str_contains($body, '建立資料庫</button>'), true);
check('E4 顯示 stockt.sql 完整路徑', str_contains($body, h(realpath($dir) . DIRECTORY_SEPARATOR . 'stockt.sql')), true);
check('E4 phpMyAdmin 連結', str_contains($body, 'href="http://127.0.0.1:' . $port . '/phpmyadmin/"'), true);
preg_match('/name="csrf" value="([^"]+)"/', $body, $m);
[, $body] = $http('POST', 'home.php', ['stockt_setup' => '1', 'csrf' => 'bad']);
check('CSRF 錯：不建立', [str_contains($body, '建立失敗'), (int)test_server()->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$name4'")->fetchColumn()], [true, 0]);
[$code, $body] = $http('POST', 'home.php', ['stockt_setup' => '1', 'csrf' => $m[1] ?? '']);
check('一鍵建立成功', [$code, $title($body)], [200, '資料庫建好了']);
[$code] = $http('GET', 'home.php');
check('建立後首頁 200', $code, 200);
[, $page] = $http('GET', 'login.php');
preg_match('/name="csrf" value="([^"]+)"/', $page, $m);
[$code, $body] = $http('POST', 'login.php', ['username' => 'JOSH', 'password' => 'abcd1234', 'csrf' => $m[1] ?? '']);
check('建立的資料庫可以登入（帳號大寫 JOSH 也行）', $code, 302);
$cookie2 = "$dir/cookie2.txt";
$ch = curl_init("http://127.0.0.1:$port/stock/register.php?code=" . $codes[4]);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookie2, CURLOPT_COOKIEFILE => $cookie2]);
preg_match('/name="csrf" value="([^"]+)"/', (string)curl_exec($ch), $m2);
curl_setopt_array($ch, [CURLOPT_POSTFIELDS => http_build_query(['code' => $codes[4], 'username' => 'newbie', 'password' => 'abcd12345', 'password2' => 'abcd12345', 'csrf' => $m2[1] ?? ''])]);
curl_exec($ch);
$regCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
$imp4 = db_connect(false);
$imp4->exec("USE `$name4`");
check('匯入的資料庫：邀請碼可以註冊新帳號', [$regCode, (int)$imp4->query("SELECT COUNT(*) FROM users WHERE username = 'newbie'")->fetchColumn()], [302, 1]);

echo "6（HTTP）. 自選股重複加入不報錯、排序正確\n";
[, $page] = $http('GET', 'index.php');
preg_match('/name="csrf-token" content="([^"]+)"/', $page, $m);
$hdr = ['Content-Type: application/json', 'X-CSRF-Token: ' . ($m[1] ?? '')];
[$c1, $b1] = $http('POST', 'api/watchlist.php', json_encode(['action' => 'add', 'symbol' => '2454']), $hdr);
[$c2, $b2] = $http('POST', 'api/watchlist.php', json_encode(['action' => 'add', 'symbol' => '2454']), $hdr);
check('加入兩次都 200', [$c1, $c2], [200, 200]);
$list = array_column(json_decode($b2, true)['data'] ?? [], 'symbol');
check('2454 只出現一次、排在最後', [array_count_values($list)['2454'] ?? 0, end($list)], [1, '2454']);
$w = db_connect(false);
$w->exec("USE `$name4`");
$sorts = $w->query("SELECT sort FROM watchlist WHERE user_id = $josh ORDER BY sort")->fetchAll(PDO::FETCH_COLUMN);
check('sort 連續不重複', $sorts, range(0, count($sorts) - 1));

echo "8b. 設定頁刪除 keyerr（`key` 欄位）\n";
$w->exec("REPLACE INTO app_state (`key`, value, updated_at) VALUES ('keyerr:$josh', 'x', 1)");
[, $page] = $http('GET', 'settings.php');
preg_match('/name="csrf" value="([^"]+)"/', $page, $m);
[$code] = $http('POST', 'settings.php', ['action' => 'save_key', 'fugle_key' => str_repeat('a', 32), 'csrf' => $m[1] ?? '']);
check('設定頁儲存金鑰 200', $code, 200);
check('keyerr 被刪掉', $w->query("SELECT COUNT(*) FROM app_state WHERE `key` = 'keyerr:$josh'")->fetchColumn(), 0);

echo "9b. 一鍵建立的保護\n";
$_SERVER['REMOTE_ADDR'] = '192.168.1.20';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '127.0.0.1';
check('非本機 IP 不行（不看 X-Forwarded-For）', is_local_request(), false);
$_SERVER['REMOTE_ADDR'] = '::1';
check('::1 可以', is_local_request(), true);
check('資料庫已經有表：db_run_setup 不執行（回 1050）', db_run_setup(), 1050);
check('完整安裝版（沒有 build_id）不顯示按鈕', db_setup_allowed(), false);

proc_terminate($proc);
proc_close($proc);
finish();
