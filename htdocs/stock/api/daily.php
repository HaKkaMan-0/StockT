<?php
// GET api/daily.php?symbol=2330           日 K，先讀 daily_candles，缺的再抓並寫入
// GET api/daily.php?symbol=2330&period=W  週 K，由日 K 合成
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

api_init();
require_method('GET');
$symbol = valid_symbol($_GET['symbol'] ?? '');
$period = $_GET['period'] ?? 'D';
if (!in_array($period, ['D', 'W'], true)) {
    throw new UserError('period 只能是 D 或 W');
}
$daily = get_daily($symbol);
json_ok([
    'symbol' => $symbol,
    'period' => $period,
    'candles' => $period === 'W' ? aggregate_weekly($daily) : $daily,
]);
