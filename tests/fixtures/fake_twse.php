<?php
// 假的證交所 STOCK_DAY（tests/twse_daily_test.php 用 php -S 跑）：前 FAKE_TWSE_OK 次回正常 JSON，之後回 HTML（被擋）。
$n = (int)@file_get_contents(getenv('FAKE_TWSE_COUNTER')) + 1;
file_put_contents(getenv('FAKE_TWSE_COUNTER'), (string)$n);
file_put_contents(getenv('FAKE_TWSE_COUNTER') . '.log', microtime(true) . ' ' . ($_GET['date'] ?? '') . "\n", FILE_APPEND);
if ($n > (int)getenv('FAKE_TWSE_OK')) {
    header('Content-Type: text/html');
    echo '<html><body>THE PAGE CANNOT BE ACCESSED!</body></html>';
    exit;
}
$ym = substr((string)($_GET['date'] ?? ''), 0, 6);
$roc = ((int)substr($ym, 0, 4) - 1911) . '/' . substr($ym, 4, 2);
header('Content-Type: application/json');
echo json_encode(['stat' => 'OK', 'fields' => ['日期', '成交股數', '成交金額', '開盤價', '最高價', '最低價', '收盤價', '漲跌價差', '成交筆數'],
    'data' => [["$roc/02", '1,000,000', '1', '100.00', '101.00', '99.00', '100.50', '+0.5', '10'], ["$roc/03", '2,000,000', '1', '100.50', '102.00', '100.00', '101.00', '+0.5', '10']]], JSON_UNESCAPED_UNICODE);
