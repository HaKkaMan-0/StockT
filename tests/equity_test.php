<?php
// 帳戶概覽新欄位、今日損益、資產快照、equity.php（tech-spec 1.1、1.2）：php tests/equity_test.php
declare(strict_types=1);
require __DIR__ . '/_dash_fixture.php';

$pdo = db();
$at = fn(string $s) => strtotime("$s Asia/Taipei");
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 10:30:00');
market_holidays_reload();

/** 直接放持倉（成本含手續費）並扣現金 */
function hold(int $uid, string $sym, int $shares, float $avg): void
{
    db()->prepare('INSERT OR REPLACE INTO positions (user_id, symbol, qty_shares, avg_cost) VALUES (?, ?, ?, ?)')->execute([$uid, $sym, $shares, $avg]);
    db()->prepare('UPDATE sim_accounts SET cash = cash - ? WHERE user_id = ?')->execute([(int)round($avg * $shares), $uid]);
}
/** 今天的成交（含委託），並調整現金 */
function fill(int $uid, string $sym, string $side, float $price, int $qty, int $fee, int $tax, string $at): void
{
    db()->prepare("INSERT INTO orders (user_id, symbol, side, type, price, qty_shares, filled_shares, status, created_at, updated_at) VALUES (?, ?, ?, 'LIMIT', ?, ?, ?, 'FILLED', ?, ?)")
        ->execute([$uid, $sym, $side, $price, $qty, $qty, $at, $at]);
    $oid = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO fills (order_id, user_id, symbol, side, price, qty_shares, fee, tax, filled_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$oid, $uid, $sym, $side, $price, $qty, $fee, $tax, $at]);
    $amt = (int)round($price * $qty);
    db()->prepare('UPDATE sim_accounts SET cash = cash + ? WHERE user_id = ?')->execute([$side === 'B' ? -($amt + $fee) : $amt - $fee - $tax, $uid]);
}

echo "account_summary 新欄位（tech 1.1 範例：2330 零股 100 股、2603 1 張）\n";
$uid = dash_user('acct', ['24']);
hold($uid, '2401', 100, 1051.49);   // 成本 105,149
hold($uid, '1501', 1000, 200.285);  // 成本 200,285
dash_quote($uid, '2401', 1085.0, 1070.0);
dash_quote($uid, '1501', 196.5, 199.0);
$a = account_summary($uid);
$acc = $a['account'];
check('exit_cost_est = 154+325+280+589 = 1,348', $acc['exit_cost_est'], 1348);
check('unrealized −1,782', $acc['unrealized'], -1782);
check('total_pnl = realized + unrealized + exit_cost_est − unpriced_cost', $acc['total_pnl'], $acc['realized'] + $acc['unrealized'] + $acc['exit_cost_est'] - $acc['unpriced_cost']);
check('今日損益：昨天持有，今天沒成交 → (1085−1070)×100 + (196.5−199)×1000 = −1,000', [$acc['today_basis'], $acc['today_pnl'], $acc['open_equity']], ['ok', -1000, $acc['equity'] + 1000]);
$byS = array_column($a['positions'], null, 'symbol');
check('持倉加 industry、updated_at', [$byS['2401']['industry_code'], $byS['2401']['industry_name'], $byS['1501']['industry_name'], strlen((string)$byS['2401']['updated_at'])], ['24', '半導體業', '航運業', 19]);

echo "今日損益：今天新買、今天賣光、缺報價\n";
$b = dash_user('buyer', []);
fill($b, '2401', 'B', 1050.0, 100, 149, 0, '2026-12-14 09:30:00');
hold($b, '2401', 100, 1051.49);
$pdo->prepare('UPDATE sim_accounts SET cash = cash + 105149 WHERE user_id = ?')->execute([$b]); // hold() 又扣了一次
dash_quote($b, '2401', 1085.0, 1070.0);
$x = account_summary($b)['account'];
check('今天新買：+108,500 − 105,149 = +3,351（不需要參考價）', [$x['today_basis'], $x['today_pnl']], ['ok', 3351]);
$c = dash_user('seller', []);
hold($c, '1502', 1000, 100.0);
$pdo->prepare('DELETE FROM positions WHERE user_id = ?')->execute([$c]);
fill($c, '1502', 'S', 102.0, 1000, 145, 306, '2026-12-14 10:00:00');
dash_quote($c, '1502', 102.0, 100.0);
$x = account_summary($c)['account'];
check('今天賣光：101,549 − 100,000 = +1,549', [$x['today_basis'], $x['today_pnl']], ['ok', 1549]);
$pdo->prepare('DELETE FROM quote_cache WHERE user_id = ? AND symbol = ?')->execute([$c, '1502']);
$x = account_summary($c)['account'];
check('開盤時持有但沒有今天的參考價 → missing_quote 1 檔', [$x['today_basis'], $x['today_missing'], $x['today_pnl']], ['missing_quote', 1, null]);
dash_quote($uid, '1501', 196.5, 199.0, 5, '2026-12-11');
$x = account_summary($uid)['account'];
check('現在持有的報價不是今天 → missing_quote', [$x['today_basis'], $x['today_missing']], ['missing_quote', 1]);
dash_quote($uid, '1501', 196.5, 199.0);
$d = dash_user('fresh', []);
$x = account_summary($d)['account'];
check('沒有持股沒有成交：今日 0', [$x['today_basis'], $x['today_pnl'], $x['today_pct']], ['ok', 0, 0.0]);
$pdo->prepare('DELETE FROM quote_cache WHERE user_id = ? AND symbol = ?')->execute([$uid, '1501']);
$x = account_summary($uid)['account'];
check('沒報價：unpriced_count、unpriced_cost', [$x['unpriced_count'], $x['unpriced_cost']], [1, 200285]);
dash_quote($uid, '1501', 196.5, 199.0);

echo "資產快照（tech 1.2）\n";
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 14:00:00');
daily_equity_snapshots(true, $uid);
check('14:35 前不寫', (int)$pdo->query('SELECT COUNT(*) FROM equity_snapshots')->fetchColumn(), 0);
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 15:40:00');
daily_equity_snapshots(false);
check('worker：還沒匯入今天的 STOCK_DAY_ALL、16:00 前不寫', (int)$pdo->query('SELECT COUNT(*) FROM equity_snapshots')->fetchColumn(), 0);
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 14:40:00');
daily_equity_snapshots(true, $uid);
$snap = $pdo->query("SELECT * FROM equity_snapshots WHERE user_id = $uid")->fetch();
check('網頁順便跑：14:35 後寫入；報價 10:30（不是 13:31 後）→ partial 2', [$snap['date'], (int)$snap['positions'], (int)$snap['partial']], ['2026-12-14', 2, 2]);
check('網頁順便跑只寫發出請求的人', (int)$pdo->query('SELECT COUNT(*) FROM equity_snapshots')->fetchColumn(), 1);
check('equity = cash + market_value', (int)$snap['equity'], (int)$snap['cash'] + (int)$snap['market_value']);
daily_equity_snapshots(true, $b);
check('另一個人之後來也會寫自己的', (int)$pdo->query("SELECT COUNT(*) FROM equity_snapshots WHERE user_id = $b")->fetchColumn(), 1);
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 16:05:00');
daily_equity_snapshots(false);
check('worker：16:00 後沒有證交所資料也寫全部人、一天一次', [(int)$pdo->query('SELECT COUNT(*) FROM equity_snapshots')->fetchColumn() >= 4, state_get('equity_snap')['value']], [true, '2026-12-14']);
$pdo->exec("INSERT INTO daily_value (date, symbol, trade_value, close, change) VALUES ('2026-12-14', '2401', 1, 1090, 20), ('2026-12-14', '1501', 1, 197, -2)");
write_equity_snapshot($uid, '2026-12-14');
$snap = $pdo->query("SELECT * FROM equity_snapshots WHERE user_id = $uid")->fetch();
check('有今天的證交所收盤：用收盤價、partial 0', [(int)$snap['market_value'], (int)$snap['partial']], [109000 + 197000, 0]);
$GLOBALS['MARKET_NOW'] = $at('2026-12-13 15:00:00');
$pdo->exec("DELETE FROM app_state WHERE key = 'equity_snap'");
daily_equity_snapshots(true);
check('休市日不寫', (int)$pdo->query("SELECT COUNT(*) FROM equity_snapshots WHERE date = '2026-12-13'")->fetchColumn(), 0);

echo "臨時休市：判定休市時刪掉當天快照\n";
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 16:10:00');
mark_closed_today('no_twse_data');
check('當天快照刪掉', (int)$pdo->query("SELECT COUNT(*) FROM equity_snapshots WHERE date = '2026-12-14'")->fetchColumn(), 0);
$pdo->exec("DELETE FROM app_state WHERE key = 'closed_today'");
market_holidays_reload();
write_equity_snapshot($uid, '2026-12-14'); // 後面 equity.php 的測試要用

echo "今日損益：今天重設、除權息參考價\n";
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 10:30:00');
$r = dash_user('resetter', []);
hold($r, '1503', 1000, 100.0);
dash_quote($r, '1503', 101.0, 100.0);
reset_account($r);
$x = account_summary($r)['account'];
check('今天重設：fills 刪掉、現金回初始 → 今日 0', [$x['today_basis'], $x['today_pnl'], $x['open_equity']], ['ok', 0, 1000000]);
$xr = dash_user('exright', []);
hold($xr, '1504', 1000, 100.0);
dash_quote($xr, '1504', 96.0, 95.0); // 除權息：參考價 95（不是前一天收盤 100）
$x = account_summary($xr)['account'];
check('除權息日用富果參考價（prev_close 95）：(96−95)×1000 = +1,000', [$x['today_basis'], $x['today_pnl']], ['ok', 1000]);

echo "區間起點：月份溢位\n";
check('3/31 往前 1 個月 → 2/28', months_back(new DateTimeImmutable('2027-03-31 00:00', tz()), 1), '2027-02-28');
check('5/31 往前 3 個月 → 2/28', months_back(new DateTimeImmutable('2027-05-31 00:00', tz()), 3), '2027-02-28');
check('12/14 往前 1 個月 → 11/14', months_back(new DateTimeImmutable('2026-12-14 00:00', tz()), 1), '2026-11-14');

echo "equity.php（區間、start、now）\n";
$GLOBALS['MARKET_NOW'] = $at('2026-12-15 10:00:00');
$pdo->prepare('UPDATE sim_accounts SET reset_at = ? WHERE user_id = ?')->execute(['2026-11-01 09:00:00', $uid]);
foreach (['2026-11-03' => 990000, '2026-11-20' => 995000, '2026-12-08' => 1001000, '2026-12-11' => 1002969] as $date => $eq) {
    $pdo->prepare('INSERT OR REPLACE INTO equity_snapshots (user_id, date, equity, cash, market_value, realized, unrealized, positions, partial, created_at) VALUES (?, ?, ?, 0, 0, 0, 0, 0, 0, ?)')->execute([$uid, $date, $eq, $date]);
}
$e = equity_payload($uid, '1m');
check('1m：start 取 11/15 當天或之前最後一筆（11/03）', [$e['start'], array_column($e['points'], 'date')], [['date' => '2026-11-03', 'equity' => 990000, 'reason' => 'range'], ['2026-11-20', '2026-12-08', '2026-12-11', '2026-12-14']]);
check('今天沒有快照 → now 有值', [$e['now'] !== null, isset($e['now']['equity'])], [true, true]);
$e = equity_payload($uid, '1w');
check('1w：從 12/08', array_column($e['points'], 'date'), ['2026-12-08', '2026-12-11', '2026-12-14']);
$e = equity_payload($uid, 'all');
check('all：從帳戶起點（重設）', [$e['start']['reason'], $e['start']['equity'], $e['start']['date']], ['reset', 1000000, '2026-11-01']);
$GLOBALS['MARKET_NOW'] = $at('2026-12-14 16:00:00');
$e = equity_payload($uid, '1w');
check('今天的快照已寫入 → now null（A-T15）', $e['now'], null);
[, $err] = dash_call(fn() => equity_payload($uid, '2y'));
check('range 不對 → 400', $err, 'range 只能是 1w、1m、3m、all');
reset_account($uid);
check('重設帳戶刪掉快照', (int)$pdo->query("SELECT COUNT(*) FROM equity_snapshots WHERE user_id = $uid")->fetchColumn(), 0);

finish();
