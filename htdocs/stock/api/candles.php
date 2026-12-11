<?php
// GET api/candles.php?symbol=2330&timeframe=5 — 盤中分 K（1、3、5、10、15、30、60）
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

api_init();
require_method('GET');
$symbol = valid_symbol($_GET['symbol'] ?? '');
$tf = (int)($_GET['timeframe'] ?? 1);
if (!in_array($tf, INTRADAY_TIMEFRAMES, true)) {
    throw new UserError('timeframe 只能是 ' . implode('、', INTRADAY_TIMEFRAMES));
}
json_ok([
    'symbol' => $symbol,
    'timeframe' => $tf,
    'candles' => get_intraday_candles($symbol, $tf),
]);
