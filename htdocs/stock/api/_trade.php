<?php
// 模擬撮合（12/12 定案）：
//   整股：限價 ROD、市價（只在 9:00–13:25）。零股（1～999 股）：限價 ROD，9:00–13:30，用整股價格。
//   收單：交易日 8:30–13:30。價格要在漲跌停（前收 ±10%）內、符合升降單位。
//   買：現金要夠（價 × 股 + 手續費，市價用漲停價估）並圈存（寫進 orders.reserved）；賣：不能超過持股扣掉掛賣。
//   成交（整筆，不做部分成交）：
//     市價買用最佳賣價（沒有五檔用最新價），賣反之。
//     限價買送出時 ≥ 最佳賣價 → 以最佳賣價立刻成交；之後成交價 ≤ 限價 → 以限價成交。賣反之。
//     8:30–9:00 的單，開盤後第一次用開盤價判斷。
//   13:30 未成交 → 已失效（EXPIRED），圈存退回（只計入未結束買單的 reserved）。
//   手續費 floor(金額 × 0.1425%)，整股最低 20、零股最低 1；證交稅 floor(賣出金額 × 0.3%)，ETF 0.1%。
//   現金、持股立即變動，不模擬 T+2。平均成本含買進手續費。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_market.php';

const FEE_RATE = 0.001425;
const FEE_MIN_LOT = 20;
const FEE_MIN_ODD = 1;
const TAX_STOCK = 0.003;
const TAX_ETF = 0.001;
const MAX_LOTS = 499;

function is_odd(int $qty): bool
{
    return $qty < 1000;
}

function trade_amount(float $price, int $qty): int
{
    return (int)round($price * $qty);
}

function calc_fee(int $amount, bool $odd): int
{
    return max((int)floor($amount * FEE_RATE + 1e-9), $odd ? FEE_MIN_ODD : FEE_MIN_LOT);
}

function calc_tax(int $amount, string $symbol): int
{
    return (int)floor($amount * (is_etf($symbol) ? TAX_ETF : TAX_STOCK) + 1e-9);
}

/** 目前圈存：未結束買單在下單時寫入的 reserved 加總（不重算，避免和下單時擋的金額不一致） */
function reserved_cash(int $uid): int
{
    $st = db()->prepare("SELECT COALESCE(SUM(reserved), 0) FROM orders WHERE user_id = ? AND side = 'B' AND status IN ('PENDING','PARTIAL')");
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

function account_row(int $uid): array
{
    $st = db()->prepare('SELECT initial_cash, cash, reset_at FROM sim_accounts WHERE user_id = ?');
    $st->execute([$uid]);
    $a = $st->fetch();
    if (!$a) {
        throw new UserError('找不到模擬帳戶');
    }
    return $a;
}

function position_shares(int $uid, string $symbol): int
{
    $st = db()->prepare('SELECT qty_shares FROM positions WHERE user_id = ? AND symbol = ?');
    $st->execute([$uid, $symbol]);
    return (int)($st->fetchColumn() ?: 0);
}

function pending_sell_shares(int $uid, string $symbol): int
{
    $st = db()->prepare("SELECT COALESCE(SUM(qty_shares - filled_shares), 0) FROM orders WHERE user_id = ? AND symbol = ? AND side = 'S' AND status IN ('PENDING','PARTIAL')");
    $st->execute([$uid, $symbol]);
    return (int)$st->fetchColumn();
}

function fetch_order(int $id): array
{
    $st = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch();
}

function best(array $quote, string $book): ?float
{
    return isset($quote[$book][0]['price']) ? (float)$quote[$book][0]['price'] : null;
}

// ---------------------------------------------------------------- 下單

/**
 * 下單。$qty 單位：股（整股 1000 的倍數、零股 1～999）。檢查不過丟 UserError，不寫入。
 * $quote 是這個使用者快取裡的報價（read_quote）。
 */
function place_order(int $uid, string $symbol, string $side, string $type, ?float $price, int $qty, ?array $quote): array
{
    if (!in_array($side, ['B', 'S'], true) || !in_array($type, ['LIMIT', 'MARKET'], true)) {
        throw new UserError('買賣別或委託類型不對');
    }
    $odd = is_odd($qty);
    if ($qty <= 0 || (!$odd && $qty % 1000 !== 0)) {
        throw new UserError('數量：整股要 1000 股的倍數，零股是 1～999 股');
    }
    if (!$odd && $qty > MAX_LOTS * 1000) {
        throw new UserError('整股單筆最多 ' . MAX_LOTS . ' 張');
    }
    if ($odd && $type === 'MARKET') {
        throw new UserError('零股只能下限價單');
    }

    // 時段
    if (!is_order_window()) {
        throw new UserError('現在不收單（交易日 8:30–13:30）');
    }
    if ($odd && !in_session(900, 1330)) {
        throw new UserError('零股 9:00 後才收單');
    }
    if ($type === 'MARKET' && !in_session(900, 1325)) {
        throw new UserError('市價單只在 9:00–13:25');
    }

    if ($quote === null || $quote['prev_close'] === null) {
        throw new UserError('還沒有這檔的報價，請稍候再下單');
    }
    if ($type === 'MARKET' && $quote['stale']) {
        throw new UserError('報價延遲超過 2 分鐘，不能下市價單');
    }
    $up = $quote['limit_up'];
    $down = $quote['limit_down'];
    if ($type === 'LIMIT') {
        if ($price === null || $price <= 0) {
            throw new UserError('請輸入限價');
        }
        if (!on_tick($price, $symbol)) {
            throw new UserError("限價不符合升降單位（{$price} 的單位是 " . tick_size($price, $symbol) . '）');
        }
        if ($price > $up + 1e-6 || $price < $down - 1e-6) {
            throw new UserError("限價要在跌停 {$down} 到漲停 {$up} 之間");
        }
    } else {
        $price = null;
    }

    return tx(function (PDO $pdo) use ($uid, $symbol, $side, $type, $price, $qty, $odd, $quote, $up) {
        $need = 0;
        if ($side === 'B') {
            $est = $type === 'MARKET' ? $up : $price;
            $amount = trade_amount($est, $qty);
            $need = $amount + calc_fee($amount, $odd);
            $avail = (int)account_row($uid)['cash'] - reserved_cash($uid);
            if ($need > $avail) {
                throw new UserError('可用現金不足（需要 ' . number_format($need) . ' 元' . ($type === 'MARKET' ? '，市價用漲停價估' : '') . '，可用 ' . number_format($avail) . ' 元）');
            }
        } else {
            $sellable = position_shares($uid, $symbol) - pending_sell_shares($uid, $symbol);
            if ($qty > $sellable) {
                throw new UserError('可賣股數不足（可賣 ' . number_format(max(0, $sellable)) . ' 股）');
            }
        }
        $now = now_local();
        // 買單把實際擋下的金額寫進 reserved；成交、撤單、失效後狀態改變就不再計入
        $pdo->prepare('INSERT INTO orders (user_id, symbol, side, type, price, qty_shares, reserved, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$uid, $symbol, $side, $type, $price, $qty, $need, 'PENDING', $now, $now]);
        $id = (int)$pdo->lastInsertId();
        $order = fetch_order($id);

        // 盤中送出就檢查能不能立刻成交（8:30–9:00 的單等開盤）；報價要是今天的（審查 S6）
        $today = $quote['is_today'] ?? quote_is_today($quote['trade_date'] ?? null);
        if ($type === 'MARKET' && !$today) {
            throw new UserError('還沒有今天的報價，市價單暫停，請稍候或改用限價');
        }
        if (is_trading_time() && $today) {
            $fill = immediate_price($order, $quote);
            if ($fill !== null && $fill > 0) {
                fill_order($order, $fill);
            } elseif ($type === 'MARKET') {
                // 審查 T1：市價單拿不到成交價（沒有五檔也沒有最新價）就拒單，不留 PENDING（丟例外會整筆回滾）
                throw new UserError('目前沒有可成交的價格，市價單無法成交，請改用限價');
            }
        }
        return fetch_order($id);
    });
}

/** 送出當下的成交價：市價用最佳一檔（沒有五檔用最新價）；限價穿過對手最佳價就以對手價成交 */
function immediate_price(array $o, array $q): ?float
{
    $buy = $o['side'] === 'B';
    $opp = best($q, $buy ? 'asks' : 'bids');
    if ($o['type'] === 'MARKET') {
        return $opp ?? $q['price'];
    }
    if ($opp === null) {
        return null;
    }
    $limit = (float)$o['price'];
    return ($buy ? $limit >= $opp : $limit <= $opp) ? $opp : null;
}

// ---------------------------------------------------------------- 成交

/** 整筆成交。呼叫端要在 tx() 裡面。這張單已經不是未成交（別的請求先成交或撤單了）就什麼都不做，回傳 false。 */
function fill_order(array $o, float $price): bool
{
    $pdo = db();
    $uid = (int)$o['user_id'];
    $qty = (int)$o['qty_shares'] - (int)$o['filled_shares'];
    $sym = $o['symbol'];
    $amount = trade_amount($price, $qty);
    $fee = calc_fee($amount, is_odd((int)$o['qty_shares']));
    $tax = $o['side'] === 'S' ? calc_tax($amount, $sym) : 0;
    $now = now_local();

    // 先改委託狀態：只有還是 PENDING／PARTIAL 的才能成交，避免同一張單成交兩次
    $up = $pdo->prepare("UPDATE orders SET status = 'FILLED', filled_shares = qty_shares, updated_at = ? WHERE id = ? AND status IN ('PENDING','PARTIAL')");
    $up->execute([$now, $o['id']]);
    if ($up->rowCount() === 0) {
        return false;
    }

    $st = $pdo->prepare('SELECT qty_shares, avg_cost FROM positions WHERE user_id = ? AND symbol = ?');
    $st->execute([$uid, $sym]);
    $pos = $st->fetch();

    if ($o['side'] === 'B') {
        $cost = $amount + $fee;
        $pdo->prepare('UPDATE sim_accounts SET cash = cash - ? WHERE user_id = ?')->execute([$cost, $uid]);
        if ($pos) {
            $shares = (int)$pos['qty_shares'] + $qty;
            $avg = ((int)$pos['qty_shares'] * (float)$pos['avg_cost'] + $cost) / $shares;
            $pdo->prepare('UPDATE positions SET qty_shares = ?, avg_cost = ? WHERE user_id = ? AND symbol = ?')->execute([$shares, $avg, $uid, $sym]);
        } else {
            $pdo->prepare('INSERT INTO positions (user_id, symbol, qty_shares, avg_cost) VALUES (?, ?, ?, ?)')->execute([$uid, $sym, $qty, $cost / $qty]);
        }
    } else {
        $pdo->prepare('UPDATE sim_accounts SET cash = cash + ? WHERE user_id = ?')->execute([$amount - $fee - $tax, $uid]);
        $left = (int)$pos['qty_shares'] - $qty;
        if ($left > 0) {
            $pdo->prepare('UPDATE positions SET qty_shares = ? WHERE user_id = ? AND symbol = ?')->execute([$left, $uid, $sym]);
        } else {
            $pdo->prepare('DELETE FROM positions WHERE user_id = ? AND symbol = ?')->execute([$uid, $sym]);
        }
    }
    $pdo->prepare('INSERT INTO fills (order_id, user_id, symbol, side, price, qty_shares, fee, tax, filled_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$o['id'], $uid, $sym, $o['side'], $price, $qty, $fee, $tax, $now]);
    return true;
}

/**
 * worker 拿到新報價或逐筆成交時呼叫：檢查這個使用者在這檔的掛單（行情是他自己的）。
 * $tradePrice：逐筆成交價（WebSocket）；沒有就用報價的最新價。回傳成交筆數。
 */
function match_user_symbol(int $uid, string $symbol, array $quote, ?float $tradePrice = null): int
{
    if (!is_trading_time()) {
        return 0;
    }
    // 審查 S6：報價不是今天的（休市日、開盤前還是昨天的快取）就不撮合
    if (!($quote['is_today'] ?? quote_is_today($quote['trade_date'] ?? null))) {
        return 0;
    }
    $trade = $tradePrice ?? $quote['price'];
    if ($trade === null) {
        return 0;
    }
    $open9 = local_dt()->setTime(9, 0)->format('Y-m-d H:i:s');
    $today830 = local_dt()->setTime(8, 30)->format('Y-m-d H:i:s');
    return tx(function (PDO $pdo) use ($uid, $symbol, $quote, $trade, $open9, $today830) {
        // 審查 T2：只撮合今天 8:30 以後的委託（前幾天留下的等失效，不能用今天的價格成交）
        $st = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? AND symbol = ? AND status IN ('PENDING','PARTIAL') AND created_at >= ? ORDER BY id");
        $st->execute([$uid, $symbol, $today830]);
        $n = 0;
        foreach ($st->fetchAll() as $o) {
            // 審查 T1：市價單不該留在簿上；萬一有，或價格是空的，一律跳過（以免用 0 元成交）
            if ($o['type'] !== 'LIMIT' || $o['price'] === null || (float)$o['price'] <= 0) {
                continue;
            }
            $limit = (float)$o['price'];
            $buy = $o['side'] === 'B';
            $preOpen = $o['created_at'] < $open9 && $o['updated_at'] === $o['created_at'];
            if ($preOpen) {
                // 8:30–9:00 的單：開盤後第一次用開盤價判斷
                $open = $quote['open'] ?? null;
                if ($open === null) {
                    continue;
                }
                $pdo->prepare('UPDATE orders SET updated_at = ? WHERE id = ?')->execute([now_local(), $o['id']]);
                if (($buy ? $open <= $limit : $open >= $limit) && fill_order($o, (float)$open)) {
                    $n++;
                }
                continue;
            }
            // 之後：成交價穿過限價，以限價成交
            if (($buy ? $trade <= $limit : $trade >= $limit) && fill_order($o, $limit)) {
                $n++;
            }
        }
        return $n;
    });
}

function cancel_order(int $uid, int $orderId): array
{
    return tx(function (PDO $pdo) use ($uid, $orderId) {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ?');
        $st->execute([$orderId, $uid]);
        $o = $st->fetch();
        if (!$o) {
            throw new UserError('找不到這筆委託');
        }
        if (!in_array($o['status'], ['PENDING', 'PARTIAL'], true)) {
            throw new UserError('只能撤銷未成交的委託');
        }
        $pdo->prepare("UPDATE orders SET status = 'CANCELLED', updated_at = ? WHERE id = ?")->execute([now_local(), $orderId]);
        return fetch_order($orderId);
    });
}

/**
 * 未成交委託失效（ROD 只到當天收盤）。狀態一改，這張單的 reserved 就不再計入圈存。
 * 13:30 後：今天所有未成交；其他時間：只清前幾天留下的（例如 worker 收盤時沒在跑）。
 */
function expire_orders(): int
{
    $d = local_dt();
    $cutoff = ((int)$d->format('Hi') >= 1330 && !config('force_market_open'))
        ? $d->format('Y-m-d H:i:s')
        : $d->setTime(8, 30)->format('Y-m-d H:i:s');
    // 改 orders 的寫入一律在 tx() 內（和下單、撮合、撤單互斥）
    return tx(function (PDO $pdo) use ($cutoff) {
        $st = $pdo->prepare("UPDATE orders SET status = 'EXPIRED', updated_at = ? WHERE status IN ('PENDING','PARTIAL') AND created_at < ?");
        $st->execute([now_local(), $cutoff]);
        return $st->rowCount();
    });
}

// ---------------------------------------------------------------- 帳戶

/** 依成交紀錄重算每檔已實現損益（平均成本含買進手續費） */
function realized_by_symbol(int $uid): array
{
    $st = db()->prepare('SELECT symbol, side, price, qty_shares, fee, tax FROM fills WHERE user_id = ? ORDER BY id');
    $st->execute([$uid]);
    $book = [];
    $realized = [];
    foreach ($st->fetchAll() as $f) {
        $s = $f['symbol'];
        $book[$s] ??= ['qty' => 0, 'avg' => 0.0];
        $realized[$s] ??= 0;
        $amount = trade_amount((float)$f['price'], (int)$f['qty_shares']);
        if ($f['side'] === 'B') {
            $q = $book[$s]['qty'] + (int)$f['qty_shares'];
            $book[$s]['avg'] = ($book[$s]['qty'] * $book[$s]['avg'] + $amount + (int)$f['fee']) / $q;
            $book[$s]['qty'] = $q;
        } else {
            $realized[$s] += $amount - (int)$f['fee'] - (int)$f['tax'] - (int)round($book[$s]['avg'] * (int)$f['qty_shares']);
            $book[$s]['qty'] -= (int)$f['qty_shares'];
        }
    }
    return $realized;
}

/** 帳戶與持倉。未實現損益扣掉「現在賣出」的預估手續費與證交稅。 */
function account_summary(int $uid): array
{
    $a = account_row($uid);
    $reserved = reserved_cash($uid);
    $realized = realized_by_symbol($uid);
    $st = db()->prepare('SELECT symbol, qty_shares, avg_cost FROM positions WHERE user_id = ? ORDER BY symbol');
    $st->execute([$uid]);
    $positions = [];
    $mv = 0;
    $unreal = 0;
    $exitCost = 0;
    $unpricedCount = 0;
    $unpricedCost = 0;
    $staleCount = 0;
    $quotes = [];
    $industry = symbol_industries();
    foreach ($st->fetchAll() as $p) {
        $sym = $p['symbol'];
        $shares = (int)$p['qty_shares'];
        $q = read_quote($uid, $sym);
        $quotes[$sym] = $q;
        $last = $q['price'] ?? null;
        $cost = (int)round((float)$p['avg_cost'] * $shares);
        [$icode, $iname] = $industry[$sym] ?? ['00', '其他'];
        $row = [
            'symbol' => $sym, 'name' => $q['name'] ?? symbol_name($sym) ?? $sym,
            'shares' => $shares, 'avg_cost' => round((float)$p['avg_cost'], 4), 'cost' => $cost,
            'price' => $last, 'change_pct' => $q['change_pct'] ?? null,
            'market_value' => null, 'unrealized' => null, 'unrealized_pct' => null,
            'realized' => $realized[$sym] ?? 0, 'stale' => $q['stale'] ?? true,
            // 儀表板（tech 1.1）：只加不改
            'updated_at' => $q ? local_dt($q['fetched_at'])->format('Y-m-d H:i:s') : null,
            'industry_code' => $icode, 'industry_name' => $iname,
        ];
        if ($last !== null) {
            $value = trade_amount($last, $shares);
            $sellCost = calc_fee($value, is_odd($shares)) + calc_tax($value, $sym);
            $net = $value - $sellCost;
            $row['market_value'] = $value;
            $row['unrealized'] = $net - $cost;
            $row['unrealized_pct'] = $cost ? round(($net - $cost) / $cost * 100, 2) : null;
            $mv += $value;
            $unreal += $net - $cost;
            $exitCost += $sellCost;
            if ($row['stale']) {
                $staleCount++;
            }
        } else {
            $unpricedCount++;
            $unpricedCost += $cost;
        }
        $positions[] = $row;
    }
    $cash = (int)$a['cash'];
    $equity = $cash + $mv;
    $today = today_pnl($uid, $cash, $equity, $positions, $quotes);
    return [
        'account' => [
            'initial_cash' => (int)$a['initial_cash'], 'cash' => $cash, 'reserved' => $reserved,
            'available' => $cash - $reserved, 'market_value' => $mv, 'equity' => $equity,
            'unrealized' => $unreal, 'realized' => array_sum($realized),
            'total_pnl' => $equity - (int)$a['initial_cash'],
            'return_pct' => round(($equity - (int)$a['initial_cash']) / max(1, (int)$a['initial_cash']) * 100, 2),
            'reset_at' => $a['reset_at'],
            'exit_cost_est' => $exitCost, 'unpriced_count' => $unpricedCount, 'unpriced_cost' => $unpricedCost,
            'stale_count' => $staleCount,
        ] + $today,
        'positions' => $positions,
    ];
}

/** symbol => [industry_code, industry_name]；00 或查不到 = ['00', '其他'] */
function symbol_industries(): array
{
    static $cache = null, $at = 0;
    if ($cache === null || now_ts() - $at > 60) {
        $cache = [];
        foreach (db()->query("SELECT s.symbol, s.industry_code, c.name FROM symbols s LEFT JOIN sectors c ON c.code = s.industry_code WHERE s.industry_code <> '00'") as $r) {
            $cache[$r['symbol']] = [(string)$r['industry_code'], $r['name'] ?? '其他'];
        }
        $at = now_ts();
    }
    return $cache;
}

/**
 * 今日損益（tech 1.1）：從今天的成交回推今天開盤時的帳戶。
 * 回傳 today_pnl、today_pct、open_equity、today_basis（ok／no_session／missing_quote）、today_missing。
 */
function today_pnl(int $uid, int $cashNow, int $equityNow, array $positions, array $quotes): array
{
    $none = ['open_equity' => null, 'today_pnl' => null, 'today_pct' => null, 'today_missing' => 0];
    if (in_array(market_session(), ['pre', 'holiday'], true)) {
        return ['today_basis' => 'no_session'] + $none;
    }
    $st = db()->prepare('SELECT symbol, side, price, qty_shares, fee, tax FROM fills WHERE user_id = ? AND filled_at >= ? ORDER BY id');
    $st->execute([$uid, local_dt()->format('Y-m-d') . ' 00:00:00']);
    $cashOpen = $cashNow;
    $sharesOpen = [];
    foreach ($positions as $p) {
        $sharesOpen[$p['symbol']] = (int)$p['shares'];
    }
    foreach ($st->fetchAll() as $f) {
        $amt = trade_amount((float)$f['price'], (int)$f['qty_shares']);
        $s = $f['symbol'];
        $sharesOpen[$s] ??= 0;
        if ($f['side'] === 'B') {
            $cashOpen += $amt + (int)$f['fee'];
            $sharesOpen[$s] -= (int)$f['qty_shares'];
        } else {
            $cashOpen -= $amt - (int)$f['fee'] - (int)$f['tax'];
            $sharesOpen[$s] += (int)$f['qty_shares'];
        }
    }
    $missing = [];
    $openEquity = $cashOpen;
    foreach ($sharesOpen as $s => $sh) {
        $s = (string)$s; // 代號當陣列鍵會被 PHP 轉成整數
        if ($sh <= 0) {
            continue;
        }
        $q = $quotes[$s] ?? read_quote($uid, $s);
        if (!$q || !$q['is_today'] || $q['prev_close'] === null) {
            $missing[$s] = true;
            continue;
        }
        $openEquity += trade_amount((float)$q['prev_close'], $sh);
    }
    foreach ($positions as $p) {
        $q = $quotes[$p['symbol']] ?? null;
        if ($p['price'] === null || !$q || !$q['is_today']) {
            $missing[$p['symbol']] = true;
        }
    }
    if ($missing) {
        return ['today_basis' => 'missing_quote', 'today_missing' => count($missing)] + $none;
    }
    $pnl = $equityNow - $openEquity;
    return [
        'open_equity' => $openEquity, 'today_pnl' => $pnl,
        'today_pct' => $openEquity > 0 ? round($pnl / $openEquity * 100, 2) : null,
        'today_basis' => 'ok', 'today_missing' => 0,
    ];
}

/** 重設模擬帳戶：清掉委託、成交、持倉，現金回到初始資金 */
function reset_account(int $uid): void
{
    tx(function (PDO $pdo) use ($uid) {
        $pdo->prepare('UPDATE trade_notes SET fill_id = NULL WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM fills WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM orders WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM positions WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM equity_snapshots WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('UPDATE sim_accounts SET cash = initial_cash, reset_at = ? WHERE user_id = ?')->execute([now_local(), $uid]);
    });
}
