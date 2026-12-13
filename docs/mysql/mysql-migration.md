# StockT：資料庫從 SQLite 改成 MySQL（MariaDB）修改說明（v1 草稿）

PM：Claude（交給老師的那條工作）　對象：實作 session「期末網站規劃」　基準：branch `claude/determined-sagan-vhmbsu` @ 60f1b0c（已含跑馬燈修正 f95f80d、78face6、60f1b0c）
狀態：v3（技術總監、美術總監各退回 2 次；第 2 輪的意見已由 PM 照改，依規定不再送第 3 輪審查，標 ★ 的段落是第 2 輪後的修改）

---

## 0. 為什麼要改、老師怎麼打開

- Josh 12-13 說：老師都是打開 phpMyAdmin 去設定，或直接改 config 檔；**要用 MySQL**。
- 老師的流程：拿到我們的資料夾（＋帳號密碼），在 XAMPP 啟動 Apache 和 MySQL，開 `http://localhost:8080/<資料夾名稱>`。
- 所以老師版要變成：資料夾 ＋ 一個 phpMyAdmin 可以直接匯入的 `stockt.sql` ＋ 帳號檔。老師匯入一次，就能登入。

## 1. 範圍

要做：
1. 網站、worker、seed.php、測試全部改用 MySQL／MariaDB（PDO `pdo_mysql`），**不再保留 SQLite**（兩套都支援會讓測試和維護加倍，期末用不到）。
2. `schema.sql` 改寫成 MySQL 語法（§4）。
3. 約 30 處 SQLite 專用寫法逐一改掉（§5）。
4. `tx()` 改成 MySQL 交易＋具名鎖，保住現在「同一時間只有一個寫入交易」的效果（§6）。
5. 連不上資料庫時的說明畫面（§7）。
6. 打包流程產生 `stockt.sql`（含收盤資料、管理員、邀請碼），`給老師的說明.txt` 改成 phpMyAdmin 匯入步驟（§8）。
7. 測試改成跑在 MariaDB 上（§10）。
8. INSTALL.md 跟著改（完整安裝版、免安裝版）。

不做：資料從舊 SQLite 搬到 MySQL（沒有正式使用者資料，重建即可）、PHP 版本檢查（之前決定不做）。

目標環境：XAMPP 8.x（PHP 8.1+、**MariaDB 10.4 以上**，phpMyAdmin 5.x）。寫法要同時能在 MySQL 8 跑，但以 MariaDB 為準。

## 2. 已經決定的事

| # | 決定 | 理由 |
|---|---|---|
| D1 | 只支援 MySQL／MariaDB | 見 §1 |
| D2 | 資料庫名稱在打包時由資料夾名產生：轉小寫、只留 `[a-z0-9_]`，不是 `stockt` 開頭就加 `stockt_`，總長 ≤ 64（資料夾 `stockt` → `stockt`；`group3` → `stockt_group3`）；可用 `--db=名稱` 指定。固定寫進 config.php 和 stockt.sql，網站執行時**不讀**資料夾名 | 老師電腦上可能有很多組的資料庫；老師改資料夾名也不會壞 |
| D9 | 「打包標記」：每次打包產生隨機 build id，寫進 config.php 的 `build_id`，也寫在 stockt.sql **最後一句**（`app_state` 的 `stockt_build`）。網站比對兩者，不符或不存在就顯示 E6 | 撞到別組同名資料庫、匯入做到一半中斷、匯入到舊版 sql，都能被抓出來 |
| D3 | 連線預設 `127.0.0.1`、3306、`root`、空密碼（XAMPP 預設） | 老師多半沒改過 |
| D4 | 時間欄位維持字串（`VARCHAR`，PHP 產生 `Y-m-d H:i:s`），unix 秒維持整數 | 不動程式邏輯，避免時區問題 |
| D5 | 新增／覆寫用 `REPLACE INTO`；略過重複用 `INSERT … ON DUPLICATE KEY UPDATE <主鍵> = <主鍵>`，**不用 `INSERT IGNORE`** | `INSERT IGNORE` 會把長度超過、外鍵錯誤也一起吞掉變成警告 |
| D6 | upsert 用 `ON DUPLICATE KEY UPDATE x = VALUES(x)`，不用 MySQL 8 的 `AS new` 別名 | MariaDB 不支援 `AS new` |
| D7 | PDO 關掉模擬預處理（`ATTR_EMULATE_PREPARES = false`） | `LIMIT ?` 才能綁字串以外的值；取回的數字是 int／float |
| D8 | 老師版邀請碼有效天數改 90 天（打包參數 `--invite-days`，預設 90） | 批改日期還不知道，30 天可能在一月中就過期 |

## 3. 連線與設定

### 3.1 config.example.php

拿掉 `db_path`，加上（放在檔案最上面，註解寫清楚哪些可以改）：

```php
// ── 資料庫（MySQL / MariaDB）：你的 MySQL 帳密跟 XAMPP 預設不同時，只要改這幾行 ──
'db_host' => '127.0.0.1',   // 一般不用改
'db_port' => 3306,          // XAMPP 的 MySQL 改過埠號才要改
'db_name' => 'stockt',      // 要跟 stockt.sql 建立的資料庫名稱一樣（預設 stockt）
'db_user' => 'root',        // XAMPP 預設 root
'db_pass' => '',            // XAMPP 預設沒有密碼；有設密碼就填在引號裡
// ── 以下不要改 ──
'build_id' => '',           // 不要改：用來確認資料庫是這份網站附的版本（完整安裝版留空，不檢查）
```

`config()` 的預設值也補上這五個（缺的時候用 XAMPP 預設）。`force_market_open` 的註解 60f1b0c 已改好，不用動。

### 3.2 db()

```php
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        if (!extension_loaded('pdo_mysql')) { setup_error(...見 §7 E1...); }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                       config('db_host'), (int)config('db_port'), config('db_name'));
        try {
            $pdo = new PDO($dsn, config('db_user'), config('db_pass'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::ATTR_TIMEOUT => 3,                 // 連線逾時（秒）
            ]);
        } catch (PDOException $e) {
            db_setup_error($e);                        // 依錯誤碼顯示 §7 的畫面，不印密碼
        }
        $pdo->exec("SET time_zone = '+08:00'");       // 目前沒用到 NOW()，保險
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    }
    return $pdo;
}
```

- `sql_mode` 固定下來，不受老師 MySQL 的全域設定影響（XAMPP 的 MariaDB 預設比 MySQL 8 寬鬆）。
- 第一次 `db()` 連上後依 §7 的判斷順序檢查（有沒有表、打包標記），只在網頁請求檢查一次，CLI（seed.php）不擋。
- `db_setup_error()` 依 `$e->errorInfo[1]`／`getCode()` 分辨：2002／2003（連不到）、1045／1044（帳密或權限）、1049（沒有這個資料庫）、其他。

## 4. schema.sql（MySQL 版全文）

型別對照：`INTEGER` → `BIGINT`（全部，外鍵兩邊型別才一致；金額、成交值、成交量、unix 秒都可能超過 INT）；`INTEGER PRIMARY KEY` 的 id → `BIGINT AUTO_INCREMENT PRIMARY KEY`；`REAL` → `DOUBLE`（不要 DECIMAL，PDO 會回字串）；有當主鍵／索引的 `TEXT` → `VARCHAR(n)`；其他長文字 → `TEXT`，`app_state.value` 用 `MEDIUMTEXT`（存 inline 引擎狀態 JSON）。
保留字：`key`、`change` 在 MySQL 是保留字，**schema 和所有 SQL 都要加反引號**（PHP 陣列的鍵名不變）。
不分大小寫：整個資料庫用 `utf8mb4_unicode_ci`，帳號唯一索引自然不分大小寫，`COLLATE NOCASE` 全部拿掉。
schema.sql 不寫 `CREATE DATABASE`／`USE`（名稱來自 config）；打包時由匯出工具加在 stockt.sql 前面（§8）。

```sql
-- StockT 資料表（MySQL 5.7+ / MariaDB 10.4+）。InnoDB、utf8mb4
CREATE TABLE IF NOT EXISTS users (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(32) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  fugle_key_enc TEXT,
  invited_by BIGINT NULL,
  is_admin TINYINT NOT NULL DEFAULT 0,
  created_at VARCHAR(32) NOT NULL,
  UNIQUE KEY uq_users_username (username),
  CONSTRAINT fk_users_invited_by FOREIGN KEY (invited_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invite_codes (
  code VARCHAR(32) NOT NULL PRIMARY KEY,
  created_by BIGINT NULL,
  used_by BIGINT NULL,
  used_at VARCHAR(32),
  expires_at VARCHAR(32) NOT NULL,
  disabled_at VARCHAR(32),
  created_at VARCHAR(32) NOT NULL,
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (used_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_layouts (
  user_id BIGINT NOT NULL,
  device VARCHAR(16) NOT NULL CHECK (device IN ('desktop', 'mobile')),
  layout TEXT NOT NULL,
  schema_version INT NOT NULL DEFAULT 1,
  updated_at VARCHAR(32) NOT NULL,
  PRIMARY KEY (user_id, device),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS symbols (
  symbol VARCHAR(16) NOT NULL PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  market VARCHAR(8) NOT NULL CHECK (market IN ('TSE', 'OTC')),
  industry_code VARCHAR(8) NOT NULL DEFAULT '00',
  type VARCHAR(16) NOT NULL DEFAULT 'EQUITY',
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
  trade_value BIGINT NOT NULL,            -- 例：33,630,782,614，超過 INT
  close DOUBLE,
  `change` DOUBLE,
  PRIMARY KEY (date, symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quote_cache (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  price DOUBLE, `change` DOUBLE, change_pct DOUBLE,
  open DOUBLE, high DOUBLE, low DOUBLE, prev_close DOUBLE,
  volume BIGINT,
  bids TEXT, asks TEXT,
  source VARCHAR(16) NOT NULL DEFAULT 'fugle',
  trade_date VARCHAR(10),
  fetched_at BIGINT NOT NULL,
  PRIMARY KEY (user_id, symbol),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candles (
  user_id BIGINT NOT NULL,                 -- 0 = 全站共用（沒有外鍵）
  symbol VARCHAR(16) NOT NULL,
  timeframe VARCHAR(4) NOT NULL CHECK (timeframe IN ('1', '5', '15', '60', 'D')),
  ts BIGINT NOT NULL,
  open DOUBLE NOT NULL, high DOUBLE NOT NULL, low DOUBLE NOT NULL, close DOUBLE NOT NULL,
  volume BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, symbol, timeframe, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS watchlist (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  added_at VARCHAR(32) NOT NULL,
  PRIMARY KEY (user_id, symbol),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sim_accounts (
  user_id BIGINT NOT NULL PRIMARY KEY,
  initial_cash BIGINT NOT NULL,
  cash BIGINT NOT NULL,
  reset_at VARCHAR(32),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  side VARCHAR(1) NOT NULL CHECK (side IN ('B', 'S')),
  type VARCHAR(8) NOT NULL CHECK (type IN ('LIMIT', 'MARKET')),
  price DOUBLE,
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
  avg_cost DOUBLE NOT NULL,
  PRIMARY KEY (user_id, symbol),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trade_notes (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  fill_id BIGINT NULL,
  body TEXT, mood TEXT, tags TEXT,
  created_at VARCHAR(32) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (fill_id) REFERENCES fills(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS worker_requests (
  user_id BIGINT NOT NULL,
  kind VARCHAR(16) NOT NULL CHECK (kind IN ('focus', 'quote', 'candles')),
  symbol VARCHAR(16) NOT NULL,
  timeframe VARCHAR(4) NOT NULL DEFAULT '',
  requested_at BIGINT NOT NULL,
  PRIMARY KEY (user_id, kind, symbol, timeframe),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_calls (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  ts BIGINT NOT NULL,
  KEY idx_api_calls_user_ts (user_id, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_state (
  `key` VARCHAR(100) NOT NULL PRIMARY KEY,
  value MEDIUMTEXT NOT NULL,
  updated_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS history_requests (
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  timeframe VARCHAR(4) NOT NULL,
  before_ts BIGINT NOT NULL,
  requested_at BIGINT NOT NULL,
  status VARCHAR(8) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'done')),
  PRIMARY KEY (user_id, symbol, timeframe, before_ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS drawings (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  symbol VARCHAR(16) NOT NULL,
  name VARCHAR(40) NOT NULL,
  points TEXT NOT NULL,
  created_at VARCHAR(32) NOT NULL,
  updated_at VARCHAR(32) NOT NULL,
  KEY idx_drawings_user_symbol (user_id, symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

注意：保留原 schema 裡的中文註解（上面為了短省略了）。實作時請對照原檔，**欄位不能少**。VARCHAR 長度要對照程式的驗證（帳號 3–20 字、代號、圖形名稱）；strict 模式下超長會直接報錯，測試要涵蓋。

## 5. 逐處修改（行號以 60f1b0c 為準）

| 位置 | 現在 | 改成 |
|---|---|---|
| `_bootstrap.php:66–86` db() | `sqlite:`、PRAGMA busy_timeout／WAL／foreign_keys、檢查 pdo_sqlite | §3.2 |
| `_bootstrap.php:92–138` migrate_schema() | `sqlite_master`、`PRAGMA table_info` 補舊欄位 | **整段刪除**（MySQL 一律全新建立，schema.sql 是唯一來源）；改成 `schema_ready(): bool`（`SHOW TABLES LIKE 'users'`） |
| `_bootstrap.php:142–` tx() | `BEGIN IMMEDIATE` | §6 |
| `_bootstrap.php:231` 註解 | 「SQLite 的 CURRENT_TIMESTAMP 是 UTC」 | 改成「寫入時間一律由 PHP 給（台北時間）」 |
| `_layout.php:120` | `INSERT OR REPLACE INTO user_layouts` | `REPLACE INTO user_layouts` |
| `_market.php:721` store_stock_day_all() | `INSERT OR REPLACE INTO daily_value (…, change)` | `REPLACE INTO daily_value (date, symbol, trade_value, close, \`change\`)` |
| `_market.php:722–723` | `INSERT INTO symbols … ON CONFLICT(symbol) DO UPDATE SET name = excluded.name, updated_at = excluded.updated_at` | `… ON DUPLICATE KEY UPDATE name = VALUES(name), updated_at = VALUES(updated_at)` |
| `_market.php:725` | `INSERT OR REPLACE INTO candles` | `REPLACE INTO candles` |
| `_market.php:814` mock_real_closes() | `SELECT date, close, change FROM daily_value` | `SELECT date, close, \`change\` FROM daily_value`（注意：這段包在 try/catch，**語法錯會被吞掉、默默回空陣列**，模擬價就不再對齊真實收盤；一定要有測試）|
| `_ticker.php:59` | `SELECT d.symbol, d.close, d.change, …` | `d.\`change\``（這裡錯了跑馬燈整條會壞）|
| `_engine.php:585–586` | `ON CONFLICT(symbol) DO UPDATE SET name = excluded.name, industry_code = excluded.industry_code, updated_at = excluded.updated_at` | `ON DUPLICATE KEY UPDATE name = VALUES(name), industry_code = VALUES(industry_code), updated_at = VALUES(updated_at)` |
| `_market.php:165` | `SELECT value, updated_at FROM app_state WHERE key = ?` | `… WHERE \`key\` = ?` |
| `_market.php:173` | `INSERT OR REPLACE INTO app_state (key, value, updated_at)` | `REPLACE INTO app_state (\`key\`, value, updated_at)` |
| `_market.php:225` | `INSERT OR REPLACE INTO worker_requests` | `REPLACE INTO worker_requests` |
| `_market.php:314` | `INSERT OR REPLACE INTO quote_cache (… change …)` | `REPLACE INTO quote_cache (…, \`change\`, …)` |
| `_market.php:319` | `INSERT OR IGNORE INTO symbols` | `INSERT INTO symbols … ON DUPLICATE KEY UPDATE symbol = symbol` |
| `_market.php:386` | `INSERT OR REPLACE INTO candles` | `REPLACE INTO candles` |
| `_history.php:98–100` | `ON CONFLICT(user_id, symbol, timeframe, before_ts) DO UPDATE SET requested_at = excluded.requested_at` | `ON DUPLICATE KEY UPDATE requested_at = VALUES(requested_at)`（**注意**：原本衝突時 status 不變；照抄，不要改成重設 pending，除非技術總監另有意見） |
| `watchlist.php:24–26` | `INSERT OR IGNORE … VALUES (?, ?, (SELECT COALESCE(MAX(sort), -1) + 1 FROM watchlist WHERE user_id = ?), ?)` | MySQL 不允許 INSERT 的 VALUES 子查詢讀同一張表（錯誤 1093）。整個 add 包進 `tx()`：先 `SELECT COALESCE(MAX(sort), -1) + 1`，再 `INSERT … ON DUPLICATE KEY UPDATE symbol = symbol`。上限檢查（COUNT）也移進同一個 tx |
| `_auth.php:29` | `INSERT OR IGNORE INTO user_sectors` | `INSERT … ON DUPLICATE KEY UPDATE sort = sort` |
| `_auth.php:39`、`login.php:23` | `WHERE username = ? COLLATE NOCASE` | `WHERE username = ?`（欄位 collation 已不分大小寫） |
| `_market.php:254/255/428`、`_ticker.php:34/42`、`_admin.php:57`、`_history.php:61/107` | `LIMIT ?` | 不用改字串，但因 D7 關掉模擬預處理後才能用；傳入值要是 int（`(int)$n`）。測試要跑到每一處 |
| `lastInsertId()`（`_drawings.php:56`、`_trade.php:170`、`_auth.php:22`） | — | 可照用；回傳字串，用的地方要 `(int)` |
| 所有寫 `change` 欄位、讀 `d.change` 的 SQL | `change` | 加反引號。`grep -nw change` 全部檢查（含 `_ticker.php` 的跑馬燈查詢）|
| 所有寫 `key` 欄位的 SQL | `key` | 加反引號 |
| `settings.php:29` | `DELETE FROM app_state WHERE key = ?` | `` … WHERE `key` = ? ``（沒改的話設定頁整頁 1064 語法錯）|
| `settings.php:89` | `SELECT value, updated_at FROM app_state WHERE key = ?` | `` … WHERE `key` = ? `` |
| `tests/entry_test.php:27` | `INSERT INTO daily_value (…, change)` | `` `change` `` |
| `_trade.php:330` expire_orders() | tx() 外直接 UPDATE orders | 包進 `tx()`（見 §6 規則）|
| fill_order 的 orders UPDATE（`_trade.php:244`，目前是最後一句） | 依 id 更新 | ★移到函式最前面，加 `AND status IN ('PENDING','PARTIAL')`，`rowCount() === 0` 就直接 return，不扣款、不建成交 |
| ★`tests/auth_test.php:28` | 子查詢沒有別名（MySQL 1248），且 MariaDB 會忽略子查詢裡的 ORDER BY | 改成 `GROUP_CONCAT(industry_code ORDER BY sort)` |
| `README.md`、`tools/make-zip.sh` | 寫 SQLite、`.sqlite`、`pdo_sqlite` | 改成 MySQL 的說法；make-zip.sh 的排除清單保留 `\.sqlite`（防止舊檔被打包）|
| `stock_data/worker.php:48` | `PRAGMA journal_mode = WAL` | 刪除 |
| `stock_data/worker.php:50` | `migrate_schema()` | 刪除；改成 `schema_ready()` 不成立就印「請先匯入資料庫」結束 |
| `stock_data/seed.php` | 見 §9（含 60f1b0c 新增的 `seed.php twse` 子指令，照用，只是寫進 MySQL） | |
| `tests/market_test.php:116` | `INSERT OR REPLACE INTO symbols` | `REPLACE INTO symbols` |
| `tests/_setup.php` | 暫存 SQLite | §10 |

完成後兩個 grep 都要 0 筆（README.md、INSTALL.md 的說明文字也要改掉）：
```
grep -rniE "INSERT OR|ON CONFLICT|excluded\.|PRAGMA|sqlite|COLLATE NOCASE|BEGIN IMMEDIATE" htdocs stock_data tests tools README.md INSTALL.md
# 只看 SQL 字串裡沒加反引號的 key／change（人工確認剩下的都是 PHP 陣列鍵）：
grep -rnwE "key|change" --include=*.php htdocs stock_data tests tools | grep -E "SELECT|INSERT|UPDATE|DELETE|WHERE|REPLACE" | grep -v '`'
```
（第一個 grep 允許 make-zip.sh／make-portable-zip.sh 裡「擋掉 .sqlite」的檢查規則。）

## 6. tx() 與鎖

SQLite 的 `BEGIN IMMEDIATE` 讓整個資料庫同時只有一個寫入交易。現在的程式靠這點防止：下單圈存重複扣款、inline 引擎同一人同時跑兩次（`engine_inline_tick` 先讀 app_state 再寫）、撮合與撤單互搶。MySQL 預設 REPEATABLE READ 沒有這個保證，所以用**具名鎖**保住：

```php
/** 拿不到資料庫寫入鎖（別的請求還在寫）。不要繼承 UserError：背景流程的 catch (UserError) 會把它當成「這筆做不了」而標成完成。 */
class DbBusy extends RuntimeException {}

function tx(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) {          // 目前沒有巢狀呼叫；真的有就沿用外層交易
        return $fn($pdo);
    }
    $lock = substr('stockt_tx_' . config('db_name'), 0, 64);
    $st = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $st->execute([$lock]);
    if ((int)$st->fetchColumn() !== 1) {
        throw new DbBusy('資料庫忙碌中');
    }
    try {
        $pdo->beginTransaction();         // 一定要在拿到鎖之後才開始，讀到的才是最新資料
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        try {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        } catch (Throwable $ignored) {
            // 放鎖失敗不能蓋掉原本的例外；連線斷掉時 MySQL 會自動放鎖
        }
    }
}
```

- `DbBusy` 只在最外層處理：API 入口回 503 `{ok:false, error:"系統忙碌中，請再試一次"}`；網頁顯示同一句；worker 記 log、下一輪重試。**不要**讓 `_engine.php:266`（history_requests 標 done）、`:593`（產業標完成）那類 `catch (UserError)` 接到它。
- 鎖名含資料庫名稱：同一台 MySQL 上兩個安裝不會互卡。
- 規則：**改 orders、sim_accounts、positions、fills 的寫入一律在 tx() 內**（§5 已列 expire_orders 要包進去；fill_order 的 UPDATE 加狀態條件）。交易外的單一讀取（autocommit）每次都讀最新資料，不受影響。
- ★`_engine.php:627` engine_inline_tick 的「只讓一個跑」那段 tx() 在 try 外：接住 DbBusy 就 return（這次不跑，下次請求再跑），不要讓整個 API 回 503、也不要讓 settings.php:93 那頁出 PHP 錯誤。`worker.php:53` 啟動時的 expire_orders 同樣接住 DbBusy。
- 測試：兩個 PHP 子行程同時對同一帳戶下買單，金額只夠一筆，確認只圈存一筆；一個測試確認 DbBusy 不會讓 history_requests 被標成 done。

## 7. 安裝與錯誤畫面文字

沿用 `setup_error()` 的版面。標題一句話說發生什麼，內文是一步一步的做法。**不顯示密碼**；可以顯示主機、埠、資料庫名稱、帳號。路徑由 PHP 算出實際完整路徑顯示（例：`C:\xampp\htdocs\stockt\data\config.php`），網址由目前請求的主機與埠組成，做成可以點的連結。

判斷順序：沒有 pdo_mysql → E1；連線錯誤碼 2002／2003 → E2；1045、1044 → E3；1049 → E4；連上但 0 張表 → E4；有表但打包標記不符或不存在（config 有 `build_id` 時才檢查）→ E6；其他 → E5。每個網頁請求只檢查一次（標記查一次 app_state，可放 static）。

- **E1 沒有 pdo_mysql**
  標題：PHP 沒有開啟 MySQL 功能
  內文：在 XAMPP Control Panel 的 Apache 那一列按「Config」→「PHP (php.ini)」，找到「;extension=pdo_mysql」（可用 Ctrl+F 搜尋 pdo_mysql），刪掉開頭的分號後存檔，再把 Apache 按 Stop、再按 Start。如果前面本來就沒有分號，請把這個畫面截圖給學生。
- **E2 連不到 MySQL（2002／2003）**
  標題：連不到 MySQL
  內文：請在 XAMPP Control Panel 按 MySQL 的 Start，等它變綠色後重新整理這一頁。如果 MySQL 不是用 3306 埠，請用記事本打開 {config 完整路徑}，修改 db_port。（目前設定：{host}:{port}）
- **E3 帳號、密碼或權限不對（1045、1044）**
  標題：MySQL 帳號或密碼不對
  內文：網站用帳號「{user}」連 MySQL 被拒絕。請用記事本打開 {config 完整路徑}，把 db_user 和 db_pass 改成你的 MySQL 帳號密碼，存檔後重新整理。
- **E4 還沒匯入資料庫（1049，或資料庫裡沒有任何表）**
  標題：還沒匯入資料庫
  內文：
  （有一鍵按鈕時這句放最前面）最快的方法：按下方的「建立資料庫」。也可以用 phpMyAdmin 匯入：
  1. 開 phpMyAdmin：{http://主機:埠/phpmyadmin/，可點}
  2. 點上方的「匯入」。
  3. 按「選擇檔案」（有的瀏覽器顯示「瀏覽…」），選 {網站資料夾完整路徑}\data\stockt.sql。
  4. 捲到最下面按「匯入」，出現綠色的成功訊息後，回到這一頁重新整理。
  （會建立名稱為「{db_name}」的資料庫。）
- **E5 其他資料庫錯誤**
  標題：資料庫發生錯誤
  內文：錯誤代碼 {code}。請把這個畫面截圖給學生。（不顯示完整錯誤訊息，避免帶出 SQL）
- **E6 資料庫不是這份作業的，或匯入不完整**
  標題：資料庫和這份網站對不上
  ★內文：資料庫「{db_name}」不是這份網站附的版本，或上次匯入沒有完成。
  如果你也匯入過別組、資料夾同名的作業，「{db_name}」可能是那組的，請不要刪，改做最後一段。
  不是別組的：在 phpMyAdmin 左邊點「{db_name}」→ 上方「操作」→「刪除資料庫 (DROP)」→ 按「確定」，再照下面的步驟重新匯入：（接 E4 的 1–4 步）
  是別組的：用記事本打開 {config 完整路徑}，把 db_name 改成別的名稱（例如 {db_name}2），存檔後重新整理這一頁，按「建立資料庫」。

API（`/api/`）照現在的做法回 JSON `{ok:false, error:"標題：內文"}`（E4、E6 給一句「請先開網站首頁照說明設定資料庫」即可）。

**一鍵建立資料庫（決定要做；技術總監建議的限制全部採用）**
- 只在 E4 而且「資料庫不存在（1049）或資料庫裡 0 張表」時顯示與執行；只要有任何表就不出現（不會寫進別組的資料庫）。
- 只認 `$_SERVER['REMOTE_ADDR']` 是 127.0.0.1 或 ::1（不看 X-Forwarded-For）；POST ＋ CSRF；執行期間拿 `GET_LOCK('stockt_setup_<db_name>')` 防止連點兩次；`set_time_limit(120)`。
- 建資料庫用 config 的 `db_name`：★先用**不帶 dbname** 的連線 `CREATE DATABASE IF NOT EXISTS … utf8mb4_unicode_ci`（db() 帶 dbname 會直接 1049），再連進去用 `run_sql_file(…, skipDbHeader: true)` 執行 stockt.sql。
- ★鎖名和 tx() 一樣截到 64 字。config 沒有 `build_id` 或 `data/stockt.sql` 不存在時不顯示按鈕（完整安裝版不會出現）。
- 按鈕文字：「建立資料庫」；按鈕下方一行：「會用 data\stockt.sql 建立「{db_name}」資料庫。」
- 成功：顯示「資料庫建好了」和「前往登入」連結。
- ★失敗：不自動刪任何資料，回到 E4 頁面，在按鈕上方顯示「建立失敗（錯誤代碼 {code}）。請重新整理這一頁，照畫面上的步驟做。」（重新整理後會依狀態顯示 E4 或 E6 的步驟。）

## 8. 打包（老師版）

`tools/make-portable-zip.sh`（60f1b0c 版）保留現有的：`--twse-json`、`--allow-mock-ticker`、`--market-hours`、說明檔 UTF-8 BOM＋CRLF、zip 內容檢查。要改的是：

1. 需要一個可用的 MySQL／MariaDB（env `STOCKT_BUILD_HOST`／`_PORT`／`_USER`／`_PASS`，預設 127.0.0.1:3306 root 空密碼）。建暫存資料庫 `stockt_build_<隨機>`，結束時一定 DROP（trap，成功失敗都要）。
2. 決定資料庫名稱（D2）和 build id（D9）。產生 `data/config.php`：`app_key` 隨機、`db_name`、`build_id`、其他 db_* 用 XAMPP 預設、`force_market_open` 照現在邏輯。產生 config 的那段 PHP（第 52–75 行）：拿掉 `db_path` 替換；檔頭註解「可以改的」加上 db_* 五行說明（文字和 §3.1 相同）；「不要改」改成 app_key、build_id。
3. ★打包時用一份**臨時** config（同樣的 app_key，db_name 指向暫存資料庫，**build_id 留空**）跑 `seed.php --data=… --yes --admin=… --invite-days=90`，再跑 `seed.php twse`（現有子指令，寫進暫存資料庫；抓不到就停下的現有行為保留）。拿掉第 101 行 SQLite 的 `wal_checkpoint`。
4. 用新工具 `tools/export-sql.php --db-name=<匯出檔要建的名稱> --build-id=<id>` 從暫存資料庫匯出成 `data/stockt.sql`：
   ```
   -- StockT 資料庫（打包時間 {…}，證交所收盤日期 {YYYY-MM-DD}）
   -- 在 phpMyAdmin 按「匯入」選這個檔案即可，會建立資料庫 `{db_name}`
   SET NAMES utf8mb4;
   SET FOREIGN_KEY_CHECKS = 0;
   CREATE DATABASE IF NOT EXISTS `{db_name}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   USE `{db_name}`;
   {schema.sql，但 CREATE TABLE 不帶 IF NOT EXISTS：重複匯入會明確報 #1050}
   {每張有資料的表：INSERT INTO `表` (`欄`…) VALUES (…),(…);  每 200 列一句}
   SET FOREIGN_KEY_CHECKS = 1;
   -- 最後一句：打包標記（★註解放上一行，分號後面不接任何東西）
   REPLACE INTO app_state (`key`, value, updated_at) VALUES ('stockt_build', '{build_id}', {unix 秒});
   ```
   - ★匯出 app_state 時排除 `stockt_build` 這一列；標記只出現在檔案最後一句，所以匯入中途中斷一定沒有標記 → E6。
   - 用 PHP 產生：字串用 `$pdo->quote()`、NULL 寫 NULL、整數直接寫、**浮點數用 `var_export($v, true)`**（`(string)` 只保留 14 位，avg_cost 會失真）。
   - 驗證：用同一支工具以暫存名稱 `stockt_verify_<隨機>` 再匯出一份，逐句匯入、跑一次 teacher 登入（password_verify）與邀請碼查詢，再 DROP。驗證通過才產生正式那份。
   - 檔案大小要遠小於 phpMyAdmin 預設上傳上限（XAMPP 40MB），打包時印出大小。
5. zip 內容：網站資料夾（含 `data/`：config.php、stockt.sql、.htaccess、index.html）＋ zip 最上層的 `給老師的說明.txt`（照現在位置）。**不在 zip 外另附 stockt.sql**（只保留一份，避免老師匯入到舊的）。不再有 `.sqlite`；zip 檢查改成出現 `.sqlite` 就停。
6. `dist/<資料夾>-帳號.txt` 照舊另外交：
   - 「使用方式」改成：照 zip 最上層的「給老師的說明.txt」放好資料夾、啟動 Apache 和 MySQL、在 phpMyAdmin 匯入資料庫，再用下面的帳號登入。
   - 加上：資料庫名稱；「邀請碼有效到 YYYY-MM-DD（含）」（寫日期，不寫「30 天」）。收盤日期那行保留。
7. 第 13 行「需要」改成：git、php（含 pdo_mysql、curl）、python3、可連線的 MySQL／MariaDB。

### 8.1 給老師的說明.txt（取代 60f1b0c 的版本）

60f1b0c 的說明寫「MySQL 開不開都可以」「不用開 phpMyAdmin、不用匯入 SQL」「資料庫是 SQLite」，改用 MySQL 後全部錯，整份換成下面這份（`$name`、`$db`、`$tkdate` 由腳本代入；heredoc 裡反斜線要寫兩個）。

**phpMyAdmin 按鈕字樣要實測**：實作請在 XAMPP 8.x 附的 phpMyAdmin（繁中介面）確認「匯入」頁的檔案欄位標籤、最下方按鈕是「匯入」還是「執行」、成功訊息字樣、「操作」頁「刪除資料庫 (DROP)」字樣，照實際字樣修改說明檔與 E4／E6。若無法實測，在回報裡註明。

```
StockT 台股看盤與模擬下單（期末專題）

【開啟方式】
1. 把「$name」資料夾整個放進 XAMPP 的 htdocs（例如 C:\\xampp\\htdocs\\$name）。
2. XAMPP Control Panel 啟動 Apache 和 MySQL。
   以下網址以 Apache 用 8080 埠為例；用 80 埠的話，網址拿掉「:8080」。
3. 匯入資料庫（只要做一次）：
   (1) 瀏覽器開 http://localhost:8080/phpmyadmin/
   (2) 點上方的「匯入」
   (3) 按「選擇檔案」（有的瀏覽器顯示「瀏覽…」），
       選第 1 步資料夾裡的 data\\stockt.sql
       （例如 C:\\xampp\\htdocs\\$name\\data\\stockt.sql）
   (4) 捲到最下面按「匯入」，出現綠色的成功訊息即可
   會建立一個名為「$db」的資料庫，帳號和資料都已經在裡面。
4. 瀏覽器開 http://localhost:8080/$name/
5. 帳號密碼在學生另外提供的「$name-帳號.txt」。

【MySQL 有設密碼的話】
- 用記事本打開第 1 步資料夾裡的 data\\config.php
  （例如 C:\\xampp\\htdocs\\$name\\data\\config.php），
  把 'db_pass' => '' 的引號裡填上密碼，存檔後重新整理網頁。
- 帳號不是 root 的話，同一個檔案改 'db_user'。

【匯入時出現 #1050 或「already exists」】
- 代表之前匯入過，直接做第 4 步。
- 如果網頁顯示「資料庫和這份網站對不上」，照網頁上的步驟做。
  「$db」若是別組作業的資料庫，請不要刪，照網頁說明改名即可。

【想換資料庫名稱的話】
- 最簡單：只改 config.php 的 'db_name'，存檔後開網站，按網頁上的「建立資料庫」。
- 要用 phpMyAdmin 匯入的話，stockt.sql 開頭幾行裡所有的「$db」也要改成同一個名稱。
- 一般不需要改。

【補充】
- 看盤頁的價格是模擬行情（畫面上標「模擬行情」），任何時間都能模擬下單。
- 首頁跑馬燈是臺灣證券交易所的收盤價（$tkdate），打包時已放進資料庫，不需要網路。
- data 資料夾已設定成瀏覽器不能讀取，請和網站放在一起，不要刪除。
- 網頁如果顯示「連不到 MySQL」「還沒匯入資料庫」等訊息，照畫面上的步驟做即可。
  沒有先匯入的話，網頁上也有「建立資料庫」按鈕可以直接建立。
```

`--market-hours` 時把「任何時間都能模擬下單」換掉的那行 sed 照留。

### 8.2 config.php 註解（§3.1 的字樣，打包產生的檔頭用同一套）

- `db_name` 的註解改成：「要跟 stockt.sql 建立的資料庫名稱一樣（預設 {打包時的名稱}）」。
- 五行上方的標題改成：「── 資料庫（MySQL / MariaDB）：你的 MySQL 帳密跟 XAMPP 預設不同時，只要改這幾行 ──」。
- 新增 `'build_id' => '…', // 不要改：用來確認資料庫是這份網站附的版本`（完整安裝版留空字串，不檢查）。

## 9. seed.php、worker.php、INSTALL.md

- seed.php：
  - 先用**不帶 dbname** 的 DSN 連線，`CREATE DATABASE IF NOT EXISTS`（utf8mb4_unicode_ci），再用 `db()` 連（`db()` 帶 dbname，資料庫不存在會直接 1049）。
  - 刪 `sqlite_master`、PRAGMA、舊版資料庫檢查；資料表清單改 `SHOW TABLES`；schema.sql 用 `run_sql_file()` 逐句執行。
  - `--reset`：互動確認或 `--yes` 後，`SET FOREIGN_KEY_CHECKS = 0` → DROP 所有資料表 → `SET FOREIGN_KEY_CHECKS = 1` → 重建。**不要 DROP DATABASE**。
  - 加 `--invite-days=`（安裝時那 10 組）。
  - ★seed.php **一律不寫**打包標記（標記只由 export-sql.php 寫在 stockt.sql 最後一句）。完整安裝版 config 的 `build_id` 留空，網站不檢查。
  - `seed.php twse` 子指令照用，寫進 MySQL。
- worker.php：§5。長時間執行的連線遇到「MySQL server has gone away」（2006）要能重連一次（`db()` 加 `db_reconnect()`）。拿到 `DbBusy` 記 log、下一輪重試。
- INSTALL.md：78face6 新增的「免安裝版打包的證交所收盤選項」保留，只把 SQLite 字樣改掉。完整安裝版第 3 步 php.ini 改成 `pdo_mysql`（XAMPP 預設已開，寫「確認」即可）；新增「跑 seed.php 會自動建資料庫」；備份段落改成 phpMyAdmin「匯出」＋ config.php；免安裝版第 0 節改成 §8.1 的步驟。所有「app.sqlite」字樣拿掉。README.md 的技術說明同步改。

## 10. 測試

- 新增 `run_sql_file(PDO, path, bool $skipDbHeader = false)`：依「行尾分號」切句、略過只有註解的段落，逐句 `exec`（PDO 一次 exec 多句時，第二句以後的錯誤可能不報）。schema 註解裡不要出現半形分號。★讀到檔尾還有沒執行的內容（不是空白或註解）就報錯。★`$skipDbHeader` 依句型略過 `CREATE DATABASE …` 和 `USE …` 開頭的句子，不看名稱。
- `tests/_setup.php`：連到 env `STOCKT_TEST_HOST`／`_PORT`／`_USER`／`_PASS`（預設 127.0.0.1:3306、root、空密碼），建 `stockt_test_<pid>_<隨機>`，寫 config.php 指向它，`run_sql_file(schema.sql)`；`finish()` 時 DROP DATABASE。worker_test、entry_test 的子行程用同一份 config。
- 實作環境要有 MariaDB（版本盡量接近 XAMPP 的 10.4／10.11）；README 寫怎麼啟動與一行指令跑全部 PHP 測試。
- 新增測試：
  1. 帳號大小寫：`Josh` 註冊後 `josh` 不能再註冊、`JOSH` 可以登入。
  2. `daily_value.trade_value` 寫入 33630782614 讀回相同。
  3. `change`、`key` 欄位讀寫：跑馬燈 ticker_items()、mock_real_closes()（確認回傳非空，不能被 try/catch 吞成空陣列）、app_state、設定頁的 keyerr 刪除。
  4. 併發下單與 DbBusy（§6）。
  5. 每個 `LIMIT ?` 的函式至少被呼叫一次。
  6. watchlist add 重複加入不報錯、sort 正確。
  7. ★把 stockt.sql 截掉最後幾句再匯入 → 網站顯示 E6。
  7a. export-sql.php 以暫存名稱匯出 → 匯入新資料庫 → teacher 登入、邀請碼可註冊、打包標記相符；浮點數（avg_cost）匯出匯入後完全相等。
  8. 錯誤畫面：錯的密碼 → E3；不存在的資料庫 → E4；有表但沒有標記 → E6；畫面不出現密碼字串。
  9. 一鍵建立：非本機 IP 被拒；有任何表時不執行；成功後可登入。
- JS 測試不受影響，照跑。

## 11. 驗收條件

1. §5 結尾兩個 grep 都 0 筆（扣掉允許的例外）。
2. 全部 PHP 測試在 MariaDB 通過；JS 測試通過。
3. 用打包出的 zip，在乾淨的 MariaDB 照 §8.1 做一次：匯入成功、teacher 登入、K 線、市價買 0050、限價單撤單、管理頁、邀請碼註冊新帳號、首頁跑馬燈顯示收盤日期且數字是真實收盤、看盤頁模擬價和跑馬燈收盤對得上。
4. 不匯入直接開網址 → E4，按「建立資料庫」後可登入；MySQL 沒開 → E2；config 密碼錯 → E3；匯入舊版或別的 stockt → E6。
5. `data/config.php`、`data/stockt.sql` 從瀏覽器打開是 403。
6. 帳號.txt 的邀請碼有效日期是打包日 ＋ 90 天。
7. phpMyAdmin 按鈕字樣已實測（或在回報中註明未實測）。
8. 回報：最新 commit、測試數、zip 位置、還沒做或沒測到的項目。

## 12. 開放問題的結論

- Q1 一鍵建立資料庫：做，條件見 §7。
- Q2 資料庫名稱：打包時由資料夾名產生（D2），搭配打包標記（D9）。
- Q3 不在 zip 外另附 stockt.sql。
