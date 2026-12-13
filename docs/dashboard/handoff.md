# 交接說明：登入後儀表板＋板塊熱力圖（第一階段，只做桌機）

寫給：實作 session「期末網站規劃」（StockT repo HaKkaMan-0/StockT，分支 claude/determined-sagan-vhmbsu，起點 935b880）
狀態：**PM 審完、尚未交出**；等 Josh 同意後才送。
日期：2026-12-13（PM）

## 一、範圍
- **只做桌機**。手機版面與 RWD 不做（Josh 12-13：「先不開發手機版，暫時不打算在手機上製作」）。規格裡標「不做（Josh 12-13）」的段落只是紀錄，不要實作。
- 兩個新頁：`dashboard.php`（登入後首頁）、`heatmap.php`（板塊熱力圖）。
- 第一階段 15 個元素＝Josh 定的版面（`final-layout.json`）：
  - 儀表板 8 個：d-summary 帳戶概覽、d-equity 資產走勢、d-shortcut 快速前往看盤、d-status 市場與資料狀態、d-positions 持倉摘要、d-alloc 持股配置、d-sectors 追蹤板塊摘要（等距展開、最多 7 個）、d-watch 自選股。
  - 熱力圖 7 個：h-search 板塊搜尋（新）、h-toolbar 工具列、h-status 資料狀態、h-map 熱力圖、h-detail 選取個股、h-sectors 板塊排行、h-legend 色階圖例。
- **不做**：d-orders 今日委託（Josh 沒放進版面）、手機版、上櫃資料、市值面積、官方類股指數（第二階段）。

## 二、預設版面
- 直接用 `final-layout.json` 的 desktop（12 欄、列高 34、間距 8，`{id,x,y,w,h}` 與 `config/default-layout.json` 同格式）。
- 熱力圖的 `N1` 是 Josh 的備註格，對應到 **h-search**，位置 x0 y0 w12 h2。art-spec 第 9 節已把 N1 換成 h-search，照那份即可。
- 15 格全部大於或等於最小尺寸（tech 3.5＝art 7.3，逐格相同）。

## 三、要讀的規格（以這兩份為準，衝突時以 reviews/r1～r4-pm-decisions.md 裁決為準）
- `art-spec.md` v5.2：外觀、狀態、字串（0.4）、各元素（第 1、2 節）、h-search（2-7）、篩選連動（2-8）、色階（第 3 節，3.6 CSS 原樣貼入）、treemap 演算法（第 4 節）、最小尺寸（7.3）、預設版面（第 9 節）。
- `tech-spec.md` v5.2：時段與休市（1.0）、各元素資料（第 1 節）、輪詢與秒數（2.1，7 板塊見 2.1.3a／2.1.3b）、API（`heatmap.php` 2.6、`sectors.php` 2.9.2、`status.php` 1.8、`equity.php` 1.2）、字串表（2.8）、**檔案變更與測試清單（3.6，照這份逐項做）**、風險與待實測（第 4 節）。

## 四、重點決定（摘要，細節看規格）
1. **追蹤板塊上限 7**：每板塊代表股＝min(10, ⌊50÷板塊數⌋)，7 個板塊時每板塊 7 檔，總數不超過 50 檔，富果額度與一輪秒數和原本 5 板塊差不多（只開儀表板約 84 秒一輪）。常數 SECTOR_MAX=7、SECTOR_PER_MAX=10、SECTOR_TOTAL_CAP=50。
2. **h-search**：新 API `api/sectors.php?q=`（要登入、只收 GET、q 最多 20 字、有輸入最多回 12 筆）；確認後沿用 `heatmap.php?sectors=代碼`，h-map 只顯示該板塊，h-sectors／h-detail／h-legend 跟著，有篩選晶片與「清除」。
3. **盤中篩選未追蹤板塊**：顯示前一交易日收盤＋提示句，不多花富果額度（tech 2.9.4 方案 a）。h-status 照盤中畫；時段分段停在「盤中」，盤後專用控制（每板塊、日期、「全部上市產業」）不出現。
4. **熱力圖面積**：預設 √成交值，保留「等面積」切換。已知限制：某些交易日可能有 1～3 塊窄於 28px，這塊不放代號但仍可點、可用鍵盤、h-detail 可看（PM r4-6）。
5. **配色**：五套（墨金預設、夜幕藍、深海、紙本財經、霓虹夜市）× 深淺，紅漲綠跌，一律帶 ▲▼／＋−。
6. 資料表：新表 `equity_snapshots`（tech 1.2）；v5 沒有其他新表，`app_state` 多 `sector_round:{uid}`、`sector_counts` 兩種 key；`settings.php` 追蹤板塊表單加 `id="sectors"`。

## 五、未確認、要裝好後實測的
- 富果真實歷史與輪詢額度（雲端連不到富果）。
- 2026-12-25 是否休市（官方表已換 116 年，要手動寫 config holidays）。
- 櫃買中心上櫃資料來源（第一階段不做，畫面寫「不含上櫃」）。
- 前 7 名占板塊前 10 名成交值多少（裝好跑幾天後查 daily_value 再決定要不要調 SECTOR_TOTAL_CAP）。
- 互動版面頁只在 node 測試裡跑過，沒有在真瀏覽器裡開過。

## 六、參考檔
- 互動版面頁：`layout/index.html`（發布在 https://claude.ai/artifact/UQPQbKeRdsWXy6aFf8nhSp ，示意資料）；原始檔 `layout/src/`，測試 `layout/test/`。
- 檢查腳本：`tools/`（7 支，結束碼都要 0）。
- 審查紀錄：`reviews/`（r1～r5，每份產出最多退回兩次；PM 裁決 r1～r4）。
