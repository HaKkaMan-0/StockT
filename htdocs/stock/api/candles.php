<?php
// GET api/candles.php?symbol=2330&tf=5                 最新一段（只讀快取並登記需求給 worker）
// GET api/candles.php?symbol=2330&tf=60&before=毫秒     比這根更早的一頁（往左拖時分段載入）
// tf：1、5、15（當天）、60 與 240（近 30 天）、D（最近 400 根）、W；before 可往前到富果分 K 2023-05-23、日 K 2010 年。
// 回傳 candles、more（還能不能再往前）、pending（資料庫不夠，worker 正在抓，稍後再讀）。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_history.php';

$uid = api_init();
require_method('GET');
date_default_timezone_set(config('timezone'));
$symbol = valid_symbol($_GET['symbol'] ?? '');
$tf = (string)($_GET['tf'] ?? 'D');
if (!in_array($tf, TIMEFRAMES, true)) {
    throw new UserError('tf 只能是 ' . implode('、', TIMEFRAMES));
}

if (isset($_GET['before'])) {
    $before = filter_var($_GET['before'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($before === false) {
        throw new UserError('before 要是毫秒時間戳');
    }
    json_ok(['symbol' => $symbol, 'tf' => $tf] + read_candles_before($uid, $symbol, $tf, $before) + ['status' => market_status($uid)]);
}

request_data($uid, 'candles', $symbol, $tf);
$candles = read_candles($uid, $symbol, $tf);
// 還沒有資料時告訴畫面原因（金鑰錯誤、證交所日 K 抓不到），不要只顯示「抓資料中」
$note = null;
$status = market_status($uid);
if (!$candles) {
    if (!empty($status['key_error'])) {
        $note = '富果金鑰有問題：' . $status['key_error'] . '（到「設定」重新貼上）';
    } elseif (in_array($tf, ['D', 'W'], true) && daily_owner($uid) === 0 && ($err = state_get("dailyerr:$symbol"))) {
        $note = '證交所日 K 暫時抓不到（' . $err['value'] . '），會自動再試；可以先看分 K';
    }
}
json_ok(['symbol' => $symbol, 'tf' => $tf, 'candles' => $candles, 'more' => true, 'note' => $note, 'status' => $status]);
