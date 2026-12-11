<?php
// GET  api/orders.php?status=open|filled|cancelled|rejected|all  查單（最近 100 筆）
// POST api/orders.php {action:place, symbol, side, type, price, qty, note}  下單（qty 單位：股，須為 1000 的倍數）
// POST api/orders.php {action:cancel, order_id}                             撤單，退回凍結資金
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

const MAX_LOTS = 499; // 台股單筆上限 499 張

$uid = api_init();
$method = require_method('GET', 'POST');

if ($method === 'GET') {
    $status = $_GET['status'] ?? 'all';
    $allowed = ['open', 'filled', 'cancelled', 'rejected', 'all'];
    if (!in_array($status, $allowed, true)) {
        throw new UserError('status 不正確');
    }
    $sql = 'SELECT o.*, f.price AS fill_price, f.fee, f.tax, f.filled_at
            FROM orders o LEFT JOIN fills f ON f.order_id = o.id
            WHERE o.user_id = ?' . ($status !== 'all' ? ' AND o.status = ?' : '') . '
            ORDER BY o.id DESC LIMIT 100';
    $st = db()->prepare($sql);
    $st->execute($status !== 'all' ? [$uid, $status] : [$uid]);
    json_ok($st->fetchAll());
}

$in = input();
$action = $in['action'] ?? '';

if ($action === 'cancel') {
    $id = filter_var($in['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new UserError('order_id 不正確');
    }
    json_ok(cancel_order($uid, $id));
}

if ($action !== 'place') {
    throw new UserError('未知的 action');
}

// 後端再驗一次所有參數
$symbol = valid_symbol($in['symbol'] ?? '');
$side = $in['side'] ?? '';
$type = $in['type'] ?? '';
if (!in_array($side, ['buy', 'sell'], true)) {
    throw new UserError('side 必須是 buy 或 sell');
}
if (!in_array($type, ['market', 'limit'], true)) {
    throw new UserError('type 必須是 market 或 limit');
}
$qty = filter_var($in['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($qty === false || $qty % 1000 !== 0) {
    throw new UserError('數量必須是 1000 股（1 張）的正整數倍');
}
if ($qty > MAX_LOTS * 1000) {
    throw new UserError('單筆最多 ' . MAX_LOTS . ' 張');
}
$note = trim((string)($in['note'] ?? ''));
if (mb_strlen($note) > 500) {
    throw new UserError('備註最多 500 字');
}

$quote = get_quote($symbol);
$price = null;
if ($type === 'limit') {
    $price = filter_var($in['price'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($price === false || $price <= 0) {
        throw new UserError('限價必須是正數');
    }
    if (!on_tick($price)) {
        throw new UserError('限價不符合升降單位（' . $price . ' 的單位是 ' . tick_size($price) . '）');
    }
    if (!empty($quote['ref'])) {
        $ref = (float)$quote['ref'];
        if ($price > $ref * 1.1 + 1e-6 || $price < $ref * 0.9 - 1e-6) {
            throw new UserError('限價超出漲跌停範圍（參考價 ' . $ref . ' 的 ±10%）');
        }
    }
}

$order = place_order($uid, $symbol, $side, $type, $price, $qty, $note, $quote, is_trading_time());
if (isset($order['reject_reason'])) {
    json_err('委託被拒絕：' . $order['reject_reason'], 422);
}
json_ok($order);
