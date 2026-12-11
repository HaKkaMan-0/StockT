<?php
// GET api/quote.php?symbol=2330&focus=1   看盤那檔（worker 用 WebSocket 推送）
// GET api/quote.php?symbol=2330           一般報價（worker 輪詢）
// GET api/quote.php?symbols=2330,2317     多檔（自選股、持倉）
// 只讀 quote_cache，並登記「畫面上要這些資料」給 worker。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

$uid = api_init();
require_method('GET');
date_default_timezone_set(config('timezone'));

if (isset($_GET['symbols'])) {
    $list = array_slice(array_unique(array_filter(explode(',', (string)$_GET['symbols']))), 0, 50);
    $quotes = [];
    foreach ($list as $s) {
        $s = valid_symbol($s);
        request_data($uid, 'quote', $s);
        $quotes[$s] = read_quote($uid, $s) ?? ['symbol' => $s, 'name' => symbol_name($s) ?? $s, 'price' => null];
    }
    json_ok(['quotes' => $quotes, 'status' => market_status($uid)]);
}

$symbol = valid_symbol($_GET['symbol'] ?? '');
request_data($uid, !empty($_GET['focus']) ? 'focus' : 'quote', $symbol);
json_ok(['quote' => read_quote($uid, $symbol), 'name' => symbol_name($symbol), 'status' => market_status($uid)]);
