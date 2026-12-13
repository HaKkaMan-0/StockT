<?php
// 常駐行情程式：抓富果／證交所資料寫進 MySQL，瀏覽器只讀快取。
//
//   C:\xampp\php\php.exe C:\xampp\stock_data\worker.php           一直跑（Ctrl+C 結束）
//   php worker.php --once                                         跑一輪就結束（測試用）
//   php worker.php --verbose                                      印出每次呼叫
//   php worker.php --seconds=20                                   跑 20 秒就結束（測試用）
//
// 每個使用者分開處理（富果規範：每人用自己的金鑰，行情只給自己看）：
//   - 看盤那檔（focus）：WebSocket 即時推送五檔（books）與逐筆（trades），共 2 個訂閱
//   - REST 輪詢，每人每分鐘上限 fugle_rate_limit（預設 55）次，優先順序：
//       1. 有掛單的股票（順便撮合）；使用者往左拖圖時要的更早 K 線（history_requests，分段抓）
//       2. 畫面上 K 線圖要的分 K（1 分 K 一檔一分鐘一次，5／15／60 分由它合成）、60 分與 4H 的歷史 60 分 K
//       3. 畫面上其他要報價的股票（自選股、持倉），每分鐘最多 20 次（審查 D3）
//       4. 追蹤板塊的代表股（每個板塊 10 檔，最多 5 個板塊），用剩下的額度輪流更新（審查 S2）
//   - 只抓最近 2 分鐘內畫面上有人要的資料（worker_requests）
//   - 沒有富果金鑰的人：模擬行情（不呼叫富果）
// 每天：13:30 未成交委託失效；14:30 後抓證交所 STOCK_DAY_ALL；離峰時段更新股票清單。

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$apiDir = dirname(__DIR__) . '/htdocs/stock/api';
require $apiDir . '/_bootstrap.php';
require $apiDir . '/_engine.php';

date_default_timezone_set(config('timezone'));
$ONCE = in_array('--once', $argv, true);
$VERBOSE = in_array('--verbose', $argv, true);
$UNTIL = null;
foreach ($argv as $a) {
    if (preg_match('/^--seconds=(\d+)$/', $a, $m)) {
        $UNTIL = time() + (int)$m[1];
    }
}

// ---------------------------------------------------------------- 主迴圈

$lock = fopen(STOCK_DATA_DIR . '/worker.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "已經有一個 worker 在跑了。\n");
    exit(1);
}
if (!schema_ready(db())) {
    fwrite(STDERR, "資料庫「" . config('db_name') . "」還沒有資料表，請先匯入資料庫（執行 seed.php，或在 phpMyAdmin 匯入 stockt.sql）。\n");
    exit(1);
}
logmsg('worker 啟動（pid ' . getmypid() . '）' . (config('force_market_open') ? '，force_market_open 開啟' : ''));
// 審查 T2：先清掉前幾天留下的委託，再進主迴圈撮合（否則隔天第一輪會用今天的價格撮合昨天的單）
if (function_exists('expire_orders')) {
    try {
        $n = expire_orders();
        if ($n > 0) {
            logmsg("啟動：{$n} 筆未成交委託已失效");
        }
    } catch (DbBusy $e) {
        logmsg('啟動：資料庫忙碌中，委託失效留到下一輪');   // daily_expire() 每分鐘會再跑
    }
}

/** 長時間執行的連線被 MySQL 關掉（2006 server has gone away、2013 lost connection）：重連一次 */
function worker_db_recover(Throwable $e): void
{
    if (in_array(db_error_code($e), [2006, 2013], true) || str_contains($e->getMessage(), 'gone away')) {
        db_reconnect();
        logmsg('資料庫連線中斷，已重新連線');
    }
}

/** @var UserFeed[] $feeds */
$feeds = [];
$usersAt = 0;
while (true) {
    try {
        state_set('worker_heartbeat', (string)getmypid());
    } catch (PDOException $e) {
        worker_db_recover($e);
        state_set('worker_heartbeat', (string)getmypid());
    }

    // 每 30 秒重新讀使用者（有人新增或更換金鑰）
    if (now_ts() - $usersAt >= 30) {
        $usersAt = now_ts();
        $seen = [];
        foreach (db()->query('SELECT id, fugle_key_enc FROM users')->fetchAll() as $u) {
            $uid = (int)$u['id'];
            $key = decrypt_secret($u['fugle_key_enc']);
            if ($key === null && !config('allow_mock')) {
                continue;
            }
            $seen[$uid] = true;
            if (!isset($feeds[$uid]) || $feeds[$uid]->key !== $key) {
                if (isset($feeds[$uid])) {
                    $feeds[$uid]->ws?->close();
                }
                $feeds[$uid] = new UserFeed($uid, $key);
            }
        }
        foreach (array_diff_key($feeds, $seen) as $uid => $f) {
            $f->ws?->close();
            unset($feeds[$uid]);
        }
    }

    foreach ($feeds as $f) {
        try {
            $f->tick();
        } catch (Throwable $e) {
            logmsg("使用者 {$f->uid}：{$e->getMessage()}");   // DbBusy：下一輪重試
            worker_db_recover($e);
        }
    }
    try {
        daily_expire();
        daily_twse_holidays();
        detect_closed_today();
        daily_stock_day_all();
        daily_equity_snapshots();
        daily_tickers($feeds);
    } catch (Throwable $e) {
        logmsg("每日作業錯誤：{$e->getMessage()}");
        worker_db_recover($e);
    }

    if ($ONCE || ($UNTIL !== null && time() >= $UNTIL)) {
        break;
    }

    // 等推送或 1 秒
    $socks = [];
    foreach ($feeds as $f) {
        if ($f->ws && $f->ws->socket()) {
            $socks[] = $f->ws->socket();
        }
    }
    if ($socks) {
        $w = $e = null;
        @stream_select($socks, $w, $e, 1);
    } else {
        sleep(1);
    }
    foreach ($feeds as $f) {
        $f->pump();
    }
}
logmsg('worker 結束');
