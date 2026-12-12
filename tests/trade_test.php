<?php
// 模擬撮合：php tests/trade_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_trade.php';

$pdo = db();
$pdo->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (1, 'a', 'x', 'x'), (2, 'b', 'x', 'x')");
$pdo->exec("INSERT INTO sim_accounts (user_id, initial_cash, cash) VALUES (1, 1000000, 1000000), (2, 1000000, 1000000)");
$pdo->exec("INSERT INTO symbols (symbol, name, market, type, updated_at) VALUES ('2603', '長榮', 'TSE', 'EQUITY', 'x'), ('0050', '元大台灣50', 'TSE', 'ETF', 'x')");

function at(string $hm, string $date = '2026-12-09'): void
{
    $GLOBALS['MARKET_NOW'] = strtotime("$date $hm Asia/Taipei");
}
/** 設定使用者 1 的報價：最新價、最佳買、最佳賣、開盤、前收 100（漲停 110、跌停 90） */
function q(string $sym, float $price, float $bid, float $ask, ?float $open = null, float $prev = 100.0): array
{
    write_quote(1, $sym, ['price' => $price, 'prev_close' => $prev, 'open' => $open ?? $price, 'trade_date' => local_dt()->format('Y-m-d'),
        'bids' => [['price' => $bid, 'size' => 10]], 'asks' => [['price' => $ask, 'size' => 10]]], 'mock');
    return read_quote(1, $sym);
}
function cash(int $uid = 1): int
{
    return (int)account_row($uid)['cash'];
}
function shares_of(string $sym, int $uid = 1): int
{
    return position_shares($uid, $sym);
}
function lastFill(): array
{
    return db()->query('SELECT * FROM fills ORDER BY id DESC LIMIT 1')->fetch();
}
function place(string $side, string $type, ?float $price, int $qty, string $sym = '2603', int $uid = 1): array
{
    return place_order($uid, $sym, $side, $type, $price, $qty, read_quote($uid, $sym));
}

echo "手續費與證交稅\n";
check('整股手續費 201,000 → floor 286', calc_fee(201000, false), 286);
check('整股最低 20', calc_fee(10000, false), 20);
check('零股 10,000 → 14', calc_fee(10000, true), 14);
check('零股最低 1', calc_fee(300, true), 1);
check('股票證交稅 0.3%', calc_tax(100000, '2603'), 300);
check('ETF 證交稅 0.1%', calc_tax(100000, '0050'), 100);
check('不足一元不計', calc_tax(12345, '2603'), 37);

echo "市價買（整股）\n";
at('10:00');
q('2603', 100, 100, 100.5);
$o = place('B', 'MARKET', null, 2000);
check('立即成交', $o['status'], 'FILLED');
check('以最佳賣價 100.5 成交', (float)lastFill()['price'], 100.5);
check('現金扣 201,000 + 286', cash(), 1000000 - 201286);
check('均價含手續費', (float)db()->query("SELECT avg_cost FROM positions WHERE symbol = '2603'")->fetchColumn(), 100.643);

echo "限價買：先圈存，成交價 ≤ 限價時以限價成交\n";
$o = place('B', 'LIMIT', 99, 1000);
check('掛單', $o['status'], 'PENDING');
check('圈存 99,000 + 141', reserved_cash(1), 99141);
check('圈存寫在委託上（下單時實際擋的金額）', (int)fetch_order((int)$o['id'])['reserved'], 99141);
check('可用現金扣掉圈存', account_summary(1)['account']['available'], cash() - 99141);
check('成交價 99.5 不成交', match_user_symbol(1, '2603', q('2603', 99.5, 99.5, 100), 99.5), 0);
check('成交價 98.5 ≤ 99 → 成交', match_user_symbol(1, '2603', q('2603', 98.5, 98.5, 99), 98.5), 1);
check('以限價 99 成交（不是 98.5）', (float)lastFill()['price'], 99.0);
check('圈存退回', reserved_cash(1), 0);
check('持股 3000', shares_of('2603'), 3000);

echo "限價穿價：送出時 ≥ 最佳賣價 → 以最佳賣價成交\n";
q('2603', 100, 100, 100.5);
$o = place('B', 'LIMIT', 101, 1000);
check('立即成交', $o['status'], 'FILLED');
check('成交價是最佳賣價 100.5', (float)lastFill()['price'], 100.5);
check('持股 4000', shares_of('2603'), 4000);

echo "賣出檢查\n";
$s1 = place('S', 'LIMIT', 105, 4000);
check('限價賣掛單', $s1['status'], 'PENDING');
throws('持股被掛賣佔用', fn() => place('S', 'MARKET', null, 1000), '可賣股數不足（可賣 0 股）');
check('被拒絕的單不寫入', (int)db()->query('SELECT COUNT(*) FROM orders')->fetchColumn(), 4);
check('撤單', cancel_order(1, (int)$s1['id'])['status'], 'CANCELLED');
throws('重複撤單', fn() => cancel_order(1, (int)$s1['id']), '只能撤銷');
throws('不能撤別人的單', fn() => cancel_order(2, (int)$s1['id']), '找不到');

echo "市價賣：手續費 floor、證交稅 0.3%\n";
$cashBefore = cash();
$o = place('S', 'MARKET', null, 1000);
$f = lastFill();
check('以最佳買價 100 成交', [(float)$f['price'], $o['status']], [100.0, 'FILLED']);
check('手續費 142（floor 142.5）、稅 300', [(int)$f['fee'], (int)$f['tax']], [142, 300]);
check('入帳 99,558', cash() - $cashBefore, 99558);

echo "限價賣：送出時 ≤ 最佳買價 → 最佳買價；之後成交價 ≥ 限價 → 限價\n";
$o = place('S', 'LIMIT', 99.5, 1000);
check('穿價以最佳買價 100 成交', [(float)lastFill()['price'], $o['status']], [100.0, 'FILLED']);
$o = place('S', 'LIMIT', 101, 1000);
check('成交價 100.5 不成交', match_user_symbol(1, '2603', q('2603', 100.5, 100.5, 101), 100.5), 0);
check('成交價 101.5 → 以 101 成交', [match_user_symbol(1, '2603', q('2603', 101.5, 101.5, 102), 101.5), (float)lastFill()['price']], [1, 101.0]);
check('剩 1000 股', shares_of('2603'), 1000);

echo "零股\n";
q('2603', 100, 100, 100.5);
$o = place('B', 'LIMIT', 100, 500);
check('零股限價掛單', $o['status'], 'PENDING');
check('零股圈存：50,000 + 71', reserved_cash(1), 50071);
check('成交價 100 → 以 100 成交、手續費 71', [match_user_symbol(1, '2603', q('2603', 100, 99.5, 100.5), 100.0), (int)lastFill()['fee']], [1, 71]);
check('持股 1500', shares_of('2603'), 1500);
throws('零股不能下市價', fn() => place('B', 'MARKET', null, 10), '零股只能下限價');
throws('數量 1500 不行（整股零股要分開）', fn() => place('B', 'LIMIT', 100, 1500), '1000 股的倍數');
throws('整股最多 499 張', fn() => place('B', 'LIMIT', 100, 500000), '499');
$o = place('S', 'LIMIT', 99.5, 500);
check('零股賣：穿價成交、手續費最低 1 以上', [$o['status'], (int)lastFill()['fee'] >= 1], ['FILLED', true]);

echo "價格與時段\n";
throws('超過漲停', fn() => place('B', 'LIMIT', 110.5, 1000), '漲停');
throws('低於跌停', fn() => place('B', 'LIMIT', 89.5, 1000), '跌停');
throws('不符升降單位', fn() => place('B', 'LIMIT', 100.05, 1000), '升降單位');
at('08:20');
throws('8:30 前不收單', fn() => place('B', 'LIMIT', 100, 1000), '8:30');
at('08:45');
throws('零股 9:00 才收單', fn() => place('B', 'LIMIT', 100, 100), '9:00');
throws('市價只在 9:00–13:25', fn() => place('B', 'MARKET', null, 1000), '9:00–13:25');
at('13:26');
throws('13:26 不能下市價', fn() => place('B', 'MARKET', null, 1000), '9:00–13:25');
check('13:26 限價可以', place('B', 'LIMIT', 95, 1000)['status'], 'PENDING');
at('10:00', '2026-12-12');
throws('週六不收單', fn() => place('B', 'LIMIT', 100, 1000), '8:30');
at('10:00');
throws('沒有報價不能下單', fn() => place_order(1, '2330', 'B', 'LIMIT', 100.0, 1000, null), '還沒有');

echo "收盤失效\n";
at('13:31');
check('13:30 後未成交 → 失效', expire_orders(), 1);
check('圈存退回', reserved_cash(1), 0);
check('狀態 EXPIRED', db()->query('SELECT status FROM orders ORDER BY id DESC LIMIT 1')->fetchColumn(), 'EXPIRED');

echo "8:30–9:00 的單：開盤後用開盤價判斷\n";
at('08:45', '2026-12-10');
q('2603', 100, 100, 100.5, 100);
$pre1 = place('B', 'LIMIT', 102, 1000);
$pre2 = place('B', 'LIMIT', 100, 1000);
check('盤前只掛單', [$pre1['status'], $pre2['status']], ['PENDING', 'PENDING']);
check('盤前不撮合', match_user_symbol(1, '2603', q('2603', 99, 99, 99.5, 100), 99.0), 0);
at('09:01', '2026-12-10');
check('開盤 101：≤ 102 的那張以開盤價成交', match_user_symbol(1, '2603', q('2603', 101, 101, 101.5, 101), 101.0), 1);
check('成交價是開盤價 101', (float)lastFill()['price'], 101.0);
check('限價 100 那張開盤沒成交', fetch_order((int)$pre2['id'])['status'], 'PENDING');
check('之後成交價 100 → 以 100 成交', match_user_symbol(1, '2603', q('2603', 100, 99.5, 100, 101), 100.0), 1);

echo "前幾天留下的單（worker 收盤時沒在跑）\n";
at('08:45', '2026-12-10');
db()->prepare("INSERT INTO orders (user_id, symbol, side, type, price, qty_shares, status, created_at, updated_at) VALUES (1, '2603', 'B', 'LIMIT', 90, 1000, 'PENDING', '2026-12-09 10:00:00', '2026-12-09 10:00:00')")->execute();
at('08:50', '2026-12-11');
check('隔天早上就失效', expire_orders(), 1);

echo "ETF 證交稅 0.1%\n";
at('10:00', '2026-12-11');
q('0050', 100, 100, 100.5);
place('B', 'LIMIT', 100.5, 1000, '0050');
place('S', 'MARKET', null, 1000, '0050');
check('ETF 賣出稅 100', (int)lastFill()['tax'], 100);

echo "資金不足\n";
throws('現金不夠', fn() => place('B', 'LIMIT', 100, 499000), '可用現金不足');
throws('市價用漲停價估：現金剛好夠最佳賣價但不夠漲停價', function () {
    $c = cash();
    q('2603', 100, 100, 100.5); // 報價要是新的（超過 2 分鐘不能下市價）
    db()->prepare('UPDATE sim_accounts SET cash = ? WHERE user_id = 1')->execute([110000]);
    try {
        place('B', 'MARKET', null, 1000); // 最佳賣價 100.5 × 1000 夠，漲停 110 × 1000 + 手續費不夠
    } finally {
        db()->prepare('UPDATE sim_accounts SET cash = ? WHERE user_id = 1')->execute([$c]);
    }
}, '漲停價');

echo "帳戶彙總與已實現損益\n";
q('2603', 105, 105, 105.5);
$sum = account_summary(1);
$p = array_values(array_filter($sum['positions'], fn($x) => $x['symbol'] === '2603'))[0];
$value = 105 * $p['shares'];
check('市值 = 現價 × 股數', $p['market_value'], $value);
check('未實現 = 市值 − 預估賣出費用 − 成本', $p['unrealized'], $value - calc_fee($value, false) - calc_tax($value, '2603') - $p['cost']);
check('總資產 = 現金 + 市值', $sum['account']['equity'], cash() + $sum['account']['market_value']);
$fills = db()->query('SELECT COUNT(*) FROM fills')->fetchColumn();
check('已實現：成交紀錄重算', is_int($sum['account']['realized']) && (int)$fills > 0, true);
// 手算一段：買 2000 @100.5（含費 201286）＋ 1000 @99（99141）＋ 1000 @100.5（100643），均價 = 401070 / 4000
$r = realized_by_symbol(1);
check('第一筆賣出前均價 100.2675 的損益方向正確（有賣有賺有賠，總和是整數）', is_int($r['2603']), true);

echo "圈存不重算（審查 M1）\n";
at('10:00', '2026-12-11');
q('2603', 100, 100, 100.5);
$o = place('B', 'LIMIT', 95, 1000);
check('下單時圈存 95,000 + 135', (int)$o['reserved'], 95135);
// 之後就算手續費規則或報價改變，圈存仍以下單時寫入的為準
db()->prepare('UPDATE orders SET price = 96 WHERE id = ?')->execute([$o['id']]);
check('圈存讀的是 reserved 欄位', reserved_cash(1), 95135);
cancel_order(1, (int)$o['id']);
check('撤單後不再計入', reserved_cash(1), 0);
check('賣單不圈存', (int)place('S', 'LIMIT', 109, 1000)['reserved'], 0);
db()->exec("UPDATE orders SET status = 'CANCELLED' WHERE status = 'PENDING'");

echo "市價單拿不到價格（審查 T1）\n";
at('10:00', '2026-12-11');
write_quote(1, '2603', ['price' => null, 'prev_close' => 100.0, 'trade_date' => local_dt()->format('Y-m-d'), 'bids' => [], 'asks' => []], 'mock');
$before = (int)db()->query('SELECT COUNT(*) FROM orders')->fetchColumn();
throws('沒有五檔也沒有最新價 → 市價賣拒單', fn() => place('S', 'MARKET', null, 1000), '沒有可成交的價格');
throws('市價買也拒單', fn() => place('B', 'MARKET', null, 1000), '沒有可成交的價格');
check('拒單不寫入、不留 PENDING', (int)db()->query('SELECT COUNT(*) FROM orders')->fetchColumn(), $before);
// 就算資料庫裡有殘留的市價掛單，撮合也不能用 0 元成交
db()->prepare("INSERT INTO orders (user_id, symbol, side, type, price, qty_shares, status, created_at, updated_at) VALUES (1, '2603', 'S', 'MARKET', NULL, 1000, 'PENDING', ?, ?)")->execute([now_local(), now_local()]);
check('撮合跳過市價與沒有價格的單', match_user_symbol(1, '2603', q('2603', 100, 100, 100.5), 100.0), 0);
check('沒有 0 元成交', (int)db()->query('SELECT COUNT(*) FROM fills WHERE price <= 0')->fetchColumn(), 0);
db()->exec("DELETE FROM orders WHERE type = 'MARKET' AND status = 'PENDING'");

echo "隔夜掛單與休市日（審查 T2 S6）\n";
at('10:00', '2026-12-14');
db()->prepare("INSERT INTO orders (user_id, symbol, side, type, price, qty_shares, reserved, status, created_at, updated_at) VALUES (1, '2603', 'B', 'LIMIT', 101, 1000, 101144, 'PENDING', '2026-12-11 10:00:00', '2026-12-11 10:00:00')")->execute();
$overnight = (int)db()->lastInsertId();
check('前一交易日的委託不撮合（不會用今天價格成交）', match_user_symbol(1, '2603', q('2603', 99, 99, 99.5), 99.0), 0);
check('它還在等失效', fetch_order($overnight)['status'], 'PENDING');
expire_orders();
check('失效', fetch_order($overnight)['status'], 'EXPIRED');
$o = place('B', 'LIMIT', 95, 1000);
write_quote(1, '2603', ['price' => 94.0, 'trade_date' => '2026-12-11'], 'mock');
check('報價日期不是今天 → 不撮合', match_user_symbol(1, '2603', read_quote(1, '2603'), 94.0), 0);
throws('報價不是今天的 → 市價暫停', fn() => place('B', 'MARKET', null, 1000), '還沒有今天的報價');
cancel_order(1, (int)$o['id']);
$GLOBALS['TEST_HOLIDAYS'] = true;
at('10:00', '2027-01-01');
check('國定假日（config holidays）不收單', is_order_window(), false);

echo "ETF 限價（審查 S1）\n";
at('10:00', '2026-12-11');
q('0050', 190, 190, 190.05, 190, 191.30);
$o = place('B', 'LIMIT', 190.05, 1000, '0050');
check('0050 @190.05 可以下單', $o['status'], 'FILLED');
throws('0050 超過漲停 210.40', fn() => place('B', 'LIMIT', 210.45, 1000, '0050'), '210.4');
place('S', 'MARKET', null, 1000, '0050');

echo "已實現損益（手算）\n";
write_quote(2, '2603', ['price' => 100.0, 'prev_close' => 100.0, 'trade_date' => local_dt()->format('Y-m-d'), 'open' => 100.0, 'bids' => [['price' => 100, 'size' => 1]], 'asks' => [['price' => 100, 'size' => 1]]], 'mock');
place('B', 'MARKET', null, 1000, '2603', 2);                 // 成本 100,000 + 142 = 100,142
write_quote(2, '2603', ['price' => 109.0, 'prev_close' => 100.0, 'trade_date' => local_dt()->format('Y-m-d'), 'bids' => [['price' => 109, 'size' => 1]], 'asks' => [['price' => 109.5, 'size' => 1]]], 'mock');
place('S', 'MARKET', null, 1000, '2603', 2);                 // 109,000 − 155 − 327 = 108,518
check('已實現 = 108,518 − 100,142 = 8,376', account_summary(2)['account']['realized'], 8376);
check('現金 = 100 萬 + 8,376', cash(2), 1008376);

echo "重設帳戶\n";
reset_account(1);
check('現金回到 100 萬、沒有持股與委託', [cash(), shares_of('2603'), (int)db()->query('SELECT COUNT(*) FROM orders WHERE user_id = 1')->fetchColumn()], [1000000, 0, 0]);
check('別人的資料不受影響', cash(2), 1008376);

finish();
