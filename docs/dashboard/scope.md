# 登入後介面：儀表板＋板塊熱力圖　PM 範圍與驗收條件（2026-12-13 v1）

Josh 原話（12-13 10:31 台北）：「我還要開發登入後的介面，應該要有一個長得像儀表板的區域，可以看到帳戶概覽，然後有一個頁面是板塊熱力圖。」
另：頁面設計一律做成互動式網頁，讓他決定每個元素的位置。

## 現況（讀 StockT 分支 claude/determined-sagan-vhmbsu，935b880）
- 頁面：home.php（入口）、login/register.php、index.php（看盤，9 模組＋自選股，可自訂版面）、settings.php、admin.php。
- 已有 API：positions.php（account_summary：initial_cash、cash、reserved、available、market_value、equity、unrealized、realized、total_pnl、return_pct、reset_at，加每檔持倉 shares/avg_cost/cost/price/change_pct/market_value/unrealized/unrealized_pct/realized/stale）、orders.php、watchlist.php、quote.php、candles.php、layout.php、drawings.php。
- 板塊：user_sectors（每人最多 5 個，預設 24 半導體、28 電子零組件、15 航運、17 金融保險、27 通信網路）；sector_representatives()：每板塊取 daily_value 最新一天成交值前 10 名（沒有就照代號）。worker 輪詢順序：掛單股 → K 線 → 自選/持倉（每分鐘最多 20 次）→ 板塊代表股用剩下額度輪流（上限每人每分鐘 55 次）。
- 盤後：daily_value 由證交所 STOCK_DAY_ALL 匯入（只有上市；欄位 date、symbol、trade_value、close、change）。
- 沒有：每日資產快照表、板塊熱力圖頁、儀表板頁、頁首的頁面導覽（目前只有「管理」「設定」按鈕）。

## 範圍
1. 儀表板頁（建議檔名 dashboard.php）
   - 預設做法：登入後進儀表板（原本進看盤 index.php）。頁首加導覽「儀表板｜看盤｜熱力圖｜設定」。這是 PM 的預設，Josh 可改。
   - 必含：帳戶概覽（總資產、總損益與報酬率、可用資金、圈存、持股市值、未實現、已實現）。
   - 候選元素（美術、技術總監決定細節，Josh 在互動頁上決定要不要、放哪）：資產走勢、持股配置、持倉摘要、今日委託／成交、自選股、追蹤板塊摘要（小熱力圖）、市場與資料狀態（盤中/收盤、更新時間、額度）、快速前往看盤。
   - 每個元素要寫清楚資料來源；需要新資料表或新 API 的要標出來。
2. 板塊熱力圖頁（建議檔名 heatmap.php）
   - 方塊＝個股，依板塊分組；顏色＝漲跌幅（紅漲綠跌，帶 ＋−）；面積規則由兩位總監定。
   - 點方塊 → 看盤頁並切到那檔。
   - 要寫清楚：盤中能看到哪些股票、多久更新一次；盤後能看到什麼；富果免費方案與輪詢頻率造成的限制，要在畫面上讓使用者看得到（例如更新時間、資料延遲標示、「只含追蹤板塊的代表股」）。
3. 互動式版面頁（artifact）
   - 兩頁：儀表板、熱力圖，可切換。每頁的元素都可拖拉移動、調大小、刪除與加回；每個元素有編號與名稱。
   - 可切桌機（12 欄）/手機（4 欄）寬度；版面存在瀏覽器（localStorage）；最下面輸出版面 JSON 加複製按鈕，Josh 可貼回來，也能用編號口述調整。
   - 示意資料；套用五套配色（墨金預設、夜幕藍、深海、紙本財經、霓虹夜市）× 深淺，可切換。
   - 沿用 stockt-layout/index.html 的拖拉引擎與格線（列高 34、間距 8），JSON 格式與 config/default-layout.json 一致（id,x,y,w,h，分 desktop / mobile）。

## 不在範圍
- 實作（Josh 確認版面前不交給實作 session）。
- 真實下單、交易筆記與心情統計、上櫃盤後資料（除非技術總監確認免費拿得到）。

## 驗收條件
A1 帳戶概覽的每個數字都對得上 account_summary 現有欄位，或寫清楚新算法與資料來源。
A2 每個儀表板元素都標明：資料來源（現有 API／新 API／新表）、更新頻率、會不會多用富果額度。
A3 熱力圖的面積與顏色規則有明確公式與色階（含平盤、漲停/跌停、沒資料的方塊）。
A4 熱力圖寫清楚盤中與盤後各能看到哪些股票、更新多久一輪，數字依富果免費方案（每人每分鐘 55 次上限、自選持倉最多 20 次）算得出來。
A5 所有顏色只用 schemes.css 現有變數（或新增的要五套都定義、對比實算 ≥ 4.5:1），紅漲綠跌且帶 ▲▼／＋−，不能只靠顏色。
A6 手機（4 欄）版面也排得出來，元素最小尺寸有定義。
A7 互動頁：拖拉、調大小、刪除、加回、編號、桌機/手機切換、localStorage 保存、JSON 輸出＋複製、兩頁切換、五套配色×深淺都能用，沒有 console 錯誤。
A8 審查流程：美術與技術總監互審，PM 對照本驗收條件；有錯退回負責的人，每份產出最多退回兩次。
