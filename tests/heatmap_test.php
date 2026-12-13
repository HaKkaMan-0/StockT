<?php
// 板塊熱力圖 API（docs/dashboard/tech-spec.md 2.6、2.9.3、3.4、3.6）：php tests/heatmap_test.php
declare(strict_types=1);
require __DIR__ . '/_dash_fixture.php';

echo "追蹤板塊上限 7、每板塊代表股 min(10, ⌊50÷板塊數⌋)\n";
check('0～7 個板塊：10、10、10、10、10、10、8、7', array_map('sector_per_sector', range(0, 7)), [10, 10, 10, 10, 10, 10, 8, 7]);
check('SECTOR_MAX', SECTOR_MAX, 7);

echo "色階（tech 2.4.2）\n";
check('0 → flat、0.5 → u1、1 → u2、3 → u3、5 → u4、7 → u5', array_map(fn($x) => heat_level($x, 'none'), [0.0, 0.5, 1.0, 3.0, 5.0, 7.0]), ['flat', 'u1', 'u2', 'u3', 'u4', 'u5']);
check('−0.5 → d1、−1 → d2、−3 → d3、−5 → d4、−7 → d5', array_map(fn($x) => heat_level($x, 'none'), [-0.5, -1.0, -3.0, -5.0, -7.0]), ['d1', 'd2', 'd3', 'd4', 'd5']);
check('漲停優先（9.97% 仍是 ul）、沒資料 na', [heat_level(9.97, 'up'), heat_level(-9.9, 'down'), heat_level(null, 'none')], ['ul', 'dl', 'na']);

$seven = ['24', '28', '15', '17', '27', '26', '25'];
$uid = dash_user('seven', $seven);
$five = dash_user('five', ['24', '28', '15', '17', '27']);
$none = dash_user('nobody', []);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-14 10:30:00 Asia/Taipei'); // 週一盤中
market_holidays_reload();

echo "盤中（mode=auto → live）\n";
$reps = sector_representatives($uid);
foreach ($reps as $r) {
    foreach ($r['symbols'] as $i => $s) {
        dash_quote($uid, $s, 101.0 + $i, 100.0, $i === 1 ? 400 : 5); // 每板塊第 2 檔 400 秒前（延遲）
    }
}
db()->prepare('DELETE FROM quote_cache WHERE user_id = ? AND symbol = ?')->execute([$uid, $reps[0]['symbols'][2]]); // 一檔沒有報價
dash_quote($uid, $reps[0]['symbols'][3], 110.0, 100.0); // 漲停 110
dash_quote($uid, $reps[0]['symbols'][4], 100.0, 100.0, 5, '2026-12-11'); // 不是今天 → not_yet
[$h] = dash_call(fn() => heatmap_payload($uid, []));
check('mode live、session open、universe reps', [$h['mode'], $h['session'], $h['universe']], ['live', 'open', 'reps']);
check('7 個板塊、每板塊 7 檔、sector_max 7', [count($h['sectors']), $h['per_sector'], $h['sector_count'], $h['sector_max']], [7, 7, 7, 7]);
check('代表股總數 49 ≤ 50', $h['coverage']['total'], 49);
$sec = $h['sectors'][0];
$bySym = array_column($sec['tiles'], null, 'symbol');
check('依前一交易日成交值大到小', array_column($sec['tiles'], 'symbol'), $reps[0]['symbols']);
check('沒有報價 → no_quote', $bySym[$reps[0]['symbols'][2]]['no_data_reason'], 'no_quote');
check('不是今天 → not_yet', $bySym[$reps[0]['symbols'][4]]['no_data_reason'], 'not_yet');
check('漲停 110 → ul、limit up', [$bySym[$reps[0]['symbols'][3]]['level'], $bySym[$reps[0]['symbols'][3]]['limit']], ['ul', 'up']);
check('400 秒前 > 120（還沒有實測一輪）→ stale', [$bySym[$reps[0]['symbols'][1]]['state'], $h['stale_after']], ['stale', 120]);
check('up + down + flat + nodata = count', $sec['up'] + $sec['down'] + $sec['flat'] + $sec['nodata'], $sec['count']);
check('等權平均只算有資料的', $sec['avg_pct'] !== null, true);
check('notes 是盤中那組', $h['notes'], ['reps_only', 'no_otc', 'free_plan', 'size_prev_value']);
check('面積：tile 有 size、板塊 share 合計 1', [is_int($sec['tiles'][0]['size']), round(array_sum(array_column($h['sectors'], 'share')), 2)], [true, 1.0]);
check('板塊下限 min(12%, 50%÷7)＝7.14%', [$h['sector_floor'], min(array_column($h['sectors'], 'share')) >= 0.0714 - 1e-4], [0.0714, true]);
check('dates、rate、status 有回', [isset($h['dates'][0]), $h['rate']['limit'], $h['status']['session']], [true, 55, 'open']);
check('filter、mode_reason、tracked_summary 不篩選時 null', [$h['filter'], $h['mode_reason'], $h['tracked_summary']], [null, null, null]);

echo "實測一輪 → stale_after = max(120, 2 × 一輪)\n";
state_set("sector_round:$uid", json_encode(['s' => 86, 'n' => 49, 'date' => '2026-12-14']));
[$h] = dash_call(fn() => heatmap_payload($uid, []));
check('round_seconds 86、stale_after 172', [$h['round_seconds'], $h['stale_after']], [86, 172]);
state_set("sector_round:$uid", json_encode(['s' => 86, 'n' => 49, 'date' => '2026-12-13']));
[$h] = dash_call(fn() => heatmap_payload($uid, []));
check('不是今天量的不用', $h['round_seconds'], null);

echo "summary=1（d-sectors）\n";
[$sm] = dash_call(fn() => heatmap_payload($uid, ['summary' => '1']));
check('精簡：sector_count、per_sector、每板塊 t[]', [$sm['sector_count'], $sm['per_sector'], count($sm['sectors'][0]['t'])], [7, 7, 7]);
check('summary 不回 notes、dates、status', [isset($sm['notes']), isset($sm['dates']), isset($sm['status'])], [false, false, false]);

echo "篩選追蹤中板塊（sectors=24，盤中）\n";
[$f] = dash_call(fn() => heatmap_payload($uid, ['sectors' => '24']));
check('live、per_sector 仍是 7（不會變 10）', [$f['mode'], $f['per_sector'], count($f['sectors']), count($f['sectors'][0]['tiles'])], ['live', 7, 1, 7]);
check('filter', $f['filter'], ['code' => '24', 'name' => '半導體業', 'tracked' => true, 'live' => true]);
check('tracked_summary 列全部 7 個、不含 tiles', [count($f['tracked_summary']), isset($f['tracked_summary'][0]['tiles'])], [7, false]);
check('單一板塊 share = 1', $f['sectors'][0]['share'], 1.0);

echo "篩選未追蹤板塊（sectors=22，盤中）→ 前一交易日盤後（採 (a)）\n";
[$u] = dash_call(fn() => heatmap_payload($uid, ['sectors' => '22']));
check('mode eod、mode_reason untracked', [$u['mode'], $u['mode_reason']], ['eod', 'untracked']);
check('追蹤滿 7 個：untracked_live_full', $u['notes'][0], 'untracked_live_full');
check('notes 是盤中那組、不含 eod_twse、size_day_value', [in_array('reps_only', $u['notes'], true), in_array('eod_twse', $u['notes'], true), in_array('size_day_value', $u['notes'], true), in_array('size_prev_value', $u['notes'], true)], [true, false, false, true]);
check('per_sector 7（照追蹤板塊）、top 30、trade_date 前一交易日', [$u['per_sector'], $u['top'], $u['trade_date']], [7, 30, D2]);
check('前 30 檔＋其他 10 檔＝40', [count($u['sectors'][0]['tiles']), $u['sectors'][0]['others']['count'], $u['sectors'][0]['count']], [30, 10, 40]);
check('filter tracked false', [$u['filter']['tracked'], $u['filter']['live']], [false, false]);
check('tracked_summary 7 個', count($u['tracked_summary']), 7);
[$ue] = dash_call(fn() => heatmap_payload($uid, ['sectors' => '22', 'size' => 'equal']));
check('未追蹤＋等面積：notes 是 size_equal（不是 size_prev_value）', [in_array('size_equal', $ue['notes'], true), in_array('size_prev_value', $ue['notes'], true), $ue['size_rule']], [true, false, 'equal']);
[$u5] = dash_call(fn() => heatmap_payload($five, ['sectors' => '22']));
check('追蹤 5 個：untracked_live、per_sector 10', [$u5['notes'][0], $u5['per_sector']], ['untracked_live', 10]);

echo "盤後（mode=eod）\n";
[$e] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod']));
check('eod、universe all、top 30、per_sector null', [$e['mode'], $e['universe'], $e['top'], $e['per_sector']], ['eod', 'all', 30, null]);
check('notes', $e['notes'], ['eod_twse', 'no_otc', 'size_day_value']);
check('24 半導體業 12 檔全部列出（≤ 30 沒有其他）', [count($e['sectors'][0]['tiles']), $e['sectors'][0]['others']], [12, null]);
$t0 = $e['sectors'][0]['tiles'][0];
check('盤後 tile：prev_close = close − change、來源 twse、state 只有 ok／nodata', [$t0['prev_close'], $t0['prev_close_source'], $t0['state'], $t0['stale']], [100.0, 'twse', 'ok', false]);
[$e9] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'sectors' => '22', 'top' => '9']));
check('top=9：9 檔＋其他 31', [count($e9['sectors'][0]['tiles']), $e9['sectors'][0]['others']['count']], [9, 31]);
[$e0] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'sectors' => '22', 'top' => '0']));
check('top=0：全部 40 檔', [count($e0['sectors'][0]['tiles']), $e0['sectors'][0]['others']], [40, null]);
[$e34] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'sectors' => '34']));
check('34 電子商務 4 檔 ≤ top：others null、count 4', [$e34['sectors'][0]['others'], $e34['sectors'][0]['count']], [null, 4]);
[$e33] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'sectors' => '33']));
check('33 沒有上市資料：tiles 空', [count($e33['sectors'][0]['tiles']), $e33['sectors'][0]['count']], [0, 0]);
[$ed] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'date' => D1]));
check('可選日期', $ed['trade_date'], D1);
[, $err] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'date' => '2026-12-01']));
check('沒有這一天 → 404 訊息', $err, '沒有這一天的盤後資料');
[$all] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'sectors' => 'all']));
check('sectors=all：35 個產業、每產業前 10', [count($all['sectors']), $all['top']], [35, 10]);
[$e2] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'sectors' => '24,22']));
check('盤後可以帶多個（含未追蹤）', count($e2['sectors']), 2);
db()->prepare('UPDATE daily_value SET ex_mark = 1 WHERE date = ? AND symbol = ?')->execute([D2, '2401']);
[$ex] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'eod', 'sectors' => '24']));
check('除權息 → na、ex_rights', [array_column($ex['sectors'][0]['tiles'], null, 'symbol')['2401']['no_data_reason']], ['ex_rights']);

echo "參數錯誤\n";
$bad = fn(array $q) => dash_call(fn() => heatmap_payload($uid, $q))[1];
check('8 個代碼 → 400', $bad(['sectors' => '01,02,03,04,05,06,08,09']), '板塊代碼不正確');
check('sectors=99 → 找不到這個產業代碼', $bad(['sectors' => '99']), '找不到這個產業代碼');
check("sectors=2' OR 1=1 → 正規式先擋", $bad(['sectors' => "2' OR 1=1"]), '板塊代碼不正確');
check('盤中 24,22（含未追蹤）→ 400', $bad(['sectors' => '24,22']), '盤中只能看追蹤中的板塊');
check('top=mobile → 400（手機不做）', $bad(['mode' => 'eod', 'top' => 'mobile']), '每板塊檔數不正確');
check('top=201 → 400', $bad(['mode' => 'eod', 'top' => '201']), '每板塊檔數不正確');
check('陣列參數 → 400', $bad(['sectors' => ['24']]), '參數格式不正確');

echo "收盤後、還沒匯入（13:45）\n";
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-14 13:45:00 Asia/Taipei');
[$c] = dash_call(fn() => heatmap_payload($uid, []));
check('live、closed、close_basis last_poll（13:31 後沒補抓）', [$c['mode'], $c['closed'], $c['close_basis'], end($c['notes'])], ['live', true, 'last_poll', 'close_last_poll']);
[$cu] = dash_call(fn() => heatmap_payload($uid, ['sectors' => '22']));
check('收盤後篩選未追蹤：untracked_closed', $cu['notes'][0], 'untracked_closed');

echo "休市與盤前（mode=auto → eod）\n";
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-13 10:00:00 Asia/Taipei'); // 週日
[$w] = dash_call(fn() => heatmap_payload($uid, []));
check('週日：eod、session holiday、weekend', [$w['mode'], $w['session'], $w['status']['holiday_reason'], $w['status']['next_trading_day']], ['eod', 'holiday', 'weekend', '2026-12-14']);
[$wl] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'live']));
check('休市硬要 live：方塊 no_session', $wl['sectors'][0]['tiles'][0]['no_data_reason'], 'no_session');
[$wu] = dash_call(fn() => heatmap_payload($uid, ['mode' => 'live', 'sectors' => '22']));
check('休市硬要 live＋未追蹤：照一般盤後（不是 untracked）', [$wu['mode'], $wu['mode_reason'], $wu['notes'][0]], ['eod', null, 'eod_twse']);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-14 08:45:00 Asia/Taipei');
[$pre] = dash_call(fn() => heatmap_payload($uid, ['summary' => '1']));
check('盤前 summary：eod、代表股收盤上色、round null', [$pre['mode'], $pre['universe'], count($pre['sectors'][0]['t']), $pre['round_seconds']], ['eod', 'reps', 7, null]);

echo "沒有追蹤板塊\n";
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-14 10:30:00 Asia/Taipei');
[$n] = dash_call(fn() => heatmap_payload($none, []));
check('sectors 空、sector_count 0', [$n['sectors'], $n['sector_count'], $n['sector_max']], [[], 0, 7]);
[$n22] = dash_call(fn() => heatmap_payload($none, ['sectors' => '22']));
check('沒追蹤也能篩選任何產業（盤後資料）', [$n22['mode'], count($n22['sectors'][0]['tiles'])], ['eod', 30]);

finish();
