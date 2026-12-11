# 改版比對：現有分支 → 12/12 定案架構

依定案架構的動工順序第 1 步整理。左邊是分支目前（commit 14d0bf6）的狀態，右邊是要改成的樣子。

## 資料表（10 張 → 15 張＋2 張輔助）

| 目前 | 定案 | 要改的地方 |
|---|---|---|
| users(id, username, password_hash, created_at) | users | 加 `fugle_key_enc`（AES-256-GCM，金鑰在 web root 外的 config.php）、`invited_by` |
| — | invite_codes | 新表；新增 register.php，`seed.php` 產生第一組邀請碼 |
| — | user_layouts | 新表；PK(user_id, device) |
| — | symbols / sectors / user_sectors / daily_value | 新表；worker 每天從富果 `/intraday/tickers` 與證交所 `STOCK_DAY_ALL` 更新 |
| quotes_cache（共用，也拿來當計數器） | quote_cache PK(user_id, symbol) | **每人分開**：富果不允許把行情給別人 |
| daily_candles（共用） | candles PK(user_id, symbol, timeframe, ts) | 分 K、日 K 都進這張；4H、週 K 程式合成 |
| watchlist(id, user_id, symbol, sort) | watchlist PK(user_id, symbol), sort, added_at | 改主鍵、加 added_at |
| accounts(initial_cash, cash, reserved) | sim_accounts(initial_cash, cash, reset_at) | 圈存記在每張買單的 `orders.reserved`（下單時實際擋的金額）；可用 = cash − 未結束買單 reserved 加總（審查 M1） |
| orders(side buy/sell, type market/limit, qty, reserved, status open/filled/cancelled/rejected, note) | orders(side B/S, type LIMIT/MARKET, qty_shares, filled_shares, status PENDING/PARTIAL/FILLED/CANCELLED) | 改欄位；多一個 **EXPIRED**（13:30 失效），定案只列四種，但「已失效」要跟「使用者撤單」分開；多 `reserved` 欄位（審查 M1） |
| fills | fills | 欄位相同 |
| positions(shares, avg_cost, realized_pnl) | positions(qty_shares, avg_cost) | 已實現損益改由成交紀錄重算 |
| settings(手續費折扣、最低手續費) | — | 拿掉：手續費固定 0.1425%，整股最低 20、零股最低 1 |
| memos（交易筆記，含介面） | trade_notes（期末不做，表留著） | **交易筆記介面拿掉**，表改成 trade_notes |
| — | （輔助）worker_requests | 定案沒有。記錄「畫面上有哪些圖要哪些資料」，worker 只抓這些（多圖分割要用） |
| — | （輔助）api_calls | 定案沒有。每個使用者過去 60 秒呼叫富果的次數，worker 與 API 共用，確保不超過 60 次 |

## 撮合規則差異

| 項目 | 目前 | 定案 |
|---|---|---|
| 收單時間 | 限價隨時、市價 9:00–13:30 | 交易日 8:30–13:30；整股市價只在 9:00–13:25；零股 9:00–13:30 |
| 零股 | 不行（1000 股倍數） | 可以，只能限價 |
| 限價買成交價 | 最佳賣價 ≤ 限價時以最佳賣價成交 | 送出時 ≥ 最佳賣價 → 以最佳賣價立即成交；之後成交價 ≤ 限價 → **以限價**成交 |
| 市價買圈存 | 最佳賣價估 | **漲停價**估 |
| 8:30–9:00 的單 | — | 用開盤價判斷 |
| 收盤 | 限價單一直掛著 | 13:30 未成交 → 已失效、退圈存 |
| 手續費 | 四捨五入、可設折扣與最低 | **無條件捨去**，整股最低 20、零股最低 1 |
| 證交稅 | 0.3% | 0.3%，ETF 0.1% |
| 價格檢查 | 參考價 ±10%、升降單位 | 前收 ±10%、升降單位（相同） |

## 行情架構差異

| 項目 | 目前 | 定案 |
|---|---|---|
| 誰去抓資料 | 瀏覽器呼叫 API 時，API 去抓 | 常駐 `worker.php` 抓，API 只讀快取 |
| 看盤那檔 | 每 2 秒查一次報價 | WebSocket 即時推送（五檔、逐筆，2 個訂閱） |
| 其他股票 | 各自查 | worker 依優先順序輪詢：有掛單 → 自選股、持股 → 板塊 |
| 富果金鑰 | 全站一把，在 config.php | 每人自己的，加密存在 users |
| 模擬行情 | API 內產生 | 搬進 worker，沒有金鑰的使用者用模擬行情 |

## 頁面與前端差異

| 目前 | 定案 |
|---|---|
| index.php 固定三欄版面 | 版面引擎 `layout.js`：12 欄（手機 4 欄）網格，預設版面、可自訂、存檔、重設 |
| app.js 一支檔 | `api.js`、`store.js`、`layout.js`、`poller.js`、`modules/*.js`（mount／update／destroy） |
| Lightweight Charts 4.2.0 | **KLineChart 10.1.1**（Apache 2.0，免標誌）；Pulse 指標用 `registerIndicator` 接上 `indicators.js` |
| 單一圖表 | **多圖分割**：K 線模組可切 1／2／4 格，每格各自選股票與刻度，記在版面設定 |
| 設定分頁（手續費） | settings.php：富果金鑰、追蹤板塊、重設資金 |
| — | register.php（邀請碼） |

## 保留沿用

- `indicators.js` 與測試（已與 Pulse 插件逐點比對）
- 證交所 `STOCK_DAY` 解析、民國日期、升降單位、4H／週 K 合成
- `_bootstrap.php` 的 PDO、session、CSRF、JSON 回應
- 刻度 1／5／15／60 分、4H、日、週

## 待實測（開發環境連不到富果與證交所）

- 富果每分鐘 60 次是否所有日內 API 共用；免費方案能否訂閱五檔（books）
- WebSocket 端點、認證與訂閱訊息格式
- `/intraday/tickers` 的產業代碼參數
- 證交所 `STOCK_DAY_ALL` 欄位
