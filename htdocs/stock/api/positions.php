<?php
// GET api/positions.php            帳戶資產、持倉（估值用快取裡的報價）
// GET api/positions.php?quotes=1   同上，並請 worker 更新持股的報價（持倉、帳戶模組在畫面上時）
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_trade.php';

$uid = api_init();
require_method('GET');
date_default_timezone_set(config('timezone'));
$sum = account_summary($uid);
if (!empty($_GET['quotes'])) {
    foreach ($sum['positions'] as $p) {
        request_data($uid, 'quote', $p['symbol']);
    }
}
$sum['status'] = market_status($uid);
json_ok($sum);
