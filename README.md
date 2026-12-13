# StockT：台股看盤＋模擬下單

在本機 XAMPP 上跑的台股看盤網站（PHP + MySQL／MariaDB + 原生 JavaScript），之後要給朋友用、部署到 Cloudflare。**全部是模擬交易，不接券商。**

- 邀請碼註冊，每個人用**自己的富果金鑰**（加密存在伺服器，不送到瀏覽器），行情只給自己看。
- 常駐程式 `worker.php` 抓富果與證交所資料寫進 MySQL，瀏覽器只讀快取。看盤那檔用 WebSocket 即時推送五檔與逐筆。
- 看盤主頁是可自訂的模組版面（電腦 12 欄、手機 4 欄），K 線用 **KLineChart**，可**多圖分割**（1／2／4 格）。
- 模擬撮合：整股限價 ROD＋市價、零股限價、圈存、13:30 失效、手續費與證交稅。
- 沒有富果金鑰的人用**模擬行情**（可重現的隨機走勢），方便開發與報告截圖。

架構定案與改版比對見 [`docs/migration.md`](docs/migration.md)。

## 資料夾

Git 的結構和 XAMPP 一樣：`htdocs/stock/` → `C:\xampp\htdocs\stock\`，`stock_data/` → `C:\xampp\stock_data\`（在 htdocs 外面，瀏覽器拿不到）。

```
htdocs/stock/
  home.php             入口首頁（未登入時導到這裡）
  dashboard.php        儀表板（登入後首頁）
  index.php            看盤主頁（版面引擎 + 模組）
  heatmap.php          板塊熱力圖（?sector=代碼 只看一個板塊）
  login.php  register.php（邀請碼）  logout.php  settings.php（富果金鑰、板塊、重設資金、邀請碼、變更密碼）
  admin.php            管理頁（管理員：產生與停用邀請碼、看使用者）
  config/default-layout.json   預設版面（電腦、手機各一份）
  api/
    _bootstrap.php  _auth.php  _layout.php  _market.php（行情函式庫）  _trade.php（撮合）  _ws.php（WebSocket 用戶端）
    _history.php（往前載入舊 K 線）  _drawings.php（畫線）  _engine.php（行情引擎）  _dashboard.php（儀表板、熱力圖）  _page.php（共用頁首）
    quote.php  candles.php  watchlist.php  orders.php  positions.php  layout.php  drawings.php
    heatmap.php  status.php  sectors.php  symbols.php  equity.php
  assets/js/
    api.js  store.js  poller.js  util.js  layout.js  kchart.js  trading.js  indicators.js  app.js
    modules/  quote  orderbook  timeframe  chart  indicator  order  account  positions  orders  watchlist
  assets/vendor/klinecharts/   KLineChart 10.1.1（Apache 2.0，附 LICENSE、NOTICE）
tools/
  export-sql.php  make-portable-zip.sh  make-zip.sh  make-pdf.js
stock_data/
  schema.sql  seed.php  worker.php  config.example.php
  config.php   ← 自己產生（MySQL 連線設定、app_key），不進 Git
tests/   *_test.php（PHP，跑在 MariaDB）、indicators.test.js、theme_test.js、drawing_test.js、fake_fugle.js（假富果伺服器）
```

## 安裝（Windows + XAMPP）

> **免安裝版**：`tools/make-portable-zip.sh` 打包一個資料夾，丟進 htdocs、開 Apache 和 MySQL、在 phpMyAdmin 匯入 `data/stockt.sql` 就能用（stockt.sql 裡已有管理員與邀請碼；沒匯入時網頁有「建立資料庫」按鈕；沒有 worker 時由網頁請求順便更新行情，見 `api/_engine.php`）。
> 給組員和老師的完整步驟（含管理員、邀請碼、常見錯誤）在 [INSTALL.md](INSTALL.md)（交付時轉成 PDF 放進 zip，見該檔最後一節）。下面是開發者的簡要版。

1. 依上面對應把兩個資料夾放好。
2. `C:\xampp\php\php.ini` 確認這幾行前面**沒有分號**（XAMPP 預設已開），改完重啟 Apache；XAMPP 的 MySQL 要 Start：
   ```
   extension=pdo_mysql
   extension=curl
   extension=openssl
   ```
   **HTTPS 憑證（Windows 常見問題）**：curl 與 WebSocket 是兩套設定，都要能找到 CA 憑證檔，不要關掉驗證。
   在 `config.php` 設 `'ca_file' => 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt'`，程式會同時用在 curl 和 WebSocket；
   或在 php.ini 同時設 `curl.cainfo` 與 `openssl.cafile` 指到同一個檔案。
3. 建資料庫（第一次會自動建 `config.php` 與隨機 `app_key`；用 XAMPP 預設 root、空密碼連 MySQL，自動 `CREATE DATABASE stockt`）：
   ```
   C:\xampp\php\php.exe C:\xampp\stock_data\seed.php
   ```

### 資料庫（MySQL／MariaDB）

- `schema.sql` 是唯一來源（InnoDB、utf8mb4_unicode_ci；帳號唯一索引靠 collation 不分大小寫）。沒有自動補欄位：改 schema 要重建（`seed.php --reset`）。
- 連線：`db()`（`api/_bootstrap.php`）關掉模擬預處理（`LIMIT ?` 綁整數、取回 int／float）、固定 `sql_mode`。連不上或還沒匯入時依錯誤代碼顯示說明頁（E1 沒有 pdo_mysql、E2 連不到、E3 帳密、E4 沒匯入、E5 其他、E6 打包標記不符），不顯示密碼。
- 寫入交易 `tx()`：先 `GET_LOCK('stockt_tx_<資料庫名>')` 再開交易，保住「同時只有一個寫入交易」（下單圈存、撮合、撤單、網頁順便跑行情）。拿不到鎖丟 `DbBusy`：API 回 503「系統忙碌中，請再試一次」，worker 記 log 下一輪重試。改 orders、sim_accounts、positions、fills 一律在 `tx()` 內。
- `key`、`change` 是保留字，SQL 裡一律加反引號。新增／覆寫用 `REPLACE INTO`，略過重複用 `ON DUPLICATE KEY UPDATE 主鍵 = 主鍵`（不用 `INSERT IGNORE`）。
- 免安裝版：`tools/export-sql.php` 匯出 `stockt.sql`（最後一句是打包標記 `app_state.stockt_build`，和 `config.php` 的 `build_id` 比對）。
   第一次會問管理員帳號與密碼（直接按 Enter：`admin` 與隨機密碼，只印一次），並產生 10 組邀請碼。
   - 管理員（老師）登入後有「管理」頁（`admin.php`）：產生、停用邀請碼，看使用者。
   - `seed.php invite 10 --days=60` 再產生邀請碼；`seed.php admin 帳號` 設管理員；`seed.php passwd 帳號` 重設密碼。
   - 本機開發要固定帳號：加 `--demo` 建立 demo / demo1234（不要在對外的伺服器上用）。
   - 改版前的舊資料庫：`--reset` 重建（會清空）。之後的欄位異動（例如 `orders.reserved`）重跑 `seed.php` 會自動補上。
4. **開一個命令列視窗跑 worker，一直開著**：
   ```
   C:\xampp\php\php.exe C:\xampp\stock_data\worker.php
   ```
   沒跑 worker，看盤頁會顯示「worker 沒在跑，資料不會更新」。
5. 開 <http://localhost/stock/>，用 admin 登入後到「設定」貼上富果金鑰（不貼就用模擬行情）。帳號不分大小寫。

> 不用 XAMPP 快速試跑：專案根目錄 `php -S 127.0.0.1:8080 -t htdocs` 加上 `php stock_data/worker.php`。
> 晚上想測撮合：`config.php` 設 `'force_market_open' => true`（任何時間都能模擬下單；免安裝版預設就是 true）。
> 國定休市日：寫在 `config.php` 的 `holidays`（不收單、不撮合）。

## 資料表（17 張＋4 張輔助）

帳號 `users`、`invite_codes`、`user_layouts`；行情 `symbols`、`sectors`、`user_sectors`、`daily_value`、`quote_cache`、`candles`；自選股 `watchlist`；模擬交易 `sim_accounts`、`orders`、`fills`、`positions`；紀錄 `trade_notes`（期末不做介面）；畫線 `drawings`；資產快照 `equity_snapshots`。
輔助：`worker_requests`（畫面上要哪些資料）、`history_requests`（往前載入要補的舊 K 線）、`api_calls`（每人富果呼叫計數）、`app_state`（worker 心跳、各檔資料起點等）。

金額存整數元、數量一律存**股**（例外：`quote_cache` 的量與五檔 size 是富果的「張」，API 回傳 `units` 標明）、`quote_cache` 與 `candles` 依 `user_id` 分開（富果不允許把行情給別人）；證交所的公開日 K 存在 `user_id = 0` 共用。

## worker 與富果用量

| 資料 | 來源 | 頻率 |
|---|---|---|
| 看盤那檔五檔、逐筆 | 富果 WebSocket（books、trades，2 個訂閱） | 即時；斷線時改每 5 秒輪詢 |
| 有掛單的股票 | 富果 `intraday/quote` | 每 60 秒，優先 |
| K 線（1／5／15／60 分，今天） | 富果 `intraday/candles` 1 分 K，其他刻度合成 | 畫面上有圖時每 60 秒，一檔一次 |
| 60 分、4 小時 K 的歷史 | 富果 `historical/candles` 60 分 K（近 30 天） | 6 小時一次 |
| 往左拖到最舊一根時的更早資料 | 分 K：富果 `historical/candles`（1／5／15／60 分，4H 用 60 分、一次最多半年）；日、週 K：證交所 | 只在有人往前拖時，排進佇列，和其他富果呼叫共用每分鐘上限 |
| 自選股、持倉報價 | 富果 `intraday/quote` | 畫面上有該模組時每 60 秒，每分鐘最多 20 次 |
| 追蹤板塊代表股 | 富果 `intraday/quote` | 每個板塊成交值前 10 名，用剩下的額度輪流更新 |
| 日 K、週 K | 證交所 `STOCK_DAY`（週 K 由日 K 合成） | 30 分鐘一次，不算富果次數 |
| 全市場收盤、成交值、漲跌（首頁跑馬燈） | 證交所 `STOCK_DAY_ALL` | 每天 14:30 後一次 |
| 股票清單與產業 | 富果 `intraday/tickers` | 每天離峰時段一次 |

- 每人每分鐘富果 REST 上限 `fugle_rate_limit`（預設 55，免費方案 60），收到 429 暫停到下一分鐘。
- 只抓最近 2 分鐘內畫面上有人要的資料。**多圖分割每多一格，只多一檔的 1 分 K**，同一檔不同刻度不重抓。
- 金鑰錯誤：暫停那個人 10 分鐘，設定頁會顯示。
- 前端：看盤那檔每 3 秒讀快取，其他 60 秒；頁籤隱藏時暫停；報價超過 2 分鐘標「資料延遲」。

## K 線刻度與指標

刻度：1 分、5 分、15 分（當天）、60 分與 4H（近 30 天）、日、週。往左拖到最舊一根會自動往前載入（KLineChart 10 的分段載入）。

**往前載入**：`candles.php?before=毫秒` 先讀資料庫快取，不夠一頁才在 `history_requests` 排一筆，worker 下一輪去抓（富果分 K 從 2023-05-23 起、日 K 從 2010 起；一次查詢不超過一年）；前端每 1.5 秒問一次，最多等 18 秒。抓回來是空的就記下這檔的資料起點，之後不再問。4H 由 60 分 K、週 K 由日 K 合成；日 K 沿用證交所（不花富果次數、所有人共用）。
**4H 切法**：台股 09:00–13:30 只有 4.5 小時，以 09:00 為起點每 4 小時切一根 → 每天兩根（09:00–13:00、13:00–13:30），與 TradingView 台股 240 分相同。週 K 依 ISO 週合成，時間標在該週第一個交易日。

指標用 KLineChart 的 `registerIndicator` 註冊，演算法來自 Pulse 插件（`indicators.js`，`tests/indicators.test.js` 逐點比對）：
主圖 `TW_MA`（5/10/20/60）、`PULSE_EMA`（20/50）、`PULSE_BOLL`（20, 2σ）；副圖 `PULSE_MACD`（12/26/9）、`PULSE_RSI`（14，Wilder）、`TW_KD`（9/3/3）、`PULSE_ER`（20，門檻 0.25／0.45）。

## 畫線工具

K 線圖上方工具列：線段、水平線、矩形、斐波那契回撤、日期與價格範圍（顯示根數、天數、漲跌與百分比）。

- 先點工具再在圖上點（手機用點的也可以）；點一下圖形可選取，按「刪除」或 Delete 鍵刪除；「清除全部」清掉這檔所有圖形。拖曳圖形或端點會存新位置。
- 顏色跟目前配色方案的強調色。多圖分割時畫在作用中的格子（有框的那格）。
- 存在 `drawings` 表，每人每檔股票各自一份，以「時間＋價格」定位，所以切換刻度圖形還在；每檔最多 200 個。API：`drawings.php`（GET `?symbol=`；POST `create`／`update`／`delete`／`clear`）。
- 只能畫在 K 線主圖區（成交量與副圖區不能畫）。

## 視覺規範

配色、字型、資料狀態樣式依美術總監規範（原檔在 [`docs/design/`](docs/design/)）：
- 五套配色（墨金〔預設〕、夜幕藍、深海、紙本財經、霓虹夜市）× 深淺：`<html data-scheme data-theme>`，在設定頁「外觀」選，存在這台裝置的瀏覽器（`stockt.scheme`、`stockt.theme`）；看盤頁頂端也能切深淺。
- `style.css` 開頭的配色變數區塊是唯一的色碼來源，其他地方只用變數；名稱、說明、預覽色與圖表色票在 `chart-theme.js` 的 `StockTChart.SCHEMES`／`PALETTES`。
- 買賣按鈕用 `--buy`／`--sell`（白字對比 5.32／5.04）；`--up`／`--down` 只當文字色。
- 圖表樣式由 `assets/js/chart-theme.js`（`StockTChart.styles()`）產生；指標線用系列色 s1–s4；分 K、4H 的第 1 格現價線和昨收比。
- 資料狀態：worker 停止 → 頁面頂端整條橫幅；報價延遲 → 「延遲 · HH:MM 更新」；沒有富果金鑰 → 代號旁「模擬行情」。正常時不顯示「即時」。
- 負號用「−」，漲跌帶 ▲▼，價格小數位跟升降單位走。

## 儀表板與板塊熱力圖（只做桌機）

規格在 [`docs/dashboard/`](docs/dashboard/)（`handoff.md` 先讀；`tech-spec.md`、`art-spec.md` v5.2）。登入後先到儀表板；頁首導覽「儀表板｜看盤｜熱力圖｜設定」（`api/_page.php`）。兩頁用 Josh 定的固定版面（`config/default-layout-dashboard.json`、`default-layout-heatmap.json`，唯讀、裝置固定 desktop）。

- **儀表板**（8 個元素）：帳戶概覽（含今日損益、預估賣出成本）、資產走勢（`equity_snapshots`，交易日 14:35 後每人一筆）、快速前往看盤、市場與資料狀態、持倉摘要、持股配置、追蹤板塊（等距展開、最多 7 欄）、自選股。
- **熱力圖**（7 個元素）：板塊搜尋（h-search，篩選單一產業）、工具列、資料狀態、熱力圖（兩層 squarified treemap，`assets/js/treemap.js`）、個股資訊、板塊排行、色階圖例。盤中＝追蹤板塊的代表股（富果輪詢）；盤後＝證交所收盤的全部上市成分股；盤中篩選未追蹤板塊顯示前一交易日收盤（不多用富果）。
- **追蹤板塊上限 7**：每板塊代表股 min(10, ⌊50÷板塊數⌋)，總數 ≤ 50，一輪秒數和原本差不多；worker 實測一輪秒數（延遲門檻 max(120, 2×一輪)）。
- **休市日**：證交所開休市表（每天匯入、只加不刪）∪ `config.php` holidays ∪ 當天判定休市（富果報價全不是今天、或 16:00 後證交所仍是舊資料、或管理頁「今天休市」）。國定假日不再輪詢、不收單。
- **產業別**：證交所上市公司基本資料（`t187ap03_L`）每天補進 `symbols.industry_code`（沒有富果金鑰也有板塊成分股）。
- API：`heatmap.php`（`mode`、`sectors`、`scope`、`size`、`top`、`date`、`summary`）、`status.php`、`sectors.php?q=`、`symbols.php?q=`、`equity.php?range=`；全部只讀本機資料庫，不呼叫富果、證交所。

## 入口網站

`home.php`（首頁）、`login.php`、`register.php` 依美術總監的入口網站設計：共用頁首（sticky）與報價跑馬燈，版面片段在 `api/_entry.php`，樣式 `assets/css/entry.css`，互動 `assets/js/entry.js`。大字 STOCKT 用自架的 Archivo 900（`assets/fonts/`，只有拉丁字母，SIL OFL 1.1）。

- **跑馬燈**：證交所**最近一個交易日的收盤價**（`daily_value`；完整版 worker 每天 14:30 後抓一次 `STOCK_DAY_ALL`，免安裝版在打包時放進去，老師電腦不用連網；`seed.php twse` 可手動抓），標題寫「收盤價（日期）」，不用即時報價，訪客和已登入看同一份。漲跌用證交所的漲跌價差，沒有就跟再前一天比。股票是有人追蹤的板塊各取成交值前 3 名，不足 20 檔用全市場成交值補（最多 30 檔）。還沒抓到證交所資料時用模擬行情，並標明「模擬資料」。點一檔：已登入進看盤頁切到那檔（`index.php?symbol=`），未登入去登入頁。用 JS（requestAnimationFrame）推動；滑鼠移上去或鍵盤 Tab 進來暫停，有暫停／播放鈕，系統設了減少動態效果時先停著。
- **開發者**：首頁最底三格，資料在 `config/developers.json`（照片放 `assets/img/`，3:4）。
- 登入、註冊只換版面，PHP 邏輯、欄位、錯誤訊息不變；`register.php?code=XXX` 帶入邀請碼（自動大寫）。

## 看盤版面

預設 9 個模組（商品資訊列、五檔、刻度切換、K 線圖、下單區、指標副圖、帳戶資產、持倉損益、委託／成交），自選股從模組庫加入（手機預設有）。寬度 < 768px 用手機版面。

- 平常版面固定；按「編輯版面」才可拖曳標題移動、右下角調整大小、× 移除、模組庫加入，重疊的模組自動往下推；儲存／取消／重設。
- `api/layout.php` 伺服器驗證：模組白名單、不重複、整數座標、不超出欄數、不小於最小尺寸、不重疊、最多 16 個。
- **多圖分割**：K 線模組上方選 1／2／4 格。第 1 格是目前股票（跟刻度切換模組），其他格各自選股票與刻度；每格可加圖內副圖。設定存在版面裡（`chart.opts`）。
- 指標副圖模組自己畫在 canvas 上，x 軸對齊 K 線第 1 格並同步捲動與十字線。
- 點自選股、持倉或在商品資訊列輸入代號 → 換目前股票，相關模組一起換。

## 模擬撮合

| 項目 | 規則 |
|---|---|
| 收單 | 交易日 8:30–13:30；整股市價只在 9:00–13:25；零股 9:00–13:30 |
| 委託 | 整股限價 ROD、市價；零股（1～999 股）只能限價；不做 IOC/FOK、改價、盤後、融資券 |
| 檢查 | 價格在漲跌停（前收 ±10%）內、符合升降單位；買要可用現金夠（市價用漲停價估）並圈存，圈存金額寫在 `orders.reserved`、之後不重算；賣不能超過持股扣掛賣 |
| 成交 | 市價用最佳一檔整筆成交（沒有五檔用最新價）；限價送出時穿價以對手最佳價成交，之後成交價穿過以**限價**成交；8:30–9:00 的單開盤用開盤價判斷；不做部分成交 |
| 收盤 | 13:30 未成交 → 已失效，圈存退回；前幾天留下的單 worker 啟動時先清掉，撮合只看今天 8:30 以後的委託 |
| 防呆 | worker 停止（60 秒沒心跳）時不收新單；報價不是今天的（休市日、開盤前）不撮合、市價暫停；報價延遲 2 分鐘以上市價暫停 |
| 費用 | 手續費 floor(金額 × 0.1425%)，整股最低 20、零股最低 1；證交稅 floor(賣出 × 0.3%)，ETF 0.1% |
| 帳務 | 現金、持股立即變動（不模擬 T+2）；均價含買進手續費；已實現損益由成交紀錄重算；未實現扣預估賣出費用 |

撮合用**每個人自己的行情**：worker 每次更新報價、看盤那檔每筆逐筆成交都會檢查該使用者的掛單。

## 安全

PDO prepared statements；`password_hash`／`password_verify`、登入後 `session_regenerate_id`；所有 POST（含登入、登出、註冊）檢查 CSRF；user_id 一律從 session 取；畫面一律用 `textContent`；富果金鑰 AES-256-GCM 加密（`app_key` 在 web root 外的 `config.php`）；`config.php` 不進 Git（資料庫帳密也在裡面）；`api/_*.php` 直接開會 404 並由 `.htaccess` 擋掉；下單參數後端重驗。

## 測試

PHP 測試跑在 MySQL／MariaDB：每支測試建一個 `stockt_test_<pid>_<隨機>` 資料庫，結束時（含中途出錯）刪掉。連線用環境變數 `STOCKT_TEST_HOST`／`_PORT`／`_USER`／`_PASS`（預設 127.0.0.1:3306、root、空密碼），帳號要能建立和刪除資料庫。

```
# Linux 開發機：sudo apt install mariadb-server && sudo service mariadb start
# （root 要能用密碼登入：ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD('') OR unix_socket;）
for t in tests/*_test.php; do php $t | tail -1; done     # 全部 PHP 測試
```

```
php tests/mysql_test.php     # MySQL 專屬：帳號大小寫、BIGINT、key／change、併發下單只圈存一筆、DbBusy、每個 LIMIT ?、自選股、stockt.sql 匯出匯入、E2–E6、一鍵建立
php tests/auth_test.php      # 註冊、邀請碼、金鑰加密
php tests/market_test.php    # 時段、漲跌停、證交所解析、K 線合成、快取、呼叫上限、模擬行情
php tests/layout_test.php    # 版面驗證、多圖分割設定
php tests/trade_test.php     # 撮合規則（各時段、盤前開盤價、零股、ETF、失效、手算損益）
node tests/indicators.test.js
node tests/theme_test.js        # 五套 × 深淺的對比、沒有寫死的色碼、圖表色票與 CSS 一致
node tests/drawing_test.js      # 日期與價格範圍的統計文字
php tests/admin_test.php     # 管理員、產生與停用邀請碼、變更密碼
php tests/heatmap_test.php   # 熱力圖：盤中／盤後／篩選／未追蹤／參數錯誤、色階、面積、7 板塊
php tests/sectors_test.php   # 產業搜尋、代號搜尋、HTTP 401／405／400、設定頁 7 個板塊
php tests/status_test.php    # 時段、三種休市來源、臨時休市、實測一輪、status.php
php tests/equity_test.php    # 今日損益、預估賣出成本、資產快照、equity.php
node tests/treemap.test.js      # treemap 排版
node tests/h-search.test.js     # h-search 句子、aria-label、網址參數
php tests/entry_test.php     # 跑馬燈資料（收盤日、漲跌、股票清單、模擬資料後備、STOCK_DAY_ALL 匯入）、模擬行情以收盤為基準、首頁輸出
php tests/history_test.php   # 往前載入（快取、分頁、資料起點、補資料佇列）、畫線存取與權限
cd tests && npm install && cd .. && php tests/worker_test.php   # 用假富果伺服器跑真的 worker（WebSocket、優先順序、上限、金鑰錯誤）
```

## 待實測（開發環境連不到富果與證交所）

- 富果：每分鐘 60 次是否所有日內 API 共用；免費方案能否訂閱 books；WebSocket 訊息格式；`/intraday/tickers` 的 `industry` 參數；歷史分 K 實際能往前查多久（目前照文件寫 2023-05-23 起）；有沒有類股指數。
- 證交所：`STOCK_DAY` 與 `STOCK_DAY_ALL` 用真實資料測（含 `Change` 漲跌欄位的格式）；只有上市股票，上櫃（櫃買中心）還沒做。
- 國定休市日要手動寫進 `config.php` 的 `holidays`。

## 還沒做

- 板塊模組（前端）。板塊輪詢已在 worker 裡，資料寫進 quote_cache。
- 交易筆記介面（`trade_notes` 表留著）。
- Cloudflare 版（Workers + D1、Durable Objects 推送）。

## 授權標示

圖表 [KLineChart](https://klinecharts.com/)（Apache 2.0，`assets/vendor/klinecharts/` 附 LICENSE 與 NOTICE）。行情來自富果 MarketData 與證交所；依富果規範一人一帳號、不轉售或提供給第三人；證交所網站資料只供自己使用。首頁跑馬燈只用證交所 OpenAPI（`openapi.twse.com.tw`，政府資料開放授權）的收盤價，頁尾標示來源。

字型 Archivo 900（SIL Open Font License 1.1，`assets/fonts/OFL-Archivo.txt`）。
