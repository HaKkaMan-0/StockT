<?php
// GET api/candles.php?symbol=2330&tf=5
// tf：1、5、15、60（當天）、240（4 小時，近 30 天）、D（日）、W（週）。只讀快取並登記需求給 worker。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

$uid = api_init();
require_method('GET');
date_default_timezone_set(config('timezone'));
$symbol = valid_symbol($_GET['symbol'] ?? '');
$tf = (string)($_GET['tf'] ?? 'D');
if (!in_array($tf, TIMEFRAMES, true)) {
    throw new UserError('tf 只能是 ' . implode('、', TIMEFRAMES));
}
request_data($uid, 'candles', $symbol, $tf);
json_ok(['symbol' => $symbol, 'tf' => $tf, 'candles' => read_candles($uid, $symbol, $tf), 'status' => market_status($uid)]);
