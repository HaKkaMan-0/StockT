<?php
// 儀表板與板塊熱力圖（docs/dashboard/tech-spec.md v5.2）：heatmap.php、status.php、sectors.php、symbols.php、equity.php 共用。
// 全部只讀本機資料庫（quote_cache 只讀自己的），不呼叫富果、證交所，也不登記報價需求（request_data）。
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_market.php';
require_once __DIR__ . '/_trade.php';

const RATE_PLAN_LIMIT = 60;     // 富果免費方案每分鐘
const SYMBOL_SEARCH_LIMIT = 6;  // d-shortcut 下拉最多幾筆

// ================================================================ 狀態（d-status、h-status）

/** 行情引擎：worker（常駐心跳 60 秒內）／inline（網頁順便跑）／down */
function engine_state(): string
{
    $s = state_get('worker_heartbeat');
    if ($s === null || $s['at'] < now_ts() - 60) {
        return 'down';
    }
    return $s['value'] === 'inline' ? 'inline' : 'worker';
}

/** 該使用者最新一筆報價時間（台北 YYYY-MM-DD HH:MM:SS）；沒有 null */
function last_quote_at(int $uid): ?string
{
    $st = db()->prepare('SELECT MAX(fetched_at) FROM quote_cache WHERE user_id = ?');
    $st->execute([$uid]);
    $t = $st->fetchColumn();
    return $t ? local_dt((int)$t)->format('Y-m-d H:i:s') : null;
}

/** heatmap 的 status 物件（tech 2.6.3） */
function market_status_full(int $uid): array
{
    $d = local_dt();
    $session = market_session();
    $hol = $session === 'holiday' ? holiday_info($d) : null;
    return [
        'session' => $session,
        'holiday_reason' => $hol['reason'] ?? null,
        'holiday_name' => $hol['name'] ?? null,
        'next_trading_day' => next_trading_day(),
    ] + market_status($uid) + [
        'engine' => engine_state(),
        'last_quote_at' => last_quote_at($uid),
    ];
}

/** 實測一輪（tech 2.1.4）：今天量到的才用 → [秒, 量到的時間] */
function sector_round(int $uid): array
{
    $s = state_get("sector_round:$uid");
    $v = $s ? json_decode($s['value'], true) : null;
    if (!is_array($v) || ($v['date'] ?? '') !== local_dt()->format('Y-m-d')) {
        return [null, null];
    }
    return [(int)$v['s'], local_dt($s['at'])->format('Y-m-d H:i:s')];
}

function stale_after_for(?int $round): int
{
    return $round === null ? STALE_AFTER : max(STALE_AFTER, 2 * $round);
}

function eod_latest_date(): ?string
{
    return db()->query('SELECT MAX(date) FROM daily_value')->fetchColumn() ?: null;
}

/** 追蹤板塊（設定頁的順序）：[[code, name], ...] */
function tracked_sectors(int $uid): array
{
    $st = db()->prepare('SELECT u.industry_code AS code, s.name FROM user_sectors u JOIN sectors s ON s.code = u.industry_code
                         WHERE u.user_id = ? ORDER BY u.sort LIMIT ' . SECTOR_MAX);
    $st->execute([$uid]);
    return array_map(fn($r) => [(string)$r['code'], (string)$r['name']], $st->fetchAll());
}

function status_payload(int $uid): array
{
    [$round, $roundAt] = sector_round($uid);
    $hb = state_get('worker_heartbeat');
    $live = heatmap_live($uid, null, 'prev_value', false);
    return market_status_full($uid) + [
        'heartbeat_age' => $hb ? now_ts() - $hb['at'] : null,
        'rate_used' => rate_used($uid),
        'rate_limit' => (int)config('fugle_rate_limit'),
        'rate_plan_limit' => RATE_PLAN_LIMIT,
        'eod_date' => eod_latest_date(),
        'round_seconds' => $round,
        'round_measured_at' => $roundAt,
        'sector_coverage' => $live['coverage'],
        'holidays_updated_at' => state_get('twse_holidays_at')['value'] ?? null,
    ];
}

// ================================================================ 色階與方塊

/** 漲跌幅（四捨五入 2 位）→ level（tech 2.4.2）；漲停跌停優先 */
function heat_level(?float $pct, ?string $limit): string
{
    if ($pct === null) {
        return 'na';
    }
    if ($limit === 'up') return 'ul';
    if ($limit === 'down') return 'dl';
    $x = round($pct, 2);
    if ($x == 0.0) return 'flat';
    // 漲：0<x<1 u1、1≤x<3 u2、3≤x<5 u3、5≤x<7 u4、x≥7 u5；跌：−1<x<0 d1、−3<x≤−1 d2 …（以絕對值看，邊界一樣）
    $a = abs($x);
    $k = $a < 1 ? 1 : ($a < 3 ? 2 : ($a < 5 ? 3 : ($a < 7 ? 4 : 5)));
    return ($x < 0 ? 'd' : 'u') . $k;
}

/** 價格等於漲停／跌停價 → up／down；其他 none（沒有漲跌幅限制的新股不會誤判） */
function limit_state(?float $price, ?float $up, ?float $down): string
{
    if ($price === null) return 'none';
    if ($up !== null && abs($price - $up) < 1e-6) return 'up';
    if ($down !== null && abs($price - $down) < 1e-6) return 'down';
    return 'none';
}

/** 板塊統計（tech 2.3）：等權平均（ok、stale）、漲跌平家數 */
function sector_stats(array $tiles): array
{
    $sum = 0.0;
    $n = 0;
    $up = $down = $flat = $nodata = $stale = 0;
    foreach ($tiles as $t) {
        if ($t['no_data']) {
            $nodata++;
            continue;
        }
        $x = round((float)$t['change_pct'], 2);
        $sum += $x;
        $n++;
        if ($x > 0) $up++; elseif ($x < 0) $down++; else $flat++;
        if ($t['stale']) $stale++;
    }
    return ['avg_pct' => $n ? round($sum / $n, 2) : null, 'up' => $up, 'down' => $down, 'flat' => $flat,
            'nodata' => $nodata, 'stale' => $stale, 'count' => count($tiles)];
}

/**
 * 面積（tech 2.4.4）：個股 w = √成交值（equal = 1）；沒有成交值 = 同板塊中位數；太小拉到 0.15 × 平均。
 * 板塊 share = Σw ÷ 全部，下限 min(12%, 50% ÷ 板塊數)，低於下限的拉上來、其餘按比例縮。
 * $sectors 的每個元素要有 tiles（可含 others）。回傳加上 size、size_sum、share。
 */
function heatmap_sizes(array $sectors, string $rule): array
{
    foreach ($sectors as &$sec) {
        $ws = [];
        foreach ($sec['tiles'] as $i => $t) {
            $ws[$i] = $rule === 'equal' ? 1.0 : ($t['trade_value'] !== null ? sqrt(max(0.0, (float)$t['trade_value'])) : null);
        }
        $known = array_values(array_filter($ws, fn($w) => $w !== null));
        sort($known);
        $median = $known ? $known[intdiv(count($known), 2)] : 1.0;
        foreach ($ws as $i => $w) {
            $ws[$i] = $w ?? $median;
        }
        $avg = $ws ? array_sum($ws) / count($ws) : 0;
        $sum = 0.0;
        foreach ($sec['tiles'] as $i => &$t) {
            $t['size'] = (int)round(max($ws[$i], 0.15 * $avg));
            if ($t['size'] < 1) $t['size'] = 1;
            $sum += $t['size'];
        }
        unset($t);
        if (!empty($sec['others'])) {
            $o = $rule === 'equal' ? 1.0 : sqrt((float)$sec['others']['trade_value_sum']);
            $sec['others']['size'] = (int)max(1, round(max($o, 0.15 * $avg)));
            $sum += $sec['others']['size'];
        }
        $sec['size_sum'] = (int)round($sum);
    }
    unset($sec);
    $n = count($sectors);
    $total = array_sum(array_column($sectors, 'size_sum'));
    $floor = $n ? min(0.12, 0.5 / $n) : 0.12;
    $share = [];
    foreach ($sectors as $i => $sec) {
        $share[$i] = $total > 0 ? $sec['size_sum'] / $total : ($n ? 1 / $n : 0);
    }
    for ($iter = 0; $iter < $n + 1; $iter++) {
        $low = array_filter($share, fn($x) => $x < $floor - 1e-12);
        if (!$low) break;
        $fixed = [];
        foreach ($share as $i => $x) {
            if ($x <= $floor + 1e-12) $fixed[$i] = true;
        }
        $rest = 1 - $floor * count($fixed);
        $restSum = array_sum(array_diff_key($share, $fixed));
        foreach ($share as $i => $x) {
            $share[$i] = isset($fixed[$i]) ? $floor : ($restSum > 0 ? $x / $restSum * $rest : 0);
        }
    }
    foreach ($sectors as $i => &$sec) {
        $sec['share'] = round($share[$i], 4);
    }
    unset($sec);
    return [$sectors, round($floor, 4)];
}

/** daily_value 某天：symbol => row（close、change、trade_value、ex_mark） */
function daily_rows(string $date, array $symbols): array
{
    if (!$symbols) {
        return [];
    }
    $out = [];
    foreach (array_chunk(array_values($symbols), 400) as $chunk) {
        $st = db()->prepare('SELECT symbol, close, change, trade_value, ex_mark FROM daily_value WHERE date = ? AND symbol IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')');
        $st->execute(array_merge([$date], $chunk));
        foreach ($st->fetchAll() as $r) {
            $out[$r['symbol']] = $r;
        }
    }
    return $out;
}

// ================================================================ 盤中（代表股）

/**
 * 盤中方塊（tech 2.6.3）：追蹤板塊的代表股 × 自己的 quote_cache。
 * $codes = null 全部追蹤板塊；否則只留這些代碼。回傳 sectors[]、coverage、size_basis_date、close_basis 等。
 */
function heatmap_live(int $uid, ?array $codes, string $sizeRule, bool $withSizes = true): array
{
    $session = market_session();
    $now = now_ts();
    $today = local_dt()->format('Y-m-d');
    [$round] = sector_round($uid);
    $staleAfter = stale_after_for($round);
    $names = array_column(tracked_sectors($uid), 1, 0);
    $reps = sector_representatives($uid);
    $basis = eod_latest_date();
    $allSyms = [];
    foreach ($reps as $r) {
        foreach ($r['symbols'] as $s) $allSyms[] = $s;
    }
    $prev = $basis ? daily_rows($basis, $allSyms) : [];
    $nameOf = symbol_names($allSyms);
    $sectors = [];
    $cov = ['total' => 0, 'fresh' => 0, 'stale' => 0, 'nodata' => 0, 'oldest_age' => null, 'newest_age' => null, 'stale_after' => $staleAfter];
    $closeOk = true;
    $cut = day_ts($today, '13:31');
    foreach ($reps as $r) {
        $tiles = [];
        foreach ($r['symbols'] as $sym) {
            $q = read_quote($uid, $sym);
            $dv = $prev[$sym] ?? null;
            $isToday = $q !== null && $q['is_today'];
            $price = $q['price'] ?? null;
            $prevClose = null;
            $prevSrc = null;
            if ($isToday && $q['prev_close'] !== null) {
                $prevClose = (float)$q['prev_close'];
                $prevSrc = 'quote';
            } elseif ($dv !== null && $dv['close'] !== null) {
                $prevClose = (float)$dv['close'];
                $prevSrc = 'twse_close';
            }
            $reason = null;
            if (in_array($session, ['pre', 'holiday'], true)) $reason = 'no_session';
            elseif ($q === null || $price === null) $reason = 'no_quote';
            elseif (!$isToday) $reason = 'not_yet';
            elseif ($prevClose === null || $prevClose <= 0) $reason = 'bad_ref';
            $lu = $prevClose ? limit_up($prevClose, $sym) : null;
            $ld = $prevClose ? limit_down($prevClose, $sym) : null;
            $age = $q ? $now - (int)$q['fetched_at'] : null;
            $noData = $reason !== null;
            $change = $noData ? null : round($price - $prevClose, 2);
            $pct = $noData ? null : round(($price - $prevClose) / $prevClose * 100, 2);
            $limit = $noData ? 'none' : limit_state($price, $lu, $ld);
            // 收盤後（13:30 起）代表股不再輪詢：不疊延遲（和「收盤」說明句不打架）
            $stale = !$noData && $session === 'open' && $age !== null && $age > $staleAfter;
            $tiles[] = [
                'symbol' => $sym, 'name' => $nameOf[$sym] ?? $sym,
                'price' => $noData ? null : $price, 'change' => $change, 'change_pct' => $pct,
                'prev_close' => $prevClose, 'prev_close_source' => $prevSrc,
                'limit_up' => $lu, 'limit_down' => $ld, 'limit' => $limit,
                'level' => $noData ? 'na' : heat_level($pct, $limit),
                'state' => $noData ? 'nodata' : ($stale ? 'stale' : 'ok'),
                'stale' => $stale, 'no_data' => $noData, 'no_data_reason' => $reason,
                'trade_value' => $dv !== null ? (int)$dv['trade_value'] : null, 'trade_value_date' => $dv !== null ? $basis : null,
                'size' => null,
                'open' => $noData ? null : $q['open'], 'high' => $noData ? null : $q['high'], 'low' => $noData ? null : $q['low'],
                'volume' => $noData ? null : $q['volume'],
                'fetched_at' => $q ? (int)$q['fetched_at'] : null,
                'updated_at' => $q ? local_dt((int)$q['fetched_at'])->format('Y-m-d H:i:s') : null,
                'age' => $age,
            ];
            // 涵蓋率：全部追蹤板塊的代表股
            $cov['total']++;
            if ($noData) {
                $cov['nodata']++;
            } else {
                $stale ? $cov['stale']++ : $cov['fresh']++;
                $cov['oldest_age'] = max($cov['oldest_age'] ?? 0, $age);
                $cov['newest_age'] = $cov['newest_age'] === null ? $age : min($cov['newest_age'], $age);
            }
            if (!$q || (int)$q['fetched_at'] < $cut) {
                $closeOk = false;
            }
        }
        if ($codes !== null && !in_array($r['code'], $codes, true)) {
            continue;
        }
        usort($tiles, fn($a, $b) => tile_order($a, $b));
        $sectors[] = sector_block($r['code'], $names[$r['code']] ?? $r['code'], $tiles, $basis, null);
    }
    $floor = null;
    if ($withSizes) {
        [$sectors, $floor] = heatmap_sizes($sectors, $sizeRule);
    }
    $closed = $session === 'closed';
    return [
        'sectors' => $sectors, 'coverage' => $cov, 'size_basis_date' => $basis, 'sector_floor' => $floor,
        'stale_after' => $staleAfter, 'closed' => $closed,
        'close_basis' => $closed ? ($closeOk && $cov['total'] > 0 ? 'fugle_close' : 'last_poll') : null,
    ];
}

/** 依成交值大到小（null 最後），同值依代號 */
function tile_order(array $a, array $b): int
{
    $va = $a['trade_value'];
    $vb = $b['trade_value'];
    if ($va === null && $vb !== null) return 1;
    if ($vb === null && $va !== null) return -1;
    if ($va !== $vb) return $vb <=> $va;
    return strcmp($a['symbol'], $b['symbol']);
}

function sector_block(string $code, string $name, array $tiles, ?string $tvDate, ?array $others, ?array $allTiles = null): array
{
    $stats = sector_stats($allTiles ?? $tiles);
    $tvSum = array_sum(array_map(fn($t) => (int)($t['trade_value'] ?? 0), $allTiles ?? $tiles));
    return ['code' => $code, 'name' => $name] + $stats + [
        'trade_value_sum' => $tvSum, 'trade_value_date' => $tvDate,
        'size_sum' => null, 'share' => null, 'others' => $others, 'tiles' => $tiles,
    ];
}

/** symbol => 名稱 */
function symbol_names(array $symbols): array
{
    if (!$symbols) return [];
    $out = [];
    foreach (array_chunk(array_values(array_unique($symbols)), 400) as $chunk) {
        $st = db()->prepare('SELECT symbol, name FROM symbols WHERE symbol IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')');
        $st->execute($chunk);
        foreach ($st->fetchAll() as $r) $out[$r['symbol']] = $r['name'];
    }
    return $out;
}

// ================================================================ 盤後（證交所 STOCK_DAY_ALL）

/**
 * 盤後方塊：$codes 的上市成分股（scope all）或代表股（scope reps）在 $date 的收盤。
 * $top：每板塊前幾檔，其餘合併 others；0 = 不限。
 */
function heatmap_eod(int $uid, array $codes, string $date, string $scope, int $top, string $sizeRule, bool $withSizes = true): array
{
    $names = sector_names();
    $groups = [];
    if ($scope === 'reps') {
        foreach (sector_representatives($uid) as $r) {
            if (in_array($r['code'], $codes, true)) $groups[$r['code']] = $r['symbols'];
        }
        foreach ($codes as $c) $groups[$c] ??= [];
    } else {
        foreach ($codes as $c) $groups[$c] = [];
        if ($codes) {
            $st = db()->prepare("SELECT symbol, industry_code FROM symbols WHERE type = 'EQUITY' AND industry_code IN (" . implode(',', array_fill(0, count($codes), '?')) . ') ORDER BY symbol');
            $st->execute($codes);
            foreach ($st->fetchAll() as $r) $groups[(string)$r['industry_code']][] = (string)$r['symbol'];
        }
    }
    $all = array_merge(...array_values($groups ?: [[]]));
    $rows = daily_rows($date, $all);
    $nameOf = symbol_names($all);
    $sectors = [];
    foreach ($codes as $code) {
        $tiles = [];
        foreach ($groups[$code] as $sym) {
            $dv = $rows[$sym] ?? null;
            $reason = null;
            $close = $dv !== null ? (float)$dv['close'] : null;
            $chg = $dv !== null && $dv['change'] !== null ? (float)$dv['change'] : null;
            $prevClose = ($close !== null && $chg !== null) ? round($close - $chg, 2) : null;
            if ($dv === null) $reason = 'no_trade';
            elseif ((int)$dv['ex_mark'] === 1) $reason = 'ex_rights';
            elseif ($prevClose === null || $prevClose <= 0) $reason = 'bad_ref';
            $noData = $reason !== null;
            $lu = (!$noData) ? limit_up($prevClose, $sym) : null;
            $ld = (!$noData) ? limit_down($prevClose, $sym) : null;
            $pct = $noData ? null : round($chg / $prevClose * 100, 2);
            $limit = $noData ? 'none' : limit_state($close, $lu, $ld);
            $tiles[] = [
                'symbol' => $sym, 'name' => $nameOf[$sym] ?? $sym,
                'price' => $close, 'change' => $noData ? null : $chg, 'change_pct' => $pct,
                'prev_close' => $noData ? null : $prevClose, 'prev_close_source' => $noData ? null : 'twse',
                'limit_up' => $lu, 'limit_down' => $ld, 'limit' => $limit,
                'level' => $noData ? 'na' : heat_level($pct, $limit),
                'state' => $noData ? 'nodata' : 'ok', 'stale' => false, 'no_data' => $noData, 'no_data_reason' => $reason,
                'trade_value' => $dv !== null ? (int)$dv['trade_value'] : null, 'trade_value_date' => $dv !== null ? $date : null,
                'size' => null,
            ];
        }
        usort($tiles, fn($a, $b) => tile_order($a, $b));
        $shown = $tiles;
        $others = null;
        if ($top > 0 && count($tiles) > $top) {
            $shown = array_slice($tiles, 0, $top);
            $rest = array_slice($tiles, $top);
            $st = sector_stats($rest);
            $others = ['count' => count($rest), 'trade_value_sum' => array_sum(array_map(fn($t) => (int)($t['trade_value'] ?? 0), $rest)),
                       'avg_pct' => $st['avg_pct'], 'up' => $st['up'], 'down' => $st['down'], 'flat' => $st['flat'], 'size' => null];
        }
        $sectors[] = sector_block($code, $names[$code] ?? $code, $shown, $date, $others, $tiles);
    }
    $floor = null;
    if ($withSizes) {
        [$sectors, $floor] = heatmap_sizes($sectors, $sizeRule);
    }
    $total = array_sum(array_column($sectors, 'count'));
    $nodata = array_sum(array_column($sectors, 'nodata'));
    return [
        'sectors' => $sectors, 'sector_floor' => $floor,
        'coverage' => ['total' => $total, 'fresh' => $total - $nodata, 'stale' => 0, 'nodata' => $nodata,
                       'oldest_age' => null, 'newest_age' => null, 'stale_after' => null],
    ];
}

function sector_names(): array
{
    static $m = null;
    return $m ??= array_column(db()->query('SELECT code, name FROM sectors ORDER BY code')->fetchAll(), 'name', 'code');
}

// ================================================================ heatmap.php

/**
 * 熱力圖回應（tech 2.6、2.9.3）。$q = $_GET。錯誤丟 UserError（訊息是畫面文字）；日期不存在丟 HttpError 404。
 */
function heatmap_payload(int $uid, array $q, bool $inner = false): array
{
    foreach (['mode', 'sectors', 'scope', 'size', 'top', 'date', 'summary'] as $k) {
        if (isset($q[$k]) && !is_string($q[$k])) {
            throw new UserError('參數格式不正確');
        }
    }
    $mode = $q['mode'] ?? 'auto';
    if (!in_array($mode, ['auto', 'live', 'eod'], true)) {
        throw new UserError('mode 不正確');
    }
    $summary = ($q['summary'] ?? '') === '1';
    $size = $q['size'] ?? 'prev_value';
    if (!in_array($size, ['prev_value', 'equal', 'value', 'cap'], true)) {
        throw new UserError('size 不正確');
    }
    $sizeRule = $size === 'equal' ? 'equal' : 'prev_value'; // value、cap 第一階段沒有資料，退回 prev_value
    $tracked = tracked_sectors($uid);
    $trackedCodes = array_column($tracked, 0);
    $sectorCount = count($tracked);
    $perSector = sector_per_sector($sectorCount);
    $session = market_session();
    $today = local_dt()->format('Y-m-d');
    $latest = eod_latest_date();

    // 板塊參數
    $codes = null;      // null = 全部追蹤板塊
    $allSectors = false;
    if (isset($q['sectors']) && $q['sectors'] !== '') {
        if ($q['sectors'] === 'all') {
            $allSectors = true;
        } else {
            $codes = array_values(array_unique(explode(',', $q['sectors'])));
            foreach ($codes as $c) {
                if (!preg_match('/^\d{2}$/', $c)) {
                    throw new UserError('板塊代碼不正確');
                }
            }
            if (count($codes) > SECTOR_MAX) {
                throw new UserError('板塊代碼不正確');
            }
            $st = db()->prepare('SELECT COUNT(*) FROM sectors WHERE code IN (' . implode(',', array_fill(0, count($codes), '?')) . ')');
            $st->execute($codes);
            if ((int)$st->fetchColumn() !== count($codes)) {
                throw new UserError('找不到這個產業代碼');
            }
        }
    }
    // top
    $top = null;
    if (isset($q['top']) && $q['top'] !== '') {
        if (!preg_match('/^\d{1,3}$/', $q['top']) || (int)$q['top'] > 200) {
            throw new UserError('每板塊檔數不正確');
        }
        $top = (int)$q['top'];
    }
    $date = null;
    if (isset($q['date']) && $q['date'] !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['date'])) {
            throw new UserError('日期不正確');
        }
        $date = $q['date'];
    }

    // 時段 → mode（tech 1.0.3）
    $importedToday = $latest === $today;
    $autoLive = $session === 'open' || ($session === 'closed' && !$importedToday);
    $effective = $mode === 'auto' ? ($autoLive ? 'live' : 'eod') : $mode;
    if ($allSectors && $effective === 'live') {
        $effective = 'eod';
    }
    $liveNow = $effective === 'live';
    $modeReason = null;
    $filter = null;
    if ($codes !== null) {
        $untracked = array_values(array_diff($codes, $trackedCodes));
        if ($untracked && $liveNow && !$autoLive) {
            // 盤前／休市硬要 mode=live：不是「盤中」，照一般盤後畫（tech 2.6.1）
            $effective = 'eod';
        } elseif ($untracked && $liveNow) {
            if (count($codes) > 1) {
                throw new UserError('盤中只能看追蹤中的板塊');
            }
            $effective = 'eod';
            $modeReason = 'untracked';
        }
        if (count($codes) === 1) {
            $filter = ['code' => $codes[0], 'name' => sector_names()[$codes[0]] ?? $codes[0],
                       'tracked' => in_array($codes[0], $trackedCodes, true), 'live' => $effective === 'live'];
        }
    }
    [$round, $roundAt] = sector_round($uid);
    $base = [
        'mode' => $effective, 'session' => $session, 'as_of' => local_dt()->format('Y-m-d H:i:s'),
        'sector_count' => $sectorCount, 'sector_max' => SECTOR_MAX,
    ];

    if ($effective === 'live') {
        $live = heatmap_live($uid, $codes, $sizeRule, !$summary);
        $notes = ['reps_only', 'no_otc', 'free_plan', $sizeRule === 'equal' ? 'size_equal' : 'size_prev_value'];
        if ($live['closed']) {
            $notes[] = $live['close_basis'] === 'fugle_close' ? 'close_fugle' : 'close_last_poll';
        }
        $res = $base + [
            'closed' => $live['closed'], 'close_basis' => $live['close_basis'], 'trade_date' => $today,
            'universe' => 'reps', 'per_sector' => $perSector, 'top' => null, 'market' => 'TSE',
            'source' => user_source($uid), 'size_rule' => $sizeRule, 'size_basis_date' => $live['size_basis_date'],
            'sector_floor' => $live['sector_floor'], 'stale_after' => $live['stale_after'],
            'round_seconds' => $round, 'round_measured_at' => $roundAt, 'avg_rule' => 'equal', 'notes' => $notes,
            'sectors' => $live['sectors'], 'coverage' => $live['coverage'],
        ];
    } else {
        if ($latest === null) {
            $useDate = null;
        } else {
            $useDate = $date ?? $latest;
            if ($date !== null) {
                $st = db()->prepare('SELECT 1 FROM daily_value WHERE date = ? LIMIT 1');
                $st->execute([$date]);
                if (!$st->fetchColumn()) {
                    throw new HttpError('沒有這一天的盤後資料', 404);
                }
            }
        }
        $scope = $summary ? 'reps' : ($modeReason === 'untracked' ? 'all' : (($q['scope'] ?? 'all') === 'reps' ? 'reps' : 'all'));
        $useCodes = $allSectors ? array_map('strval', array_keys(sector_names())) : ($codes ?? $trackedCodes); // 數字字串鍵會被 PHP 轉成整數
        $topUse = $top ?? ($allSectors ? EOD_TOP_ALL_DEFAULT : EOD_TOP_DEFAULT);
        if ($scope === 'reps') {
            $topUse = 0;
        }
        $eod = $useDate !== null
            ? heatmap_eod($uid, $useCodes, $useDate, $scope, $topUse, $sizeRule, !$summary)
            : ['sectors' => [], 'sector_floor' => null, 'coverage' => ['total' => 0, 'fresh' => 0, 'stale' => 0, 'nodata' => 0, 'oldest_age' => null, 'newest_age' => null, 'stale_after' => null]];
        if ($modeReason === 'untracked') {
            // h-status 照盤中畫：notes、per_sector、coverage、round 描述 worker 輪的追蹤板塊（PM r4-1）
            $live = heatmap_live($uid, null, $sizeRule, false);
            $notes = [$session === 'closed' ? 'untracked_closed' : ($sectorCount >= SECTOR_MAX ? 'untracked_live_full' : 'untracked_live'),
                      'reps_only', 'free_plan', 'no_otc', $sizeRule === 'equal' ? 'size_equal' : 'size_prev_value'];
            if ($live['closed']) {
                $notes[] = $live['close_basis'] === 'fugle_close' ? 'close_fugle' : 'close_last_poll';
            }
            $res = $base + [
                'mode_reason' => 'untracked', 'closed' => $live['closed'], 'close_basis' => $live['close_basis'],
                'trade_date' => $useDate, 'universe' => 'all', 'per_sector' => $perSector, 'top' => $topUse,
                'market' => 'TSE', 'source' => 'twse_stock_day_all', 'size_rule' => $sizeRule === 'equal' ? 'equal' : 'prev_value',
                'size_basis_date' => $useDate, 'sector_floor' => $eod['sector_floor'], 'stale_after' => $live['stale_after'],
                'round_seconds' => $round, 'round_measured_at' => $roundAt, 'avg_rule' => 'equal', 'notes' => $notes,
                'sectors' => $eod['sectors'], 'coverage' => $live['coverage'],
            ];
        } else {
            $res = $base + [
                'closed' => true, 'close_basis' => null, 'trade_date' => $useDate,
                'universe' => $scope, 'per_sector' => $scope === 'reps' ? $perSector : null, 'top' => $scope === 'reps' ? null : $topUse,
                'market' => 'TSE', 'source' => 'twse_stock_day_all', 'size_rule' => $sizeRule,
                'size_basis_date' => $useDate, 'sector_floor' => $eod['sector_floor'], 'stale_after' => null,
                'round_seconds' => null, 'round_measured_at' => null, 'avg_rule' => 'equal',
                'notes' => ['eod_twse', 'no_otc', $sizeRule === 'equal' ? 'size_equal' : 'size_day_value'],
                'sectors' => $eod['sectors'], 'coverage' => $eod['coverage'],
            ];
        }
    }
    $res['mode_reason'] ??= null;

    if ($summary) {
        // d-sectors：精簡回應（tech 2.6.4）
        $out = [];
        foreach ($res['sectors'] as $sec) {
            $t = array_map(fn($x) => ['symbol' => $x['symbol'], 'name' => $x['name'], 'change_pct' => $x['change_pct'], 'level' => $x['level'],
                                      'state' => $x['state'], 'no_data_reason' => $x['no_data_reason'], 'price' => $x['price'],
                                      'trade_value' => $x['trade_value'], 'updated_at' => $x['updated_at'] ?? null], $sec['tiles']);
            $out[] = array_intersect_key($sec, array_flip(['code', 'name', 'avg_pct', 'up', 'down', 'flat', 'nodata', 'stale', 'count'])) + ['t' => $t];
        }
        return [
            'mode' => $res['mode'], 'closed' => $res['closed'], 'session' => $session, 'as_of' => $res['as_of'], 'trade_date' => $res['trade_date'],
            'universe' => 'reps', 'sector_count' => $sectorCount, 'sector_max' => SECTOR_MAX, 'per_sector' => $perSector,
            'round_seconds' => $res['mode'] === 'live' ? $round : null, 'stale_after' => $res['mode'] === 'live' ? $res['stale_after'] : null,
            'coverage' => $res['coverage'], 'sectors' => $out,
        ];
    }

    $res['filter'] = $filter;
    if ($filter !== null) {
        // 篩選中：h-sectors 仍列全部追蹤板塊（同一個請求拿掉 sectors 的 sectors[]，不含 tiles）
        $q2 = $q;
        unset($q2['sectors']);
        if ($modeReason === 'untracked') {
            $q2['mode'] = 'live';
        }
        $full = heatmap_payload($uid, $q2, true);
        $res['tracked_summary'] = array_map(fn($s) => array_intersect_key($s, array_flip(['code', 'name', 'avg_pct', 'up', 'down', 'flat', 'nodata', 'stale', 'count', 'trade_value_sum', 'trade_value_date'])), $full['sectors']);
    } else {
        $res['tracked_summary'] = null;
    }
    if (!$inner) {
        $res['dates'] = db()->query('SELECT DISTINCT date FROM daily_value ORDER BY date DESC LIMIT 60')->fetchAll(PDO::FETCH_COLUMN);
        $res['rate'] = ['used' => rate_used($uid), 'limit' => (int)config('fugle_rate_limit'), 'plan_limit' => RATE_PLAN_LIMIT];
        $res['status'] = market_status_full($uid);
    }
    return $res;
}

// ================================================================ sectors.php（h-search，tech 2.9.2）

/** 搜尋字正規化：全形英數空白 → 半形、去控制字元、去頭尾空白、連續空白合一 */
function sector_query_normalize($q): string
{
    if ($q === null) {
        return '';
    }
    if (!is_string($q)) {
        throw new UserError('搜尋字格式不正確');
    }
    if (strlen($q) > 200) {
        throw new UserError('搜尋字太長（最多 20 字）');
    }
    if (!mb_check_encoding($q, 'UTF-8')) {
        throw new UserError('搜尋字格式不正確');
    }
    $q = mb_convert_kana($q, 'as', 'UTF-8');
    $q = preg_replace('/[\x00-\x1F\x7F]/u', '', $q);
    $q = preg_replace('/\s+/u', ' ', trim($q));
    if (mb_strlen($q) > SECTOR_SEARCH_MAX_LEN) {
        throw new UserError('搜尋字太長（最多 20 字）');
    }
    return $q;
}

/** 各產業在 eod_date 有幾檔上市股票有收盤資料（快取在 app_state sector_counts） */
function sector_counts(?string $eodDate): array
{
    if ($eodDate === null) {
        return [];
    }
    $symAt = (string)(db()->query('SELECT MAX(updated_at) FROM symbols')->fetchColumn() ?: '');
    $c = state_get('sector_counts');
    $v = $c ? json_decode($c['value'], true) : null;
    if (is_array($v) && ($v['eod_date'] ?? '') === $eodDate && ($v['symbols_at'] ?? '') === $symAt) {
        return (array)$v['counts'];
    }
    $st = db()->prepare('SELECT s.industry_code, COUNT(*) AS n FROM daily_value d JOIN symbols s ON s.symbol = d.symbol WHERE d.date = ? GROUP BY s.industry_code');
    $st->execute([$eodDate]);
    $counts = array_map('intval', array_column($st->fetchAll(), 'n', 'industry_code'));
    state_set('sector_counts', json_encode(['eod_date' => $eodDate, 'symbols_at' => $symAt, 'counts' => $counts]));
    return $counts;
}

function sector_search(int $uid, $rawQ): array
{
    $q = sector_query_normalize($rawQ);
    if (preg_match('/^(\d{2}) /', $q, $m)) {
        $q = $m[1]; // 「24 半導體業」＝套用後輸入框的字，只用代碼
    }
    $tracked = array_flip(array_column(tracked_sectors($uid), 0));
    $eod = eod_latest_date();
    $counts = sector_counts($eod);
    $rank = ['code_exact' => 0, 'code_prefix' => 1, 'name_prefix' => 2, 'name_contains' => 3];
    $items = [];
    foreach (sector_names() as $code => $name) {
        $code = (string)$code;
        $match = null;
        if ($q === '') {
            $match = '';
        } elseif (ctype_digit($q)) {
            if ($code === $q) $match = 'code_exact';
            elseif (str_starts_with($code, $q)) $match = 'code_prefix';
        } else {
            $p = mb_strpos($name, $q);
            if ($p === 0) $match = 'name_prefix';
            elseif ($p !== false) $match = 'name_contains';
        }
        if ($match === null) {
            continue;
        }
        $items[] = ['code' => $code, 'name' => $name, 'tracked' => isset($tracked[$code]), 'match' => $match === '' ? null : $match,
                    'eod_count' => (int)($counts[$code] ?? 0)];
    }
    usort($items, function ($a, $b) use ($rank) {
        $ra = $a['match'] === null ? 0 : $rank[$a['match']];
        $rb = $b['match'] === null ? 0 : $rank[$b['match']];
        return [$ra, $a['tracked'] ? 0 : 1, $a['code']] <=> [$rb, $b['tracked'] ? 0 : 1, $b['code']];
    });
    $more = 0;
    if ($q !== '' && count($items) > SECTOR_SEARCH_LIMIT) {
        $more = count($items) - SECTOR_SEARCH_LIMIT;
        $items = array_slice($items, 0, SECTOR_SEARCH_LIMIT);
    }
    return ['q' => $q, 'session' => market_session(), 'sector_count' => count($tracked), 'sector_max' => SECTOR_MAX,
            'eod_date' => $eod, 'items' => $items, 'more' => $more];
}

// ================================================================ symbols.php（d-shortcut，tech 1.9）

function symbol_search($rawQ): array
{
    if (!is_string($rawQ)) {
        throw new UserError('搜尋字格式不正確');
    }
    $q = trim(preg_replace('/\s+/u', ' ', mb_convert_kana($rawQ, 'as', 'UTF-8')));
    if ($q === '' || mb_strlen($q) > 20) {
        throw new UserError('請輸入 1～20 個字');
    }
    // 等級在 SQL 裡算好再排序取前 6 筆（不能先 LIMIT 再排：符合的列很多時「代號開頭」會被截掉）
    $esc = strtr($q, ['\\' => '\\\\', '%' => '\%', '_' => '\_']);
    $up = strtoupper($q);
    $upEsc = strtr($up, ['\\' => '\\\\', '%' => '\%', '_' => '\_']);
    $st = db()->prepare("SELECT symbol, name, market, type,
                           CASE WHEN symbol = ? THEN 0
                                WHEN symbol LIKE ? ESCAPE '\\' THEN 1
                                WHEN name LIKE ? ESCAPE '\\' THEN 2
                                ELSE 3 END AS rk
                         FROM symbols
                         WHERE symbol LIKE ? ESCAPE '\\' OR name LIKE ? ESCAPE '\\'
                         ORDER BY rk, symbol LIMIT " . SYMBOL_SEARCH_LIMIT);
    // 代號只比開頭（代號「包含」不算符合，tech 1.9 只有四級）
    $st->execute([$up, $upEsc . '%', $esc . '%', $upEsc . '%', '%' . $esc . '%']);
    $names = ['code_exact', 'code_prefix', 'name_prefix', 'name_contains'];
    $items = [];
    foreach ($st->fetchAll() as $r) {
        $items[] = ['symbol' => (string)$r['symbol'], 'name' => (string)$r['name'], 'market' => $r['market'], 'type' => $r['type'], 'match' => $names[(int)$r['rk']]];
    }
    return ['q' => $q, 'items' => array_slice($items, 0, SYMBOL_SEARCH_LIMIT)];
}

// ================================================================ equity.php（d-equity，tech 1.2）

/** n 個月前的同一天；那個月沒有這一天（例 3/31 → 2/31）就取那個月最後一天 */
function months_back(DateTimeImmutable $d, int $n): string
{
    $first = $d->modify('first day of this month')->modify("-$n months");
    $day = min((int)$d->format('j'), (int)$first->format('t'));
    return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), $day)->format('Y-m-d');
}

function equity_payload(int $uid, string $range): array
{
    if (!in_array($range, ['1w', '1m', '3m', 'all'], true)) {
        throw new UserError('range 只能是 1w、1m、3m、all');
    }
    $a = account_row($uid);
    $initial = (int)$a['initial_cash'];
    $st = db()->prepare('SELECT created_at FROM users WHERE id = ?');
    $st->execute([$uid]);
    $created = (string)$st->fetchColumn();
    $origin = $a['reset_at'] ? ['date' => substr($a['reset_at'], 0, 10), 'reason' => 'reset'] : ['date' => substr($created, 0, 10), 'reason' => 'created'];
    $today = local_dt()->setTime(0, 0);
    $from = match ($range) {
        '1w' => $today->modify('-7 days')->format('Y-m-d'),
        '1m' => months_back($today, 1),
        '3m' => months_back($today, 3),
        'all' => $origin['date'],
    };
    if ($origin['date'] >= $from) {
        $start = ['date' => $origin['date'], 'equity' => $initial, 'reason' => $origin['reason']];
        $from = $origin['date'];
    } else {
        $st = db()->prepare('SELECT date, equity FROM equity_snapshots WHERE user_id = ? AND date <= ? ORDER BY date DESC LIMIT 1');
        $st->execute([$uid, $from]);
        $r = $st->fetch();
        $start = $r ? ['date' => $r['date'], 'equity' => (int)$r['equity'], 'reason' => 'range']
                    : ['date' => $from, 'equity' => $initial, 'reason' => 'range'];
    }
    $st = db()->prepare('SELECT date, equity, cash, market_value, partial FROM equity_snapshots WHERE user_id = ? AND date >= ? ORDER BY date');
    $st->execute([$uid, $from]);
    $points = array_map(fn($r) => ['date' => $r['date'], 'equity' => (int)$r['equity'], 'cash' => (int)$r['cash'],
                                   'market_value' => (int)$r['market_value'], 'partial' => (int)$r['partial']], $st->fetchAll());
    $now = null;
    if (!$points || end($points)['date'] !== local_dt()->format('Y-m-d')) {
        $acc = account_summary($uid)['account'];
        $now = ['equity' => $acc['equity'], 'at' => local_dt()->format('Y-m-d H:i:s'),
                'stale_count' => $acc['stale_count'], 'unpriced_count' => $acc['unpriced_count']];
    }
    return ['range' => $range, 'initial_cash' => $initial, 'start' => $start, 'points' => $points, 'now' => $now];
}
