<?php
// 常駐行情程式：抓富果／證交所資料寫進 SQLite，瀏覽器只讀快取。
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
require $apiDir . '/_market.php';
require $apiDir . '/_ws.php';
if (is_file($apiDir . '/_trade.php')) {
    require $apiDir . '/_trade.php';
}
require $apiDir . '/_history.php';

date_default_timezone_set(config('timezone'));
$ONCE = in_array('--once', $argv, true);
$VERBOSE = in_array('--verbose', $argv, true);
$UNTIL = null;
foreach ($argv as $a) {
    if (preg_match('/^--seconds=(\d+)$/', $a, $m)) {
        $UNTIL = time() + (int)$m[1];
    }
}

function logmsg(string $msg): void
{
    echo '[' . date('H:i:s') . "] $msg\n";
}

function vlog(string $msg): void
{
    global $VERBOSE;
    if ($VERBOSE) {
        logmsg($msg);
    }
}

/** 撮合鉤子：第 5 步的 _trade.php 定義 match_user_symbol() 後才會撮合 */
function after_quote(int $uid, string $symbol, ?float $tradePrice = null): void
{
    if (function_exists('match_user_symbol')) {
        $q = read_quote($uid, $symbol);
        if ($q !== null) {
            $n = match_user_symbol($uid, $symbol, $q, $tradePrice);
            if ($n > 0) {
                logmsg("使用者 {$uid}：{$symbol} 成交 {$n} 筆");
            }
        }
    }
}

const FUGLE_WS = 'wss://api.fugle.tw/marketdata/v1.0/stock/streaming';

class UserFeed
{
    public ?WsClient $ws = null;
    private bool $authed = false;
    private array $subs = [];            // channel => subscription id
    private ?string $subSymbol = null;   // 目前訂閱的股票
    private int $wsRetryAt = 0;
    private int $wsBackoff = 5;
    private int $lastPing = 0;
    private array $last = [];            // "kind:symbol" => 上次抓的時間
    private array $quoteCalls = [];      // 自選股／持倉報價的呼叫時間（每分鐘上限）
    private int $sectorCursor = 0;       // 板塊輪詢：下一輪從哪一檔接著抓
    private array $sectorList = [];
    private int $sectorListAt = 0;

    const QUOTE_BUDGET = 20;

    /** 休市時板塊每天只補抓一次（讓開盤前也有昨收可看） */
    private function sectorsSeededToday(): bool
    {
        $k = 'sector-seed:' . local_dt()->format('Y-m-d');
        if (isset($this->last[$k])) {
            return true;
        }
        $list = $this->sectorSymbols();
        $done = $list && !array_filter($list, fn($s) => $this->due("q:$s", 43200));
        if ($done) {
            $this->last[$k] = now_ts();
        }
        return $done;
    }

    public function __construct(public int $uid, public ?string $key)
    {
    }

    public function isMock(): bool
    {
        return $this->key === null;
    }

    private function due(string $k, int $every): bool
    {
        // 報價：記憶體沒有紀錄（例如 worker 剛重啟）就看快取的時間，不重抓剛抓過的、輪詢也能接著上次
        if (!isset($this->last[$k]) && str_starts_with($k, 'q:')) {
            $row = read_quote_row($this->uid, substr($k, 2));
            $this->last[$k] = $row ? (int)$row['fetched_at'] : 0;
        }
        return now_ts() - ($this->last[$k] ?? 0) >= $every;
    }

    private function mark(string $k): void
    {
        $this->last[$k] = now_ts();
    }

    /** 這個使用者畫面上要的東西 */
    private function demand(): array
    {
        $focus = null;
        $quotes = [];
        $candles = [];
        foreach (active_requests($this->uid) as $r) {
            if ($r['kind'] === 'focus' && $focus === null) {
                $focus = $r['symbol'];
            } elseif ($r['kind'] === 'quote') {
                $quotes[$r['symbol']] = true;
            } elseif ($r['kind'] === 'candles') {
                $candles[$r['symbol']][$r['timeframe']] = true;
            }
        }
        $st = db()->prepare("SELECT DISTINCT symbol FROM orders WHERE user_id = ? AND status IN ('PENDING','PARTIAL')");
        $st->execute([$this->uid]);
        $pending = $st->fetchAll(PDO::FETCH_COLUMN);
        // 注意：數字代號當陣列鍵會變成整數，這裡轉回字串
        return [$focus, array_map('strval', $pending), $candles, array_map('strval', array_keys($quotes))];
    }

    /** 板塊代表股（10 分鐘重新整理一次清單），攤平成一串、去掉重複 */
    public function sectorSymbols(): array
    {
        if (now_ts() - $this->sectorListAt >= 600) {
            $this->sectorListAt = now_ts();
            $flat = [];
            foreach (sector_representatives($this->uid) as $sector) {
                foreach ($sector['symbols'] as $sym) {
                    $flat[$sym] = true;
                }
            }
            $this->sectorList = array_map('strval', array_keys($flat));
            $this->sectorCursor = 0;
        }
        return $this->sectorList;
    }

    /**
     * 從游標開始輪流處理到期的板塊股；$fetch 回傳 false 代表額度用完，下一輪從這檔接著抓。
     */
    private function pollSectors(callable $fetch, int $every): void
    {
        $list = $this->sectorSymbols();
        $n = count($list);
        for ($i = 0; $i < $n; $i++) {
            $idx = ($this->sectorCursor + $i) % $n;
            $s = $list[$idx];
            if (!$this->due("q:$s", $every)) {
                continue;
            }
            if ($fetch($s) === false) {
                $this->sectorCursor = $idx;
                return;
            }
        }
        $this->sectorCursor = 0;
    }

    public function tick(): void
    {
        [$focus, $pending, $candles, $quotes] = $this->demand();
        if ($this->isMock()) {
            $this->tickMock($focus, $pending, $candles, $quotes);
            return;
        }
        $bad = state_get("keyerr:{$this->uid}");
        if ($bad && $bad['at'] > now_ts() - 600) {
            return; // 金鑰無效：10 分鐘內不再呼叫富果
        }
        $this->ensureWs($focus);
        try {
            $this->tickRest($focus, $pending, $candles, $quotes);
        } catch (RateLimited $e) {
            vlog("使用者 {$this->uid}：{$e->getMessage()}");
        }
    }

    // ------------------------------------------------------------ 模擬行情

    private function tickMock(?string $focus, array $pending, array $candles, array $quotes): void
    {
        $open = is_trading_time();
        $this->serveHistory();
        $syms = array_unique(array_filter(array_map('strval', array_merge([$focus], $pending, array_keys($candles), $quotes))));
        foreach ($syms as $s) {
            // 看盤那檔、有掛單的 3 秒一次（模擬推送），其他 15 秒；休市 60 秒
            $every = !$open ? 60 : (($s === $focus || in_array($s, $pending, true)) ? 3 : 15);
            if ($this->due("q:$s", $every)) {
                write_quote($this->uid, $s, mock_quote($s), 'mock');
                $this->mark("q:$s");
                after_quote($this->uid, $s);
            }
        }
        $this->pollSectors(function (string $s) {
            write_quote($this->uid, $s, mock_quote($s), 'mock');
            $this->mark("q:$s");
            after_quote($this->uid, $s);
            return true;
        }, $open ? 60 : 600);
        foreach ($candles as $s => $tfs) {
            $s = (string)$s;
            if (array_intersect_key($tfs, ['1' => 1, '5' => 1, '15' => 1, '60' => 1, '240' => 1]) && $this->due("c:$s", $open ? 30 : 600)) {
                $this->writeIntraday($s, mock_intraday_1m($s));
                $this->mark("c:$s");
            }
            if ((isset($tfs['60']) || isset($tfs['240'])) && $this->due("h:$s", 3600)) {
                write_candles($this->uid, $s, '60', mock_hourly_history($s, local_dt()->modify('-' . H4_HISTORY_DAYS . ' days')->format('Y-m-d')));
                $this->mark("h:$s");
            }
            if ((isset($tfs['D']) || isset($tfs['W'])) && $this->due("d:$s", 1800)) {
                $owner = daily_owner($this->uid);
                if ($owner === $this->uid) {
                    write_candles($owner, $s, 'D', daily_rows_to_bars(mock_daily($s, local_dt()->modify('-400 days')->format('Y-m-d'), local_dt()->format('Y-m-d'))));
                } else {
                    refresh_twse_daily($s);
                }
                $this->mark("d:$s");
            }
        }
    }

    /** 往前載入：處理使用者正在等的歷史請求（分 K 走富果或模擬，日 K 走證交所或模擬） */
    private function serveHistory(): void
    {
        foreach (pending_history($this->uid) as $req) {
            $sym = (string)$req['symbol'];
            try {
                $n = fulfil_history($req, function (string $base, string $from, string $to) use ($sym) {
                    if ($this->isMock() || ($base === 'D' && history_owner($this->uid, 'D') === $this->uid)) {
                        return mock_history($sym, $base, $from, $to);
                    }
                    if ($base === 'D') {
                        return daily_rows_to_bars(twse_daily($sym, $from, $to)); // 證交所，不佔富果額度
                    }
                    return fugle_history($this->uid, $this->key, $sym, $base, $from, $to);
                });
                vlog("使用者 {$this->uid}：$sym {$req['timeframe']} 往前補 $n 根（{$req['before_ts']} 以前）");
            } catch (RateLimited $e) {
                throw $e; // 額度用完：請求留著，下一輪再做
            } catch (UserError $e) {
                logmsg("使用者 {$this->uid}：$sym 歷史 K 線失敗：{$e->getMessage()}");
                db()->prepare("UPDATE history_requests SET status = 'done' WHERE user_id = ? AND symbol = ? AND timeframe = ? AND before_ts = ?")
                    ->execute([$this->uid, $sym, $req['timeframe'], $req['before_ts']]);
            }
        }
    }

    /** 1 分 K 寫入，並合成 5／15／60 分 */
    private function writeIntraday(string $s, array $bars1): void
    {
        write_candles($this->uid, $s, '1', $bars1);
        foreach ([5, 15, 60] as $m) {
            write_candles($this->uid, $s, (string)$m, aggregate_minutes($bars1, $m));
        }
    }

    // ------------------------------------------------------------ 富果 REST

    private function tickRest(?string $focus, array $pending, array $candles, array $quotes): void
    {
        $open = is_trading_time();
        $wsOk = $this->ws !== null && $this->authed && $this->subSymbol === $focus;

        // 看盤那檔：第一次要抓一次 REST 拿前收與名稱；WebSocket 斷線時每 5 秒輪詢
        if ($focus !== null && ($this->due("q:$focus", $wsOk ? ($open ? 600 : 60) : ($open ? 5 : 60)))) {
            $this->restQuote($focus);
        }
        // 1. 有掛單的股票，每 60 秒（看盤那檔有推送，不必輪詢）
        foreach ($pending as $s) {
            if ($s !== $focus && $this->due("q:$s", 60)) {
                $this->restQuote($s);
            }
        }
        // 1.5 往前載入的歷史（使用者正在等）
        $this->serveHistory();
        // 2. K 線
        foreach ($candles as $s => $tfs) {
            $s = (string)$s;
            if (array_intersect_key($tfs, ['1' => 1, '5' => 1, '15' => 1, '60' => 1, '240' => 1])
                && ($this->due("c:$s", 60) && ($open || !isset($this->last["c:$s"])))) {
                $this->mark("c:$s");
                $this->writeIntraday($s, fugle_intraday_1m($this->uid, $this->key, $s));
                vlog("使用者 {$this->uid}：$s 1 分 K");
            }
            if ((isset($tfs['60']) || isset($tfs['240'])) && $this->due("h:$s", 6 * 3600)) {
                $this->mark("h:$s");
                $from = local_dt()->modify('-' . H4_HISTORY_DAYS . ' days')->format('Y-m-d');
                write_candles($this->uid, $s, '60', fugle_hourly_history($this->uid, $this->key, $s, $from, local_dt()->format('Y-m-d')));
                vlog("使用者 {$this->uid}：$s 歷史 60 分 K");
            }
            if ((isset($tfs['D']) || isset($tfs['W'])) && $this->due("d:$s", 1800)) {
                $this->mark("d:$s");
                refresh_twse_daily($s);
            }
        }
        // 3. 其他報價（自選股、持倉）：盤中 60 秒，休市 10 分鐘；每分鐘最多 20 次，留額度給掛單與板塊
        $this->quoteCalls = array_values(array_filter($this->quoteCalls, fn($t) => $t > now_ts() - 60));
        foreach ($quotes as $s) {
            if (count($this->quoteCalls) >= self::QUOTE_BUDGET) {
                break;
            }
            if ($s !== $focus && $this->due("q:$s", $open ? 60 : 600)) {
                $this->quoteCalls[] = now_ts();
                $this->restQuote($s);
            }
        }
        // 4. 板塊代表股：盤中每檔 60 秒一次，額度用完就停，下一輪從沒輪到的接著抓（RateLimited 會從這裡丟出去）
        if ($open || !$this->sectorsSeededToday()) {
            $this->pollSectors(function (string $s) {
                if (rate_used($this->uid) >= (int)config('fugle_rate_limit')) {
                    return false;
                }
                $this->restQuote($s);
                return true;
            }, $open ? 60 : 3600);
        }
    }

    private function restQuote(string $s): void
    {
        $this->mark("q:$s");
        try {
            write_quote($this->uid, $s, fugle_quote($this->uid, $this->key, $s), 'fugle');
            vlog("使用者 {$this->uid}：$s 報價");
            if (is_trading_time()) {
                after_quote($this->uid, $s);
            }
        } catch (RateLimited $e) {
            unset($this->last["q:$s"]);
            throw $e;
        } catch (UserError $e) {
            logmsg("使用者 {$this->uid}：$s 報價失敗：{$e->getMessage()}");
            if (str_contains($e->getMessage(), '金鑰無效')) {
                state_set("keyerr:{$this->uid}", $e->getMessage());
                $this->ws?->close();
                $this->ws = null;
            }
        }
    }

    // ------------------------------------------------------------ 富果 WebSocket

    private function ensureWs(?string $focus): void
    {
        if ($focus === null || !is_trading_time()) {
            if ($this->ws) {
                $this->ws->close();
                $this->ws = null;
                $this->authed = false;
                $this->subs = [];
                $this->subSymbol = null;
                vlog("使用者 {$this->uid}：關閉 WebSocket（沒有看盤股票或休市）");
            }
            return;
        }
        if ($this->ws === null || !$this->ws->isOpen()) {
            if (now_ts() < $this->wsRetryAt) {
                return;
            }
            try {
                $this->ws = new WsClient(config('fugle_ws') ?: FUGLE_WS, 10, config('ca_file') ?: null);
                $this->ws->connect();
                $this->ws->sendJson(['event' => 'auth', 'data' => ['apikey' => $this->key]]);
                $this->authed = false;
                $this->subs = [];
                $this->subSymbol = null;
                $this->lastPing = now_ts();
                logmsg("使用者 {$this->uid}：WebSocket 已連線");
            } catch (Throwable $e) {
                $this->ws = null;
                $this->wsRetryAt = now_ts() + $this->wsBackoff;
                logmsg("使用者 {$this->uid}：WebSocket 連線失敗（{$e->getMessage()}），{$this->wsBackoff} 秒後重試，先改用輪詢");
                $this->wsBackoff = min(60, $this->wsBackoff * 2);
            }
            return;
        }
        if ($this->authed && $this->subSymbol !== $focus) {
            foreach ($this->subs as $id) {
                $this->ws->sendJson(['event' => 'unsubscribe', 'data' => ['id' => $id]]);
            }
            $this->subs = [];
            foreach (['books', 'trades'] as $ch) {
                $this->ws->sendJson(['event' => 'subscribe', 'data' => ['channel' => $ch, 'symbol' => $focus]]);
            }
            $this->subSymbol = $focus;
            vlog("使用者 {$this->uid}：訂閱 $focus 五檔與逐筆");
        }
        if (now_ts() - $this->lastPing >= 30) {
            $this->ws->sendJson(['event' => 'ping', 'data' => ['state' => (string)now_ts()]]);
            $this->lastPing = now_ts();
        }
    }

    /** 處理收到的推送 */
    public function pump(): void
    {
        if ($this->ws === null) {
            return;
        }
        try {
            foreach ($this->ws->receive() as $raw) {
                $this->handle(json_decode($raw, true) ?: []);
            }
        } catch (Throwable $e) {
            logmsg("使用者 {$this->uid}：WebSocket 中斷（{$e->getMessage()}）");
            $this->ws = null;
            $this->authed = false;
            $this->wsRetryAt = now_ts() + $this->wsBackoff;
        }
    }

    public function handle(array $m): void
    {
        $event = $m['event'] ?? '';
        $data = $m['data'] ?? [];
        switch ($event) {
            case 'authenticated':
                $this->authed = true;
                $this->wsBackoff = 5;
                vlog("使用者 {$this->uid}：WebSocket 認證成功");
                break;
            case 'subscribed':
                if (isset($data['channel'], $data['id'])) {
                    $this->subs[$data['channel']] = $data['id'];
                }
                break;
            case 'error':
                logmsg("使用者 {$this->uid}：WebSocket 錯誤：" . json_encode($data, JSON_UNESCAPED_UNICODE));
                if (!$this->authed) {
                    state_set("keyerr:{$this->uid}", '富果金鑰無效（WebSocket 認證失敗）');
                    // 認證失敗：關掉，10 分鐘後再試
                    $this->ws?->close();
                    $this->ws = null;
                    $this->wsRetryAt = now_ts() + 600;
                }
                break;
            case 'data':
                $sym = $data['symbol'] ?? null;
                if (!$sym) {
                    break;
                }
                $channel = $m['channel'] ?? '';
                if ($channel === 'books') {
                    write_quote($this->uid, $sym, ['bids' => book_rows($data['bids'] ?? []), 'asks' => book_rows($data['asks'] ?? [])], 'fugle');
                } elseif ($channel === 'trades' && isset($data['price'])) {
                    $p = (float)$data['price'];
                    $old = read_quote_row($this->uid, $sym) ?? [];
                    $q = [
                        'price' => $p,
                        'high' => isset($old['high']) ? max((float)$old['high'], $p) : $p,
                        'low' => isset($old['low']) ? min((float)$old['low'], $p) : $p,
                    ];
                    if (isset($data['volume'])) {
                        $q['volume'] = (int)$data['volume'];
                    }
                    // 逐筆成交的時間（微秒）→ 交易日；有了才知道這筆是不是今天的（審查 S6）
                    $q['trade_date'] = local_dt(isset($data['time']) ? intdiv((int)$data['time'], 1000000) : now_ts())->format('Y-m-d');
                    write_quote($this->uid, $sym, $q, 'fugle');
                    after_quote($this->uid, $sym, $p); // 看盤那檔每筆成交都撮合
                }
                break;
        }
    }
}

// ---------------------------------------------------------------- 共用（不屬於某個使用者）

/** 證交所個股日 K（公開資料，存 user_id 0）。30 分鐘內抓過就略過。 */
function refresh_twse_daily(string $symbol): void
{
    $k = "twse:$symbol";
    $s = state_get($k);
    if ($s && $s['at'] > now_ts() - 1800) {
        return;
    }
    state_set($k, '1');
    $last = latest_candle_ts(0, $symbol, 'D');
    $from = $last ? local_dt($last)->format('Y-m-d') : local_dt()->modify('-365 days')->format('Y-m-d');
    try {
        $rows = twse_daily($symbol, $from, local_dt()->format('Y-m-d'));
        write_candles(0, $symbol, 'D', daily_rows_to_bars($rows));
        vlog("證交所日 K：$symbol " . count($rows) . ' 筆');
    } catch (UserError $e) {
        logmsg("證交所日 K $symbol 失敗：{$e->getMessage()}");
    }
}

/** 每分鐘：委託失效（13:30 後今天全部未成交；其他時間清前幾天留下的） */
function daily_expire(): void
{
    static $last = 0;
    if (time() - $last < 60 || !function_exists('expire_orders')) {
        return;
    }
    $last = time();
    $n = expire_orders();
    if ($n > 0) {
        logmsg("{$n} 筆未成交委託已失效");
    }
}

/** 每天 14:30 後一次：證交所 STOCK_DAY_ALL → daily_value、symbols 名稱、已追蹤股票的日 K */
function daily_stock_day_all(): void
{
    $d = local_dt();
    if (!is_weekday($d) || (int)$d->format('Hi') < 1430) {
        return;
    }
    $today = $d->format('Y-m-d');
    $s = state_get('stock_day_all');
    if ($s && ($s['value'] === $today || $s['at'] > now_ts() - 1800)) {
        return; // 今天做過，或 30 分鐘內失敗過
    }
    state_set('stock_day_all', 'trying');
    try {
        [$code, $rows] = http_get_json(TWSE_STOCK_DAY_ALL, [], 30);
        if ($code >= 400 || !is_array($rows)) {
            throw new UserError("HTTP $code");
        }
        $parsed = twse_parse_stock_day_all($rows, $today);
        tx(function (PDO $pdo) use ($parsed) {
            $dv = $pdo->prepare('INSERT OR REPLACE INTO daily_value (date, symbol, trade_value, close, change) VALUES (?, ?, ?, ?, ?)');
            $sym = $pdo->prepare("INSERT INTO symbols (symbol, name, market, type, updated_at) VALUES (?, ?, 'TSE', ?, ?)
                                  ON CONFLICT(symbol) DO UPDATE SET name = excluded.name, updated_at = excluded.updated_at");
            $tracked = $pdo->query("SELECT DISTINCT symbol FROM candles WHERE user_id = 0 AND timeframe = 'D'")->fetchAll(PDO::FETCH_COLUMN);
            $tracked = array_flip($tracked);
            $c = $pdo->prepare('INSERT OR REPLACE INTO candles (user_id, symbol, timeframe, ts, open, high, low, close, volume) VALUES (0, ?, \'D\', ?, ?, ?, ?, ?, ?)');
            foreach ($parsed as $r) {
                $dv->execute([$r['date'], $r['symbol'], $r['trade_value'], $r['close'], $r['change']]);
                $sym->execute([$r['symbol'], $r['name'], str_starts_with($r['symbol'], '00') ? 'ETF' : 'EQUITY', now_local()]);
                if (isset($tracked[$r['symbol']])) {
                    $c->execute([$r['symbol'], day_ts($r['date']), $r['open'], $r['high'], $r['low'], $r['close'], $r['volume']]);
                }
            }
        });
        state_set('stock_day_all', $today);
        logmsg('證交所 STOCK_DAY_ALL：' . count($parsed) . ' 檔');
    } catch (Throwable $e) {
        logmsg("證交所 STOCK_DAY_ALL 失敗：{$e->getMessage()}（30 分鐘後重試）");
    }
}

/** 離峰時段（14:00 後或 08:00 前）每天一次：用第一個有金鑰的使用者更新各產業股票清單，每分鐘最多 10 個產業 */
function daily_tickers(array $feeds): void
{
    $hm = (int)local_dt()->format('Hi');
    if ($hm >= 800 && $hm < 1400) {
        return;
    }
    $feed = null;
    foreach ($feeds as $f) {
        if (!$f->isMock()) {
            $feed = $f;
            break;
        }
    }
    if ($feed === null) {
        return;
    }
    $today = local_dt()->format('Y-m-d');
    $p = json_decode(state_get('tickers')['value'] ?? '{}', true) ?: [];
    if (($p['date'] ?? '') !== $today) {
        $p = ['date' => $today, 'done' => []];
    }
    $codes = db()->query('SELECT code FROM sectors ORDER BY code')->fetchAll(PDO::FETCH_COLUMN);
    $todo = array_values(array_diff($codes, $p['done']));
    if (!$todo || (state_get('tickers')['at'] ?? 0) > now_ts() - 60) {
        return;
    }
    foreach (array_slice($todo, 0, 10) as $code) {
        try {
            $list = fugle_tickers($feed->uid, $feed->key, $code);
            $st = db()->prepare("INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES (?, ?, 'TSE', ?, ?, ?)
                                 ON CONFLICT(symbol) DO UPDATE SET name = excluded.name, industry_code = excluded.industry_code, updated_at = excluded.updated_at");
            foreach ($list as $t) {
                $st->execute([$t['symbol'], $t['name'], $code, str_starts_with($t['symbol'], '00') ? 'ETF' : 'EQUITY', now_local()]);
            }
            $p['done'][] = $code;
        } catch (RateLimited $e) {
            break;
        } catch (UserError $e) {
            logmsg("股票清單（產業 {$code}）失敗：{$e->getMessage()}");
            $p['done'][] = $code;
        }
    }
    state_set('tickers', json_encode($p));
    if (count($p['done']) >= count($codes)) {
        logmsg('股票清單更新完成');
    }
}

// ---------------------------------------------------------------- 主迴圈

$lock = fopen(STOCK_DATA_DIR . '/worker.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "已經有一個 worker 在跑了。\n");
    exit(1);
}
db()->exec('PRAGMA journal_mode = WAL;');
logmsg('worker 啟動（pid ' . getmypid() . '）' . (config('force_market_open') ? '，force_market_open 開啟' : ''));
foreach (migrate_schema(db()) as $col) {
    logmsg("已補上欄位 $col");
}
// 審查 T2：先清掉前幾天留下的委託，再進主迴圈撮合（否則隔天第一輪會用今天的價格撮合昨天的單）
if (function_exists('expire_orders')) {
    $n = expire_orders();
    if ($n > 0) {
        logmsg("啟動：{$n} 筆未成交委託已失效");
    }
}

/** @var UserFeed[] $feeds */
$feeds = [];
$usersAt = 0;
while (true) {
    state_set('worker_heartbeat', (string)getmypid());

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
            logmsg("使用者 {$f->uid}：{$e->getMessage()}");
        }
    }
    try {
        daily_expire();
        daily_stock_day_all();
        daily_tickers($feeds);
    } catch (Throwable $e) {
        logmsg("每日作業錯誤：{$e->getMessage()}");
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
