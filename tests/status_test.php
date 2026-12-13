<?php
// 時段、休市日（三個來源）、臨時休市、實測一輪、status.php（tech-spec 1.0、1.8、2.1.4）：php tests/status_test.php
declare(strict_types=1);
require __DIR__ . '/_dash_fixture.php';

$at = fn(string $s) => strtotime("$s Asia/Taipei");
$set = function (string $s) use ($at) { $GLOBALS['MARKET_NOW'] = $at($s); market_holidays_reload(); };

echo "時段 session（1.0.1）\n";
$set('2026-12-14 08:45:00'); check('週一 08:45 盤前', market_session(), 'pre');
$set('2026-12-14 09:00:00'); check('09:00 盤中', market_session(), 'open');
$set('2026-12-14 13:29:59'); check('13:29:59 盤中', market_session(), 'open');
$set('2026-12-14 13:30:00'); check('13:30 收盤', market_session(), 'closed');
$set('2026-12-13 10:00:00'); check('週日 休市', [market_session(), holiday_info(local_dt())['reason']], ['holiday', 'weekend']);

echo "休市日：config holidays（來源 2；測試設定 holidays = 2027-01-01）\n";
$set('2027-01-01 10:00:00');
check('只有 config 時：休市、reason config、沒有名稱', [market_session(), holiday_info(local_dt())], ['holiday', ['reason' => 'config', 'name' => null]]);

echo "休市日：證交所開休市表（1.0.2 來源 1）\n";
$rows = [
    ['Name' => '中華民國開國紀念日', 'Date' => '1160101', 'Weekday' => '五', 'Description' => ''],
    ['Name' => '國曆新年開始交易日', 'Date' => '1160104', 'Weekday' => '一', 'Description' => ''],
    ['Name' => '農曆春節前最後交易日', 'Date' => '1160201', 'Weekday' => '一', 'Description' => ''],
    ['Name' => '市場無交易，僅辦理結算交割作業。', 'Date' => '1160202', 'Weekday' => '二', 'Description' => ''],
    ['Name' => '週六的列', 'Date' => '1160206', 'Weekday' => '六', 'Description' => ''],
];
$parsed = twse_parse_holidays($rows);
check('「…交易日」不算休市、週末略過', $parsed, ['2027-01-01' => '中華民國開國紀念日', '2027-02-02' => '市場無交易，僅辦理結算交割作業。']);
store_twse_holidays($parsed);
store_twse_holidays(['2026-12-25' => '測試休市日']); // 只加不刪
$set('2027-01-01 10:00:00');
check('元旦：休市、名稱、twse_schedule', [market_session(), holiday_info(local_dt())], ['holiday', ['reason' => 'twse_schedule', 'name' => '中華民國開國紀念日']]);
check('舊年份保留（只加不刪）', isset(market_holidays()['2027-01-01'], market_holidays()['2026-12-25']), true);
check('下個交易日跳過週末 → 01/04', next_trading_day(), '2027-01-04');
check('休市日不收單、不撮合', [is_order_window(), is_trading_time()], [false, false]);
$set('2027-02-01 10:00:00');
check('「最後交易日」照常交易', market_session(), 'open');
check('twse_holidays_at 有記錄', state_get('twse_holidays_at') !== null, true);

echo "休市日：config holidays（來源 2）\n";
$set('2027-01-01 10:00:00');
check('2027-01-01 同時在 config（測試設定）：仍是官方名稱', market_holidays()['2027-01-01']['reason'], 'twse_schedule');

echo "臨時休市（來源 3）\n";
$uid = dash_user('typhoon', ['24']);
$set('2026-12-15 09:05:00');
foreach (['2401', '2402', '2403'] as $s) dash_quote($uid, $s, 100, 99, 1, '2026-12-14');
detect_closed_today();
check('09:10 前不判斷', market_session(), 'open');
$set('2026-12-15 09:15:00');
foreach (['2401', '2402', '2403'] as $s) dash_quote($uid, $s, 100, 99, 1, '2026-12-14');
detect_closed_today();
market_holidays_reload();
check('富果報價 ≥ 3 檔全不是今天 → 今天休市（no_trade_data）', [market_session(), holiday_info(local_dt())['reason']], ['holiday', 'no_trade_data']);
$set('2026-12-16 09:15:00');
check('隔天不受影響', market_session(), 'open');
mark_closed_today('admin');
market_holidays_reload();
check('管理員按「今天休市」', holiday_info(local_dt())['reason'], 'admin');
db()->exec("DELETE FROM app_state WHERE `key` = 'closed_today'");
market_holidays_reload();
$uid2 = dash_user('normal', ['24']);
foreach (['2404', '2405', '2406'] as $s) dash_quote($uid2, $s, 100, 99, 1);
detect_closed_today();
market_holidays_reload();
check('有今天的報價不會誤判', market_session(), 'open');

mark_closed_today('no_twse_data');
market_holidays_reload();
check('16:00 後證交所仍是舊資料 → no_twse_data', holiday_info(local_dt())['reason'], 'no_twse_data');
db()->exec("DELETE FROM app_state WHERE `key` = 'closed_today'");
market_holidays_reload();

echo "收盤補抓（2.1.5）：13:31～14:30、每檔只抓一次\n";
$fug = dash_user('fugler', ['24']);
db()->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = ?')->execute([encrypt_secret('KEY'), $fug]);
$feedF = new UserFeed($fug, 'KEY', true);
$closeKeys = fn() => array_values(array_filter(array_keys($feedF->exportState()['last']), fn($k) => str_starts_with($k, 'close:')));
$m = new ReflectionMethod(UserFeed::class, 'closeRefetch');
$m->setAccessible(true);
$set('2026-12-16 13:20:00');
$m->invoke($feedF);
check('13:31 前不補抓', $closeKeys(), []);
$set('2026-12-16 13:40:00');
ob_start(); $m->invoke($feedF); ob_end_clean();
check('13:40：每檔代表股補抓一次（測試設定的富果網址連不到，也只試一次）', count($closeKeys()), 10);
$GLOBALS['MARKET_NOW'] += 60;
$before = $feedF->exportState()['last'];
ob_start(); $m->invoke($feedF); ob_end_clean();
check('同一天不重抓', array_intersect_key($feedF->exportState()['last'], array_flip($closeKeys())), array_intersect_key($before, array_flip($closeKeys())));
$feedG = new UserFeed($fug, 'KEY', true);
$set('2026-12-16 14:31:00');
$m->invoke($feedG);
check('14:30 後不補抓', array_values(array_filter(array_keys($feedG->exportState()['last']), fn($k) => str_starts_with($k, 'close:'))), []);

echo "實測一輪（2.1.4）：網頁順便跑（模擬行情）\n";
db()->exec("DELETE FROM quote_cache");
$mock = dash_user('mocker', ['24', '28']);
$set('2026-12-16 10:00:00');
$feed = new UserFeed($mock, null, true);
$feed->tick();
check('第一輪只記開始', state_get("sector_round:$mock"), null);
$GLOBALS['MARKET_NOW'] += 61;
$feed->tick();
$r = json_decode(state_get("sector_round:$mock")['value'], true);
check('代表股都抓過一次 → 記下秒數與檔數（24 取 10 檔＋28 只有 9 檔）', [$r['s'], $r['n'], $r['date']], [61, 19, '2026-12-16']);
$st = $feed->exportState();
check('roundStart、roundList 進 exportState（網頁順便跑接得上）', [isset($st['roundStart']), count($st['roundList'])], [true, 19]);

echo "status.php（1.8）\n";
$s = status_payload($mock);
$need = ['session', 'holiday_reason', 'holiday_name', 'next_trading_day', 'engine', 'heartbeat_age', 'last_quote_at', 'rate_used', 'rate_limit', 'rate_plan_limit', 'eod_date', 'round_seconds', 'round_measured_at', 'sector_coverage', 'holidays_updated_at'];
check('欄位齊全', array_values(array_diff($need, array_keys($s))), []);
check('session open、round 61、eod_date', [$s['session'], $s['round_seconds'], $s['eod_date']], ['open', 61, D2]);
check('涵蓋：19 檔', $s['sector_coverage']['total'], 19);
check('engine：沒有心跳 down', $s['engine'], 'down');
state_set('worker_heartbeat', 'inline');
check('網頁順便跑 inline', engine_state(), 'inline');
state_set('worker_heartbeat', '1234');
check('常駐 worker', engine_state(), 'worker');

echo "今日損益不在盤前算（today_basis no_session）\n";
$set('2026-12-16 08:30:00');
check('盤前', account_summary($mock)['account']['today_basis'], 'no_session');

finish();
