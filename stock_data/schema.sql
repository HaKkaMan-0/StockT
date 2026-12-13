-- 看盤＋模擬下單：SQLite schema（12/12 定案架構）
-- 金額：整數元；價格：REAL；數量：一律存「股」（1 張 = 1000 股）；
-- 時間：ISO 文字（台北時間），K 線與快取時間用 unix 秒（方便比較）。
-- 建庫：php stock_data/seed.php

PRAGMA foreign_keys = ON;

-- ---------------------------------------------------------------- 帳號

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY,
  username TEXT UNIQUE NOT NULL COLLATE NOCASE,
  password_hash TEXT NOT NULL,
  fugle_key_enc TEXT,                              -- AES-256-GCM，解密金鑰在 web root 外的 config.php
  invited_by INTEGER REFERENCES users(id),
  is_admin INTEGER NOT NULL DEFAULT 0,             -- 管理員：看使用者、產生與停用邀請碼（admin.php）
  created_at TEXT NOT NULL
);

-- 舊資料庫的 username 沒有 COLLATE NOCASE：用索引補上不分大小寫的唯一性
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username_nocase ON users(username COLLATE NOCASE);

CREATE TABLE IF NOT EXISTS invite_codes (
  code TEXT PRIMARY KEY,
  created_by INTEGER REFERENCES users(id),         -- NULL = seed.php 產生
  used_by INTEGER REFERENCES users(id),
  used_at TEXT,
  expires_at TEXT NOT NULL,
  disabled_at TEXT,                                -- 管理員停用的時間（停用後不能註冊）
  created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS user_layouts (
  user_id INTEGER NOT NULL REFERENCES users(id),
  device TEXT NOT NULL CHECK (device IN ('desktop', 'mobile')),
  layout TEXT NOT NULL,                            -- JSON：[{id,x,y,w,h,(opts)}]
  schema_version INTEGER NOT NULL DEFAULT 1,
  updated_at TEXT NOT NULL,
  PRIMARY KEY (user_id, device)
);

-- ---------------------------------------------------------------- 行情

CREATE TABLE IF NOT EXISTS symbols (
  symbol TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  market TEXT NOT NULL CHECK (market IN ('TSE', 'OTC')),
  industry_code TEXT NOT NULL DEFAULT '00',        -- 01…38，00 = 無產業
  type TEXT NOT NULL DEFAULT 'EQUITY',             -- EQUITY / ETF / …
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_symbols_industry ON symbols(industry_code);

CREATE TABLE IF NOT EXISTS sectors (
  code TEXT PRIMARY KEY,
  name TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS user_sectors (
  user_id INTEGER NOT NULL REFERENCES users(id),
  industry_code TEXT NOT NULL,
  sort INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, industry_code)
);

CREATE TABLE IF NOT EXISTS daily_value (
  date TEXT NOT NULL,
  symbol TEXT NOT NULL,
  trade_value INTEGER NOT NULL,
  close REAL,
  change REAL,                                     -- 漲跌價差（證交所 STOCK_DAY_ALL 的 Change）
  ex_mark INTEGER NOT NULL DEFAULT 0,              -- 1 = 除權息（Change 欄 X 開頭）
  PRIMARY KEY (date, symbol)
);

-- 每人分開：富果不允許把行情提供給別人
CREATE TABLE IF NOT EXISTS quote_cache (
  user_id INTEGER NOT NULL REFERENCES users(id),
  symbol TEXT NOT NULL,
  price REAL,
  change REAL,
  change_pct REAL,
  open REAL,
  high REAL,
  low REAL,
  prev_close REAL,
  volume INTEGER,                                  -- 張
  bids TEXT,                                       -- JSON [{price,size}]，size 單位：張
  asks TEXT,
  source TEXT NOT NULL DEFAULT 'fugle',            -- fugle / mock
  trade_date TEXT,                                 -- 報價所屬交易日（YYYY-MM-DD）；不是今天就不撮合
  fetched_at INTEGER NOT NULL,                     -- unix 秒
  PRIMARY KEY (user_id, symbol)
);

-- timeframe：1 / 5 / 15 / 60 / D；4H 與週 K 由程式合成。
-- user_id = 0：證交所盤後日 K（公開資料，大家共用）。
CREATE TABLE IF NOT EXISTS candles (
  user_id INTEGER NOT NULL,
  symbol TEXT NOT NULL,
  timeframe TEXT NOT NULL CHECK (timeframe IN ('1', '5', '15', '60', 'D')),
  ts INTEGER NOT NULL,                             -- K 棒開始時間（unix 秒）；日 K 為當天 00:00 台北時間
  open REAL NOT NULL, high REAL NOT NULL, low REAL NOT NULL, close REAL NOT NULL,
  volume INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, symbol, timeframe, ts)
);

-- ---------------------------------------------------------------- 自選股

CREATE TABLE IF NOT EXISTS watchlist (
  user_id INTEGER NOT NULL REFERENCES users(id),
  symbol TEXT NOT NULL,
  sort INTEGER NOT NULL DEFAULT 0,
  added_at TEXT NOT NULL,
  PRIMARY KEY (user_id, symbol)
);

-- ---------------------------------------------------------------- 模擬交易

CREATE TABLE IF NOT EXISTS sim_accounts (
  user_id INTEGER PRIMARY KEY REFERENCES users(id),
  initial_cash INTEGER NOT NULL,
  cash INTEGER NOT NULL,                           -- 含圈存；可用 = cash − SUM(未結束買單的 orders.reserved)
  reset_at TEXT
);

-- 與定案的差異：
--   status 多一個 EXPIRED（13:30 未成交自動失效），和使用者撤單 CANCELLED 分開
--   reserved：下單時實際圈住的金額（買單），之後不重算；成交、撤單、失效後這張單就不再計入圈存
CREATE TABLE IF NOT EXISTS orders (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL REFERENCES users(id),
  symbol TEXT NOT NULL,
  side TEXT NOT NULL CHECK (side IN ('B', 'S')),
  type TEXT NOT NULL CHECK (type IN ('LIMIT', 'MARKET')),
  price REAL,                                      -- 市價單為 NULL
  qty_shares INTEGER NOT NULL CHECK (qty_shares > 0),
  filled_shares INTEGER NOT NULL DEFAULT 0,
  reserved INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'PENDING'
    CHECK (status IN ('PENDING', 'PARTIAL', 'FILLED', 'CANCELLED', 'EXPIRED')),
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_orders_symbol_status ON orders(symbol, status);
CREATE INDEX IF NOT EXISTS idx_orders_user ON orders(user_id, id);

CREATE TABLE IF NOT EXISTS fills (
  id INTEGER PRIMARY KEY,
  order_id INTEGER NOT NULL REFERENCES orders(id),
  user_id INTEGER NOT NULL REFERENCES users(id),
  symbol TEXT NOT NULL,
  side TEXT NOT NULL CHECK (side IN ('B', 'S')),
  price REAL NOT NULL,
  qty_shares INTEGER NOT NULL,
  fee INTEGER NOT NULL,
  tax INTEGER NOT NULL,
  filled_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_fills_user ON fills(user_id, id);

CREATE TABLE IF NOT EXISTS positions (
  user_id INTEGER NOT NULL REFERENCES users(id),
  symbol TEXT NOT NULL,
  qty_shares INTEGER NOT NULL,
  avg_cost REAL NOT NULL,                          -- 含買進手續費
  PRIMARY KEY (user_id, symbol)
);

-- ---------------------------------------------------------------- 紀錄（期末不做介面，表先留著）

CREATE TABLE IF NOT EXISTS trade_notes (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL REFERENCES users(id),
  fill_id INTEGER REFERENCES fills(id),
  body TEXT,
  mood TEXT,
  tags TEXT,
  created_at TEXT NOT NULL
);

-- ---------------------------------------------------------------- 輔助（定案沒有，worker 需要）

-- 畫面上的模組要哪些資料：kind = focus（看盤那檔，WebSocket）/ quote（輪詢報價）/ candles（K 線）
-- 瀏覽器讀 API 時寫入；worker 只抓最近 2 分鐘內有人要的資料。
CREATE TABLE IF NOT EXISTS worker_requests (
  user_id INTEGER NOT NULL REFERENCES users(id),
  kind TEXT NOT NULL CHECK (kind IN ('focus', 'quote', 'candles')),
  symbol TEXT NOT NULL,
  timeframe TEXT NOT NULL DEFAULT '',
  requested_at INTEGER NOT NULL,
  PRIMARY KEY (user_id, kind, symbol, timeframe)
);

-- 每人過去 60 秒呼叫富果 REST 的次數（免費方案每分鐘 60 次）
CREATE TABLE IF NOT EXISTS api_calls (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL,
  ts INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_api_calls_user_ts ON api_calls(user_id, ts);

-- 系統狀態：worker 心跳、最後一次收盤作業等
CREATE TABLE IF NOT EXISTS app_state (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at INTEGER NOT NULL
);

-- ---------------------------------------------------------------- 歷史資料與繪圖

-- 往前載入更久遠的 K 線：前端要更早的資料而資料庫不夠時記一筆，worker 依額度分段去抓
CREATE TABLE IF NOT EXISTS history_requests (
  user_id INTEGER NOT NULL,
  symbol TEXT NOT NULL,
  timeframe TEXT NOT NULL,                         -- 實際存的刻度：1 / 5 / 15 / 60 / D
  before_ts INTEGER NOT NULL,                      -- 要這個時間（unix 秒）以前的資料
  requested_at INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'done')),
  PRIMARY KEY (user_id, symbol, timeframe, before_ts)
);

-- 繪圖：每位使用者 × 每檔股票，用時間與價格定位，不分刻度
CREATE TABLE IF NOT EXISTS drawings (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL,
  symbol TEXT NOT NULL,
  name TEXT NOT NULL,                              -- segment / horizontalStraightLine / stRect / fibonacciLine / stDateRange
  points TEXT NOT NULL,                            -- JSON [{timestamp(毫秒), value}]
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_drawings_user_symbol ON drawings(user_id, symbol);

-- 儀表板 d-equity：每個交易日收盤後（14:35 後）每人一筆資產快照
CREATE TABLE IF NOT EXISTS equity_snapshots (
  user_id INTEGER NOT NULL REFERENCES users(id),
  date TEXT NOT NULL,                              -- 交易日 YYYY-MM-DD（台北）
  equity INTEGER NOT NULL,                         -- cash + market_value（同 account_summary）
  cash INTEGER NOT NULL,
  market_value INTEGER NOT NULL,
  realized INTEGER NOT NULL,
  unrealized INTEGER NOT NULL,
  positions INTEGER NOT NULL,                      -- 持股檔數
  partial INTEGER NOT NULL DEFAULT 0,              -- 有幾檔不是用當天收盤價
  created_at TEXT NOT NULL,
  PRIMARY KEY (user_id, date)
);
