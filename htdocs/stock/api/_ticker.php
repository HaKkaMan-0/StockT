<?php
// 入口網站的報價跑馬燈：證交所最近一個交易日的收盤價（STOCK_DAY_ALL 存在 daily_value；
// 完整版由 worker 每天 14:30 後抓一次，免安裝版在打包時放進去，老師電腦不用連網）。
// 不用即時報價：訪客和已登入看同一份，不牽涉富果的行情（富果不允許把行情提供給別人）。
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const TICKER_PER_SECTOR = 3;   // 每個有人追蹤的板塊取成交值前 3 名
const TICKER_MIN = 20;         // 不夠就用全市場成交值前幾名補
const TICKER_MAX = 30;

/**
 * 回傳 ['date' => 收盤日, 'source' => 'twse'|'mock', 'items' => [[代號, 名稱, 收盤, 漲跌幅%, 1 漲／0 跌／2 平], ...]]
 * 收盤日是 daily_value 裡不晚於今天的最新一天（當天 14:30 後抓到的收盤當天就會顯示）。
 */
function ticker_items(): array
{
    $pdo = db();
    $today = local_dt()->format('Y-m-d');
    $st = $pdo->prepare('SELECT MAX(date) FROM daily_value WHERE date <= ? AND close IS NOT NULL');
    $st->execute([$today]);
    $date = $st->fetchColumn() ?: null;
    if ($date === null) {
        return ticker_mock($today);
    }

    // 股票清單：板塊輪詢的代表股（所有人追蹤的板塊，各取成交值前幾名）
    $symbols = [];
    $codes = $pdo->query('SELECT industry_code FROM user_sectors GROUP BY industry_code ORDER BY COUNT(*) DESC, MIN(sort)')->fetchAll(PDO::FETCH_COLUMN);
    $bySector = $pdo->prepare('SELECT d.symbol FROM daily_value d JOIN symbols s ON s.symbol = d.symbol
                               WHERE d.date = ? AND s.industry_code = ? ORDER BY d.trade_value DESC, d.symbol LIMIT ?');
    foreach ($codes as $code) {
        $bySector->execute([$date, $code, TICKER_PER_SECTOR]);
        foreach ($bySector->fetchAll(PDO::FETCH_COLUMN) as $s) {
            $symbols[(string)$s] = true;
        }
    }
    if (count($symbols) < TICKER_MIN) {
        $top = $pdo->prepare('SELECT symbol FROM daily_value WHERE date = ? ORDER BY trade_value DESC, symbol LIMIT ?');
        $top->execute([$date, TICKER_MAX]);
        foreach ($top->fetchAll(PDO::FETCH_COLUMN) as $s) {
            if (count($symbols) >= TICKER_MIN) {
                break;
            }
            $symbols[(string)$s] = true;
        }
    }
    $symbols = array_slice(array_map('strval', array_keys($symbols)), 0, TICKER_MAX); // 數字代號鍵會變成 int，綁進 IN (…) 會變成數字比較
    if (!$symbols) {
        return ticker_mock($today);
    }

    // 漲跌：證交所給的漲跌價差；沒有就跟再前一天的收盤比
    $in = implode(',', array_fill(0, count($symbols), '?'));
    $rows = $pdo->prepare("SELECT d.symbol, d.close, d.`change`, COALESCE(s.name, d.symbol) AS name,
                                  (SELECT p.close FROM daily_value p WHERE p.symbol = d.symbol AND p.date < d.date ORDER BY p.date DESC LIMIT 1) AS prev
                           FROM daily_value d LEFT JOIN symbols s ON s.symbol = d.symbol
                           WHERE d.date = ? AND d.symbol IN ($in)");
    $rows->execute(array_merge([$date], $symbols));
    $map = [];
    foreach ($rows->fetchAll() as $r) {
        $close = (float)$r['close'];
        $prev = $r['change'] !== null ? $close - (float)$r['change'] : ($r['prev'] !== null ? (float)$r['prev'] : null);
        $map[$r['symbol']] = ticker_row((string)$r['symbol'], (string)$r['name'], $close, $prev);
    }
    $items = [];
    foreach ($symbols as $s) {
        if (isset($map[$s])) {
            $items[] = $map[$s];
        }
    }
    return ['date' => $date, 'source' => 'twse', 'items' => $items];
}

/** 一檔：[代號, 名稱, 收盤文字, 漲跌幅文字（不含正負號）, 1 漲／0 跌／2 平] */
function ticker_row(string $symbol, string $name, float $close, ?float $prev): array
{
    $pct = $prev ? ($close - $prev) / $prev * 100 : 0.0;
    $pct = round($pct, 2);
    $dir = $pct > 0 ? 1 : ($pct < 0 ? 0 : 2);
    return [$symbol, $name, number_format($close, price_decimals($close, $symbol)), number_format(abs($pct), 2) . '%', $dir];
}

/** 還沒抓到證交所資料（開發環境、剛安裝）：用模擬行情的最近收盤，並標明是模擬資料 */
function ticker_mock(string $today): array
{
    $items = [];
    $date = null;
    foreach (array_keys(MOCK_STOCKS) as $sym) {
        $closes = mock_closes((string)$sym, $today);
        $keys = array_values(array_filter(array_keys($closes), fn($d) => $d < $today));
        $n = count($keys);
        if ($n < 2) {
            continue;
        }
        $date = $keys[$n - 1];
        $items[] = ticker_row((string)$sym, mock_info((string)$sym)[0], $closes[$keys[$n - 1]], $closes[$keys[$n - 2]]);
    }
    return ['date' => $date, 'source' => 'mock', 'items' => $items];
}
