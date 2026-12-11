<?php
// GET api/daily.php?symbol=2330 — 日 K，先讀 daily_candles，缺的再抓並寫入
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

api_init();
require_method('GET');
$symbol = valid_symbol($_GET['symbol'] ?? '');
json_ok(['symbol' => $symbol, 'candles' => get_daily($symbol)]);
