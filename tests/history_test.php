<?php
// 往前載入歷史 K 線、繪圖：php tests/history_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_history.php';
require __DIR__ . '/../htdocs/stock/api/_drawings.php';

$pdo = db();
$pdo->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (1, 'mock', 'x', 'x'), (2, 'fugle', 'x', 'x')");
$pdo->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = 2')->execute([encrypt_secret('KEY')]);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei');
$ms = fn(string $s) => strtotime("$s Asia/Taipei") * 1000;
$bar = fn(string $s, float $c) => ['time' => strtotime("$s Asia/Taipei"), 'open' => $c, 'high' => $c, 'low' => $c, 'close' => $c, 'volume' => 1];

echo "刻度與區間\n";
check('4H 存的是 60 分、週 K 存的是日 K', [base_timeframe('240'), base_timeframe('W'), base_timeframe('5')], ['60', 'D', '5']);
check('60 分一次要 180 天（小於一年）', history_range('60', strtotime('2026-12-01 Asia/Taipei')), ['2026-06-05', '2026-12-01']);
check('1 分一次要 14 天', history_range('1', strtotime('2026-12-01 Asia/Taipei')), ['2026-11-18', '2026-12-01']);
check('不早於富果分 K 下限 2023-05-23', history_range('60', strtotime('2023-07-01 Asia/Taipei')), ['2023-05-23', '2023-07-01']);
check('下限以前就不再要', history_range('60', strtotime('2023-05-20 Asia/Taipei')), null);
check('日 K 下限 2010', history_range('D', strtotime('2010-03-01 Asia/Taipei'))[0], '2010-01-04');

echo "資料庫夠：直接回一頁\n";
$rows = [];
for ($d = 0; $d < 70; $d++) {
    foreach (['09:00', '10:00', '11:00', '12:00', '13:00'] as $h) {
        $rows[] = $bar(date('Y-m-d', strtotime("2026-06-01 +$d days")) . " $h", 100 + $d);
    }
}
write_candles(2, '2330', '60', $rows);
$r = read_candles_before(2, '2330', '60', $ms('2026-08-01 09:00'));
check('一頁 300 根、都在 before 以前', [count($r['candles']), max(array_column($r['candles'], 'timestamp')) < $ms('2026-08-01 09:00')], [300, true]);
check('還有更多、不用等 worker', [$r['more'], $r['pending']], [true, false]);
$r4 = read_candles_before(2, '2330', '240', $ms('2026-08-01 09:00'));
check('4H 由 60 分組（每天兩根）', count($r4['candles']) > 100, true);

echo "資料庫不夠：登記請求，worker 補\n";
$r = read_candles_before(2, '2330', '60', $ms('2026-06-01 09:00'));
check('沒有更早的 → pending', [$r['candles'], $r['more'], $r['pending']], [[], true, true]);
$req = pending_history(2);
check('登記一筆請求（60 分、2026-06-01 09:00 以前）', [count($req), $req[0]['timeframe'], (int)$req[0]['before_ts']], [1, '60', strtotime('2026-06-01 09:00 Asia/Taipei')]);
$asked = null;
$n = fulfil_history($req[0], function ($base, $from, $to) use (&$asked, $bar) {
    $asked = [$base, $from, $to];
    return [$bar('2026-05-29 13:00', 99), $bar('2026-06-01 09:00', 100)]; // 含一根 before 當下的，要排除
});
check('向來源要的區間', $asked, ['60', '2025-12-04', '2026-06-01']);
check('補到 1 根更早的', $n, 1);
check('請求標記完成', pending_history(2), []);
$r = read_candles_before(2, '2330', '60', $ms('2026-06-01 09:00'));
check('再讀就有了', count($r['candles']), 1);

echo "來源沒有更早的：記下下限，不再要\n";
$req = pending_history(2)[0] ?? null;
check('前一頁不滿又登記了一筆', $req !== null, true);
fulfil_history($req, fn() => []);
$r = read_candles_before(2, '2330', '60', $ms('2026-05-29 13:00'));
check('到底了：more = false、不再 pending', [$r['more'], $r['pending']], [false, false]);
check('沒有再登記請求', pending_history(2), []);

echo "富果分 K 下限\n";
write_candles(2, '2454', '60', [$bar('2023-05-23 09:00', 1)]);
$r = read_candles_before(2, '2454', '60', $ms('2023-05-24 09:00'));
check('最早一根已在 2023-05-23 → 不再往前要', [count($r['candles']), $r['more'], $r['pending']], [1, false, false]);

echo "日 K 存在共用的 user 0（證交所），週 K 由日 K 組\n";
check('有金鑰的使用者日 K 存 0', history_owner(2, 'D'), 0);
$r = read_candles_before(2, '2330', 'W', $ms('2026-01-05'));
check('沒有日 K → pending，請求記在 D', [$r['pending'], pending_history(2)[0]['timeframe']], [true, 'D']);

echo "模擬行情的歷史\n";
$h = mock_history('2330', '60', '2026-11-30', '2026-12-04');
check('5 個交易日 × 5 根 60 分', count($h), 25);
check('模擬日 K 可往前到 2018', count(mock_history('2330', 'D', '2018-03-01', '2018-03-31')) > 15, true);

echo "繪圖\n";
$p2 = [['timestamp' => $ms('2026-12-01 09:00'), 'value' => 100.5], ['timestamp' => $ms('2026-12-05 09:00'), 'value' => 110]];
$d = create_drawing(1, '2330', 'segment', $p2);
check('新增線段', [$d['name'], count($d['points'])], ['segment', 2]);
create_drawing(1, '2330', 'horizontalStraightLine', [['timestamp' => $ms('2026-12-01 09:00'), 'value' => 105]]);
create_drawing(1, '2317', 'stRect', $p2);
check('每檔分開', [count(list_drawings(1, '2330')), count(list_drawings(1, '2317'))], [2, 1]);
check('別人看不到', list_drawings(2, '2330'), []);
throws('未知工具', fn() => create_drawing(1, '2330', 'brush', $p2), '未知');
throws('點數不對', fn() => create_drawing(1, '2330', 'fibonacciLine', [$p2[0]]), '點數');
throws('時間不對', fn() => create_drawing(1, '2330', 'segment', [['timestamp' => 5, 'value' => 1], $p2[1]]), '時間');
throws('價格不對', fn() => create_drawing(1, '2330', 'segment', [['timestamp' => $p2[0]['timestamp'], 'value' => '1;drop'], $p2[1]]), '價格');
$u = update_drawing(1, $d['id'], [$p2[1], $p2[0]]);
check('移動後更新', $u['points'][0]['value'], 110.0);
throws('不能改別人的', fn() => update_drawing(2, $d['id'], $p2), '找不到');
delete_drawing(1, $d['id']);
check('刪除', count(list_drawings(1, '2330')), 1);
check('清除全部', [clear_drawings(1, '2330'), count(list_drawings(1, '2330')), count(list_drawings(1, '2317'))], [1, 0, 1]);

finish();
