<?php
// 往前載入更久遠的 K 線：圖往左拖到最舊一根時，前端用 before 參數要更早的一頁。
//   1. API 先讀資料庫（candles）；不夠就記一筆 history_requests，回 pending，前端稍後再讀。
//   2. worker 依每人每分鐘額度（和輪詢共用 rate_take）分段向來源要資料，寫進 candles。
//   3. 來源沒有更早的資料時記下「最早到哪」（app_state floor:*），之後不再要。
// 來源與限制：
//   分 K（1／5／15／60）：富果 historical/candles，2023-05-23 起，每次查詢區間要小於一年。
//   日 K：證交所 STOCK_DAY（公開資料，共用 user_id 0，不佔富果額度），一次抓幾個月。
//   4H 由 60 分 K 組、週 K 由日 K 組。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_market.php';

const HISTORY_FLOOR_INTRADAY = '2023-05-23';   // 富果分 K 歷史最早日期
const HISTORY_FLOOR_DAILY = '2010-01-04';      // 日 K 往前最多到這裡
const HISTORY_PAGE = ['1' => 540, '5' => 300, '15' => 200, '60' => 300, '240' => 500, 'D' => 400, 'W' => 1000];
// 每次向來源要的區間（日曆天）：都小於一年；1 分 K 取 14 天，避免春節長假整段空白被誤判成「沒有更早資料」
const HISTORY_CHUNK_DAYS = ['1' => 14, '5' => 45, '15' => 90, '60' => 180, 'D' => 183];

/** 圖表刻度 → 實際存在資料庫的刻度 */
function base_timeframe(string $tf): string
{
    return ['240' => '60', 'W' => 'D'][$tf] ?? $tf;
}

/** 這個刻度的資料存在哪個 user_id 底下（日 K：證交所共用 0 或模擬行情自己） */
function history_owner(int $uid, string $base): int
{
    return $base === 'D' ? daily_owner($uid) : $uid;
}

/**
 * 最舊的資料到這個時間（秒）以前就不用再往前要：
 * 來源下限那天結束（最舊一根已經在下限那天就算到底），或曾經要不到更早資料時記下的時間。
 */
function history_floor(int $owner, string $symbol, string $base): int
{
    $s = state_get("floor:$owner:$symbol:$base");
    $static = day_ts($base === 'D' ? HISTORY_FLOOR_DAILY : HISTORY_FLOOR_INTRADAY) + 86400;
    return $s ? max($static, (int)$s['value']) : $static;
}

/**
 * 比 $beforeMs 更早的一頁 K 線（毫秒時間戳）。
 * 回傳 candles、more（還能不能再往前）、pending（資料庫不夠，已請 worker 去抓，稍後再讀）。
 */
function read_candles_before(int $uid, string $symbol, string $tf, int $beforeMs): array
{
    $base = base_timeframe($tf);
    $owner = history_owner($uid, $base);
    $page = HISTORY_PAGE[$tf];
    $before = intdiv($beforeMs, 1000);

    $st = db()->prepare('SELECT ts AS time, open, high, low, close, volume FROM candles
                         WHERE user_id = ? AND symbol = ? AND timeframe = ? AND ts < ? ORDER BY ts DESC LIMIT ?');
    $st->execute([$owner, $symbol, $base, $before, $page]);
    $rows = array_reverse(array_map(fn($r) => [
        'time' => (int)$r['time'], 'open' => (float)$r['open'], 'high' => (float)$r['high'],
        'low' => (float)$r['low'], 'close' => (float)$r['close'], 'volume' => (int)$r['volume'],
    ], $st->fetchAll()));
    $full = count($rows) === $page;

    $bars = $rows;
    if ($tf === '240' || $tf === 'W') {
        $bars = $tf === '240' ? aggregate_4h($rows) : aggregate_weekly($rows);
        if ($full && $bars) {
            array_shift($bars); // 最舊那組可能被 LIMIT 切掉一半，下一頁再給完整的
        }
    }

    $earliest = $rows ? $rows[0]['time'] : $before;
    $floor = history_floor($owner, $symbol, $base);
    $pending = false;
    if ($full) {
        $more = true;
    } elseif ($earliest >= $floor) {
        request_history($uid, $symbol, $base, $earliest);
        $more = true;
        $pending = true;
    } else {
        $more = false;
    }
    return [
        'candles' => array_map(fn($b) => ['timestamp' => $b['time'] * 1000] + array_diff_key($b, ['time' => 0]), $bars),
        'more' => $more,
        'pending' => $pending,
    ];
}

function request_history(int $uid, string $symbol, string $base, int $beforeTs): void
{
    db()->prepare("INSERT INTO history_requests (user_id, symbol, timeframe, before_ts, requested_at, status)
                   VALUES (?, ?, ?, ?, ?, 'pending')
                   ON CONFLICT(user_id, symbol, timeframe, before_ts) DO UPDATE SET requested_at = excluded.requested_at")
        ->execute([$uid, $symbol, $base, $beforeTs, now_ts()]);
}

/** worker 要處理的（10 分鐘內有人在等的），最新的先做 */
function pending_history(int $uid, int $limit = 3): array
{
    $st = db()->prepare("SELECT * FROM history_requests WHERE user_id = ? AND status = 'pending' AND requested_at >= ? ORDER BY requested_at DESC LIMIT ?");
    $st->execute([$uid, now_ts() - 600, $limit]);
    return $st->fetchAll();
}

/** 這次要向來源要的日期區間 [from, to]（台北日期），不早於來源下限；回 null 代表已經到底 */
function history_range(string $base, int $beforeTs): ?array
{
    $floorDate = $base === 'D' ? HISTORY_FLOOR_DAILY : HISTORY_FLOOR_INTRADAY;
    $to = local_dt($beforeTs)->format('Y-m-d');
    if ($to < $floorDate) {
        return null;
    }
    $from = local_dt($beforeTs)->modify('-' . (HISTORY_CHUNK_DAYS[$base] - 1) . ' days')->format('Y-m-d');
    return [max($from, $floorDate), $to];
}

/**
 * 處理一筆請求：向來源要資料、寫進 candles、標記完成；要不到更早的就記下下限。
 * $fetch(string $base, string $from, string $to): array 回傳 [{time, open, high, low, close, volume}]。
 * 額度用完（RateLimited）會丟出去，請求維持 pending，下一輪再做。
 */
function fulfil_history(array $req, callable $fetch): int
{
    $uid = (int)$req['user_id'];
    $base = $req['timeframe'];
    $sym = $req['symbol'];
    $owner = history_owner($uid, $base);
    $before = (int)$req['before_ts'];
    $range = history_range($base, $before);
    $older = [];
    if ($range !== null) {
        $bars = $fetch($base, $range[0], $range[1]);
        $older = array_values(array_filter($bars, fn($b) => (int)$b['time'] < $before));
        write_candles($owner, $sym, $base, $bars);
    }
    if (!$older) {
        // 這段完全沒有更早的資料：到底了（或上市日之前）
        state_set("floor:$owner:$sym:$base", (string)($before + 1)); // 不含：最舊一根就是 before 也算到底
    }
    db()->prepare("UPDATE history_requests SET status = 'done' WHERE user_id = ? AND symbol = ? AND timeframe = ? AND before_ts = ?")
        ->execute([$uid, $sym, $base, $before]);
    return count($older);
}

// ---------------------------------------------------------------- 各來源

/** 富果歷史 K 線：分 K 的 timeframe 為 1／5／15／60 */
function fugle_history(int $uid, string $key, string $symbol, string $base, string $from, string $to): array
{
    return parse_fugle_candles(fugle_get($uid, $key, '/historical/candles/' . rawurlencode($symbol), [
        'from' => $from, 'to' => $to, 'timeframe' => $base, 'fields' => 'open,high,low,close,volume',
    ]));
}

/** 模擬行情的歷史（沒有富果金鑰的人），同樣遵守 2023-05-23 的分 K 下限 */
function mock_history(string $symbol, string $base, string $from, string $to): array
{
    if ($base === 'D') {
        return daily_rows_to_bars(mock_daily($symbol, $from, $to));
    }
    $out = [];
    $s = mock_session();
    foreach (array_keys(mock_closes($symbol, min($to, $s['date']))) as $date) {
        if ($date < $from || $date > $to) {
            continue;
        }
        $bars1 = mock_intraday_1m($symbol, $date, $date === $s['date'] ? $s['minute'] : 270);
        array_push($out, ...($base === '1' ? $bars1 : aggregate_minutes($bars1, (int)$base)));
    }
    return $out;
}
