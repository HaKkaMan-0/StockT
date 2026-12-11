<?php
// GET api/positions.php — 持倉、現金、凍結金額、未實現與已實現損益，加上最近成交
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

$uid = api_init();
require_method('GET');

// 持倉估值用 15 秒內的報價，避免持股多時把富果每分鐘次數用光
$summary = account_summary($uid, function (string $symbol) {
    try {
        return get_quote($symbol, 15);
    } catch (UserError $e) {
        return cache_get_any($symbol)['payload'] ?? null;
    }
});

$st = db()->prepare('SELECT id, order_id, symbol, side, price, qty, fee, tax, filled_at FROM fills WHERE user_id = ? ORDER BY id DESC LIMIT 30');
$st->execute([$uid]);
$summary['fills'] = $st->fetchAll();
json_ok($summary);
