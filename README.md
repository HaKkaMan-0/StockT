# StockT：台股看盤與模擬下單（期末報告網站）

在本機 XAMPP 上跑的台股看盤網站。Apache + PHP 做頁面與 JSON API，資料存在 SQLite，前端用原生 JavaScript 加 TradingView Lightweight Charts 畫圖。
**全部是模擬交易，不接任何券商 API。**

功能：登入、自選股（新增、刪除、拖曳排序）、K 線刻度 1 分、5 分、15 分、60 分、4 小時、日、週，技術指標（MA、EMA、布林、MACD、RSI、KD、ER）、即時報價與五檔、模擬下單（市價、限價、撤單）、持倉與損益、成交紀錄、交易筆記、手續費設定。

行情來源：盤中報價、五檔、分 K 用**富果 MarketData**；日 K 用**證交所盤後資料**（`daily_source` 可改成富果歷史 K 線）。

沒有富果金鑰也能用：程式會自動切換成**模擬行情**（依股票代號與時間產生、可重現的價格），方便開發與做報告截圖。

## 資料夾對應

Git 裡的結構和 XAMPP 的結構一樣：

| Git | 複製到 |
|---|---|
| `htdocs/stock/` | `C:\xampp\htdocs\stock\` |
| `stock_data/` | `C:\xampp\stock_data\`（放在 htdocs 外面，瀏覽器拿不到） |

```
htdocs/stock/
  index.php            看盤頁：自選股、K 線、五檔、下單面板、委託／持倉／筆記
  login.php  logout.php
  .htaccess            擋掉 api/_*.php、關閉目錄列表
  api/
    _bootstrap.php     讀 config、開 PDO、session、CSRF、JSON 回應
    _market.php        行情：富果 API、模擬行情、快取、每分鐘呼叫上限
    _trade.php         撮合、手續費與證交稅、持倉、帳戶彙總
    quote.php  candles.php  daily.php  watchlist.php
    orders.php  positions.php  memos.php  settings.php
  assets/js/  app.js（輪詢與畫面） chart.js（圖表包裝） indicators.js（指標）
  assets/css/style.css
  assets/vendor/lightweight-charts/   Lightweight Charts 4.2.0（Apache 2.0，附 LICENSE）
stock_data/
  schema.sql  seed.php  config.example.php
  config.php、app.sqlite  ← 自己產生，不進 Git
tests/
  trade_test.php        撮合與費用測試
  indicators.test.js    指標測試
```

## 安裝（Windows + XAMPP）

1. **複製檔案**：依上表把 `htdocs/stock` 和 `stock_data` 放到 XAMPP 底下。
2. **開啟 PHP 擴充**：打開 `C:\xampp\php\php.ini`，確認下面三行前面**沒有分號**，改完重啟 Apache。
   ```
   extension=pdo_sqlite
   extension=sqlite3
   extension=curl
   ```
   如果 curl 連 https 出現 SSL 憑證錯誤，在 php.ini 設 `curl.cainfo` 指到憑證檔（例如 `C:\xampp\apache\bin\curl-ca-bundle.crt`），不要關掉 SSL 驗證。
3. **設定**：把 `stock_data\config.example.php` 複製成 `config.php`。要用真實行情就填 `fugle_api_key`；留空就是模擬行情。
4. **建資料庫與測試帳號**：
   ```
   C:\xampp\php\php.exe C:\xampp\stock_data\seed.php
   ```
   會建立 `app.sqlite`（WAL 模式）和帳號 **demo / demo1234**，初始資金 100 萬。要再加帳號：`php.exe seed.php 帳號 密碼`。
5. 瀏覽器開 <http://localhost/stock/>。

> 不用 XAMPP 也能快速試跑：在專案根目錄執行 `php -S 127.0.0.1:8080 -t htdocs`，開 <http://127.0.0.1:8080/stock/>。（內建伺服器不讀 `.htaccess`，但 `_*.php` 本身也會回 404。）

### 晚上想測試撮合？

撮合只在週一到週五 09:00～13:30 進行。開發或錄影展示時，可以在 `config.php` 設 `'force_market_open' => true`，任何時間都當作交易時段。**交報告前記得改回 false。**

## API

全部回 JSON：成功 `{"ok": true, "data": ...}`，失敗 `{"ok": false, "error": "..."}`。除了登入都要 session（未登入回 401）；POST 一律帶 header `X-CSRF-Token`（錯誤回 403），body 用 JSON。

| 方法與路徑 | 用途 |
|---|---|
| `GET api/quote.php?symbol=2330` | 最新價、漲跌、五檔；2 秒內有快取直接回，取到新價就撮合該股掛單 |
| `GET api/candles.php?symbol=2330&timeframe=5` | 分 K：timeframe 為 1、5、15、60（當天盤中）或 240（近 30 天的 4 小時 K） |
| `GET api/daily.php?symbol=2330&period=D` | 日 K，先讀 `daily_candles`，超過 30 分鐘才補抓缺的部分（來源見下方「日 K 資料」） |
| `GET api/watchlist.php` | 自選股（附快取中的最新價，不另外打行情） |
| `POST api/watchlist.php` | `{action: add/remove, symbol}`、`{action: reorder, symbols: [...]}` |
| `GET api/orders.php?status=open` | 查單（open、filled、cancelled、rejected、all） |
| `POST api/orders.php` | `{action: place, symbol, side, type, price, qty, note}`；`qty` 單位是**股**，須為 1000 的倍數 |
| `POST api/orders.php` | `{action: cancel, order_id}`，退回凍結資金 |
| `GET api/positions.php` | 持倉、現金、凍結、未實現與已實現損益、最近成交 |
| `GET/POST api/memos.php` | 交易筆記：`create`、`update`、`delete` |
| `GET/POST api/settings.php` | 手續費折扣與最低手續費；`reset_account` 重設模擬帳戶 |

## K 線刻度

只有七種：1 分、5 分、15 分、60 分、4 小時（4H）、日、週。

| 刻度 | 範圍 | 來源 |
|---|---|---|
| 1、5、15、60 分 | 當天盤中 | 富果 `intraday/candles` |
| 4H | 近 30 天 | 由 60 分 K 合成：富果 `historical/candles`（timeframe 60）+ 今天的盤中 60 分 K |
| 日 | 約一年 | 證交所盤後（見下節） |
| 週 | 約一年 | 由日 K 合成 |

**4 小時 K 的切法**：台股一天只交易 09:00～13:30，共 4.5 小時。以開盤 09:00 為起點每 4 小時切一根，所以**每天兩根**：

- 09:00～13:00：完整 4 小時（合併 09、10、11、12 點四根 60 分 K）
- 13:00～13:30：收盤前 30 分鐘（就是 13 點那根 60 分 K）

這跟 TradingView 對台股 240 分 K 的切法相同，好處是每根都不跨日，也不會把午盤和隔天早盤混在一起。缺點是第二根比較短，量也比較小，圖上看起來一大一小交錯。

**週 K**：週一到週五合成一根（依 ISO 週），時間標在該週第一個交易日，開盤取第一天、收盤取最後一天。盤中報價會即時更新本週那根。日 K 只有一年左右，所以週 K 約 52 根，MA60 畫不出來。

富果分 K 歷史可查的天數（目前抓 30 天）開工前請再核對官方文件；不夠的話改 `_market.php` 的 `H4_HISTORY_DAYS`。

## 日 K 資料

`config.php` 的 `daily_source`：

| 值 | 來源 |
|---|---|
| `auto`（預設） | 模擬行情時用模擬日 K（價格才接得起來），否則用證交所 |
| `twse` | 證交所「個股日成交資訊」，一次抓一個月 |
| `fugle` | 富果歷史 K 線 |
| `mock` | 模擬 |

證交所的注意事項：
- 第一次開某檔股票會往回抓 13 個月，每個月之間停 0.6 秒避免被證交所擋，所以要等約 8 秒；之後只補最新的月份。
- 只有**上市**股票。上櫃股票要用櫃買中心的資料，目前還沒做。
- 成交股數換算成張存進 `daily_candles`。
- 證交所網站資料只供自己使用。加值後提供給別人要跟證交所簽約，所以給朋友用時不要轉提供這些資料。
- 換資料來源時，程式會自動清掉該股票的舊日 K 重新抓。

## 模擬撮合規則

- 時段：週一到週五 09:00～13:30（台北時間）。**不處理國定休市日**（已知限制）。
- 市價單只能在交易時段下；限價單休市時也能掛，開盤後撮合。
- 買單凍結「價格 × 股數 + 預估手續費」，現金不足就 rejected；市價買用當下最佳賣價估算。
- 賣單可賣股數 = 持股 − 其他未成交賣單。不做融券、當沖。
- 市價買以最佳賣價、市價賣以最佳買價立即成交；限價買在最佳賣價 ≤ 限價時以最佳賣價成交，限價賣反之。整筆成交，不模擬部分成交與排隊。
- quote.php 取到新報價後，在一個 SQLite transaction（`BEGIN IMMEDIATE`）裡逐筆檢查該股所有掛單。
- 手續費 = max(四捨五入(成交金額 × 0.1425% × 折扣), 最低手續費)，買賣都收。證交稅：賣出 0.3%，不足一元不計。
- 平均成本含買進手續費；賣出時已實現損益 = 成交金額 − 手續費 − 證交稅 − 平均成本 × 股數。
- 另外加的檢查：限價要符合台股升降單位、在參考價 ±10% 內；單筆最多 499 張。

## 輪詢節奏與富果用量

| 資料 | 頻率 |
|---|---|
| 報價與五檔 | 交易時段每 2 秒；休市每 60 秒；頁籤隱藏時暫停 |
| 分 K | 交易時段每 60 秒（伺服器快取 30 秒；4H 快取 5 分鐘） |
| 日 K | 開頁或切換時讀一次（伺服器 30 分鐘補抓一次） |
| 帳戶、委託、自選股 | 交易時段每 10 秒；持倉估值用 15 秒內的報價 |

同一檔 2 秒內不重打富果。另外伺服器記錄過去 60 秒的呼叫次數，超過 `fugle_rate_limit`（預設 55）就先回快取資料，不會超過免費方案每分鐘 60 次。

## 安全做法

- SQL 全部用 PDO prepared statements。
- 密碼用 `password_hash` / `password_verify`；登入成功 `session_regenerate_id(true)`；cookie 設 HttpOnly、SameSite=Lax。
- `user_id` 一律從 session 取。
- 所有 POST（含登入、登出）檢查 CSRF token。
- 前端畫面一律用 `textContent` 放資料，PHP 輸出用 `htmlspecialchars`。
- `config.php`、`app.sqlite` 放在 htdocs 外面，也列在 `.gitignore`。
- 下單參數在後端重新驗證（代號格式、股數、價格、升降單位）。

## 測試

```
php tests/trade_test.php        # 手續費、證交稅、市價／限價成交、撤單、拒絕、損益、模擬行情
node tests/indicators.test.js   # 各指標 + 與 Pulse 插件雛形逐點比對
```

## 與 HANDOFF 的差異

- `orders` 表多一個 `reserved` 欄位：記錄這張買單凍結了多少錢，撤單或成交時照這個數字退回，不受之後改手續費設定的影響。
- 多了 `api/settings.php`（手續費設定、重設帳戶）、`api/_market.php`、`api/_trade.php`。
- 模擬行情：沒有富果金鑰時自動使用。
- `indicators.js` 的 EMA、布林、MACD、RSI、ER 搬自 Pulse 插件（`prototype-mobile.html`），原始函式放在 `tests/fixtures/pulse-prototype-indicators.js`，測試會用三組 500 根的走勢逐點比對。唯一刻意的差異：價格完全沒動時 RSI 回 50（插件回 100）。MA、KD 是台股另外加的。
- 跟插件一樣：ER 預設 20 根，副圖固定 0～1 並畫出 0.25（盤整）／0.45（趨勢）門檻；RSI 固定 0～100；手機上下滑交給頁面捲動。門檻還沒驗證，跟插件一樣只當參考。
- `quotes_cache`、`daily_candles` 是公開行情的共用快取，沒有 `user_id`；其他所有表都有。
- 證交稅「不足一元不計」（無條件捨去）；手續費依 HANDOFF 四捨五入。

## 開工前要再核對

- 富果端點與欄位（`intraday/quote`、`intraday/candles`、`historical/candles`），以及五檔 `size`、成交量的單位（目前畫面標示為「張」）。
- 證交所 `STOCK_DAY` 的網址與欄位（開發環境連不到證交所，解析器是用範例資料測試的）。
- 富果歷史 K 線一次可查的區間（目前一次抓一年）。

## 還沒決定的事（HANDOFF 第 13 節）

期末截止日與繳交方式、課程名稱與分組、老師指定的必做功能、TradingView 常用指標與警示、最低手續費（看券商；可在「設定」分頁調整）。日 K 已決定用證交所盤後資料。

## 授權標示

圖表使用 [TradingView Lightweight Charts™](https://www.tradingview.com/)（Apache 2.0），主圖開啟 `attributionLogo`，頁面下方附連結。行情資料來自富果 MarketData，依其使用規範：一人一個帳號，不轉售、不提供給第三人。
