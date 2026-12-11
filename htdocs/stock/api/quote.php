<?php
// GET api/quote.php?symbol=2330 — 最新價、漲跌、五檔。2 秒內有快取直接回；取到新價後撮合該股掛單。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

api_init();
require_method('GET');
$symbol = valid_symbol($_GET['symbol'] ?? '');
$q = get_quote($symbol, 2);
$q['market_open'] = is_trading_time();
$q['source'] = market_source();
$q['tick'] = $q['last'] !== null ? tick_size((float)$q['last']) : null;
json_ok($q);
