<?php
// GET api/candles.php?symbol=2330&timeframe=5 — 分 K（1、5、15、60 為當天盤中；240 為近 30 天的 4 小時 K）
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

api_init();
require_method('GET');
$symbol = valid_symbol($_GET['symbol'] ?? '');
$tf = (int)($_GET['timeframe'] ?? 1);
if (!in_array($tf, CANDLE_TIMEFRAMES, true)) {
    throw new UserError('timeframe 只能是 ' . implode('、', CANDLE_TIMEFRAMES));
}
json_ok([
    'symbol' => $symbol,
    'timeframe' => $tf,
    'candles' => get_candles($symbol, $tf),
]);
