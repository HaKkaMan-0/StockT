<?php
// 模擬撮合、費用、持倉與帳戶計算。
// 規則見 HANDOFF 第 7 節：整筆成交、不做部分成交、融券與當沖。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const SELL_TAX_RATE = 0.003;

function user_settings(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare('SELECT fee_rate, fee_discount, fee_min FROM settings WHERE user_id = ?');
    $st->execute([$uid]);
    $s = $st->fetch() ?: ['fee_rate' => 0.001425, 'fee_discount' => 1.0, 'fee_min' => 20];
    return ['fee_rate' => (float)$s['fee_rate'], 'fee_discount' => (float)$s['fee_discount'], 'fee_min' => (int)$s['fee_min']];
}

function trade_amount(float $price, int $qty): int
{
    return (int)round($price * $qty);
}

/** 手續費 = max(四捨五入(成交金額 × 0.1425% × 折扣), 最低手續費)，買賣都收。 */
function calc_fee(int $amount, array $s): int
{
    return max((int)round($amount * $s['fee_rate'] * $s['fee_discount']), $s['fee_min']);
}

/** 證交稅：賣出收 0.3%，不足一元的部分不計。 */
function calc_tax(int $amount): int
{
    return (int)floor($amount * SELL_TAX_RATE);
}

function best_price(array $quote, string $book): ?float
{
    return isset($quote[$book][0]['price']) ? (float)$quote[$book][0]['price'] : null;
}

/** 這張委託在目前報價下的成交價；不能成交回傳 null。 */
function match_price(array $order, array $quote): ?float
{
    if ($order['side'] === 'buy') {
        $ask = best_price($quote, 'asks');
        if ($ask === null) return null;
        return ($order['type'] === 'market' || $ask <= (float)$order['price']) ? $ask : null;
    }
    $bid = best_price($quote, 'bids');
    if ($bid === null) return null;
    return ($order['type'] === 'market' || $bid >= (float)$order['price']) ? $bid : null;
}

function fetch_order(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch();
}

/** 整筆成交。呼叫端要在 tx() 裡面。 */
function fill_order(PDO $pdo, array $o, float $price): void
{
    $uid = (int)$o['user_id'];
    $qty = (int)$o['qty'];
    $s = user_settings($pdo, $uid);
    $amount = trade_amount($price, $qty);
    $fee = calc_fee($amount, $s);
    $tax = $o['side'] === 'sell' ? calc_tax($amount) : 0;

    $st = $pdo->prepare('SELECT shares, avg_cost FROM positions WHERE user_id = ? AND symbol = ?');
    $st->execute([$uid, $o['symbol']]);
    $pos = $st->fetch();

    if ($o['side'] === 'buy') {
        $cost = $amount + $fee;
        $pdo->prepare('UPDATE accounts SET cash = cash - ?, reserved = reserved - ? WHERE user_id = ?')
            ->execute([$cost, (int)$o['reserved'], $uid]);
        if ($pos) {
            $shares = (int)$pos['shares'] + $qty;
            $avg = ((int)$pos['shares'] * (float)$pos['avg_cost'] + $cost) / $shares;
            $pdo->prepare('UPDATE positions SET shares = ?, avg_cost = ? WHERE user_id = ? AND symbol = ?')
                ->execute([$shares, $avg, $uid, $o['symbol']]);
        } else {
            $pdo->prepare('INSERT INTO positions (user_id, symbol, shares, avg_cost) VALUES (?, ?, ?, ?)')
                ->execute([$uid, $o['symbol'], $qty, $cost / $qty]);
        }
    } else {
        // 平均成本含買進手續費，所以已實現損益 = 賣出淨收入 − 成本
        $proceeds = $amount - $fee - $tax;
        $realized = $proceeds - (int)round((float)$pos['avg_cost'] * $qty);
        $pdo->prepare('UPDATE accounts SET cash = cash + ? WHERE user_id = ?')->execute([$proceeds, $uid]);
        $pdo->prepare('UPDATE positions SET shares = shares - ?, realized_pnl = realized_pnl + ? WHERE user_id = ? AND symbol = ?')
            ->execute([$qty, $realized, $uid, $o['symbol']]);
    }

    $now = now_local();
    $pdo->prepare('INSERT INTO fills (order_id, user_id, symbol, side, price, qty, fee, tax, filled_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$o['id'], $uid, $o['symbol'], $o['side'], $price, $qty, $fee, $tax, $now]);
    $pdo->prepare("UPDATE orders SET status = 'filled', updated_at = ? WHERE id = ?")
        ->execute([$now, $o['id']]);
}

/** 拿到新報價後，對該股所有未成交委託逐筆檢查（所有使用者，依下單順序）。 */
function match_open_orders(string $symbol, array $quote): int
{
    return tx(function (PDO $pdo) use ($symbol, $quote) {
        $st = $pdo->prepare("SELECT * FROM orders WHERE symbol = ? AND status = 'open' ORDER BY id");
        $st->execute([$symbol]);
        $n = 0;
        foreach ($st->fetchAll() as $o) {
            $p = match_price($o, $quote);
            if ($p !== null) {
                fill_order($pdo, $o, $p);
                $n++;
            }
        }
        return $n;
    });
}

/**
 * 下單。檢查失敗時仍記一筆 rejected（原因寫在 note），回傳的 order 帶 reject_reason。
 * $quote 由呼叫端在交易外先取好；$open 表示現在是否為交易時段。
 */
function place_order(int $uid, string $symbol, string $side, string $type, ?float $price, int $qty, string $note, array $quote, bool $open): array
{
    if ($type === 'market' && !$open) {
        throw new UserError('非交易時段不能下市價單，可改用限價單預約');
    }
    return tx(function (PDO $pdo) use ($uid, $symbol, $side, $type, $price, $qty, $note, $quote, $open) {
        $insert = function (string $status, int $reserved, string $note) use ($pdo, $uid, $symbol, $side, $type, $price, $qty) {
            $pdo->prepare('INSERT INTO orders (user_id, symbol, side, type, price, qty, reserved, status, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$uid, $symbol, $side, $type, $type === 'limit' ? $price : null, $qty, $reserved, $status, $note !== '' ? $note : null, now_local()]);
            return (int)$pdo->lastInsertId();
        };
        $reject = function (string $reason) use ($pdo, $insert, $note) {
            $id = $insert('rejected', 0, trim("[拒絕] $reason " . $note));
            return fetch_order($pdo, $id) + ['reject_reason' => $reason];
        };

        if ($side === 'buy') {
            $est = $type === 'market' ? best_price($quote, 'asks') : $price;
            if ($est === null) {
                return $reject('目前沒有賣出掛單，市價買無法成交');
            }
            $amount = trade_amount($est, $qty);
            $reserve = $amount + calc_fee($amount, user_settings($pdo, $uid));
            $st = $pdo->prepare('SELECT cash, reserved FROM accounts WHERE user_id = ?');
            $st->execute([$uid]);
            $acct = $st->fetch();
            $avail = (int)$acct['cash'] - (int)$acct['reserved'];
            if ($reserve > $avail) {
                return $reject('可用現金不足（需要 ' . number_format($reserve) . ' 元，可用 ' . number_format($avail) . ' 元）');
            }
            $id = $insert('open', $reserve, $note);
            $pdo->prepare('UPDATE accounts SET reserved = reserved + ? WHERE user_id = ?')->execute([$reserve, $uid]);
        } else {
            $st = $pdo->prepare('SELECT shares FROM positions WHERE user_id = ? AND symbol = ?');
            $st->execute([$uid, $symbol]);
            $shares = (int)($st->fetchColumn() ?: 0);
            $st = $pdo->prepare("SELECT COALESCE(SUM(qty), 0) FROM orders WHERE user_id = ? AND symbol = ? AND side = 'sell' AND status = 'open'");
            $st->execute([$uid, $symbol]);
            $sellable = $shares - (int)$st->fetchColumn();
            if ($qty > $sellable) {
                return $reject('可賣股數不足（可賣 ' . number_format(max(0, $sellable)) . ' 股）');
            }
            if ($type === 'market' && best_price($quote, 'bids') === null) {
                return $reject('目前沒有買進掛單，市價賣無法成交');
            }
            $id = $insert('open', 0, $note);
        }

        $order = fetch_order($pdo, $id);
        if ($open && ($p = match_price($order, $quote)) !== null) {
            fill_order($pdo, $order, $p);
            $order = fetch_order($pdo, $id);
        }
        return $order;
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
        if ($o['status'] !== 'open') {
            throw new UserError('只能撤銷未成交的委託');
        }
        $pdo->prepare("UPDATE orders SET status = 'cancelled', updated_at = ? WHERE id = ?")->execute([now_local(), $orderId]);
        if ((int)$o['reserved'] > 0) {
            $pdo->prepare('UPDATE accounts SET reserved = reserved - ? WHERE user_id = ?')->execute([(int)$o['reserved'], $uid]);
        }
        return fetch_order($pdo, $orderId);
    });
}

/**
 * 帳戶與持倉。未實現損益已扣掉「現在賣出」的預估手續費與證交稅。
 * $quoteFn(symbol) 回傳報價或 null（方便測試時替換）。
 */
function account_summary(int $uid, callable $quoteFn): array
{
    $pdo = db();
    $s = user_settings($pdo, $uid);
    $st = $pdo->prepare('SELECT initial_cash, cash, reserved FROM accounts WHERE user_id = ?');
    $st->execute([$uid]);
    $acct = array_map('intval', $st->fetch());

    $st = $pdo->prepare('SELECT symbol, shares, avg_cost, realized_pnl FROM positions WHERE user_id = ? ORDER BY symbol');
    $st->execute([$uid]);
    $positions = [];
    $mv = 0;
    $unrealTotal = 0;
    $realTotal = 0;
    foreach ($st->fetchAll() as $p) {
        $realTotal += (int)$p['realized_pnl'];
        $shares = (int)$p['shares'];
        if ($shares <= 0) {
            continue;
        }
        $q = $quoteFn($p['symbol']);
        $last = $q['last'] ?? null;
        $cost = (int)round((float)$p['avg_cost'] * $shares);
        $row = [
            'symbol' => $p['symbol'],
            'name' => $q['name'] ?? $p['symbol'],
            'shares' => $shares,
            'avg_cost' => round((float)$p['avg_cost'], 4),
            'cost' => $cost,
            'last' => $last,
            'market_value' => null,
            'unrealized' => null,
            'unrealized_pct' => null,
            'realized_pnl' => (int)$p['realized_pnl'],
        ];
        if ($last !== null) {
            $value = trade_amount((float)$last, $shares);
            $net = $value - calc_fee($value, $s) - calc_tax($value);
            $row['market_value'] = $value;
            $row['unrealized'] = $net - $cost;
            $row['unrealized_pct'] = $cost > 0 ? round(($net - $cost) / $cost * 100, 2) : null;
            $mv += $value;
            $unrealTotal += $net - $cost;
        }
        $positions[] = $row;
    }
    $equity = $acct['cash'] + $mv;
    return [
        'account' => [
            'initial_cash' => $acct['initial_cash'],
            'cash' => $acct['cash'],
            'reserved' => $acct['reserved'],
            'available' => $acct['cash'] - $acct['reserved'],
            'market_value' => $mv,
            'equity' => $equity,
            'unrealized' => $unrealTotal,
            'realized' => $realTotal,
            'total_pnl' => $equity - $acct['initial_cash'],
        ],
        'positions' => $positions,
        'settings' => $s,
    ];
}
