<?php
// 行情：富果 MarketData（有金鑰時）或模擬行情（沒金鑰、開發、報告截圖用）。
// 所有外部呼叫都經過 quotes_cache 與每分鐘次數限制。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_trade.php';

const FUGLE_BASE = 'https://api.fugle.tw/marketdata/v1.0/stock';
// K 線刻度：分 K 1、5、15、60，加上 4 小時（240）；日 K、週 K 走 daily.php
const INTRADAY_TIMEFRAMES = [1, 5, 15, 60];
const TF_4H = 240;
const CANDLE_TIMEFRAMES = [1, 5, 15, 60, TF_4H];
const H4_HISTORY_DAYS = 30; // 4 小時 K 往回抓幾天（日曆天）

class RateLimited extends UserError
{
}

// ---------------------------------------------------------------- 時間

function tz(): DateTimeZone
{
    return new DateTimeZone(config('timezone'));
}

/** 現在時間（unix 秒）。測試時可設 $GLOBALS['MARKET_NOW'] 固定時間。 */
function now_ts(): int
{
    return $GLOBALS['MARKET_NOW'] ?? time();
}

function local_dt(?int $ts = null): DateTimeImmutable
{
    return (new DateTimeImmutable('@' . ($ts ?? now_ts())))->setTimezone(tz());
}

/** 週一到週五 09:00–13:30（台北時間）。期末版不處理國定休市日。 */
function is_trading_time(?int $ts = null): bool
{
    if (config('force_market_open')) {
        return true;
    }
    $d = local_dt($ts);
    if ((int)$d->format('N') >= 6) {
        return false;
    }
    $hm = (int)$d->format('Hi');
    return $hm >= 900 && $hm <= 1330;
}

function market_source(): string
{
    $src = config('market_source');
    if ($src === 'auto') {
        $key = trim((string)config('fugle_api_key'));
        return ($key === '' || str_starts_with($key, '填')) ? 'mock' : 'fugle';
    }
    return $src === 'fugle' ? 'fugle' : 'mock';
}

// ---------------------------------------------------------------- 快取

function cache_get(string $key, int $maxAge): ?array
{
    $st = db()->prepare('SELECT payload FROM quotes_cache WHERE symbol = ? AND fetched_at >= ?');
    $st->execute([$key, now_ts() - $maxAge]);
    $p = $st->fetchColumn();
    return $p === false ? null : json_decode($p, true);
}

function cache_get_any(string $key): ?array
{
    $st = db()->prepare('SELECT payload, fetched_at FROM quotes_cache WHERE symbol = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    return $row ? ['payload' => json_decode($row['payload'], true), 'fetched_at' => (int)$row['fetched_at']] : null;
}

function cache_put(string $key, $payload): void
{
    db()->prepare('INSERT OR REPLACE INTO quotes_cache (symbol, payload, fetched_at) VALUES (?, ?, ?)')
        ->execute([$key, json_encode($payload, JSON_UNESCAPED_UNICODE), now_ts()]);
}

// ---------------------------------------------------------------- 富果

/** 記一次呼叫；過去 60 秒已達上限就丟 RateLimited。 */
function fugle_rate_take(): void
{
    tx(function () {
        $now = now_ts();
        $c = cache_get_any('__fugle_rate');
        $calls = array_values(array_filter($c['payload'] ?? [], fn($t) => $t > $now - 60));
        if (count($calls) >= (int)config('fugle_rate_limit')) {
            throw new RateLimited('富果 API 每分鐘呼叫次數已達上限，請稍候');
        }
        $calls[] = $now;
        cache_put('__fugle_rate', $calls);
    });
}

function fugle_get(string $path, array $query = []): array
{
    fugle_rate_take();
    $url = FUGLE_BASE . $path . ($query ? '?' . http_build_query($query) : '');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['X-API-KEY: ' . config('fugle_api_key'), 'Accept: application/json'],
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        // Windows 出現 SSL 憑證錯誤時：在 php.ini 設 curl.cainfo，不要關掉驗證。
        throw new UserError('連線富果失敗：' . $err);
    }
    if ($code === 401 || $code === 403) {
        throw new UserError('富果金鑰無效或沒有這個資料的權限');
    }
    if ($code === 404) {
        throw new UserError('查無此股票代號');
    }
    if ($code === 429) {
        throw new RateLimited('富果回報呼叫過於頻繁，請稍候');
    }
    $data = json_decode($body, true);
    if ($code >= 400 || !is_array($data)) {
        throw new UserError("富果回傳錯誤（HTTP {$code}）");
    }
    return $data;
}

function fugle_quote(string $symbol): array
{
    $d = fugle_get('/intraday/quote/' . rawurlencode($symbol));
    $ref = $d['referencePrice'] ?? $d['previousClose'] ?? null;
    $last = $d['lastPrice'] ?? $d['closePrice'] ?? $ref;
    $book = fn($rows) => array_map(fn($r) => ['price' => (float)$r['price'], 'size' => (int)($r['size'] ?? 0)], $rows ?? []);
    $updated = isset($d['lastUpdated']) ? intdiv((int)$d['lastUpdated'], 1000000) : now_ts();
    return [
        'symbol' => $symbol,
        'name' => $d['name'] ?? $symbol,
        'last' => $last !== null ? (float)$last : null,
        'ref' => $ref !== null ? (float)$ref : null,
        'change' => isset($d['change']) ? (float)$d['change'] : null,
        'change_pct' => isset($d['changePercent']) ? (float)$d['changePercent'] : null,
        'open' => isset($d['openPrice']) ? (float)$d['openPrice'] : null,
        'high' => isset($d['highPrice']) ? (float)$d['highPrice'] : null,
        'low' => isset($d['lowPrice']) ? (float)$d['lowPrice'] : null,
        'volume' => (int)($d['total']['tradeVolume'] ?? 0),
        'bids' => $book($d['bids'] ?? []),
        'asks' => $book($d['asks'] ?? []),
        'time' => local_dt($updated)->format('Y-m-d H:i:s'),
    ];
}

function fugle_intraday_candles(string $symbol, int $tf): array
{
    $d = fugle_get('/intraday/candles/' . rawurlencode($symbol), ['timeframe' => $tf]);
    $out = [];
    foreach ($d['data'] ?? [] as $c) {
        $out[] = [
            'time' => strtotime($c['date']),
            'open' => (float)$c['open'], 'high' => (float)$c['high'],
            'low' => (float)$c['low'], 'close' => (float)$c['close'],
            'volume' => (int)($c['volume'] ?? 0),
        ];
    }
    usort($out, fn($a, $b) => $a['time'] <=> $b['time']);
    return $out;
}

/**
 * 富果歷史 60 分 K（給 4 小時 K 用）。分 K 歷史只提供近期資料，區間與欄位開工前請再核對官方文件。
 */
function fugle_hourly_history(string $symbol, string $from, string $to): array
{
    $d = fugle_get('/historical/candles/' . rawurlencode($symbol), [
        'from' => $from, 'to' => $to, 'timeframe' => 60, 'fields' => 'open,high,low,close,volume',
    ]);
    $out = [];
    foreach ($d['data'] ?? [] as $c) {
        $out[] = [
            'time' => strtotime($c['date']),
            'open' => (float)$c['open'], 'high' => (float)$c['high'],
            'low' => (float)$c['low'], 'close' => (float)$c['close'],
            'volume' => (int)($c['volume'] ?? 0),
        ];
    }
    return $out;
}

/** 富果歷史日 K（免費方案一次查詢區間以一年內為準，開工前請再核對官方文件）。 */
function fugle_daily(string $symbol, string $from, string $to): array
{
    $d = fugle_get('/historical/candles/' . rawurlencode($symbol), [
        'from' => $from, 'to' => $to, 'fields' => 'open,high,low,close,volume',
    ]);
    $out = [];
    foreach ($d['data'] ?? [] as $c) {
        $out[] = [
            'date' => substr($c['date'], 0, 10),
            'open' => (float)$c['open'], 'high' => (float)$c['high'],
            'low' => (float)$c['low'], 'close' => (float)$c['close'],
            'volume' => (int)($c['volume'] ?? 0),
        ];
    }
    return $out;
}

// ---------------------------------------------------------------- 證交所盤後日 K

const TWSE_STOCK_DAY = 'https://www.twse.com.tw/rwd/zh/afterTrading/STOCK_DAY';

/**
 * 日 K 來源：'twse'（證交所盤後，預設）、'fugle'（富果歷史 K 線）、'mock'。
 * 'auto'：模擬行情時日 K 也用模擬（價格才接得起來），否則用證交所。
 */
function daily_source(): string
{
    $src = config('daily_source') ?? 'auto';
    if ($src === 'auto') {
        return market_source() === 'mock' ? 'mock' : 'twse';
    }
    return in_array($src, ['twse', 'fugle', 'mock'], true) ? $src : 'twse';
}

/** 民國日期 "115/12/01" → "2026-12-01" */
function roc_to_iso(string $roc): ?string
{
    if (!preg_match('#^(\d{2,3})/(\d{1,2})/(\d{1,2})$#', trim($roc), $m)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', (int)$m[1] + 1911, (int)$m[2], (int)$m[3]);
}

/** 解析證交所 STOCK_DAY 回傳（一個月）。依欄位名稱取值，欄位順序變了也不怕。 */
function twse_parse_stock_day(array $d): array
{
    if (($d['stat'] ?? '') !== 'OK' || empty($d['data'])) {
        return [];
    }
    $idx = array_flip($d['fields'] ?? []);
    foreach (['日期', '成交股數', '開盤價', '最高價', '最低價', '收盤價'] as $f) {
        if (!isset($idx[$f])) {
            throw new UserError("證交所資料格式改了（找不到「{$f}」欄位）");
        }
    }
    $num = fn($v) => is_numeric($x = str_replace(',', '', (string)$v)) ? (float)$x : null;
    $out = [];
    foreach ($d['data'] as $row) {
        $date = roc_to_iso((string)$row[$idx['日期']]);
        $o = $num($row[$idx['開盤價']]);
        $c = $num($row[$idx['收盤價']]);
        if ($date === null || $o === null || $c === null) {
            continue; // 當天沒有成交（價格是 "--"）
        }
        $out[] = [
            'date' => $date,
            'open' => $o,
            'high' => $num($row[$idx['最高價']]) ?? max($o, $c),
            'low' => $num($row[$idx['最低價']]) ?? min($o, $c),
            'close' => $c,
            'volume' => intdiv((int)$num($row[$idx['成交股數']]), 1000), // 股 → 張
        ];
    }
    return $out;
}

/**
 * 證交所個股日成交資訊，一次一個月。證交所會擋太密集的請求，所以每個月之間停 0.6 秒，
 * 第一次最多抓 13 個月；之後只補最新月份。只有上市股票，上櫃（櫃買中心）期末版還沒做。
 * 依證交所規定，網站資料只供自己使用，不要轉提供給別人。
 */
function twse_daily(string $symbol, string $from, string $to): array
{
    $month = new DateTimeImmutable(substr($from, 0, 7) . '-01', tz());
    $end = new DateTimeImmutable(substr($to, 0, 7) . '-01', tz());
    $out = [];
    for ($i = 0; $month <= $end && $i < 13; $i++, $month = $month->modify('+1 month')) {
        if ($i > 0) {
            usleep(600000);
        }
        $url = TWSE_STOCK_DAY . '?' . http_build_query(['date' => $month->format('Ymd'), 'stockNo' => $symbol, 'response' => 'json']);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new UserError('連線證交所失敗：' . $err);
        }
        $d = json_decode($body, true);
        if ($code >= 400 || !is_array($d)) {
            throw new UserError("證交所回傳錯誤（HTTP {$code}），可能是請求太頻繁，請稍後再試");
        }
        foreach (twse_parse_stock_day($d) as $r) {
            if ($r['date'] >= $from && $r['date'] <= $to) {
                $out[] = $r;
            }
        }
    }
    if (!$out && $from < local_dt()->modify('-40 days')->format('Y-m-d')) {
        throw new UserError('證交所查無此股票的日 K（上櫃股票要用櫃買中心資料，目前還不支援）');
    }
    return $out;
}

// ---------------------------------------------------------------- 對外函式

/**
 * 最新報價與五檔。快取 $maxAge 秒內直接回（非交易時段放寬到 60 秒）；
 * 取到新價且在交易時段，就撮合這檔股票的所有掛單。
 */
function get_quote(string $symbol, int $maxAge = 2): array
{
    $open = is_trading_time();
    $ttl = $open ? $maxAge : max($maxAge, 60);
    if (($c = cache_get($symbol, $ttl)) !== null) {
        return $c;
    }
    try {
        $q = market_source() === 'fugle' ? fugle_quote($symbol) : mock_quote($symbol);
    } catch (RateLimited $e) {
        $stale = cache_get_any($symbol);
        if ($stale) {
            return $stale['payload'] + ['stale' => true];
        }
        throw $e;
    }
    cache_put($symbol, $q);
    if ($open && $q['last'] !== null) {
        match_open_orders($symbol, $q);
    }
    return $q;
}

/** candles.php 的入口：4 小時 K 另外處理，其他是當天分 K。 */
function get_candles(string $symbol, int $tf): array
{
    return $tf === TF_4H ? get_4h_candles($symbol) : get_intraday_candles($symbol, $tf);
}

/**
 * 4 小時 K：台股一天只交易 09:00–13:30（4.5 小時），以開盤 09:00 為起點每 4 小時切一根，
 * 所以每天兩根：09:00–13:00（4 小時）、13:00–13:30（收盤前 30 分鐘）。這跟 TradingView 對
 * 台股 240 分 K 的切法相同。資料來源是 60 分 K（09:00、10:00、11:00、12:00、13:00 各一根）。
 */
function aggregate_4h(array $bars60): array
{
    $out = [];
    foreach ($bars60 as $b) {
        $d = local_dt((int)$b['time']);
        $block = (int)$d->format('G') < 13 ? '09:00' : '13:00';
        $t = (new DateTimeImmutable($d->format('Y-m-d') . ' ' . $block, tz()))->getTimestamp();
        if (!isset($out[$t])) {
            $out[$t] = ['time' => $t] + array_intersect_key($b, array_flip(['open', 'high', 'low', 'close', 'volume']));
        } else {
            $out[$t]['high'] = max($out[$t]['high'], $b['high']);
            $out[$t]['low'] = min($out[$t]['low'], $b['low']);
            $out[$t]['close'] = $b['close'];
            $out[$t]['volume'] += $b['volume'];
        }
    }
    ksort($out);
    return array_values($out);
}

/** 週 K：由日 K 合成，一週（週一到週五）一根，時間標在該週第一個交易日。 */
function aggregate_weekly(array $daily): array
{
    $out = [];
    foreach ($daily as $b) {
        $week = (new DateTimeImmutable($b['time'], tz()))->format('o-W');
        if (!isset($out[$week])) {
            $out[$week] = $b;
        } else {
            $out[$week]['high'] = max($out[$week]['high'], $b['high']);
            $out[$week]['low'] = min($out[$week]['low'], $b['low']);
            $out[$week]['close'] = $b['close'];
            $out[$week]['volume'] += $b['volume'];
        }
    }
    return array_values($out);
}

function get_4h_candles(string $symbol): array
{
    $key = "c:$symbol:" . TF_4H;
    if (($c = cache_get($key, is_trading_time() ? 300 : 1800)) !== null) {
        return $c;
    }
    $from = local_dt()->modify('-' . H4_HISTORY_DAYS . ' days')->format('Y-m-d');
    $today = local_dt()->format('Y-m-d');
    try {
        if (market_source() === 'fugle') {
            // 歷史 60 分 K + 今天盤中 60 分 K，同一時間以盤中為準
            $bars = [];
            foreach (fugle_hourly_history($symbol, $from, $today) as $b) {
                $bars[$b['time']] = $b;
            }
            foreach (fugle_intraday_candles($symbol, 60) as $b) {
                $bars[$b['time']] = $b;
            }
            ksort($bars);
            $bars = array_values($bars);
        } else {
            $bars = mock_hourly_history($symbol, $from);
        }
    } catch (RateLimited $e) {
        $stale = cache_get_any($key);
        if ($stale) {
            return $stale['payload'];
        }
        throw $e;
    }
    $rows = aggregate_4h($bars);
    cache_put($key, $rows);
    return $rows;
}

function get_intraday_candles(string $symbol, int $tf): array
{
    $key = "c:$symbol:$tf";
    if (($c = cache_get($key, is_trading_time() ? 30 : 600)) !== null) {
        return $c;
    }
    try {
        $rows = market_source() === 'fugle' ? fugle_intraday_candles($symbol, $tf) : mock_intraday_candles($symbol, $tf);
    } catch (RateLimited $e) {
        $stale = cache_get_any($key);
        if ($stale) {
            return $stale['payload'];
        }
        throw $e;
    }
    cache_put($key, $rows);
    return $rows;
}

/** 日 K：先讀 daily_candles，超過 30 分鐘沒更新才去抓缺的部分並寫回。 */
function get_daily(string $symbol): array
{
    $pdo = db();
    $src = daily_source();
    $meta = cache_get_any("d:$symbol");
    if ($meta && ($meta['payload']['src'] ?? null) !== $src) {
        // 換了資料來源（例如模擬 → 證交所）：舊資料作廢，重新抓
        $pdo->prepare('DELETE FROM daily_candles WHERE symbol = ?')->execute([$symbol]);
        $meta = null;
    }
    if (!$meta || $meta['fetched_at'] < now_ts() - 1800) {
        $st = $pdo->prepare('SELECT MAX(date) FROM daily_candles WHERE symbol = ?');
        $st->execute([$symbol]);
        $latest = $st->fetchColumn() ?: null;
        $today = local_dt()->format('Y-m-d');
        $from = $latest ?? local_dt()->modify('-365 days')->format('Y-m-d');
        try {
            $rows = match ($src) {
                'twse' => twse_daily($symbol, $from, $today),
                'fugle' => fugle_daily($symbol, $from, $today),
                default => mock_daily($symbol, $from, $today),
            };
            tx(function (PDO $pdo) use ($symbol, $rows) {
                $ins = $pdo->prepare('INSERT OR REPLACE INTO daily_candles (symbol, date, open, high, low, close, volume) VALUES (?, ?, ?, ?, ?, ?, ?)');
                foreach ($rows as $r) {
                    $ins->execute([$symbol, $r['date'], $r['open'], $r['high'], $r['low'], $r['close'], $r['volume']]);
                }
            });
            cache_put("d:$symbol", ['src' => $src]);
        } catch (UserError $e) {
            if ($latest === null) {
                throw $e;
            }
            // 已有舊資料：抓不到就先用舊的
        }
    }
    $st = $pdo->prepare('SELECT date, open, high, low, close, volume FROM daily_candles WHERE symbol = ? ORDER BY date');
    $st->execute([$symbol]);
    return array_map(fn($r) => [
        'time' => $r['date'],
        'open' => (float)$r['open'], 'high' => (float)$r['high'],
        'low' => (float)$r['low'], 'close' => (float)$r['close'],
        'volume' => (int)$r['volume'],
    ], $st->fetchAll());
}

// ---------------------------------------------------------------- 價格工具

/** 台股升降單位。 */
function tick_size(float $p): float
{
    if ($p < 10) return 0.01;
    if ($p < 50) return 0.05;
    if ($p < 100) return 0.1;
    if ($p < 500) return 0.5;
    if ($p < 1000) return 1.0;
    return 5.0;
}

function round_tick(float $p): float
{
    $t = tick_size($p);
    return round(round($p / $t) * $t, 2);
}

function on_tick(float $p): bool
{
    return abs(round_tick($p) - $p) < 1e-6;
}

// ---------------------------------------------------------------- 模擬行情
// 以股票代號與日期當種子產生「可重現」的隨機走勢：同一時間重新整理看到的價格一樣，
// 歷史日 K 不會每次都變。今天的日 K 收盤會跟盤中走勢接在一起。

const MOCK_EPOCH = '2025-01-02';
const MOCK_STOCKS = [
    '2330' => ['台積電', 1000], '2317' => ['鴻海', 200], '2454' => ['聯發科', 1300],
    '2308' => ['台達電', 600], '2412' => ['中華電', 125], '2881' => ['富邦金', 90],
    '2882' => ['國泰金', 65], '2603' => ['長榮', 190], '0050' => ['元大台灣50', 190],
    '0056' => ['元大高股息', 36], '00878' => ['國泰永續高股息', 21],
];

function mock_u(string $k): float
{
    return (hexdec(substr(md5($k), 0, 8)) + 0.5) / 4294967296.0;
}

function mock_g(string $k): float
{
    return sqrt(-2 * log(mock_u($k . 'a'))) * cos(2 * M_PI * mock_u($k . 'b'));
}

function mock_info(string $sym): array
{
    if (isset(MOCK_STOCKS[$sym])) {
        return MOCK_STOCKS[$sym];
    }
    return ["模擬{$sym}", 15 + crc32($sym) % 600];
}

/** 從 MOCK_EPOCH 到 $upto 每個平日的收盤價（date => close）。 */
function mock_closes(string $sym, string $upto): array
{
    static $memo = [];
    if (isset($memo[$sym]) && array_key_last($memo[$sym]) >= $upto) {
        return $memo[$sym];
    }
    [, $base] = mock_info($sym);
    $out = [];
    $cum = 0.0;
    $d = new DateTimeImmutable(MOCK_EPOCH, tz());
    $end = new DateTimeImmutable($upto, tz());
    while ($d <= $end) {
        if ((int)$d->format('N') <= 5) {
            $ds = $d->format('Y-m-d');
            $cum = $cum * 0.99 + 0.016 * mock_g("$sym:d:$ds") + 0.0004;
            $out[$ds] = round_tick($base * exp($cum));
        }
        $d = $d->modify('+1 day');
    }
    return $memo[$sym] = $out;
}

/** 目前要顯示的交易日與分鐘（0~270，09:00 起算）。 */
function mock_session(): array
{
    $now = local_dt();
    $weekday = (int)$now->format('N') <= 5;
    $mins = intdiv($now->getTimestamp() - $now->setTime(9, 0)->getTimestamp(), 60);
    if ($weekday && ($mins >= 0 || config('force_market_open'))) {
        return ['date' => $now->format('Y-m-d'), 'minute' => max(0, min(270, $mins))];
    }
    $d = $now->modify('-1 day');
    while ((int)$d->format('N') > 5) {
        $d = $d->modify('-1 day');
    }
    return ['date' => $d->format('Y-m-d'), 'minute' => 270];
}

function mock_prev_close(string $sym, string $date): float
{
    $closes = mock_closes($sym, $date);
    $keys = array_keys($closes);
    $i = array_search($date, $keys, true);
    return $i > 0 ? $closes[$keys[$i - 1]] : $closes[$keys[0]];
}

/** 某交易日每分鐘價格 p[0..270]：從開盤以布朗橋走到當天收盤。 */
function mock_path(string $sym, string $date): array
{
    static $memo = [];
    if (isset($memo["$sym:$date"])) {
        return $memo["$sym:$date"];
    }
    $close = mock_closes($sym, $date)[$date];
    $open = mock_prev_close($sym, $date) * (1 + 0.004 * mock_g("$sym:o:$date"));
    $w = [0.0];
    for ($m = 1; $m <= 270; $m++) {
        $w[$m] = $w[$m - 1] + mock_g("$sym:$date:$m") / sqrt(270);
    }
    $p = [];
    for ($m = 0; $m <= 270; $m++) {
        $t = $m / 270;
        $bridge = $w[$m] - $t * $w[270];
        $p[$m] = exp(log($open) + $t * (log($close) - log($open)) + 0.02 * $bridge);
    }
    return $memo["$sym:$date"] = $p;
}

function mock_quote(string $sym): array
{
    [$name] = mock_info($sym);
    $s = mock_session();
    $path = mock_path($sym, $s['date']);
    $m = $s['minute'];
    $last = $path[$m];
    if (is_trading_time()) {
        $last *= 1 + 0.0015 * mock_g("$sym:j:" . intdiv(now_ts(), 2));
    }
    $last = round_tick($last);
    $seen = array_slice($path, 0, $m + 1);
    $seen[] = $last;
    $ref = mock_prev_close($sym, $s['date']);
    $t = tick_size($last);
    $bids = $asks = [];
    for ($i = 0; $i < 5; $i++) {
        $bids[] = ['price' => round($last - $i * $t, 2), 'size' => 1 + (int)(mock_u("$sym:b$i:" . intdiv(now_ts(), 2)) * 300)];
        $asks[] = ['price' => round($last + ($i + 1) * $t, 2), 'size' => 1 + (int)(mock_u("$sym:a$i:" . intdiv(now_ts(), 2)) * 300)];
    }
    $vol = 0;
    for ($k = 1; $k <= $m; $k++) {
        $vol += 10 + (int)(mock_u("$sym:v:{$s['date']}:$k") * 400);
    }
    return [
        'symbol' => $sym,
        'name' => $name,
        'last' => $last,
        'ref' => $ref,
        'change' => round($last - $ref, 2),
        'change_pct' => round(($last - $ref) / $ref * 100, 2),
        'open' => round_tick($path[0]),
        'high' => round_tick(max($seen)),
        'low' => round_tick(min($seen)),
        'volume' => $vol,
        'bids' => $bids,
        'asks' => $asks,
        'time' => $s['date'] . ' ' . (new DateTimeImmutable($s['date'] . ' 09:00', tz()))->modify("+$m minutes")->format('H:i:s'),
    ];
}

/** 從 $from 到目前交易日，每天的 60 分 K。 */
function mock_hourly_history(string $sym, string $from): array
{
    $s = mock_session();
    $out = [];
    foreach (array_keys(mock_closes($sym, $s['date'])) as $date) {
        if ($date >= $from) {
            array_push($out, ...mock_intraday_candles($sym, 60, $date, $date === $s['date'] ? $s['minute'] : 270));
        }
    }
    return $out;
}

/** 某交易日（預設：目前交易日到目前分鐘）的分 K。 */
function mock_intraday_candles(string $sym, int $tf, ?string $date = null, ?int $minutes = null): array
{
    $s = mock_session();
    if ($date !== null) {
        $s = ['date' => $date, 'minute' => $minutes ?? 270];
    }
    $path = mock_path($sym, $s['date']);
    $start = (new DateTimeImmutable($s['date'] . ' 09:00', tz()))->getTimestamp();
    $out = [];
    for ($k = 1; $k <= $s['minute']; $k++) {
        $o = $path[$k - 1];
        $c = $path[$k];
        $hi = max($o, $c) * (1 + abs(0.0008 * mock_g("$sym:h:{$s['date']}:$k")));
        $lo = min($o, $c) * (1 - abs(0.0008 * mock_g("$sym:l:{$s['date']}:$k")));
        $vol = 10 + (int)(mock_u("$sym:v:{$s['date']}:$k") * 400);
        $slot = intdiv($k - 1, $tf);
        if (!isset($out[$slot])) {
            $out[$slot] = ['time' => $start + $slot * $tf * 60, 'open' => $o, 'high' => $hi, 'low' => $lo, 'close' => $c, 'volume' => $vol];
        } else {
            $out[$slot]['high'] = max($out[$slot]['high'], $hi);
            $out[$slot]['low'] = min($out[$slot]['low'], $lo);
            $out[$slot]['close'] = $c;
            $out[$slot]['volume'] += $vol;
        }
    }
    foreach ($out as &$c) {
        foreach (['open', 'high', 'low', 'close'] as $f) {
            $c[$f] = round_tick($c[$f]);
        }
    }
    return array_values($out);
}

function mock_daily(string $sym, string $from, string $to): array
{
    $s = mock_session();
    $upto = min($to, $s['date']);
    $out = [];
    $prev = null;
    foreach (mock_closes($sym, $upto) as $date => $close) {
        if ($date < $from) {
            $prev = $close;
            continue;
        }
        if ($date === $s['date']) {
            // 進行中的交易日：用盤中走勢到目前分鐘
            $path = array_slice(mock_path($sym, $date), 0, $s['minute'] + 1);
            $out[] = [
                'date' => $date, 'open' => round_tick($path[0]), 'high' => round_tick(max($path)),
                'low' => round_tick(min($path)), 'close' => round_tick(end($path)),
                'volume' => 10 * (1 + $s['minute']) * 20,
            ];
            break;
        }
        $o = round_tick(($prev ?? $close) * (1 + 0.004 * mock_g("$sym:o:$date")));
        $out[] = [
            'date' => $date,
            'open' => $o,
            'high' => round_tick(max($o, $close) * (1 + abs(0.006 * mock_g("$sym:dh:$date")))),
            'low' => round_tick(min($o, $close) * (1 - abs(0.006 * mock_g("$sym:dl:$date")))),
            'close' => $close,
            'volume' => 20000 + (int)(mock_u("$sym:dv:$date") * 40000),
        ];
        $prev = $close;
    }
    return $out;
}
