<?php
// 儀表板／熱力圖測試共用資料：35 個產業（同 seed.php）、示意股票與兩天的盤後資料（不是真實行情）。
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require_once __DIR__ . '/../htdocs/stock/api/_auth.php';
require_once __DIR__ . '/../htdocs/stock/api/_engine.php';
require_once __DIR__ . '/../htdocs/stock/api/_dashboard.php';

$pdo = db();
$seedSrc = file_get_contents(__DIR__ . '/../stock_data/seed.php');
// 讀 seed.php 的產業表（'01' => '水泥工業', …），用正規式取出，不執行程式碼
preg_match('/\$sectors = \[(.*?)\];/s', $seedSrc, $m);
preg_match_all("/'(\\d{2})' => '([^']+)'/u", $m[1], $mm, PREG_SET_ORDER);
$SECTORS = [];
foreach ($mm as $x) {
    $SECTORS[$x[1]] = $x[2];
}
foreach ($SECTORS as $c => $n) {
    $pdo->prepare('INSERT INTO sectors (code, name) VALUES (?, ?)')->execute([sprintf('%02d', $c), $n]);
}

/**
 * 示意股票：產業 => 檔數。代號 = 產業代碼 × 100 + 序號（例 2401），成交值依序號遞減（第 1 檔最大）。
 * 34 電子商務只有 4 檔（盤後總檔數 ≤ top，沒有「其他」）；33 農業科技 0 檔（沒有上市資料）。
 */
const DASH_STOCKS = ['24' => 12, '28' => 9, '15' => 9, '17' => 9, '27' => 9, '26' => 8, '25' => 8, '22' => 40, '34' => 4, '05' => 6];
const D1 = '2026-12-10';
const D2 = '2026-12-11';

$sym = $pdo->prepare("INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES (?, ?, 'TSE', ?, 'EQUITY', '2026-12-11 15:00:00')");
$dv = $pdo->prepare('INSERT INTO daily_value (date, symbol, trade_value, close, change, ex_mark) VALUES (?, ?, ?, ?, ?, ?)');
foreach (DASH_STOCKS as $code => $n) {
    for ($i = 1; $i <= $n; $i++) {
        $s = (string)((int)$code * 100 + $i);
        if (strlen($s) === 3) $s = '0' . $s; // 05xx
        $sym->execute([$s, "股{$s}", $code]);
        $close = 100.0 + $i;
        $dv->execute([D1, $s, (100 - $i) * 1_000_000, $close - 1, 0.5, 0]);
        $dv->execute([D2, $s, (100 - $i) * 1_000_000, $close, $i % 3 === 0 ? -1.0 : 1.0, 0]);
    }
}

/** 建一個使用者並追蹤 $codes */
function dash_user(string $name, array $codes): int
{
    $uid = tx(fn(PDO $p) => create_account($p, $name, 'password123', null));
    db()->prepare('DELETE FROM user_sectors WHERE user_id = ?')->execute([$uid]);
    foreach (array_values($codes) as $i => $c) {
        db()->prepare('INSERT INTO user_sectors (user_id, industry_code, sort) VALUES (?, ?, ?)')->execute([$uid, $c, $i]);
    }
    return $uid;
}

/** 寫一筆今天的報價（盤中）；$ageSec = 多久以前抓的 */
function dash_quote(int $uid, string $symbol, float $price, float $prev, int $ageSec = 5, ?string $tradeDate = null): void
{
    db()->prepare('INSERT OR REPLACE INTO quote_cache (user_id, symbol, price, change, change_pct, open, high, low, prev_close, volume, bids, asks, source, trade_date, fetched_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 100, \'[]\', \'[]\', \'fugle\', ?, ?)')
        ->execute([$uid, $symbol, $price, $price - $prev, round(($price - $prev) / $prev * 100, 2), $prev, $price, $prev, $prev,
            $tradeDate ?? local_dt()->format('Y-m-d'), now_ts() - $ageSec]);
}

/** 呼叫 API 函式，回傳 [ok 回應或 null, 錯誤訊息或 null] */
function dash_call(callable $fn): array
{
    try {
        return [$fn(), null];
    } catch (UserError $e) {
        return [null, $e->getMessage()];
    }
}
