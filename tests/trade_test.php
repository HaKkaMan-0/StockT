<?php
// 撮合、費用、持倉的單元測試（不需要 Apache，也不需要網路）
//   php tests/trade_test.php
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/stockt_test_' . getmypid();
@mkdir($tmp);
file_put_contents("$tmp/config.php", "<?php return ['db_path' => __DIR__ . '/app.sqlite', 'market_source' => 'mock', 'force_market_open' => true, 'initial_cash' => 1000000];");
putenv("STOCK_DATA_DIR=$tmp");

require __DIR__ . '/../htdocs/stock/api/_bootstrap.php';
require __DIR__ . '/../htdocs/stock/api/_market.php';
date_default_timezone_set('Asia/Taipei');

$pdo = db();
$pdo->exec(file_get_contents(__DIR__ . '/../stock_data/schema.sql'));
$pdo->exec("INSERT INTO users (id, username, password_hash) VALUES (1, 'a', 'x'), (2, 'b', 'x')");
$pdo->exec('INSERT INTO settings (user_id) VALUES (1), (2)');
$pdo->exec('INSERT INTO accounts (user_id, initial_cash, cash) VALUES (1, 1000000, 1000000), (2, 1000000, 1000000)');

$fails = 0;
function check(string $name, $got, $want): void
{
    global $fails;
    $ok = is_float($want) ? abs($got - $want) < 1e-6 : $got === $want;
    echo ($ok ? "  ok  " : "  FAIL") . "  $name" . ($ok ? '' : '：得到 ' . var_export($got, true) . '，預期 ' . var_export($want, true)) . "\n";
    if (!$ok) $fails++;
}
function q(float $bid, float $ask): array
{
    return ['last' => $bid, 'ref' => 100.0, 'bids' => [['price' => $bid, 'size' => 10]], 'asks' => [['price' => $ask, 'size' => 10]]];
}
function acct(int $uid): array
{
    $st = db()->prepare('SELECT cash, reserved FROM accounts WHERE user_id = ?');
    $st->execute([$uid]);
    return array_map('intval', $st->fetch());
}
function position(int $uid, string $sym): ?array
{
    $st = db()->prepare('SELECT shares, avg_cost, realized_pnl FROM positions WHERE user_id = ? AND symbol = ?');
    $st->execute([$uid, $sym]);
    return $st->fetch() ?: null;
}
function lastFill(): array
{
    return db()->query('SELECT * FROM fills ORDER BY id DESC LIMIT 1')->fetch();
}

echo "費用\n";
$s = ['fee_rate' => 0.001425, 'fee_discount' => 1.0, 'fee_min' => 20];
check('手續費 201,000 元 → 286', calc_fee(201000, $s), 286);
check('手續費低於最低 → 20', calc_fee(10000, $s), 20);
check('6 折手續費 1,000,000 → 855', calc_fee(1000000, ['fee_discount' => 0.6] + $s), 855);
check('證交稅 100,000 → 300', calc_tax(100000), 300);
check('證交稅不足一元不計 12,345 → 37', calc_tax(12345), 37);

echo "升降單位\n";
check('9.99 → 0.01', tick_size(9.99), 0.01);
check('50 → 0.1', tick_size(50), 0.1);
check('1000 → 5', tick_size(1000), 5.0);
check('312.3 對齊 → 312.5', round_tick(312.3), 312.5);
check('512.3 對齊 → 512', round_tick(512.3), 512.0);
check('100.05 不在升降單位上', on_tick(100.05), false);

echo "市價買\n";
$o = place_order(1, '2330', 'buy', 'market', null, 2000, '', q(100, 100.5), true);
check('立即成交', $o['status'], 'filled');
check('成交價為最佳賣價', (float)lastFill()['price'], 100.5);
check('現金扣 201,286', acct(1), ['cash' => 798714, 'reserved' => 0]);
check('持股 2000', (int)position(1, '2330')['shares'], 2000);
check('均價含手續費 100.643', (float)position(1, '2330')['avg_cost'], 100.643);

echo "限價買：先掛單、凍結資金，價格穿過才成交\n";
$o = place_order(1, '2330', 'buy', 'limit', 99.0, 1000, '回檔買', q(100, 100.5), true);
check('未成交', $o['status'], 'open');
check('凍結 99,141（含預估手續費）', acct(1)['reserved'], 99141);
check('最佳賣價 99.5 > 限價 99 不成交', match_open_orders('2330', q(99, 99.5)), 0);
check('最佳賣價 98.5 ≤ 限價 → 成交 1 筆', match_open_orders('2330', q(98, 98.5)), 1);
check('以最佳賣價 98.5 成交', (float)lastFill()['price'], 98.5);
check('退回凍結、現金扣 98,640', acct(1), ['cash' => 700074, 'reserved' => 0]);
check('持股 3000', (int)position(1, '2330')['shares'], 3000);

echo "賣出檢查\n";
$o = place_order(1, '2330', 'sell', 'limit', 105.0, 3000, '', q(100, 100.5), true);
check('限價賣掛單', $o['status'], 'open');
$o2 = place_order(1, '2330', 'sell', 'market', null, 1000, '', q(100, 100.5), true);
check('可賣股數被掛單佔用 → 拒絕', $o2['status'], 'rejected');
check('拒絕原因', $o2['reject_reason'], '可賣股數不足（可賣 0 股）');
$c = cancel_order(1, (int)$o['id']);
check('撤單', $c['status'], 'cancelled');
try {
    cancel_order(1, (int)$o['id']);
    check('重複撤單要失敗', false, true);
} catch (UserError $e) {
    check('重複撤單要失敗', $e->getMessage(), '只能撤銷未成交的委託');
}
try {
    cancel_order(2, (int)$o['id']);
    check('不能撤別人的單', false, true);
} catch (UserError $e) {
    check('不能撤別人的單', $e->getMessage(), '找不到這筆委託');
}

echo "市價賣：扣手續費與證交稅，算已實現損益\n";
$avg = (float)position(1, '2330')['avg_cost'];
$o = place_order(1, '2330', 'sell', 'market', null, 1000, '', q(100, 100.5), true);
check('立即成交', $o['status'], 'filled');
$f = lastFill();
check('以最佳買價 100 成交', (float)$f['price'], 100.0);
check('手續費 143、證交稅 300', [(int)$f['fee'], (int)$f['tax']], [143, 300]);
check('入帳 99,557', acct(1)['cash'], 700074 + 99557);
check('已實現 = 99,557 − 成本', (int)position(1, '2330')['realized_pnl'], 99557 - (int)round($avg * 1000));
check('剩 2000 股、均價不變', [(int)position(1, '2330')['shares'], (float)position(1, '2330')['avg_cost']], [2000, $avg]);

echo "限價賣：最佳買價 ≥ 限價才成交\n";
place_order(1, '2330', 'sell', 'limit', 101.0, 2000, '', q(100, 100.5), true);
check('買價 100.5 < 101 不成交', match_open_orders('2330', q(100.5, 101)), 0);
check('買價 101.5 ≥ 101 → 成交', match_open_orders('2330', q(101.5, 102)), 1);
check('以最佳買價 101.5 成交', (float)lastFill()['price'], 101.5);
check('全部賣光', (int)position(1, '2330')['shares'], 0);

echo "資金不足與非交易時段\n";
$o = place_order(2, '2317', 'buy', 'limit', 200.0, 499000, '', q(200, 200.5), true);
check('資金不足 → 拒絕且不凍結', [$o['status'], acct(2)['reserved']], ['rejected', 0]);
try {
    place_order(2, '2317', 'buy', 'market', null, 1000, '', q(200, 200.5), false);
    check('休市不能下市價單', false, true);
} catch (UserError $e) {
    check('休市不能下市價單', true, true);
}
$o = place_order(2, '2317', 'buy', 'limit', 205.0, 1000, '', q(200, 200.5), false);
check('休市時限價單只掛單、不成交', $o['status'], 'open');
cancel_order(2, (int)$o['id']);
check('撤單後凍結歸零', acct(2), ['cash' => 1000000, 'reserved' => 0]);

echo "帳戶彙總\n";
place_order(2, '2317', 'buy', 'market', null, 1000, '', q(200, 200), true);
$sum = account_summary(2, fn($s) => ['last' => 210.0, 'name' => '鴻海']);
$p = $sum['positions'][0];
// 成本 200,000 + 285 = 200,285；市值 210,000，賣出費用 299 + 630
check('市值 210,000', $p['market_value'], 210000);
check('未實現 = 210,000 − 299 − 630 − 200,285', $p['unrealized'], 210000 - 299 - 630 - 200285);
check('總資產 = 現金 + 市值', $sum['account']['equity'], $sum['account']['cash'] + 210000);

echo "模擬行情\n";
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei');
$mq = mock_quote('2330');
check('同一時間報價可重現', mock_quote('2330')['last'], $mq['last']);
check('價格在升降單位上', on_tick($mq['last']), true);
check('五檔各 5 檔', [count($mq['bids']), count($mq['asks'])], [5, 5]);
check('最佳賣價 > 最佳買價', $mq['asks'][0]['price'] > $mq['bids'][0]['price'], true);
$c5 = mock_intraday_candles('2330', 5);
check('10:30 有 18 根 5 分 K', count($c5), 18);
$daily = mock_daily('2330', '2026-01-01', '2026-12-09');
check('日 K 最後一天是今天', end($daily)['date'], '2026-12-09');
check('日 K 收盤 = 盤中走勢', end($daily)['close'], round_tick(mock_path('2330', '2026-12-09')[90]));

echo "證交所日 K 解析\n";
check('民國日期', roc_to_iso('115/12/01'), '2026-12-01');
check('格式不對回 null', roc_to_iso('2026-12-01'), null);
$sample = [
    'stat' => 'OK',
    'fields' => ['日期', '成交股數', '成交金額', '開盤價', '最高價', '最低價', '收盤價', '漲跌價差', '成交筆數'],
    'data' => [
        ['115/12/01', '25,123,456', '29,000,000,000', '1,160.00', '1,170.00', '1,155.00', '1,165.00', '+5.00', '45,678'],
        ['115/12/02', '0', '0', '--', '--', '--', '--', ' 0.00', '0'],
        ['115/12/03', '31,000,999', '36,000,000,000', '1,165.00', '1,180.00', '1,160.00', '1,175.00', '+10.00', '50,000'],
    ],
];
$rows = twse_parse_stock_day($sample);
check('沒成交的日子略過', count($rows), 2);
check('第一筆', $rows[0], ['date' => '2026-12-01', 'open' => 1160.0, 'high' => 1170.0, 'low' => 1155.0, 'close' => 1165.0, 'volume' => 25123]);
check('stat 不是 OK → 空陣列', twse_parse_stock_day(['stat' => '很抱歉，沒有符合條件的資料!']), []);
$swapped = $sample;
$swapped['fields'] = array_reverse($sample['fields']);
$swapped['data'] = array_map('array_reverse', $sample['data']);
check('欄位順序變了也能解析', twse_parse_stock_day($swapped), $rows);
check('模擬行情時日 K 也用模擬', daily_source(), 'mock');

echo "4 小時 K 與週 K\n";
$ts = fn($s) => (new DateTimeImmutable($s, tz()))->getTimestamp();
$bar = fn($t, $o, $h, $l, $c, $v) => ['time' => $ts($t), 'open' => $o, 'high' => $h, 'low' => $l, 'close' => $c, 'volume' => $v];
$h60 = [
    $bar('2026-12-10 09:00', 100, 102, 99, 101, 10), $bar('2026-12-10 10:00', 101, 103, 100, 102, 20),
    $bar('2026-12-10 11:00', 102, 104, 98, 99, 30), $bar('2026-12-10 12:00', 99, 100, 97, 98, 40),
    $bar('2026-12-10 13:00', 98, 99, 96, 97, 50),
    $bar('2026-12-11 09:00', 97, 105, 97, 104, 60),
];
$h4 = aggregate_4h($h60);
check('每天兩根：09:00、13:00', array_map(fn($b) => local_dt($b['time'])->format('m-d H:i'), $h4), ['12-10 09:00', '12-10 13:00', '12-11 09:00']);
check('09:00 那根合併 4 根 60 分 K', array_intersect_key($h4[0], array_flip(['open', 'high', 'low', 'close', 'volume'])), ['open' => 100, 'high' => 104, 'low' => 97, 'close' => 98, 'volume' => 100]);
check('13:00 那根只有收盤前 30 分鐘', [$h4[1]['open'], $h4[1]['close'], $h4[1]['volume']], [98, 97, 50]);
$d = fn($t, $o, $h, $l, $c) => ['time' => $t, 'open' => $o, 'high' => $h, 'low' => $l, 'close' => $c, 'volume' => 1];
$w = aggregate_weekly([
    $d('2025-12-29', 10, 11, 9, 10.5), $d('2026-01-02', 10.5, 12, 10, 11.5),   // 跨年同一週
    $d('2026-01-05', 11.5, 13, 11, 12), $d('2026-01-09', 12, 12.5, 8, 9),
]);
check('跨年的同一週合成一根', count($w), 2);
check('週 K 時間 = 該週第一個交易日', array_column($w, 'time'), ['2025-12-29', '2026-01-05']);
check('週 K 開高低收量', [$w[1]['open'], $w[1]['high'], $w[1]['low'], $w[1]['close'], $w[1]['volume']], [11.5, 13, 8, 9, 2]);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei');
$m4 = aggregate_4h(mock_hourly_history('2330', '2026-12-07'));
check('模擬 4H：12/7、12/8 各兩根，12/9 盤中一根', count($m4), 5);
check('模擬 4H 最後一根是今天 09:00', local_dt(end($m4)['time'])->format('Y-m-d H:i'), '2026-12-09 09:00');

@unlink("$tmp/app.sqlite");
@rmdir($tmp);
echo $fails ? "\n{$fails} 項失敗\n" : "\n全部通過\n";
exit($fails ? 1 : 0);
