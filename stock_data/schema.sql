-- 看盤＋模擬下單：MySQL / MariaDB schema（MySQL 5.7+、MariaDB 10.4+，InnoDB、utf8mb4）
-- 金額：整數元（BIGINT）。價格：DOUBLE。數量：一律存「股」（1 張 = 1000 股）。
-- 時間：文字 YYYY-MM-DD HH:MM:SS（台北時間，由 PHP 產生），K 線與快取時間用 unix 秒（方便比較）。
-- 建庫：php stock_data/seed.php（會自動建立資料庫），或在 phpMyAdmin 匯入打包出來的 stockt.sql。
-- 這個檔案不寫 CREATE DATABASE、USE：資料庫名稱來自 config.php 的 db_name。
-- 注意：註解裡不要用半形分號（run_sql_file 依「行尾分號」切句）。
-- key、change 是 MySQL 保留字，所有 SQL 都要加反引號。

-- ---------------------------------------------------------------- 帳號

CREATE TABLE IF NOT EXISTS users (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(32) NOT NULL,                   -- 不分大小寫（utf8mb4_unicode_ci）
  password_hash VARCHAR(255) NOT NULL,
  fugle_key_enc TEXT,                              -- AES-256-GCM，解密金鑰在 web root 外的 config.php
  invited_by BIGINT NULL,
  is_admin TINYINT NOT NULL DEFAULT 0,             -- 管理員：看使用者、產生與停用邀請碼（admin.php）
  created_at VARCHAR(32) NOT NULL,
  UNIQUE KEY uq_users_username (username),
  CONSTRAINT fk_users_invited_by FOREIGN KEY (invited_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invite_codes (
  code VARCHAR(32) NOT NULL PRIMARY KEY,
  created_by BIGINT NULL,                          -- NULL = seed.php 產生
  used_by BIGINT NULL,
  used_at VARCHAR(32),
  expires_at VARCHAR(32) NOT NULL,
  disabled_at VARCHAR(32),                         -- 管理員停用的時間（停用後不能註冊）
  created_at VARCHAR(32) NOT NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (used_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_layouts (
  user_id BIGINT NOT NULL,
  device VARCHAR(16) NOT NULL CHECK (device IN ('desktop', 'mobile')),
  layout TEXT NOT NULL,                            -- JSON：[{id,x,y,w,h,(opts)}]
  schema_version INT NOT NULL DEFAULT 1,
  updated_at VARCHAR(32) NOT NULL,
  PRIMARY KEY (user_id, device),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- 行情

CREATE TABLE IF NOT EXISTS symbols (
  symbol VARCHAR(16) NOT NULL PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  market VARCHAR(8) NOT NULL CHECK (market IN ('TSE', 'OTC')),
  industry_code VARCHAR(8) NOT NULL DEFAULT '00',  -- 01…38，00 = 無產業
  type VARCHAR(16) NOT NULL DEFAULT 'EQUITY',      -- EQUITY / ETF / …
  updated_at VARCHAR(32) NOT NULL,
  KEY idx_symbols_industry (industry_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sectors (
  code VARCHAR(8) NOT NULL PRIMARY KEY,
  name VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_sectors (
  user_id BIGINT NOT NULL,
  industry_code VARCHAR(8) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, industry_code),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS daily_value (
  date VARCHAR(10) NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  trade_value BIGINT NOT NULL,                     -- 例：33,630,782,614，超過 INT
  close DOUBLE,
  `change` DOUBLE,                                 -- 漲跌價差（證交所 STOCK_DAY_ALL 的 Change）
  ex_mark TINYINT NOT NULL DEFAULT 0,              -- 1 = 除權息（Change 欄 X 開頭）
  PRIMARY KEY (date, symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 每人分開：富果不允許把行情提供給別人
CREATE TABLE IF NOT EXISTS quote_cache (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  price DOUBLE,
  `change` DOUBLE,
  change_pct DOUBLE,
  open DOUBLE,
  high DOUBLE,
  low DOUBLE,
  prev_close DOUBLE,
  volume BIGINT,                                   -- 張
  bids TEXT,                                       -- JSON [{price,size}]，size 單位：張
  asks TEXT,
  source VARCHAR(16) NOT NULL DEFAULT 'fugle',     -- fugle / mock
  trade_date VARCHAR(10),                          -- 報價所屬交易日（YYYY-MM-DD），不是今天就不撮合
  fetched_at BIGINT NOT NULL,                      -- unix 秒
  PRIMARY KEY (user_id, symbol),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- timeframe：1 / 5 / 15 / 60 / D。4H 與週 K 由程式合成。
-- user_id = 0：證交所盤後日 K（公開資料，大家共用，沒有外鍵）。
CREATE TABLE IF NOT EXISTS candles (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  timeframe VARCHAR(4) NOT NULL CHECK (timeframe IN ('1', '5', '15', '60', 'D')),
  ts BIGINT NOT NULL,                              -- K 棒開始時間（unix 秒），日 K 為當天 00:00 台北時間
  open DOUBLE NOT NULL,
  high DOUBLE NOT NULL,
  low DOUBLE NOT NULL,
  close DOUBLE NOT NULL,
  volume BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, symbol, timeframe, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- 自選股

CREATE TABLE IF NOT EXISTS watchlist (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  added_at VARCHAR(32) NOT NULL,
  PRIMARY KEY (user_id, symbol),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- 模擬交易

CREATE TABLE IF NOT EXISTS sim_accounts (
  user_id BIGINT NOT NULL PRIMARY KEY,
  initial_cash BIGINT NOT NULL,
  cash BIGINT NOT NULL,                            -- 含圈存。可用 = cash − SUM(未結束買單的 orders.reserved)
  reset_at VARCHAR(32),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 與定案的差異：
--   status 多一個 EXPIRED（13:30 未成交自動失效），和使用者撤單 CANCELLED 分開
--   reserved：下單時實際圈住的金額（買單），之後不重算。成交、撤單、失效後這張單就不再計入圈存
CREATE TABLE IF NOT EXISTS orders (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  side VARCHAR(1) NOT NULL CHECK (side IN ('B', 'S')),
  type VARCHAR(8) NOT NULL CHECK (type IN ('LIMIT', 'MARKET')),
  price DOUBLE,                                    -- 市價單為 NULL
  qty_shares BIGINT NOT NULL CHECK (qty_shares > 0),
  filled_shares BIGINT NOT NULL DEFAULT 0,
  reserved BIGINT NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'PENDING'
    CHECK (status IN ('PENDING', 'PARTIAL', 'FILLED', 'CANCELLED', 'EXPIRED')),
  created_at VARCHAR(32) NOT NULL,
  updated_at VARCHAR(32) NOT NULL,
  KEY idx_orders_symbol_status (symbol, status),
  KEY idx_orders_user (user_id, id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fills (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  side VARCHAR(1) NOT NULL CHECK (side IN ('B', 'S')),
  price DOUBLE NOT NULL,
  qty_shares BIGINT NOT NULL,
  fee BIGINT NOT NULL,
  tax BIGINT NOT NULL,
  filled_at VARCHAR(32) NOT NULL,
  KEY idx_fills_user (user_id, id),
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS positions (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  qty_shares BIGINT NOT NULL,
  avg_cost DOUBLE NOT NULL,                        -- 含買進手續費
  PRIMARY KEY (user_id, symbol),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- 紀錄（期末不做介面，表先留著）

CREATE TABLE IF NOT EXISTS trade_notes (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  fill_id BIGINT NULL,
  body TEXT,
  mood TEXT,
  tags TEXT,
  created_at VARCHAR(32) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (fill_id) REFERENCES fills(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- 輔助（定案沒有，worker 需要）

-- 畫面上的模組要哪些資料：kind = focus（看盤那檔，WebSocket）/ quote（輪詢報價）/ candles（K 線）
-- 瀏覽器讀 API 時寫入。worker 只抓最近 2 分鐘內有人要的資料。
CREATE TABLE IF NOT EXISTS worker_requests (
  user_id BIGINT NOT NULL,
  kind VARCHAR(16) NOT NULL CHECK (kind IN ('focus', 'quote', 'candles')),
  symbol VARCHAR(16) NOT NULL,
  timeframe VARCHAR(4) NOT NULL DEFAULT '',
  requested_at BIGINT NOT NULL,
  PRIMARY KEY (user_id, kind, symbol, timeframe),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 每人過去 60 秒呼叫富果 REST 的次數（免費方案每分鐘 60 次）
CREATE TABLE IF NOT EXISTS api_calls (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  ts BIGINT NOT NULL,
  KEY idx_api_calls_user_ts (user_id, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 系統狀態：worker 心跳、最後一次收盤作業、網頁順便跑行情的引擎狀態（JSON）等
CREATE TABLE IF NOT EXISTS app_state (
  `key` VARCHAR(100) NOT NULL PRIMARY KEY,
  value MEDIUMTEXT NOT NULL,
  updated_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- 歷史資料與繪圖

-- 往前載入更久遠的 K 線：前端要更早的資料而資料庫不夠時記一筆，worker 依額度分段去抓
CREATE TABLE IF NOT EXISTS history_requests (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  timeframe VARCHAR(4) NOT NULL,                   -- 實際存的刻度：1 / 5 / 15 / 60 / D
  before_ts BIGINT NOT NULL,                       -- 要這個時間（unix 秒）以前的資料
  requested_at BIGINT NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'done')),
  PRIMARY KEY (user_id, symbol, timeframe, before_ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 繪圖：每位使用者 × 每檔股票，用時間與價格定位，不分刻度
CREATE TABLE IF NOT EXISTS drawings (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  name VARCHAR(40) NOT NULL,                       -- segment / horizontalStraightLine / stRect / fibonacciLine / stDateRange
  points TEXT NOT NULL,                            -- JSON [{timestamp(毫秒), value}]
  created_at VARCHAR(32) NOT NULL,
  updated_at VARCHAR(32) NOT NULL,
  KEY idx_drawings_user_symbol (user_id, symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 儀表板 d-equity：每個交易日收盤後（14:35 後）每人一筆資產快照
CREATE TABLE IF NOT EXISTS equity_snapshots (
  user_id BIGINT NOT NULL,
  date VARCHAR(10) NOT NULL,                       -- 交易日 YYYY-MM-DD（台北）
  equity BIGINT NOT NULL,                          -- cash + market_value（同 account_summary）
  cash BIGINT NOT NULL,
  market_value BIGINT NOT NULL,
  realized BIGINT NOT NULL,
  unrealized BIGINT NOT NULL,
  positions INT NOT NULL,                          -- 持股檔數
  partial INT NOT NULL DEFAULT 0,                  -- 有幾檔不是用當天收盤價
  created_at VARCHAR(32) NOT NULL,
  PRIMARY KEY (user_id, date),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
