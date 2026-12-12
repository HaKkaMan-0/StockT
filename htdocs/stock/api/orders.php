<?php
// GET  api/orders.php?scope=today|all          委託（今天的＋還沒結束的；all 為最近 200 筆）與成交
// POST api/orders.php {action:place, symbol, side:B|S, type:LIMIT|MARKET, price, qty}   qty 單位：股
// POST api/orders.php {action:cancel, order_id}
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_trade.php';

$uid = api_init();
$method = require_method('GET', 'POST');
date_default_timezone_set(config('timezone'));

if ($method === 'GET') {
    $all = ($_GET['scope'] ?? 'today') === 'all';
    $today = local_dt()->format('Y-m-d');
    $sql = 'SELECT o.*, COALESCE(s.name, o.symbol) AS name, f.price AS fill_price, f.fee, f.tax, f.filled_at
            FROM orders o LEFT JOIN fills f ON f.order_id = o.id LEFT JOIN symbols s ON s.symbol = o.symbol
            WHERE o.user_id = ?' . ($all ? '' : " AND (o.created_at >= ? OR o.status IN ('PENDING','PARTIAL'))") . '
            ORDER BY o.id DESC LIMIT 200';
    $st = db()->prepare($sql);
    $st->execute($all ? [$uid] : [$uid, $today]);
    $orders = $st->fetchAll();
    $st = db()->prepare('SELECT f.*, COALESCE(s.name, f.symbol) AS name FROM fills f LEFT JOIN symbols s ON s.symbol = f.symbol
                         WHERE f.user_id = ?' . ($all ? '' : ' AND f.filled_at >= ?') . ' ORDER BY f.id DESC LIMIT 200');
    $st->execute($all ? [$uid] : [$uid, $today]);
    json_ok(['orders' => $orders, 'fills' => $st->fetchAll(), 'status' => market_status($uid)]);
}

$in = input();
switch ($in['action'] ?? '') {
    case 'cancel':
        $id = filter_var($in['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new UserError('order_id 不正確');
        }
        json_ok(cancel_order($uid, $id));
    case 'place':
        // 審查 T3：行情程式停止時不收新單（撤單照常），否則掛單不會被撮合、市價也沒有新報價
        if (!worker_alive()) {
            throw new UserError('行情程式停止中，暫停下單');
        }
        $symbol = valid_symbol($in['symbol'] ?? '');
        $qty = filter_var($in['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($qty === false) {
            throw new UserError('數量要是正整數（單位：股）');
        }
        $type = (string)($in['type'] ?? '');
        $price = null;
        if ($type === 'LIMIT') {
            $price = filter_var($in['price'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($price === false) {
                throw new UserError('限價要是數字');
            }
        }
        $order = place_order($uid, $symbol, (string)($in['side'] ?? ''), $type, $price, $qty, read_quote($uid, $symbol));
        request_data($uid, 'quote', $symbol); // 讓 worker 輪詢這檔（掛單優先）
        json_ok($order);
    default:
        throw new UserError('未知的 action');
}
