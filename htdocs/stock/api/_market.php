<?php
// 行情共用函式庫：worker.php 與 API 都用這支。
//   時間與交易時段、升降單位與漲跌停、每人快取（quote_cache、candles）、
//   需求登記（worker_requests）、富果呼叫計數（api_calls）、富果 REST、證交所、模擬行情、K 線合成。
// 原則：API 只讀快取；只有 worker 會去呼叫富果與證交所。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const FUGLE_BASE = 'https://api.fugle.tw/marketdata/v1.0/stock';
const TWSE_STOCK_DAY = 'https://www.twse.com.tw/rwd/zh/afterTrading/STOCK_DAY';
const TWSE_STOCK_DAY_ALL = 'https://openapi.twse.com.tw/v1/exchangeReport/STOCK_DAY_ALL';

// K 線刻度：1、5、15 分（當天）、60 分與 240 = 4 小時（近 30 天）、D 日、W 週
const TIMEFRAMES = ['1', '5', '15', '60', '240', 'D', 'W'];
const STORED_TIMEFRAMES = ['1', '5', '15', '60', 'D'];
const H4_HISTORY_DAYS = 30;
const REQUEST_TTL = 120;       // 畫面上的需求 2 分鐘沒更新就不再抓
const STALE_AFTER = 120;       // 報價超過 2 分鐘標「資料延遲」

class RateLimited extends UserError
{
}

// ================================================================ 時間

function tz(): DateTimeZone
{
    return new DateTimeZone(config('timezone'));
}

/** 現在（unix 秒）。測試時可設 $GLOBALS['MARKET_NOW']。 */
function now_ts(): int
{
    return $GLOBALS['MARKET_NOW'] ?? time();
}

function local_dt(?int $ts = null): DateTimeImmutable
{
    return (new DateTimeImmutable('@' . ($ts ?? now_ts())))->setTimezone(tz());
}

function is_weekday(DateTimeImmutable $d): bool
{
    return (int)$d->format('N') <= 5;
}

/**
 * 休市日（儀表板 tech 1.0.2）：證交所開休市表（app_state twse_holidays）∪ config holidays ∪ 當天判定休市（closed_today）。
 * 回傳 date => ['reason' => twse_schedule|config|no_trade_data|no_twse_data|admin, 'name' => 名稱或 null]。
 * 同一個請求／worker 30 秒內共用一次讀取。
 */
function market_holidays(): array
{
    static $cache = null, $at = 0;
    if ($cache !== null && now_ts() - $at < 30 && !isset($GLOBALS['MARKET_HOLIDAYS_RELOAD'])) {
        return $cache;
    }
    unset($GLOBALS['MARKET_HOLIDAYS_RELOAD']);
    $out = [];
    try {
        $tw = state_get('twse_holidays');
        foreach ((array)json_decode($tw['value'] ?? '{}', true) as $date => $name) {
            $out[(string)$date] = ['reason' => 'twse_schedule', 'name' => $name !== '' ? (string)$name : null];
        }
        foreach ((array)config('holidays') as $date) {
            $out[(string)$date] ??= ['reason' => 'config', 'name' => null];
        }
        $ct = state_get('closed_today');
        if ($ct !== null) {
            $v = json_decode($ct['value'], true);
            if (is_array($v) && isset($v['date'])) {
                $out[(string)$v['date']] ??= ['reason' => (string)($v['reason'] ?? 'admin'), 'name' => null];
            }
        }
    } catch (Throwable $e) {
        // 資料庫還沒建好（安裝前）：只用 config
        foreach ((array)config('holidays') as $date) {
            $out[(string)$date] = ['reason' => 'config', 'name' => null];
        }
    }
    $at = now_ts();
    return $cache = $out;
}

/** 改了休市資料（匯入開休市表、按「今天休市」）後，讓同一個程序馬上讀到新的 */
function market_holidays_reload(): void
{
    $GLOBALS['MARKET_HOLIDAYS_RELOAD'] = true;
}

/** 交易日：平日且不是休市日（官方開休市表、config holidays、當天判定休市） */
function is_trading_day(DateTimeImmutable $d): bool
{
    return is_weekday($d) && !isset(market_holidays()[$d->format('Y-m-d')]);
}

/** 休市原因：weekend 或 market_holidays() 的 reason；交易日回 null */
function holiday_info(DateTimeImmutable $d): ?array
{
    if (!is_weekday($d)) {
        return ['reason' => 'weekend', 'name' => null];
    }
    return market_holidays()[$d->format('Y-m-d')] ?? null;
}

/** 時段（tech 1.0.1）：pre 盤前 00:00–09:00、open 盤中 09:00–13:30、closed 收盤後、holiday 休市；force_market_open 一律 open */
function market_session(?int $ts = null): string
{
    if (config('force_market_open')) {
        return 'open';
    }
    $d = local_dt($ts);
    if (!is_trading_day($d)) {
        return 'holiday';
    }
    $hm = (int)$d->format('Hi');
    return $hm < 900 ? 'pre' : ($hm < 1330 ? 'open' : 'closed');
}

/** 明天起第一個交易日 YYYY-MM-DD */
function next_trading_day(?int $ts = null): string
{
    $d = local_dt($ts)->setTime(12, 0);
    for ($i = 0; $i < 40; $i++) {
        $d = $d->modify('+1 day');
        if (is_trading_day($d)) {
            break;
        }
    }
    return $d->format('Y-m-d');
}

/** 證交所開休市表（openapi holidaySchedule）→ date => 名稱。「…交易日」的列是交易日；週末略過 */
function twse_parse_holidays(array $rows): array
{
    $out = [];
    foreach ($rows as $r) {
        $date = roc_to_iso((string)($r['Date'] ?? ''));
        $name = trim((string)($r['Name'] ?? ''));
        if ($date === null || str_contains($name, '交易日')) {
            continue;
        }
        if (!is_weekday(new DateTimeImmutable($date . ' 12:00', tz()))) {
            continue;
        }
        $out[$date] = $name;
    }
    return $out;
}

/** 開休市表合併進 app_state twse_holidays（只加不刪：端點每年底換成下一年，舊年份靠之前存的） */
function store_twse_holidays(array $map): int
{
    $old = (array)json_decode(state_get('twse_holidays')['value'] ?? '{}', true);
    $merged = $map + $old;
    ksort($merged);
    state_set('twse_holidays', json_encode($merged, JSON_UNESCAPED_UNICODE));
    state_set('twse_holidays_at', local_dt()->format('Y-m-d H:i:s'));
    market_holidays_reload();
    return count($map);
}

/** 交易日 $from–$to（HHMM）之間。國定休市日要寫在 config 的 holidays。 */
function in_session(int $from, int $to, ?int $ts = null): bool
{
    if (config('force_market_open')) {
        return true;
    }
    $d = local_dt($ts);
    $hm = (int)$d->format('Hi');
    return is_trading_day($d) && $hm >= $from && $hm < $to;
}

/** 盤中 09:00–13:30：撮合、輪詢 */
function is_trading_time(?int $ts = null): bool
{
    return in_session(900, 1330, $ts);
}

/** 收單 08:30–13:30 */
function is_order_window(?int $ts = null): bool
{
    return in_session(830, 1330, $ts);
}

/** 某天 HH:MM 的 unix 秒 */
function day_ts(string $date, string $hm = '00:00'): int
{
    return (new DateTimeImmutable("$date $hm", tz()))->getTimestamp();
}

// ================================================================ 價格

/**
 * 台股升降單位。股票：<10 0.01、<50 0.05、<100 0.1、<500 0.5、<1000 1、≥1000 5。
 * ETF（審查 S1）：<50 0.01、≥50 0.05。傳入代號才能判斷 ETF。
 */
function tick_size(float $p, ?string $symbol = null): float
{
    if ($symbol !== null && is_etf($symbol)) {
        return $p < 50 ? 0.01 : 0.05;
    }
    if ($p < 10) return 0.01;
    if ($p < 50) return 0.05;
    if ($p < 100) return 0.1;
    if ($p < 500) return 0.5;
    if ($p < 1000) return 1.0;
    return 5.0;
}

/** 價格的小數位數（跟升降單位走，圖表與畫面顯示用；審查 D2） */
function price_decimals(float $p, ?string $symbol = null): int
{
    $t = tick_size($p, $symbol);
    return $t >= 1 ? 0 : ($t >= 0.1 ? 1 : 2);
}

function round_tick(float $p, ?string $symbol = null): float
{
    $t = tick_size($p, $symbol);
    return round(round($p / $t) * $t, 2);
}

function on_tick(float $p, ?string $symbol = null): bool
{
    return abs(round_tick($p, $symbol) - $p) < 1e-6;
}

/** 漲停價：前收 × 1.1，往下取到升降單位（跨級距時用較低級距再取一次） */
function limit_up(float $prevClose, ?string $symbol = null): float
{
    $p = $prevClose * 1.1;
    $t = tick_size($p, $symbol);
    $v = round(floor($p / $t + 1e-9) * $t, 2);
    if (on_tick($v, $symbol)) {
        return $v;
    }
    $t2 = tick_size($v, $symbol);
    return round(floor($v / $t2 + 1e-9) * $t2, 2);
}

/** 跌停價：前收 × 0.9，往上取到升降單位 */
function limit_down(float $prevClose, ?string $symbol = null): float
{
    $p = $prevClose * 0.9;
    $t = tick_size($p, $symbol);
    return round(ceil($p / $t - 1e-9) * $t, 2);
}

/** ETF：證交稅 0.1%。台股 ETF 代號以 00 開頭；symbols.type 有標就以它為準。 */
function is_etf(string $symbol): bool
{
    $st = db()->prepare('SELECT type FROM symbols WHERE symbol = ?');
    $st->execute([$symbol]);
    $type = $st->fetchColumn();
    return $type ? $type === 'ETF' : str_starts_with($symbol, '00');
}

function symbol_name(string $symbol): ?string
{
    $st = db()->prepare('SELECT name FROM symbols WHERE symbol = ?');
    $st->execute([$symbol]);
    return $st->fetchColumn() ?: null;
}

// ================================================================ app_state

function state_get(string $key): ?array
{
    $st = db()->prepare('SELECT value, updated_at FROM app_state WHERE `key` = ?');
    $st->execute([$key]);
    $r = $st->fetch();
    return $r ? ['value' => $r['value'], 'at' => (int)$r['updated_at']] : null;
}

function state_set(string $key, string $value): void
{
    db()->prepare('REPLACE INTO app_state (`key`, value, updated_at) VALUES (?, ?, ?)')
        ->execute([$key, $value, now_ts()]);
}

/** 刪掉一筆狀態（例如資料庫忙碌時清掉「做過了」的記號，下一輪重做） */
function state_clear(string $key): void
{
    db()->prepare('DELETE FROM app_state WHERE `key` = ?')->execute([$key]);
}

/** worker 最近 60 秒內有心跳（審查 T3：15 秒太敏感，worker 抓證交所日 K 時會停幾秒） */
function worker_alive(): bool
{
    $s = state_get('worker_heartbeat');
    return $s !== null && $s['at'] >= now_ts() - 60;
}

/** 給前端顯示的狀態 */
function market_status(int $uid): array
{
    return [
        'market_open' => is_trading_time(),
        'order_window' => is_order_window(),
        'worker_alive' => worker_alive(),
        'source' => user_source($uid),
        'key_error' => (($e = state_get("keyerr:$uid")) && $e['at'] > now_ts() - 600) ? $e['value'] : null,
        'now' => local_dt()->format('Y-m-d H:i:s'),
    ];
}

// ================================================================ 使用者行情來源

/** 'fugle'（有金鑰）或 'mock'（沒金鑰且允許模擬）或 null（都不行） */
function user_source(int $uid): ?string
{
    $st = db()->prepare('SELECT fugle_key_enc FROM users WHERE id = ?');
    $st->execute([$uid]);
    $enc = $st->fetchColumn();
    if ($enc) {
        return 'fugle';
    }
    return config('allow_mock') ? 'mock' : null;
}

/** 日 K 存在哪個 user_id：證交所資料共用（0），模擬行情各自存 */
function daily_owner(int $uid): int
{
    $src = config('daily_source');
    if ($src === 'twse') return 0;
    if ($src === 'mock') return $uid;
    return user_source($uid) === 'fugle' ? 0 : $uid;
}

// ================================================================ 需求登記

/** 瀏覽器要了什麼資料。kind = focus / quote / candles */
function request_data(int $uid, string $kind, string $symbol, string $tf = ''): void
{
    db()->prepare('REPLACE INTO worker_requests (user_id, kind, symbol, timeframe, requested_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $kind, $symbol, $tf, now_ts()]);
}

function active_requests(int $uid): array
{
    $st = db()->prepare('SELECT kind, symbol, timeframe, requested_at FROM worker_requests WHERE user_id = ? AND requested_at >= ? ORDER BY requested_at DESC');
    $st->execute([$uid, now_ts() - REQUEST_TTL]);
    return $st->fetchAll();
}

// ================================================================ 板塊代表股（審查 S2；儀表板 v4：上限 7 個板塊）

const SECTOR_MAX = 7;            // 每人最多追蹤幾個板塊
const SECTOR_PER_MAX = 10;       // 每板塊最多幾檔代表股
const SECTOR_TOTAL_CAP = 50;     // 代表股總數上限（富果額度：一輪秒數和 5 板塊 × 10 檔差不多）
const SECTOR_SEARCH_MAX_LEN = 20; // h-search 搜尋字上限（正規化後 mb_strlen）
const SECTOR_SEARCH_LIMIT = 12;   // h-search 非空搜尋最多回幾筆
const EOD_TOP_DEFAULT = 30;       // 盤後每板塊前幾檔（追蹤板塊）
const EOD_TOP_ALL_DEFAULT = 10;   // 盤後每板塊前幾檔（sectors=all）

/** 每板塊代表股檔數 = min(10, ⌊50 ÷ 板塊數⌋)：1～5 個 10、6 個 8、7 個 7 */
function sector_per_sector(int $sectorCount): int
{
    return $sectorCount <= 0 ? SECTOR_PER_MAX : min(SECTOR_PER_MAX, intdiv(SECTOR_TOTAL_CAP, $sectorCount));
}

/**
 * 使用者追蹤的板塊（user_sectors，最多 SECTOR_MAX 個）各取 sector_per_sector(板塊數) 檔代表股：
 * daily_value 最近一天成交值前幾名（同值依代號）；沒有資料就用 symbols 該產業依代號排序的前幾檔。
 * 回傳 [['code' => 產業代碼, 'symbols' => [代號...]], ...]，依使用者設定的順序（不用代碼當鍵，數字字串鍵會被 PHP 轉成整數）。
 */
function sector_representatives(int $uid, ?int $perSector = null): array
{
    $pdo = db();
    $st = $pdo->prepare('SELECT industry_code FROM user_sectors WHERE user_id = ? ORDER BY sort LIMIT ' . SECTOR_MAX);
    $st->execute([$uid]);
    $codes = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!$codes) {
        return [];
    }
    $perSector ??= sector_per_sector(count($codes));
    $latest = $pdo->query('SELECT MAX(date) FROM daily_value')->fetchColumn() ?: null;
    $byValue = $pdo->prepare('SELECT d.symbol FROM daily_value d JOIN symbols s ON s.symbol = d.symbol
                              WHERE d.date = ? AND s.industry_code = ? ORDER BY d.trade_value DESC, d.symbol LIMIT ?');
    $byCode = $pdo->prepare('SELECT symbol FROM symbols WHERE industry_code = ? ORDER BY symbol LIMIT ?');
    $out = [];
    foreach ($codes as $code) {
        $list = [];
        if ($latest !== null) {
            $byValue->execute([$latest, $code, $perSector]);
            $list = $byValue->fetchAll(PDO::FETCH_COLUMN);
        }
        if (!$list) {
            $byCode->execute([$code, $perSector]);
            $list = $byCode->fetchAll(PDO::FETCH_COLUMN);
        }
        $out[] = ['code' => (string)$code, 'symbols' => array_map('strval', $list)];
    }
    return $out;
}

// ================================================================ 富果呼叫計數（每人每分鐘）

function rate_used(int $uid): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM api_calls WHERE user_id = ? AND ts > ?');
    $st->execute([$uid, now_ts() - 60]);
    return (int)$st->fetchColumn();
}

/** 記一次呼叫；滿了或被富果暫停就丟 RateLimited */
function rate_take(int $uid): void
{
    tx(function (PDO $pdo) use ($uid) {
        $pause = state_get("pause:$uid");
        if ($pause && (int)$pause['value'] > now_ts()) {
            throw new RateLimited('富果暫停中（收到 429），下一分鐘再試');
        }
        $pdo->prepare('DELETE FROM api_calls WHERE user_id = ? AND ts <= ?')->execute([$uid, now_ts() - 120]);
        if (rate_used($uid) >= (int)config('fugle_rate_limit')) {
            throw new RateLimited('富果每分鐘呼叫次數已達上限');
        }
        $pdo->prepare('INSERT INTO api_calls (user_id, ts) VALUES (?, ?)')->execute([$uid, now_ts()]);
    });
}

// ================================================================ 快取：報價

/** 寫入報價快取。$q 是正規化後的報價（見 fugle_quote）；只覆寫有給的欄位。 */
function write_quote(int $uid, string $symbol, array $q, string $source): void
{
    $cols = ['price', 'change', 'change_pct', 'open', 'high', 'low', 'prev_close', 'volume', 'bids', 'asks', 'trade_date'];
    $old = read_quote_row($uid, $symbol) ?? [];
    $row = [];
    foreach ($cols as $c) {
        $v = array_key_exists($c, $q) ? $q[$c] : ($old[$c] ?? null);
        $row[$c] = in_array($c, ['bids', 'asks'], true) && is_array($v) ? json_encode($v) : $v;
    }
    // 有新價格與前收就重算漲跌
    if ($row['price'] !== null && $row['prev_close']) {
        $row['change'] = round((float)$row['price'] - (float)$row['prev_close'], 2);
        $row['change_pct'] = round($row['change'] / (float)$row['prev_close'] * 100, 2);
    }
    db()->prepare('REPLACE INTO quote_cache (user_id, symbol, price, `change`, change_pct, open, high, low, prev_close, volume, bids, asks, source, trade_date, fetched_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$uid, $symbol, $row['price'], $row['change'], $row['change_pct'], $row['open'], $row['high'], $row['low'],
            $row['prev_close'], $row['volume'], $row['bids'], $row['asks'], $source, $row['trade_date'], now_ts()]);
    if (!empty($q['name'])) {
        db()->prepare("INSERT INTO symbols (symbol, name, market, updated_at) VALUES (?, ?, 'TSE', ?) ON DUPLICATE KEY UPDATE symbol = symbol")
            ->execute([$symbol, $q['name'], now_local()]);
    }
}

/** 報價是不是今天的（休市日或開盤前會是前一交易日的）；force_market_open 測試時一律算今天 */
function quote_is_today(?string $tradeDate): bool
{
    if (config('force_market_open')) {
        return true;
    }
    return $tradeDate !== null && $tradeDate === local_dt()->format('Y-m-d');
}

function read_quote_row(int $uid, string $symbol): ?array
{
    $st = db()->prepare('SELECT * FROM quote_cache WHERE user_id = ? AND symbol = ?');
    $st->execute([$uid, $symbol]);
    return $st->fetch() ?: null;
}

/** 給 API 與撮合用的報價（bids/asks 已解碼，附名稱、漲跌停、是否延遲） */
function read_quote(int $uid, string $symbol): ?array
{
    $r = read_quote_row($uid, $symbol);
    if (!$r) {
        return null;
    }
    $prev = $r['prev_close'] !== null ? (float)$r['prev_close'] : null;
    $age = now_ts() - (int)$r['fetched_at'];
    return [
        'symbol' => $symbol,
        'name' => symbol_name($symbol) ?? $symbol,
        'price' => $r['price'] !== null ? (float)$r['price'] : null,
        'change' => $r['change'] !== null ? (float)$r['change'] : null,
        'change_pct' => $r['change_pct'] !== null ? (float)$r['change_pct'] : null,
        'open' => $r['open'] !== null ? (float)$r['open'] : null,
        'high' => $r['high'] !== null ? (float)$r['high'] : null,
        'low' => $r['low'] !== null ? (float)$r['low'] : null,
        'prev_close' => $prev,
        'limit_up' => $prev ? limit_up($prev, $symbol) : null,
        'limit_down' => $prev ? limit_down($prev, $symbol) : null,
        'tick' => $r['price'] !== null ? tick_size((float)$r['price'], $symbol) : null,
        'decimals' => price_decimals((float)($r['price'] ?? $prev ?? 0), $symbol),
        'volume' => $r['volume'] !== null ? (int)$r['volume'] : null,
        'bids' => json_decode($r['bids'] ?? '[]', true) ?: [],
        'asks' => json_decode($r['asks'] ?? '[]', true) ?: [],
        'source' => $r['source'],
        'trade_date' => $r['trade_date'] ?? null,
        'is_today' => quote_is_today($r['trade_date'] ?? null),
        'fetched_at' => (int)$r['fetched_at'],
        'updated' => local_dt((int)$r['fetched_at'])->format('H:i:s'),
        'stale' => $age > STALE_AFTER,
        // 單位：量與五檔 size 是「張」（富果的單位）；委託、成交、持倉一律是「股」
        'units' => ['volume' => '張', 'book_size' => '張'],
    ];
}

// ================================================================ 快取：K 線

/** bars: [{time(秒), open, high, low, close, volume}] */
function write_candles(int $uid, string $symbol, string $tf, array $bars): void
{
    if (!$bars) {
        return;
    }
    tx(function (PDO $pdo) use ($uid, $symbol, $tf, $bars) {
        $ins = $pdo->prepare('REPLACE INTO candles (user_id, symbol, timeframe, ts, open, high, low, close, volume) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($bars as $b) {
            $ins->execute([$uid, $symbol, $tf, (int)$b['time'], $b['open'], $b['high'], $b['low'], $b['close'], (int)($b['volume'] ?? 0)]);
        }
    });
}

function stored_candles(int $uid, string $symbol, string $tf, int $fromTs = 0): array
{
    $st = db()->prepare('SELECT ts AS time, open, high, low, close, volume FROM candles WHERE user_id = ? AND symbol = ? AND timeframe = ? AND ts >= ? ORDER BY ts');
    $st->execute([$uid, $symbol, $tf, $fromTs]);
    return array_map(fn($r) => [
        'time' => (int)$r['time'], 'open' => (float)$r['open'], 'high' => (float)$r['high'],
        'low' => (float)$r['low'], 'close' => (float)$r['close'], 'volume' => (int)$r['volume'],
    ], $st->fetchAll());
}

function latest_candle_ts(int $uid, string $symbol, string $tf): ?int
{
    $st = db()->prepare('SELECT MAX(ts) FROM candles WHERE user_id = ? AND symbol = ? AND timeframe = ?');
    $st->execute([$uid, $symbol, $tf]);
    $v = $st->fetchColumn();
    return $v === null || $v === false ? null : (int)$v;
}

/**
 * 給圖表用的 K 線：1／5／15 分只回最近一個交易日；60 分與 4H 回近 30 天（4H 由 60 分 K 合成）；週 K 由日 K 合成。
 * 回傳 KLineChart 格式：timestamp 毫秒。
 */
function read_candles(int $uid, string $symbol, string $tf): array
{
    if (in_array($tf, ['1', '5', '15'], true)) {
        $last = latest_candle_ts($uid, $symbol, $tf);
        $bars = $last === null ? [] : stored_candles($uid, $symbol, $tf, day_ts(local_dt($last)->format('Y-m-d')));
    } elseif ($tf === '60' || $tf === '240') {
        // 60 分 K 的歷史本來就為 4H 存了近 30 天，60 分也一起回，不要只回當天的 5 根
        $from = day_ts(local_dt()->modify('-' . H4_HISTORY_DAYS . ' days')->format('Y-m-d'));
        $h60 = stored_candles($uid, $symbol, '60', $from);
        $bars = $tf === '60' ? $h60 : aggregate_4h($h60);
    } else {
        // 日 K 先給最近 400 根、週 K 用最近 1500 根日 K 組；更早的往左拖時再分頁載入（_history.php）
        $limit = $tf === 'W' ? 1500 : 400;
        $st = db()->prepare("SELECT ts AS time, open, high, low, close, volume FROM candles WHERE user_id = ? AND symbol = ? AND timeframe = 'D' ORDER BY ts DESC LIMIT ?");
        $st->execute([daily_owner($uid), $symbol, $limit]);
        $daily = array_reverse(array_map(fn($r) => [
            'time' => (int)$r['time'], 'open' => (float)$r['open'], 'high' => (float)$r['high'],
            'low' => (float)$r['low'], 'close' => (float)$r['close'], 'volume' => (int)$r['volume'],
        ], $st->fetchAll()));
        $bars = $daily;
        if ($tf === 'W') {
            $bars = aggregate_weekly($daily);
            if (count($daily) === $limit && $bars) {
                array_shift($bars); // 最舊那週可能不完整
            }
        }
    }
    return array_map(fn($b) => ['timestamp' => $b['time'] * 1000] + array_diff_key($b, ['time' => 0]), $bars);
}

// ================================================================ K 線合成

/** 1 分 K → N 分 K，以每天 09:00 為起點 */
function aggregate_minutes(array $bars1, int $minutes): array
{
    if ($minutes === 1) {
        return $bars1;
    }
    $out = [];
    foreach ($bars1 as $b) {
        $open = day_ts(local_dt($b['time'])->format('Y-m-d'), '09:00');
        $slot = $open + intdiv($b['time'] - $open, $minutes * 60) * $minutes * 60;
        $out[$slot] = merge_bar($out[$slot] ?? null, $b, $slot);
    }
    return array_values($out);
}

/**
 * 4 小時 K：台股一天只交易 09:00–13:30（4.5 小時），以 09:00 為起點每 4 小時切一根，
 * 所以每天兩根：09:00–13:00、13:00–13:30。跟 TradingView 台股 240 分 K 的切法相同。
 */
function aggregate_4h(array $bars60): array
{
    $out = [];
    foreach ($bars60 as $b) {
        $d = local_dt((int)$b['time']);
        $t = day_ts($d->format('Y-m-d'), (int)$d->format('G') < 13 ? '09:00' : '13:00');
        $out[$t] = merge_bar($out[$t] ?? null, $b, $t);
    }
    ksort($out);
    return array_values($out);
}

/** 週 K：一週一根（ISO 週），時間標在該週第一個交易日 */
function aggregate_weekly(array $daily): array
{
    $out = [];
    foreach ($daily as $b) {
        $week = local_dt((int)$b['time'])->format('o-W');
        $out[$week] = merge_bar($out[$week] ?? null, $b, isset($out[$week]) ? $out[$week]['time'] : (int)$b['time']);
    }
    return array_values($out);
}

function merge_bar(?array $acc, array $b, int $time): array
{
    if ($acc === null) {
        return ['time' => $time, 'open' => $b['open'], 'high' => $b['high'], 'low' => $b['low'], 'close' => $b['close'], 'volume' => $b['volume'] ?? 0];
    }
    $acc['high'] = max($acc['high'], $b['high']);
    $acc['low'] = min($acc['low'], $b['low']);
    $acc['close'] = $b['close'];
    $acc['volume'] += $b['volume'] ?? 0;
    return $acc;
}

// ================================================================ 富果 REST（只有 worker 呼叫）

/**
 * CA 憑證檔：config 的 ca_file；沒填而且在 Windows、php.ini 也沒設 curl.cainfo 時，
 * 自動找 XAMPP 附的 apache\bin\curl-ca-bundle.crt（不關掉憑證驗證）。
 */
function ca_file(): ?string
{
    static $found = false;
    if ($found !== false) {
        return $found;
    }
    $found = null;
    if ((string)config('ca_file') !== '') {
        return $found = (string)config('ca_file');
    }
    if (PHP_OS_FAMILY !== 'Windows' || (string)ini_get('curl.cainfo') !== '') {
        return $found;
    }
    $bin = dirname(PHP_BINARY);   // Apache 模組：C:\xampp\apache\bin；命令列：C:\xampp\php
    foreach ([$bin . '/curl-ca-bundle.crt', $bin . '/../apache/bin/curl-ca-bundle.crt', $bin . '/extras/ssl/cacert.pem', dirname(__DIR__, 3) . '/apache/bin/curl-ca-bundle.crt'] as $f) {
        if (is_file($f)) {
            return $found = realpath($f) ?: $f;
        }
    }
    return $found;
}

function http_get_json(string $url, array $headers = [], int $timeout = 8): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => $timeout,
    ]);
    if ($ca = ca_file()) {
        curl_setopt($ch, CURLOPT_CAINFO, $ca); // Windows（審查 S3）
    }
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        // Windows 出現 SSL 憑證錯誤：在 php.ini 設 curl.cainfo，不要關掉驗證
        throw new UserError("連線失敗：$err");
    }
    return [$code, json_decode($body, true)];
}

function fugle_get(int $uid, string $key, string $path, array $query = []): array
{
    rate_take($uid);
    [$code, $data] = http_get_json((config('fugle_base') ?: FUGLE_BASE) . $path . ($query ? '?' . http_build_query($query) : ''), ['X-API-KEY: ' . $key]);
    if ($code === 429) {
        // 暫停到下一分鐘
        state_set("pause:$uid", (string)((intdiv(now_ts(), 60) + 1) * 60));
        throw new RateLimited('富果回報呼叫過於頻繁（429），暫停到下一分鐘');
    }
    if ($code === 401 || $code === 403) {
        throw new UserError('富果金鑰無效或沒有這個資料的權限');
    }
    if ($code === 404) {
        throw new UserError('查無此股票代號');
    }
    if ($code >= 400 || !is_array($data)) {
        throw new UserError("富果回傳錯誤（HTTP {$code}）");
    }
    return $data;
}

function book_rows(?array $rows): array
{
    return array_map(fn($r) => ['price' => (float)$r['price'], 'size' => (int)($r['size'] ?? 0)], $rows ?? []);
}

/** 正規化報價：price、prev_close、open、high、low、volume（張）、bids、asks、name */
function fugle_quote(int $uid, string $key, string $symbol): array
{
    $d = fugle_get($uid, $key, '/intraday/quote/' . rawurlencode($symbol));
    // 審查 S7：除權息日的參考價不等於昨收，漲跌停要以參考價算
    $prev = $d['referencePrice'] ?? $d['previousClose'] ?? null;
    $price = $d['lastPrice'] ?? $d['closePrice'] ?? null;
    return [
        'name' => $d['name'] ?? null,
        'price' => $price !== null ? (float)$price : null,
        'prev_close' => $prev !== null ? (float)$prev : null,
        'open' => isset($d['openPrice']) ? (float)$d['openPrice'] : null,
        'high' => isset($d['highPrice']) ? (float)$d['highPrice'] : null,
        'low' => isset($d['lowPrice']) ? (float)$d['lowPrice'] : null,
        'volume' => (int)($d['total']['tradeVolume'] ?? 0),
        'bids' => book_rows($d['bids'] ?? []),
        'asks' => book_rows($d['asks'] ?? []),
        'trade_date' => isset($d['date']) ? substr((string)$d['date'], 0, 10) : null,
    ];
}

function parse_fugle_candles(array $d): array
{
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

/** 當天 1 分 K（5、15、60 分由它合成，一檔一分鐘只花一次呼叫） */
function fugle_intraday_1m(int $uid, string $key, string $symbol): array
{
    return parse_fugle_candles(fugle_get($uid, $key, '/intraday/candles/' . rawurlencode($symbol), ['timeframe' => 1]));
}

/** 歷史 60 分 K（4H 用）。可查天數待實測。 */
function fugle_hourly_history(int $uid, string $key, string $symbol, string $from, string $to): array
{
    return parse_fugle_candles(fugle_get($uid, $key, '/historical/candles/' . rawurlencode($symbol), [
        'from' => $from, 'to' => $to, 'timeframe' => 60, 'fields' => 'open,high,low,close,volume',
    ]));
}

/** 某產業的股票清單：/intraday/tickers?type=EQUITY&industry=代碼（參數待實測） */
function fugle_tickers(int $uid, string $key, string $industry): array
{
    $d = fugle_get($uid, $key, '/intraday/tickers', ['type' => 'EQUITY', 'industry' => $industry]);
    return array_map(fn($r) => ['symbol' => $r['symbol'], 'name' => $r['name'] ?? $r['symbol']], $d['data'] ?? []);
}

// ================================================================ 證交所（公開資料，不算富果次數）

/** 民國日期 "115/12/01" 或 "1151201" → "2026-12-01" */
function roc_to_iso(string $roc): ?string
{
    $roc = trim($roc);
    if (preg_match('#^(\d{2,3})/(\d{1,2})/(\d{1,2})$#', $roc, $m) || preg_match('#^(\d{3})(\d{2})(\d{2})$#', $roc, $m)) {
        return sprintf('%04d-%02d-%02d', (int)$m[1] + 1911, (int)$m[2], (int)$m[3]);
    }
    return null;
}

function num_or_null($v): ?float
{
    $x = str_replace(',', '', trim((string)$v));
    return is_numeric($x) ? (float)$x : null;
}

/** 證交所 STOCK_DAY（一個月）→ [{date, open, high, low, close, volume(張)}]。依欄位名稱取值。 */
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
    $out = [];
    foreach ($d['data'] as $row) {
        $date = roc_to_iso((string)$row[$idx['日期']]);
        $o = num_or_null($row[$idx['開盤價']]);
        $c = num_or_null($row[$idx['收盤價']]);
        if ($date === null || $o === null || $c === null) {
            continue; // 沒有成交（"--"）
        }
        $out[] = [
            'date' => $date, 'open' => $o,
            'high' => num_or_null($row[$idx['最高價']]) ?? max($o, $c),
            'low' => num_or_null($row[$idx['最低價']]) ?? min($o, $c),
            'close' => $c,
            'volume' => intdiv((int)num_or_null($row[$idx['成交股數']]), 1000),
        ];
    }
    return $out;
}

/** 證交所個股日 K，一次一個月，月與月之間停 0.6 秒（證交所會擋太密集的請求）。只有上市股票。 */
/** 證交所網站限制請求頻率（約每 5 秒 3 次，超過會暫時封鎖 IP）：每次請求至少間隔這麼多秒（跨請求共用，記在 app_state） */
const TWSE_GAP = 1.8;

function twse_throttle(): void
{
    $last = (float)(state_get('twse_last_req')['value'] ?? 0);
    $gap = (float)(config('twse_gap') ?? TWSE_GAP);
    $wait = $last + $gap - microtime(true);
    if ($wait > 0) {
        usleep((int)round(min($wait, $gap) * 1000000));
    }
    state_set('twse_last_req', sprintf('%.3f', microtime(true)));
}

/**
 * 證交所個股日成交資訊（一次一個月）。一個月失敗時：前面已經抓到的月份照樣回傳（不整批丟掉）；
 * 第一個月就失敗才丟 UserError。
 */
function twse_daily(string $symbol, string $from, string $to): array
{
    $month = new DateTimeImmutable(substr($from, 0, 7) . '-01', tz());
    $end = new DateTimeImmutable(substr($to, 0, 7) . '-01', tz());
    $out = [];
    // 新的月份先抓：中途被擋時，留下的是最近的資料（畫面最需要的）
    $months = [];
    for ($i = 0; $month <= $end && $i < 13; $i++, $month = $month->modify('+1 month')) {
        $months[] = $month;
    }
    foreach (array_reverse($months) as $i => $mo) {
        twse_throttle();
        $url = (config('twse_stock_day_url') ?? TWSE_STOCK_DAY) . '?' . http_build_query(['date' => $mo->format('Ymd'), 'stockNo' => $symbol, 'response' => 'json']);
        try {
            [$code, $d] = http_get_json($url, [], 10);
            if ($code >= 400 || !is_array($d)) {
                throw new UserError("證交所回傳錯誤（HTTP {$code}），可能是請求太頻繁");
            }
        } catch (UserError $e) {
            if ($i === 0) {
                throw $e;
            }
            error_log("[stock] 證交所日 K {$symbol} 只抓到 {$i} 個月：" . $e->getMessage());
            break;
        }
        foreach (twse_parse_stock_day($d) as $r) {
            if ($r['date'] >= $from && $r['date'] <= $to) {
                $out[] = $r;
            }
        }
    }
    usort($out, fn($a, $b) => strcmp($a['date'], $b['date']));
    return $out;
}

/**
 * 證交所 OpenAPI STOCK_DAY_ALL：最近一個交易日全部上市股票。
 * 回傳 [{date, symbol, name, open, high, low, close, volume(張), trade_value, change}]。欄位名稱待實測。
 */
function twse_parse_stock_day_all(array $rows, string $fallbackDate): array
{
    $out = [];
    foreach ($rows as $r) {
        $close = num_or_null($r['ClosingPrice'] ?? null);
        if (!isset($r['Code']) || $close === null) {
            continue;
        }
        $date = isset($r['Date']) ? (roc_to_iso((string)$r['Date']) ?? $fallbackDate) : $fallbackDate;
        $open = num_or_null($r['OpeningPrice'] ?? null) ?? $close;
        $out[] = [
            'date' => $date,
            'symbol' => (string)$r['Code'],
            'name' => (string)($r['Name'] ?? $r['Code']),
            'open' => $open,
            'high' => num_or_null($r['HighestPrice'] ?? null) ?? max($open, $close),
            'low' => num_or_null($r['LowestPrice'] ?? null) ?? min($open, $close),
            'close' => $close,
            'volume' => intdiv((int)num_or_null($r['TradeVolume'] ?? 0), 1000),
            'trade_value' => (int)num_or_null($r['TradeValue'] ?? 0),
            'change' => num_or_null(str_replace(['+', 'X'], '', (string)($r['Change'] ?? ''))),
            'ex_mark' => str_starts_with(strtoupper(trim((string)($r['Change'] ?? ''))), 'X') ? 1 : 0, // 除權息
        ];
    }
    return $out;
}

/**
 * STOCK_DAY_ALL 解析後寫進資料庫：daily_value（收盤、成交值、漲跌）、symbols 名稱、已追蹤股票的日 K。
 * worker 每天抓一次，免安裝版打包時也用這個（seed.php twse）。回傳收盤日期（沒有資料回 null）。
 */
function store_stock_day_all(array $parsed): ?string
{
    if (!$parsed) {
        return null;
    }
    tx(function (PDO $pdo) use ($parsed) {
        $dv = $pdo->prepare('REPLACE INTO daily_value (date, symbol, trade_value, close, `change`, ex_mark) VALUES (?, ?, ?, ?, ?, ?)');
        $sym = $pdo->prepare("INSERT INTO symbols (symbol, name, market, type, updated_at) VALUES (?, ?, 'TSE', ?, ?)
                              ON DUPLICATE KEY UPDATE name = VALUES(name), updated_at = VALUES(updated_at)");
        $tracked = array_flip($pdo->query("SELECT DISTINCT symbol FROM candles WHERE user_id = 0 AND timeframe = 'D'")->fetchAll(PDO::FETCH_COLUMN));
        $c = $pdo->prepare("REPLACE INTO candles (user_id, symbol, timeframe, ts, open, high, low, close, volume) VALUES (0, ?, 'D', ?, ?, ?, ?, ?, ?)");
        foreach ($parsed as $r) {
            $dv->execute([$r['date'], $r['symbol'], $r['trade_value'], $r['close'], $r['change'], $r['ex_mark'] ?? 0]);
            $sym->execute([$r['symbol'], $r['name'], str_starts_with($r['symbol'], '00') ? 'ETF' : 'EQUITY', now_local()]);
            if (isset($tracked[$r['symbol']])) {
                $c->execute([$r['symbol'], day_ts($r['date']), $r['open'], $r['high'], $r['low'], $r['close'], $r['volume']]);
            }
        }
    });
    return max(array_column($parsed, 'date'));
}

const TWSE_COMPANIES_URL = 'https://openapi.twse.com.tw/v1/opendata/t187ap03_L'; // 上市公司基本資料（產業別）

/** 上市公司基本資料 → symbol => 產業代碼（只留 sectors 表有的代碼；91 存託憑證等略過） */
function twse_parse_industries(array $rows): array
{
    $valid = array_flip(db()->query('SELECT code FROM sectors')->fetchAll(PDO::FETCH_COLUMN));
    $out = [];
    foreach ($rows as $r) {
        $sym = trim((string)($r['公司代號'] ?? ''));
        $code = trim((string)($r['產業別'] ?? ''));
        if ($sym !== '' && isset($valid[$code])) {
            $out[$sym] = $code;
        }
    }
    return $out;
}

/** 補 symbols.industry_code（熱力圖、代表股要用；沒有富果金鑰時 /intraday/tickers 不會跑）。回傳更新筆數 */
function store_industries(array $map): int
{
    return tx(function (PDO $pdo) use ($map) {
        // 只在真的改變時更新，並寫 updated_at（sectors.php 的 eod_count 快取看 MAX(updated_at) 決定要不要重算）
        $up = $pdo->prepare('UPDATE symbols SET industry_code = ?, updated_at = ? WHERE symbol = ? AND industry_code <> ?');
        $n = 0;
        $now = now_local();
        foreach ($map as $sym => $code) {
            $up->execute([$code, $now, (string)$sym, $code]);
            $n += $up->rowCount();
        }
        return $n;
    });
}

/** 日 K 的 time：當天 00:00 台北時間 */
function daily_rows_to_bars(array $rows): array
{
    return array_map(fn($r) => ['time' => day_ts($r['date'])] + array_intersect_key($r, array_flip(['open', 'high', 'low', 'close', 'volume'])), $rows);
}

// ================================================================ 模擬行情
// 以股票代號與日期當種子產生「可重現」的走勢：同一時間看到的價格一樣，歷史不會變。

const MOCK_EPOCH = '2018-01-02'; // 模擬日 K 起點；分 K 歷史另以 2023-05-23 為下限（同富果）
const MOCK_STOCKS = [
    '2330' => ['台積電', 1000], '2317' => ['鴻海', 200], '2454' => ['聯發科', 1300],
    '2308' => ['台達電', 600], '2412' => ['中華電', 125], '2881' => ['富邦金', 90],
    '2882' => ['國泰金', 65], '2603' => ['長榮', 190], '2002' => ['中鋼', 22],
    '0050' => ['元大台灣50', 190], '0056' => ['元大高股息', 36], '00878' => ['國泰永續高股息', 21],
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
    [$name, $base] = MOCK_STOCKS[$sym] ?? ["模擬{$sym}", 15 + crc32($sym) % 600];
    return [symbol_name($sym) ?? $name, $base]; // 名稱優先用 symbols 表（證交所的名稱）
}

/** MOCK_EPOCH 到 $upto 每個平日的收盤價（date => close） */
function mock_closes(string $sym, string $upto): array
{
    static $memo = [];
    if (isset($memo[$sym]) && array_key_last($memo[$sym]) >= $upto) {
        return array_filter($memo[$sym], fn($d) => $d <= $upto, ARRAY_FILTER_USE_KEY);
    }
    // 有證交所收盤（daily_value，例如免安裝版打包時放進去的）：模擬走勢在那幾天對上真的收盤，
    // 之後的模擬價從真的價位接著走；前一天的收盤用漲跌價差回推（模擬的漲跌幅也和證交所一致）
    $real = mock_real_closes($sym);
    $end = max($upto, (string)(array_key_last($real) ?? $upto));
    [, $base] = mock_info($sym);
    $raw = [];
    $cum = 0.0;
    $d = new DateTimeImmutable(MOCK_EPOCH, tz());
    $last = new DateTimeImmutable($end, tz());
    while ($d <= $last) {
        if (is_weekday($d)) {
            $ds = $d->format('Y-m-d');
            $cum = $cum * 0.99 + 0.016 * mock_g("$sym:d:$ds") + 0.0004;
            $raw[$ds] = $base * exp($cum);
        }
        $d = $d->modify('+1 day');
    }
    $anchor = null;
    foreach (array_reverse($real, true) as $ds => $c) {
        if (isset($raw[$ds])) {
            $anchor = $ds;
            break;
        }
    }
    $k = $anchor !== null ? $real[$anchor] / $raw[$anchor] : 1.0;
    $out = [];
    foreach ($raw as $ds => $v) {
        $out[$ds] = $real[$ds] ?? round_tick($v * $k, $sym);
    }
    $memo[$sym] = $out;
    return array_filter($out, fn($d) => $d <= $upto, ARRAY_FILTER_USE_KEY);
}

/** 證交所收盤（date => close），加上用漲跌價差回推的前一天收盤；沒有就是空陣列 */
function mock_real_closes(string $sym): array
{
    try {
        $st = db()->prepare('SELECT date, close, `change` FROM daily_value WHERE symbol = ? AND close IS NOT NULL ORDER BY date');
        $st->execute([$sym]);
        $rows = $st->fetchAll();
    } catch (PDOException $e) {
        error_log('[stock] mock_real_closes：' . $e->getMessage());   // 不要默默吞掉：模擬價會不再對齊真實收盤
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $close = (float)$r['close'];
        if ($r['change'] !== null) {
            $prev = (new DateTimeImmutable($r['date'], tz()))->modify('-1 day');
            while (!is_weekday($prev)) {
                $prev = $prev->modify('-1 day');
            }
            $out[$prev->format('Y-m-d')] ??= round($close - (float)$r['change'], 2);
        }
        $out[$r['date']] = $close;
    }
    ksort($out);
    return $out;
}

/** 目前的交易日與分鐘（0～270，09:00 起算） */
function mock_session(): array
{
    $now = local_dt();
    $mins = intdiv($now->getTimestamp() - $now->setTime(9, 0)->getTimestamp(), 60);
    if (is_trading_day($now) && ($mins >= 0 || config('force_market_open'))) {
        return ['date' => $now->format('Y-m-d'), 'minute' => max(0, min(270, $mins))];
    }
    $d = $now->modify('-1 day');
    while (!is_trading_day($d)) {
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

/** 某交易日每分鐘價格 p[0..270]：從開盤以布朗橋走到當天收盤 */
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
        $p[$m] = exp(log($open) + $t * (log($close) - log($open)) + 0.02 * ($w[$m] - $t * $w[270]));
    }
    return $memo["$sym:$date"] = $p;
}

function mock_quote(string $sym): array
{
    $s = mock_session();
    $path = mock_path($sym, $s['date']);
    $m = $s['minute'];
    $last = $path[$m];
    if (is_trading_time()) {
        $last *= 1 + 0.0015 * mock_g("$sym:j:" . intdiv(now_ts(), 3));
    }
    $last = round_tick($last, $sym);
    $seen = array_slice($path, 0, $m + 1);
    $seen[] = $last;
    $t = tick_size($last, $sym);
    $bids = $asks = [];
    $bucket = intdiv(now_ts(), 3);
    for ($i = 0; $i < 5; $i++) {
        $bids[] = ['price' => round($last - $i * $t, 2), 'size' => 1 + (int)(mock_u("$sym:b$i:$bucket") * 300)];
        $asks[] = ['price' => round($last + ($i + 1) * $t, 2), 'size' => 1 + (int)(mock_u("$sym:a$i:$bucket") * 300)];
    }
    $vol = 0;
    for ($k = 1; $k <= $m; $k++) {
        $vol += 10 + (int)(mock_u("$sym:v:{$s['date']}:$k") * 400);
    }
    return [
        'name' => symbol_name($sym) ?? mock_info($sym)[0],
        'price' => $last,
        'prev_close' => mock_prev_close($sym, $s['date']),
        'open' => round_tick($path[0], $sym),
        'high' => round_tick(max($seen), $sym),
        'low' => round_tick(min($seen), $sym),
        'volume' => $vol,
        'bids' => $bids,
        'asks' => $asks,
        'trade_date' => $s['date'],
    ];
}

/** 某交易日（預設目前交易日到目前分鐘）的 1 分 K */
function mock_intraday_1m(string $sym, ?string $date = null, ?int $minutes = null): array
{
    $s = $date === null ? mock_session() : ['date' => $date, 'minute' => $minutes ?? 270];
    $path = mock_path($sym, $s['date']);
    $start = day_ts($s['date'], '09:00');
    $out = [];
    for ($k = 1; $k <= $s['minute']; $k++) {
        $o = $path[$k - 1];
        $c = $path[$k];
        $out[] = [
            'time' => $start + ($k - 1) * 60,
            'open' => round_tick($o, $sym),
            'high' => round_tick(max($o, $c) * (1 + abs(0.0008 * mock_g("$sym:h:{$s['date']}:$k"))), $sym),
            'low' => round_tick(min($o, $c) * (1 - abs(0.0008 * mock_g("$sym:l:{$s['date']}:$k"))), $sym),
            'close' => round_tick($c, $sym),
            'volume' => 10 + (int)(mock_u("$sym:v:{$s['date']}:$k") * 400),
        ];
    }
    return $out;
}

/** $from 到目前交易日，每天的 60 分 K（4H 用） */
function mock_hourly_history(string $sym, string $from): array
{
    $s = mock_session();
    $out = [];
    foreach (array_keys(mock_closes($sym, $s['date'])) as $date) {
        if ($date >= $from) {
            array_push($out, ...aggregate_minutes(mock_intraday_1m($sym, $date, $date === $s['date'] ? $s['minute'] : 270), 60));
        }
    }
    return $out;
}

/** 模擬日 K（date 列），今天那根跟盤中走勢接起來 */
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
            $path = array_slice(mock_path($sym, $date), 0, $s['minute'] + 1);
            $out[] = ['date' => $date, 'open' => round_tick($path[0], $sym), 'high' => round_tick(max($path), $sym),
                'low' => round_tick(min($path), $sym), 'close' => round_tick(end($path), $sym), 'volume' => 200 * (1 + $s['minute'])];
            break;
        }
        $o = round_tick(($prev ?? $close) * (1 + 0.004 * mock_g("$sym:o:$date")), $sym);
        $out[] = [
            'date' => $date, 'open' => $o,
            'high' => round_tick(max($o, $close) * (1 + abs(0.006 * mock_g("$sym:dh:$date"))), $sym),
            'low' => round_tick(min($o, $close) * (1 - abs(0.006 * mock_g("$sym:dl:$date"))), $sym),
            'close' => $close,
            'volume' => 20000 + (int)(mock_u("$sym:dv:$date") * 40000),
        ];
        $prev = $close;
    }
    return $out;
}
