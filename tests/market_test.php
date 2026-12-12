<?php
// 行情函式庫：php tests/market_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_market.php';

$pdo = db();
$pdo->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (1, 'a', 'x', 'x'), (2, 'b', 'x', 'x')");
$pdo->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = 2')->execute([encrypt_secret('KEY')]);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei');

echo "交易時段\n";
check('週三 10:30 盤中', is_trading_time(), true);
check('08:45 可收單、未開盤', [is_order_window(strtotime('2026-12-09 08:45 Asia/Taipei')), is_trading_time(strtotime('2026-12-09 08:45 Asia/Taipei'))], [true, false]);
check('13:30 收盤', [is_trading_time(strtotime('2026-12-09 13:30 Asia/Taipei')), is_order_window(strtotime('2026-12-09 13:30 Asia/Taipei'))], [false, false]);
check('週六休市', is_order_window(strtotime('2026-12-12 10:00 Asia/Taipei')), false);

echo "升降單位與漲跌停\n";
check('312.3 → 312.5', round_tick(312.3), 312.5);
check('漲停 前收 1000 → 1100', limit_up(1000), 1100.0);
check('跌停 前收 1000 → 900', limit_down(1000), 900.0);
check('漲停 前收 46.3 → 50.9（0.1 單位、往下取）', limit_up(46.3), 50.9);
check('跌停 前收 46.3 → 41.7（0.05 單位、往上取）', limit_down(46.3), 41.7);
check('漲停 前收 9.5 → 10.45', limit_up(9.5), 10.45);
check('ETF 判斷', [is_etf('0050'), is_etf('2330')], [true, false]);

echo "ETF 升降單位與漲跌停（審查 S1）\n";
check('0050 @190.05 符合升降單位（ETF 50 元以上 0.05）', on_tick(190.05, '0050'), true);
check('同樣價格的股票不符合（100–500 元 0.5）', on_tick(190.05, '2330'), false);
check('00878 @20.01 符合（ETF 50 元以下 0.01）', on_tick(20.01, '00878'), true);
check('2330 @1005 符合（1000 元以上 5）', on_tick(1005, '2330'), true);
check('0050 前收 191.30 → 漲停 210.40', limit_up(191.30, '0050'), 210.4);
check('0050 前收 191.30 → 跌停 172.20', limit_down(191.30, '0050'), 172.2);
check('價格小數位跟升降單位（審查 D2）', [price_decimals(612, '2330'), price_decimals(190.05, '0050'), price_decimals(312.5, '2330'), price_decimals(1005, '2330')], [0, 2, 1, 0]);

echo "民國日期\n";
check('115/12/01', roc_to_iso('115/12/01'), '2026-12-01');
check('1151201', roc_to_iso('1151201'), '2026-12-01');
check('格式不對', roc_to_iso('2026-12-01'), null);

echo "證交所 STOCK_DAY\n";
$sample = ['stat' => 'OK', 'fields' => ['日期', '成交股數', '成交金額', '開盤價', '最高價', '最低價', '收盤價', '漲跌價差', '成交筆數'],
    'data' => [['115/12/01', '25,123,456', '1', '1,160.00', '1,170.00', '1,155.00', '1,165.00', '+5.00', '1'],
               ['115/12/02', '0', '0', '--', '--', '--', '--', '0', '0']]];
check('沒成交的日子略過、股換算成張', twse_parse_stock_day($sample), [['date' => '2026-12-01', 'open' => 1160.0, 'high' => 1170.0, 'low' => 1155.0, 'close' => 1165.0, 'volume' => 25123]]);
check('stat 不是 OK', twse_parse_stock_day(['stat' => '很抱歉']), []);

echo "證交所 STOCK_DAY_ALL\n";
$all = twse_parse_stock_day_all([
    ['Date' => '1151211', 'Code' => '2330', 'Name' => '台積電', 'TradeVolume' => '30,000,000', 'TradeValue' => '35000000000', 'OpeningPrice' => '1160.00', 'HighestPrice' => '1175.00', 'LowestPrice' => '1155.00', 'ClosingPrice' => '1170.00'],
    ['Code' => '9999', 'Name' => '停牌', 'ClosingPrice' => ''],
], '2026-12-11');
check('解析一檔、略過沒收盤價的', count($all), 1);
check('欄位', [$all[0]['date'], $all[0]['symbol'], $all[0]['close'], $all[0]['volume'], $all[0]['trade_value']], ['2026-12-11', '2330', 1170.0, 30000, 35000000000]);

echo "K 線合成\n";
$t = fn($s) => strtotime("2026-12-09 $s Asia/Taipei");
$b = fn($time, $o, $h, $l, $c, $v = 1) => ['time' => $t($time), 'open' => $o, 'high' => $h, 'low' => $l, 'close' => $c, 'volume' => $v];
$m1 = [$b('09:00', 10, 11, 9, 10.5), $b('09:01', 10.5, 12, 10, 11), $b('09:04', 11, 11.5, 8, 9), $b('09:05', 9, 9.5, 9, 9.2)];
$m5 = aggregate_minutes($m1, 5);
check('5 分 K：09:00 與 09:05 兩根', array_map(fn($x) => date('H:i', $x['time']), $m5), ['09:00', '09:05']);
check('09:00 那根 OHLCV', array_slice(array_values($m5[0]), 1), [10, 12, 8, 9, 3]);
$h60 = [$b('09:00', 1, 2, 1, 2), $b('10:00', 2, 3, 2, 3), $b('11:00', 3, 4, 3, 4), $b('12:00', 4, 5, 4, 5), $b('13:00', 5, 6, 4, 4)];
$h4 = aggregate_4h($h60);
check('4H：09:00（4 小時）與 13:00（30 分鐘）', array_map(fn($x) => [date('H:i', $x['time']), $x['open'], $x['close'], $x['volume']], $h4), [['09:00', 1, 5, 4], ['13:00', 5, 4, 1]]);
$d = fn($date, $c) => ['time' => day_ts($date), 'open' => $c, 'high' => $c + 1, 'low' => $c - 1, 'close' => $c, 'volume' => 1];
$w = aggregate_weekly([$d('2025-12-29', 10), $d('2026-01-02', 11), $d('2026-01-05', 12), $d('2026-01-09', 9)]);
check('週 K：跨年同一週合成一根', array_map(fn($x) => [date('Y-m-d', $x['time']), $x['open'], $x['close'], $x['high'], $x['low'], $x['volume']], $w),
    [['2025-12-29', 10, 11, 12, 9, 2], ['2026-01-05', 12, 9, 13, 8, 2]]);

echo "報價快取（每人分開）\n";
write_quote(1, '2330', ['price' => 1010.0, 'prev_close' => 1000.0, 'bids' => [['price' => 1010, 'size' => 3]], 'asks' => [], 'name' => '台積電'], 'mock');
$q = read_quote(1, '2330');
check('漲跌自動算', [$q['change'], $q['change_pct']], [10.0, 1.0]);
check('漲跌停', [$q['limit_up'], $q['limit_down']], [1100.0, 900.0]);
check('別人讀不到', read_quote(2, '2330'), null);
write_quote(1, '2330', ['bids' => [['price' => 1005, 'size' => 9]]], 'mock');
$q = read_quote(1, '2330');
check('只更新五檔時保留價格與前收', [$q['price'], $q['prev_close'], $q['bids'][0]['price']], [1010.0, 1000.0, 1005]);
$GLOBALS['MARKET_NOW'] += 121;
check('超過 2 分鐘標延遲', read_quote(1, '2330')['stale'], true);
$GLOBALS['MARKET_NOW'] -= 121;

echo "K 線快取\n";
write_candles(1, '2330', '1', [$b('09:00', 1, 1, 1, 1)]);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-10 10:30:00 Asia/Taipei');
write_candles(1, '2330', '1', [['time' => strtotime('2026-12-10 09:00 Asia/Taipei'), 'open' => 2, 'high' => 2, 'low' => 2, 'close' => 2, 'volume' => 1]]);
$c = read_candles(1, '2330', '1');
check('分 K 只回最近一個交易日、時間是毫秒', [count($c), $c[0]['timestamp'], $c[0]['close']], [1, strtotime('2026-12-10 09:00 Asia/Taipei') * 1000, 2.0]);
write_candles(1, '2330', '60', [
    ['time' => strtotime('2026-12-08 09:00 Asia/Taipei'), 'open' => 1, 'high' => 1, 'low' => 1, 'close' => 1, 'volume' => 1],
    ['time' => strtotime('2026-12-09 13:00 Asia/Taipei'), 'open' => 2, 'high' => 2, 'low' => 2, 'close' => 2, 'volume' => 1],
    ['time' => strtotime('2026-12-10 09:00 Asia/Taipei'), 'open' => 3, 'high' => 3, 'low' => 3, 'close' => 3, 'volume' => 1],
    ['time' => strtotime('2026-10-01 09:00 Asia/Taipei'), 'open' => 9, 'high' => 9, 'low' => 9, 'close' => 9, 'volume' => 1],
]);
check('60 分 K 回近 30 天（不只當天）、超過 30 天的不回', array_column(read_candles(1, '2330', '60'), 'close'), [1.0, 2.0, 3.0]);
check('4H 用同一批 60 分 K 合成', count(read_candles(1, '2330', '240')), 3);
check('日 K 存放：模擬行情存自己、有金鑰的用證交所（0）', [daily_owner(1), daily_owner(2)], [1, 0]);

echo "需求登記與呼叫計數\n";
request_data(1, 'candles', '2330', '5');
request_data(1, 'focus', '2317');
check('最近 2 分鐘的需求', count(active_requests(1)), 2);
$GLOBALS['MARKET_NOW'] += 121;
check('過期的需求不算', count(active_requests(1)), 0);
config(); // 確保 config 已載入
for ($i = 0; $i < 55; $i++) rate_take(2);
throws('每分鐘第 56 次被擋', fn() => rate_take(2), '上限');
$GLOBALS['MARKET_NOW'] += 61;
rate_take(2);
check('過一分鐘又可以呼叫', rate_used(2), 1);
state_set('pause:2', (string)(now_ts() + 30));
throws('收到 429 後暫停', fn() => rate_take(2), '429');

echo "板塊代表股（審查 S2）\n";
$pdo->exec("INSERT OR REPLACE INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES
  ('2330','台積電','TSE','24','EQUITY','x'),('2303','聯電','TSE','24','EQUITY','x'),('2454','聯發科','TSE','24','EQUITY','x'),
  ('2603','長榮','TSE','15','EQUITY','x'),('2609','陽明','TSE','15','EQUITY','x')");
$pdo->exec("INSERT INTO user_sectors (user_id, industry_code, sort) VALUES (1, '15', 0), (1, '24', 1)");
$pdo->exec("INSERT INTO daily_value (date, symbol, trade_value, close) VALUES
  ('2026-12-08','2330',1,1),('2026-12-09','2330',900,1),('2026-12-09','2454',500,1),('2026-12-09','2303',700,1)");
$reps = sector_representatives(1, 2);
check('依使用者順序：航運在前', array_column($reps, 'code'), ['15', '24']);
check('有成交值：取最近一天前 N 名', $reps[1]['symbols'], ['2330', '2303']);
check('沒成交值：用該產業依代號排序', $reps[0]['symbols'], ['2603', '2609']);
check('沒追蹤板塊', sector_representatives(2), []);

echo "worker 心跳門檻 60 秒（審查 T3）\n";
state_set('worker_heartbeat', '1');
$GLOBALS['MARKET_NOW'] += 45;
check('45 秒前的心跳仍算在跑', worker_alive(), true);
$GLOBALS['MARKET_NOW'] += 20;
check('65 秒沒心跳 → 停止', worker_alive(), false);

echo "模擬行情\n";
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei');
$mq = mock_quote('2330');
check('同一時間可重現', mock_quote('2330')['price'], $mq['price']);
check('價格在升降單位上', on_tick($mq['price']), true);
check('五檔、最佳賣 > 最佳買', [count($mq['bids']), count($mq['asks']), $mq['asks'][0]['price'] > $mq['bids'][0]['price']], [5, 5, true]);
check('10:30 有 90 根 1 分 K', count(mock_intraday_1m('2330')), 90);
check('4H 歷史：12/7、12/8 各兩根 + 今天一根', count(aggregate_4h(mock_hourly_history('2330', '2026-12-07'))), 5);
$md = mock_daily('2330', '2026-11-01', '2026-12-09');
check('日 K 最後一天是今天、收盤接盤中走勢', [end($md)['date'], end($md)['close']], ['2026-12-09', round_tick(mock_path('2330', '2026-12-09')[90])]);

finish();
