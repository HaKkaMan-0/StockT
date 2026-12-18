<?php
// 行情引擎：每個使用者的行情更新（UserFeed）、撮合鉤子、每日作業。
// 兩種跑法共用這份程式：
//   1. stock_data/worker.php 常駐（建議；看盤那檔有 WebSocket 即時推送）
//   2. 沒有 worker 時，由網頁請求順便跑（engine_inline_tick，只更新正在看網頁的那個人；見檔尾）
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_market.php';
require_once __DIR__ . '/_ws.php';
require_once __DIR__ . '/_trade.php';
require_once __DIR__ . '/_history.php';

function logmsg(string $msg): void
{
    if (PHP_SAPI === 'cli') {
        echo '[' . date('H:i:s') . "] $msg\n";
    }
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
    private int $roundStart = 0;         // 實測一輪：本輪開始時間（tech 2.1.4）
    private array $roundList = [];       // 本輪開始時的代表股清單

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

    public function __construct(public int $uid, public ?string $key, public bool $noWs = false)
    {
    }

    /** 網頁順便跑時：每次請求都是新的物件，上次抓了什麼要存在資料庫（engine_inline_tick） */
    public function exportState(): array
    {
        $now = now_ts();
        return [
            'last' => array_filter($this->last, fn($t) => $t > $now - 86400),
            'quoteCalls' => $this->quoteCalls,
            'sectorCursor' => $this->sectorCursor,
            'roundStart' => $this->roundStart,
            'roundList' => $this->roundList,
        ];
    }

    public function importState(array $st): void
    {
        $this->last = (array)($st['last'] ?? []);
        $this->quoteCalls = array_values((array)($st['quoteCalls'] ?? []));
        $this->sectorCursor = (int)($st['sectorCursor'] ?? 0);
        $this->roundStart = (int)($st['roundStart'] ?? 0);
        $this->roundList = array_values(array_map('strval', (array)($st['roundList'] ?? [])));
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
                $this->measureRound($list);
                return;
            }
        }
        $this->sectorCursor = 0;
        $this->measureRound($list);
    }

    /**
     * 實測一輪秒數（tech 2.1.4）：盤中每次 pollSectors() 結束時檢查本輪的代表股是不是都抓過了。
     * 用「>」：上一輪結束那一秒剛抓的幾檔 last = roundStart，不能算進新一輪。
     */
    private function measureRound(array $list): void
    {
        if (!is_trading_time() || !$list) {
            return;
        }
        $now = now_ts();
        if ($this->roundStart === 0 || $this->roundList !== $list) {
            $this->roundStart = $now;
            $this->roundList = $list;
            return;
        }
        foreach ($list as $s) {
            if (($this->last["q:$s"] ?? 0) <= $this->roundStart) {
                return;
            }
        }
        state_set("sector_round:{$this->uid}", json_encode(['s' => $now - $this->roundStart, 'n' => count($list), 'date' => local_dt()->format('Y-m-d')]));
        $this->roundStart = $now;
    }

    /** 收盤補抓（tech 2.1.5）：交易日 13:31～14:30，fetched_at 早於 13:31 的代表股各抓 1 次 */
    private function closeRefetch(): void
    {
        $d = local_dt();
        $hm = (int)$d->format('Hi');
        if (config('force_market_open') || !is_trading_day($d) || $hm < 1331 || $hm >= 1430) {
            return;
        }
        $cut = day_ts($d->format('Y-m-d'), '13:31');
        foreach ($this->sectorSymbols() as $s) {
            $row = read_quote_row($this->uid, $s);
            if ($row && (int)$row['fetched_at'] >= $cut) {
                continue;
            }
            if (isset($this->last["close:$s"]) && $this->last["close:$s"] >= $cut) {
                continue; // 今天補抓過（抓失敗也不再重試）
            }
            if (rate_used($this->uid) >= (int)config('fugle_rate_limit')) {
                return;
            }
            $this->last["close:$s"] = now_ts();
            $this->restQuote($s);
        }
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
        if (!$this->noWs) {
            $this->ensureWs($focus);
        }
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
        // 5. 收盤補抓（13:31～14:30，額度閒置時）
        $this->closeRefetch();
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
                $this->ws = new WsClient(config('fugle_ws') ?: FUGLE_WS, 10, ca_file());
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
                try {
                    $this->handle(json_decode($raw, true) ?: []);
                } catch (DbBusy $e) {
                    // 資料庫忙碌（撮合拿不到寫入鎖）：這筆推送略過，連線照常；下一筆報價或下一輪會再撮合
                    logmsg("使用者 {$this->uid}：資料庫忙碌，略過一筆推送");
                }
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

const TWSE_FIRST_DAYS = 92;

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
    // 第一次只抓最近 3 個月（約 4 次請求，不會被證交所擋）；更早的往左拖時分頁載入
    $from = $last ? local_dt($last)->format('Y-m-d') : local_dt()->modify('-' . TWSE_FIRST_DAYS . ' days')->format('Y-m-d');
    try {
        $rows = twse_daily($symbol, $from, local_dt()->format('Y-m-d'));
        write_candles(0, $symbol, 'D', daily_rows_to_bars($rows));
        state_clear("dailyerr:$symbol");
        vlog("證交所日 K：$symbol " . count($rows) . ' 筆');
    } catch (DbBusy $e) {
        state_clear($k);   // 資料庫忙碌：下一輪再抓，不要等 30 分鐘
        logmsg("證交所日 K {$symbol}：資料庫忙碌，下一輪重試");
    } catch (UserError $e) {
        state_set("dailyerr:$symbol", $e->getMessage());   // K 線圖顯示原因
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
        [$code, $rows] = http_get_json(config('twse_stock_day_all_url') ?? TWSE_STOCK_DAY_ALL, [], 30);
        if ($code >= 400 || !is_array($rows)) {
            throw new UserError("HTTP $code");
        }
        $parsed = twse_parse_stock_day_all($rows, $today);
        $date = store_stock_day_all($parsed);
        if ($date !== null && $date < $today) {
            // 證交所還沒更新今天的資料：16:00 前 30 分鐘後再試；16:00 後還是舊的 → 今天沒有交易（臨時休市，tech 1.0.2）
            if ((int)$d->format('Hi') < 1600) {
                logmsg("證交所 STOCK_DAY_ALL 還是 {$date} 的資料，30 分鐘後再試");
                return;
            }
            mark_closed_today('no_twse_data');
        }
        state_set('stock_day_all', $today);
        logmsg('證交所 STOCK_DAY_ALL：' . count($parsed) . ' 檔');
        try {
            [$c2, $rows2] = http_get_json(config('twse_companies_url') ?? TWSE_COMPANIES_URL, [], 30);
            if ($c2 < 400 && is_array($rows2)) {
                logmsg('上市公司產業別：' . store_industries(twse_parse_industries($rows2)) . ' 檔');
            }
        } catch (DbBusy $e) {
            throw $e;   // 交給外層：整個重做（收盤資料重寫一次無妨），產業別才不會今天就漏掉
        } catch (Throwable $e) {
            logmsg("上市公司產業別失敗：{$e->getMessage()}");
        }
    } catch (DbBusy $e) {
        state_clear('stock_day_all');   // 資料庫忙碌不是證交所失敗：下一輪就重試，不要等 30 分鐘
        logmsg('證交所 STOCK_DAY_ALL：資料庫忙碌，下一輪重試');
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
                                 ON DUPLICATE KEY UPDATE name = VALUES(name), industry_code = VALUES(industry_code), updated_at = VALUES(updated_at)");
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


// ---------------------------------------------------------------- 沒有 worker 時：網頁請求順便跑

const INLINE_EVERY = 2;   // 同一個人最多每 2 秒跑一次

/** 常駐的 worker.php 正在跑嗎（心跳是 worker 寫的，不是網頁順便跑寫的） */
function cli_worker_alive(): bool
{
    $s = state_get('worker_heartbeat');
    return $s !== null && $s['value'] !== 'inline' && $s['at'] >= now_ts() - 15;
}

/**
 * 沒有常駐 worker 時，由這個使用者自己的請求更新他的行情、撮合他的委託（看盤頁每 3 秒會讀報價，所以會一直被呼叫）。
 * 只處理發出請求的這個人；不開 WebSocket（富果用 REST 輪詢）；證交所全市場收盤（STOCK_DAY_ALL）只有常駐 worker 會抓。
 * config inline_engine = false 可關掉（一定要跑 worker 的部署）。
 */
function engine_inline_tick(int $uid): void
{
    if (config('inline_engine') === false || cli_worker_alive()) {
        return;
    }
    // 同一個人同時有好幾個請求：只讓一個跑
    try {
        $go = tx(function (PDO $pdo) use ($uid) {
            $s = state_get("inline:$uid");
            if ($s !== null && $s['at'] > now_ts() - INLINE_EVERY) {
                return false;
            }
            state_set("inline:$uid", '1');
            state_set('worker_heartbeat', 'inline');
            return true;
        });
    } catch (DbBusy $e) {
        return;   // 別的請求正在寫：這次不跑，下次請求再跑（不讓整個 API 回 503）
    }
    if (!$go) {
        return;
    }
    try {
        $st = db()->prepare('SELECT fugle_key_enc FROM users WHERE id = ?');
        $st->execute([$uid]);
        $enc = $st->fetchColumn() ?: null;
        $st->closeCursor();
        unset($st);
        $key = decrypt_secret($enc);
        if ($key === null && !config('allow_mock')) {
            return;
        }
        $feed = new UserFeed($uid, $key, true);
        $saved = state_get("inline_state:$uid");
        if ($saved !== null) {
            $feed->importState(json_decode($saved['value'], true) ?: []);
        }
        $feed->tick();
        state_set("inline_state:$uid", json_encode($feed->exportState()));
        daily_expire();
        daily_twse_holidays();
        detect_closed_today();
        daily_equity_snapshots(true, $uid);
    } catch (Throwable $e) {
        error_log("[stock] 行情更新（網頁）使用者 {$uid}：" . $e->getMessage());
    }
}

// ---------------------------------------------------------------- 儀表板：休市日、臨時休市、資產快照（tech 1.0.2、1.2）

const TWSE_HOLIDAYS_URL = 'https://openapi.twse.com.tw/v1/holidaySchedule/holidaySchedule';

/** 證交所開休市表：每天一次（任何時段），失敗 6 小時後重試；結果合併存 app_state twse_holidays */
function daily_twse_holidays(): void
{
    $today = local_dt()->format('Y-m-d');
    $done = state_get('twse_holidays_at');
    if ($done && str_starts_with($done['value'], $today)) {
        return;
    }
    $try = state_get('twse_holidays_try');
    if ($try && $try['at'] > now_ts() - 6 * 3600) {
        return;
    }
    $url = config('twse_holidays_url') ?? TWSE_HOLIDAYS_URL; // 測試設成空字串＝不連網
    if ($url === '') {
        return;
    }
    state_set('twse_holidays_try', $today);
    try {
        [$code, $rows] = http_get_json($url, [], 8);
        if ($code >= 400 || !is_array($rows)) {
            throw new UserError("HTTP $code");
        }
        $n = store_twse_holidays(twse_parse_holidays($rows));
        logmsg("證交所開休市表：{$n} 個休市日");
    } catch (Throwable $e) {
        logmsg("證交所開休市表失敗：{$e->getMessage()}（6 小時後重試）");
    }
}

/** 寫入「今天休市」（reason：no_trade_data／no_twse_data／admin） */
function mark_closed_today(string $reason): void
{
    $today = local_dt()->format('Y-m-d');
    state_set('closed_today', json_encode(['date' => $today, 'reason' => $reason]));
    db()->prepare('DELETE FROM equity_snapshots WHERE date = ?')->execute([$today]); // 非交易日不留快照
    market_holidays_reload();
    logmsg("判定今天休市（{$reason}）");
}

/**
 * 臨時休市（颱風）：平日 09:10 後，某個使用者今天 09:00 後從富果抓到的報價 ≥ 3 檔、而且全部不是今天的 → 今天休市。
 * 模擬行情一律是今天，不會觸發。
 */
function detect_closed_today(): void
{
    $d = local_dt();
    if (config('force_market_open') || !is_trading_day($d) || (int)$d->format('Hi') < 910) {
        return;
    }
    $today = $d->format('Y-m-d');
    $st = db()->prepare("SELECT user_id, COUNT(*) AS n, SUM(CASE WHEN trade_date = ? THEN 1 ELSE 0 END) AS today
                         FROM quote_cache WHERE source = 'fugle' AND fetched_at >= ? GROUP BY user_id");
    $st->execute([$today, day_ts($today, '09:00')]);
    foreach ($st->fetchAll() as $r) {
        if ((int)$r['n'] >= 3 && (int)$r['today'] === 0) {
            mark_closed_today('no_trade_data');
            return;
        }
    }
}

/**
 * 資產快照（tech 1.2）：交易日 14:35 後（worker：今天的 STOCK_DAY_ALL 已匯入或過了 16:00）每人寫一筆，一天一次；
 * 網頁順便跑模式只寫發出請求的那個人。
 * 收盤價依序：今天的 daily_value → 今天 13:31 後的報價 → 快取最後價格（partial + 1）。
 */
function daily_equity_snapshots(bool $inline = false, ?int $uid = null): void
{
    $d = local_dt();
    $today = $d->format('Y-m-d');
    $hm = (int)$d->format('Hi');
    if (!is_trading_day($d) || $hm < 1435) {
        return;
    }
    if ($inline) {
        // 網頁順便跑：只寫發出請求的這個人，各自記今天寫過沒（tech 1.2）
        if ($uid === null) {
            return;
        }
        $st = db()->prepare('SELECT 1 FROM equity_snapshots WHERE user_id = ? AND date = ?');
        $st->execute([$uid, $today]);
        if (!$st->fetchColumn()) {
            write_equity_snapshot($uid, $today);
        }
        return;
    }
    $s = state_get('equity_snap');
    if ($s && $s['value'] === $today) {
        return;
    }
    if ($hm < 1600) {
        // 等證交所今天的收盤；最晚 16:00（和「16:00 後還是舊資料＝今天休市」同一個時間，避免休市日先寫了快照）
        $st = db()->prepare('SELECT 1 FROM daily_value WHERE date = ? LIMIT 1');
        $st->execute([$today]);
        if (!$st->fetchColumn()) {
            return;
        }
    }
    $n = 0;
    foreach (db()->query('SELECT user_id FROM sim_accounts')->fetchAll(PDO::FETCH_COLUMN) as $u) {
        write_equity_snapshot((int)$u, $today);
        $n++;
    }
    state_set('equity_snap', $today);
    logmsg("資產快照：{$n} 人");
}

/** 一個人一天的資產快照（REPLACE INTO：同一天重寫） */
function write_equity_snapshot(int $uid, string $date): void
{
    $a = account_row($uid);
    $cash = (int)$a['cash'];
    $realized = array_sum(realized_by_symbol($uid));
    $cut = day_ts($date, '13:31');
    $st = db()->prepare('SELECT symbol, qty_shares, avg_cost FROM positions WHERE user_id = ?');
    $st->execute([$uid]);
    $close = db()->prepare('SELECT close FROM daily_value WHERE date = ? AND symbol = ?');
    $mv = 0;
    $unreal = 0;
    $partial = 0;
    $count = 0;
    foreach ($st->fetchAll() as $p) {
        $sym = $p['symbol'];
        $shares = (int)$p['qty_shares'];
        $count++;
        $close->execute([$date, $sym]);
        $price = $close->fetchColumn();
        $close->closeCursor();
        if ($price === false || $price === null) {
            $q = read_quote_row($uid, $sym);
            $price = $q['price'] ?? null;
            $fresh = $q && $price !== null && ($q['trade_date'] ?? null) === $date && (int)$q['fetched_at'] >= $cut;
            if (!$fresh) {
                $partial++;
            }
        }
        if ($price === null) {
            continue;
        }
        $value = trade_amount((float)$price, $shares);
        $net = $value - calc_fee($value, is_odd($shares)) - calc_tax($value, $sym);
        $mv += $value;
        $unreal += $net - (int)round((float)$p['avg_cost'] * $shares);
    }
    db()->prepare('REPLACE INTO equity_snapshots (user_id, date, equity, cash, market_value, realized, unrealized, positions, partial, created_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$uid, $date, $cash + $mv, $cash, $mv, $realized, $unreal, $count, $partial, now_local()]);
}
