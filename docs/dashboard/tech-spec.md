# 登入後介面：儀表板＋板塊熱力圖　技術總監規格（2026-12-13 v5.2）

依據：PM `dashboard/scope.md`（12-13 v1）、**PM 第 1 輪裁決 `reviews/r1-pm-decisions.md`（兩份規格共同依據，衝突時以它為準）**、美術審查 `reviews/r1-art-on-tech.md`；**PM 第 2 輪裁決 `reviews/r2-pm-decisions.md`**、美術第 2 輪審查 `reviews/r2-art-on-tech.md`、美術規格 `art-spec.md`（1-1 ⓘ、7.3）；
`architecture.md`、`database-plan.md`、`fugle-data-plan.md`、`matching-plan.md`；
StockT 分支 `claude/determined-sagan-vhmbsu`（935b880）實際程式：`stock_data/schema.sql`、`worker.php`、`api/_trade.php`、`_market.php`、`_engine.php`、`_bootstrap.php`、`positions.php`、`orders.php`、`watchlist.php`、`quote.php`、`assets/js/*.js`。
v4 另依：Josh 12-13 在互動版面頁說儀表板 D7（d-sectors 追蹤板塊摘要）「最多只會擺到 7 個板塊」；StockT `settings.php`（追蹤板塊表單與驗證）、`api/_auth.php`（`DEFAULT_SECTORS`）、`api/_ticker.php`。
v5 另依：**PM 第 3 輪裁決 `reviews/r3-pm-decisions.md`（v5 的依據）**、**Josh 12-13 排定的桌機版面 `final-layout.json`（不改）**、美術規格 `art-spec.md` **v5**（2-7 h-search、2-8 篩選連動、7.3）；StockT `stock_data/seed.php`（35 個產業代碼）、`api/_bootstrap.php`（`api_init()`、`json_err()`、`UserError`）、`api/_engine.php`（`sectorSymbols()` 600 秒快取、`demand()`）。
v5.1 另依：**PM 第 4 輪裁決 `reviews/r4-pm-decisions.md`**、美術第 4 輪審查 `reviews/r4-art-on-tech.md`（R4-T1～T10、R4-S1～S10）、我自己的 `reviews/r4-tech-on-art.md` 末尾 T1–T3。
v5.2 另依：**美術第 5 輪審查 `reviews/r5-art-on-tech.md`（R5-T1～T4，第 2 次退回、最後一次）**、我自己的 `reviews/r5-tech-on-art.md` T5–T7、美術規格 `art-spec.md` **v5.1**（0.4、2-1、2-7 字串原文）。
本文件只是規格，沒有改任何程式。元素編號沿用 PM 定的 15 個；v5 依 PM r3 加 **h-search** 共 16 個。**第一階段做 15 個（d-orders 不做），只做桌機。**

---

## v5.2 變更紀錄（美術第 5 輪退回第 2 次 `reviews/r5-art-on-tech.md`，最後一次；我自己的 `reviews/r5-tech-on-art.md` T5–T7）

只改字串、條件與舊文字；**API 形狀、算術、最小尺寸 w×h、需要高、Josh 版面、JSON 範例都沒變**。字串逐字照 art-spec v5.1 0.4、2-7。

| # | 改了哪裡 | 怎麼改 |
|---|---|---|
| R5-T1（＝我的 T5） | 2.8「篩選中・盤後、`top = 0` 或 `sectors[0].others = null`」列 | 補後半句：「只顯示 {name} 全部 {n} 檔；按「清除」回到全部追蹤板塊」（和同組另外兩句、art 0.4／2-7 相同） |
| R5-T2（＝我的 T6） | 2.8 sectors.php 錯誤列、2.8 新增兩列、3.6 `h-search.js` 列、3.6 v5.2 測試 | 其他錯誤改成**下拉一列可選的 option**（`role="option"`、有 id、**不放按鈕**）--danger「⚠ 讀取失敗，按 Enter 重試」；↓／↑ 選到按 Enter、點它，或沒選列時按確認／Enter＝重打一次，篩選不變（art 2-7）。2.8 加兩列：超過 20 字按確認／Enter 時第 2 列「搜尋字太長（最多 20 字），篩選沒有改變」；重試成功 `aria-live`「已重新讀取產業清單」。舊的「⚠ 讀取失敗」＋「重試」寫法全文已拿掉（v5.1 紀錄 R4-T4 那列保留為歷史） |
| R5-T3 | 2.8 `per_sector_reduced` 列條件、3.6 `h-status.js` 列、3.6 v5.2 測試 | 條件改成「（`universe = reps` **或 `mode_reason = untracked`**）且 `per_sector` < 10」。untracked 回應 `universe = "all"`，原條件不成立，h-status 照盤中畫時 ⓘ 會少這句 |
| R5-T4（＝我的 T7 第 2 點） | 2.7 h-toolbar 列、2.9.3「`mode_reason = untracked` 時各元素」、3.6 `h-toolbar.js` 列、第 5 節第 9 點「狀態」 | 未追蹤時不出現的盤後控制補齊三項：「每板塊、日期選單、「全部上市產業」晶片」（art 2-1 第 1 項） |
| 我的 T7 第 1 點 | 第 5 節第 9 點「提示句」「狀態」 | 拿掉已過時的「art 互動頁的暫定句請換掉」與「art 2-4『盤中依 tech 規格』＝這個」，改成「已對齊（art v5.1 0.4、2-4、2-7）」 |

### 驗證
- `tools/` 7 支腳本全部重跑，結束碼 0（見回報）。
- 全部 ```json 範例用 node `JSON.parse` 逐段解析（段數同 v5.1，13 段；本版沒有改 JSON）。
- 3.5 沒動，`check-layout-tech.js`／`check-layout.js` 讀的欄位不變。

---

## v5.1 變更紀錄（美術第 4 輪退回第 1 次 `reviews/r4-art-on-tech.md`；PM 第 4 輪裁決 `reviews/r4-pm-decisions.md`）

只改文字與交接清單；API 形狀只多兩處（`mode_reason = untracked` 時 `notes[]`、`per_sector` 改回盤中那組），算術、最小尺寸 w×h、Josh 版面都沒變。

### 錯誤（R4-T1～R4-T10，全改）
| # | 改了哪裡 | 怎麼改 |
|---|---|---|
| R4-T1（PM r4-1；＝我的 T2） | 2.9.3、2.6.3、2.6.4 v5 範例與說明、2.7 h-status／h-toolbar、2.8 `eod_twse`／`top`、風險 15、5-9「狀態」 | 盤中篩選未追蹤板塊時 **h-status 照盤中畫**（`reps_only`、實測一輪、延遲 n 檔，描述全部追蹤板塊）；時段分段停「盤中」、盤後專用控制不出現（前端不送 `top`、`date`）。範例 `notes` 改 `["untracked_live","reps_only","free_plan","no_otc","size_prev_value"]`；`per_sector` 照追蹤板塊回 7（`reps_only` 句要用；原本 null 會讓句子缺數字，自查發現）；13:30 後 `closed`、`close_basis` 照 live 回。風險 15 改成「h-sectors 置頂列的未追蹤徽章」 |
| R4-T2 | 2.8 `title` 列、2.9.4 | `title` ＝第 2 列提示句＋「。」＋說明（截斷時仍有全文） |
| R4-T3（PM r4-4；＝我的 T3） | 2.8、2.7 h-search 列 | `{n}` ＝ `sectors[0].count`；`{q}` ＝ sectors.php 的 `q`；h-search 各句改成逐列寫出條件與變數；`others = null`（總檔數 ≤ `top`）也用「只顯示 {name} 全部 {n} 檔」 |
| R4-T4 | 2.8 sectors.php 錯誤列 | 400：「⚠ 」＋`error`（兩種字串）、不改篩選、第 2 列不說「找不到」；其他錯誤「⚠ 讀取失敗」＋可鍵盤觸發的「重試」（**v5.2 已改成可選的 option，見 v5.2 R5-T2**）；401 照現有 |
| R4-T5（PM r4-2） | 2.9.2 `session`、2.9.4、2.8（新增 aria-label 列）、5-9 | 未追蹤列畫面不加字，只放 `aria-label`；aria-label 組法含列上全部可見文字；刪掉「可選的下拉後綴」 |
| R4-T6 | v5 結論第 4 點 | 不放字串，改指 2.8 三個代碼 |
| R4-T7 | 3.5 d-positions、d-orders | d-positions 需要高 120（表頭＋2 列×36＋「共 n 檔」）；d-orders 84（表頭＋1 列×36＋「還有 n 筆」）；w×h 不變 |
| R4-T8 | 3.4 測試、3.6 測試 | `top=mobile` 改成測「回 400」，不寫換算測試；3.6 v5.1 測試清單也列 |
| R4-T9 | 3.6 | `dashboard.php`／`heatmap.php` 註明 `<body class="pg-dash">`／`<body class="pg-hm">`；`dashboard.js`／`heatmap.js` 每個 `.mod` 掛 ResizeObserver 切 `.is-narrow`／`.is-wide`（480）；`style.css` 列改成「art 3.6 的 CSS 原樣貼入」＋規格 art 0.1、3.6、2-7 |
| R4-T10（PM r4-3；＝我的 T1） | 2.9.5、5-7 | 每板塊選項＝「前 9 檔｜前 30 檔｜全部」（`top=9／30／0`） |

### PM 第 4 輪裁決另外交辦的
- **3.6 交接清單逐模組列出前端檔**：新表「前端檔（逐模組）」——進入點 2 支（含 ResizeObserver、篩選狀態）、`treemap.js`、儀表板 8 個模組、熱力圖 7 個模組（h-search.js 的下拉／鍵盤／快取／錯誤列；h-sectors 的 `tracked_summary` 與未追蹤置頂列等）；`layout.js`、`style.css` 在修改表。**不含手機、不含 d-orders**（範圍行只列它們為「不做」）。
- **風險 14（PM r4-6）**：寫成結論「維持 √成交值預設＋保留等面積切換，列為已知限制，不再改尺寸」；3.6 新增「已知限制」三點；v5 結論第 6 點、2.4.4a、待實測 10、5-9 同步。

### 美術建議（R4-S1～S10）
| # | 採不採 | 改了哪裡 |
|---|---|---|
| S1 | 採 | 2.8 `title` 說明前半依「未滿／已滿 7 個 × 盤中／收盤後」四選一（滿 7 個說「先換掉一個」、收盤後說「下個交易日起」），後半共用 |
| S2 | 採 | `mode_reason = untracked` 時 h-legend、h-status 面積句都用 `size_prev_value`（2.6.3、2.6.4、2.7 h-legend、2.8、2.9.3） |
| S3 | 採 | 2.9.1 第 5 點：`?sector=` 回 400 → 清掉篩選、立刻再發一次不帶 `sectors` 的請求；壞編碼也當不合法 |
| S4 | 採 | 2.9.1 第 4 點列全清除入口（清除鈕、Esc、「全部」、盤後「全部上市產業」、h-sectors 再點、區頭再點） |
| S5 | 採 | 「沒有上市資料」放產業名後面（2.8、2.9.5） |
| S6 | 採 | 2.8 加條件 `sectors[0].others = null` → 「全部 {n} 檔」 |
| S7 | 採 | 2.4.4a、2.9.5 註明示意值和 art 7.4 不同、結論一樣 |
| S8 | 不改 | tech 已寫「約 31 個中文字寬」（`check-layout-tech.js` 實算 372px），由 art 改 |
| S9 | 採 | 3.6 前端逐模組表 |
| S10 | 採 | 3.2、3.6 `layout.js`：meta 加 h-search（H7、板塊搜尋、`.no-head`、6×2）；新頁裝置固定 desktop、不打 `layout.php`、設定檔沒有 `mobile` 不報錯（看過 StockT `layout.js` 的 `deviceNow()` 會在 < 768 切 mobile，所以要寫明） |

### 驗證
- `tools/` 7 支腳本全部重跑，結束碼 0（見回報）。
- 全部 ```json 範例用 node `JSON.parse` 逐段解析（段數同 v5，13 段；v5 範例改過的那段也過）。
- 3.5 只改「需要高」「依據」欄，`check-layout-tech.js`／`check-layout.js` 讀的第 1～3 欄不動。

---

## v5 變更紀錄（PM 第 3 輪裁決 `reviews/r3-pm-decisions.md`：Josh 12-13 定版面、只做桌機、新增 h-search）

Josh 12-13 的決定（主頻道原話）：12:30「儀表板D7幫我等距的展開，不過這邊最多只會擺到7個板塊」；12:37 貼回版面（`final-layout.json`，只取桌機，本文不改）；12:39「先不開發手機版，暫時不打算在手機上製作」；熱力圖 N1 備註「板塊搜尋，按下確認後，熱力圖只會顯示該板塊裡的對應股票」→ PM 規格化為新元素 **h-search「H7 板塊搜尋」**（位置照 N1：桌機 x0 y0 w12 h2）。美術同時出了 art-spec **v5**（h-search 外觀 2-7、篩選連動 2-8、h-map 6×11、h-sectors 3×9、h-search 6×2），本版和它對齊。

### 結論（給實作）
1. **只做桌機**。手機版面、RWD、手機預設值一律標「不做（Josh 12-13）」，段落保留不刪（下表）。交接範圍只含桌機（3.6）。
2. **第一階段 15 個元素**＝Josh 桌機版面的 14 個＋h-search：儀表板 d-summary、d-equity、d-shortcut、d-status、d-positions、d-alloc、d-sectors、d-watch；熱力圖 h-search、h-toolbar、h-status、h-map、h-detail、h-sectors、h-legend。**d-orders 第一階段不做**；它只用現有的 `orders.php?scope=today`（不用改），沒有只服務它的新 API 或查詢，所以只是前端模組與那一條輪詢不做（1.5、1.10）。
3. **h-search**（2.9）：新 `GET api/sectors.php?q=`（全部產業、標 `tracked`）；確認後 `heatmap.php?sectors=代碼`，回應多 `filter`、`mode_reason`、`tracked_summary`（2.6.3）。
4. **盤中篩選未追蹤板塊：採 (a)**——顯示前一交易日收盤（上市全部成分股，前 30 檔＋其他）＋h-search 第 2 列提示（2.8 `untracked_live`／`untracked_live_full`／`untracked_closed`；v5.1 更正，結論不放字串），**零額外富果額度**；(b) 暫時插進輪詢不採用（2.9.4 有算式與理由）。
5. **篩選追蹤中板塊時要不要優先輪詢那一板塊**：算過（2.1.3b）。只開熱力圖時本來就 60 秒一輪，優先輪詢**沒有任何好處**；只有另一個視窗也開著儀表板／看盤時，那一板塊會從 84～155 秒變 60 秒，代價是其他 42 檔變 90～210 秒。第一階段不做，列第二階段選項。
6. **h-map 7 板塊 × 7 檔**（2.4.4a，`tools/treemap-sim-tech.js` v5 重寫）：Josh 9×17 每塊 ≥ 28×20 ✓（示意值最小 49×89）；美術 v4 最小 6×10 ✗（1 塊 27×58）→ 美術 v5 已改 6×11 ✓（最小 43×36）。**h-sectors** Josh 3×10 放 7 列＋未追蹤置頂列 ✓（需要 317，內容 363）。Josh 版面 15 格全部 ≥ 新最小尺寸，**沒有要交 PM 的不過格**；另列一個資料面風險給 PM（風險 14：√成交值面積在某些交易日仍可能有 1～3 塊比 28×20 窄，任何尺寸都無法保證；v5.1：PM r4-6 定案維持 √成交值＋等面積切換，列為已知限制）。
7. **3.5** 改成和 art v5 7.3 逐格相同：d-sectors 桌機 3×6 → **6×9**（art v4）、h-map 6×10 → **6×11**、h-sectors 3×6 → **3×9**、新增 h-search **6×2**；手機欄只留對照、不做。

### 改了哪裡
| 位置 | 怎麼改 |
|---|---|
| 檔頭 | v5；依據加 r3-pm-decisions、final-layout.json、art v5；元素數 15 → 16（加 h-search），第一階段 15 個 |
| 0 節 | d-orders 列標「第一階段不做」；加 h-search 列；結論段加 v5 |
| 1.5、1.10 | d-orders 第一階段不做；`status.php` 只看 d-status |
| 1.7 | 照 art v4 1-7 改成「每板塊一欄、等距展開」；最小 6×9 |
| 2.1.3b | **新**：7 板塊＋篩選的秒數表（含優先輪詢與 (b) 的代價） |
| 2.4.4 | 手機三點標不做；新增 **2.4.4a**（h-map、h-sectors 在 Josh 版面與最小尺寸的驗證） |
| 2.6.1 | `sectors` 單一未追蹤代碼的處理；`scope` 未追蹤固定 `all`；`size=equal` 只剩工具列手動；`top=mobile` 不做 |
| 2.6.3 | 新欄位 `filter`、`mode_reason`、`tracked_summary`；`notes[]` 新代碼 |
| 2.6.4 | 新範例：盤中篩選未追蹤板塊；錯誤加一句 |
| 2.6.6、2.7 | 手機部分標不做；2.7 加 h-search 列 |
| 2.8 | 新句 `untracked_live`、`untracked_live_full`、`untracked_closed`（h-search 第 2 列，art 2-7 交給技術定）；h-search 其他句照 art 0.4；手機句標不做 |
| 2.9 | **新**：h-search 行為、`api/sectors.php`、確認後怎麼查、未追蹤方案 (a)、盤後與上櫃、快取／防抖／SQL 注入／長度上限 |
| 3.1～3.4 | 加 `api/sectors.php`、`app_state` `sector_counts`、settings.php 錨點、測試；layout.js 只用桌機 |
| 3.5 | 和 art v5 7.3 逐格相同（上面 7.）；手機欄標不做；v5 註 |
| 3.6 | **新**：實作交接清單（新增／修改的 PHP、JS、SQL，常數，資料表），只含桌機 |
| 4、5 | 風險 14、15；待實測 10；第 5 節第 9 點（要美術對齊的） |
| tools | `treemap-sim-tech.js` 重寫（v5）；`check-layout-tech.js` 加第 5 部分（Josh 版面）、讀得懂 art v5 的「—」 |

### 只做桌機：標「不做（Josh 12-13）」的地方
| 位置 | 原本是什麼 | v5 |
|---|---|---|
| 2.2.1 | 盤後 `top=mobile` 的說明 | 不做（Josh 12-13） |
| 2.4.4 | 手機等面積、手機盤後 `top=mobile`、手機模擬 | 不做（Josh 12-13） |
| 2.6.1 | `size=equal` 由手機版面自動送；`top=mobile` | 自動送不做；`equal` 只剩 h-toolbar 手動切「等面積」；`top=mobile` 不做（傳了當 400） |
| 2.6.4 | 盤後範例下「手機版面送 `top=mobile`」那句 | 不做（Josh 12-13） |
| 2.6.6 | 「桌機手機同規則」、手機雙點 `touch-action` | 只有桌機；`touch-action` 可留（觸控筆電無害） |
| 2.7 | h-toolbar 手機第二列水平捲動、手機預設 `top` | 不做（Josh 12-13） |
| 2.8 | 手機 toast「方塊較小時…」；`top` 句的手機預設 | 不做（Josh 12-13） |
| 3.2 | `layout.js` meta 改成 `{desktop, mobile}` | 不做；第一階段只用桌機最小尺寸、唯讀固定版面 |
| 3.3 | 共用頁首「手機四等分」 | 不做（頁首只排桌機） |
| 3.5 | 手機 w×h 欄 | 只留和 art 7.3 對照，不實作、不驗收 |
| 5 | 第 7 點手機盤後 `top=9`／`top=mobile` | 不做（Josh 12-13） |
| 0 節、v2～v4 紀錄裡的手機數字 | — | 歷史紀錄，不改字 |

### 驗證
- `node tools/treemap-sim-tech.js`：結束碼 0（Josh 9×17 的 7 板塊 × 7 檔示意值每塊 ≥ 28×20）。
- `node tools/check-layout-tech.js`：第 1 部分 16 列（含 h-search）和 art v5 7.3 桌機全「✓ 相同」；第 5 部分 Josh 版面 15 格全 ✓；結束碼 0。art 的 `check-layout.js`、`min-size.js` 也照跑，結束碼 0。
- 2.1.3b 每一格用 node 照 `max(60, ⌈S × 60 ÷ B⌉)` 算（逐列算式寫在表下）。
- 全部 ```json 範例（v4 的 11 段＋v5 新增 2 段 = 13 段）用 node `JSON.parse` 逐段解析。
- StockT repo（`claude/determined-sagan-vhmbsu`，935b880）只讀：`stock_data/schema.sql`（`sectors`、`symbols.industry_code` 有索引、`daily_value` PK）、`seed.php`（35 個產業代碼）、`api/_market.php`（`sector_representatives()`）、`api/_engine.php`（`sectorSymbols()` 600 秒快取、`pollSectors()`、`demand()`）、`api/_auth.php`（`DEFAULT_SECTORS`）、`api/_bootstrap.php`（`api_init()`、`json_err()`、`require_method()`、`migrate_schema()`）、`settings.php`（追蹤板塊表單）、`stock_data/worker.php`（每日作業 99–101 行）。沒有改程式。

---

## v4 變更紀錄（Josh 12-13：追蹤板塊上限 7）

原設計：每人最多追蹤 5 個板塊 × 每板塊 10 檔代表股 = 最多 50 檔，2.1.3 的一輪秒數全部以 50 檔算（富果免費方案每人每分鐘用 55 次，`fugle_rate_limit`）。v4 把追蹤上限改成 **7**，並決定 6～7 個板塊時每板塊幾檔。

### 決定（預設）：代表股總數上限 50，板塊多時每板塊自動減檔
`per_sector = min(10, ⌊50 ÷ 追蹤板塊數⌋)`：1～5 個板塊 **10 檔**（和 v3 完全相同）、6 個 **8 檔**（48）、7 個 **7 檔**（49）。

| 情況（2.1.3 列號） | B（次/分） | 5 板塊 × 10 = 50 檔 | **7 板塊 × 7 = 49 檔（v4 預設）** | 7 板塊 × 10 = 70 檔（不採用） |
|---|---|---|---|---|
| 只開熱力圖（1） | 55 | 60 秒 | **60 秒** | 77 秒 |
| 只開儀表板，持倉＋自選 k ≥ 20（5） | 35 | 86 秒 | **84 秒** | 120 秒 |
| 看盤頁＋1 分 K＋自選持倉 20（7） | 34 | 89 秒 | **87 秒** | 124 秒 |
| 最差：再加 3 檔掛單＋WebSocket 斷線（9） | 19 | 158 秒 | **155 秒** | 222 秒 |

全部列（含 6 個板塊）與延遲比例在 2.1.3a。

### 為什麼選「總數上限 50」，不選「每板塊固定 10 檔」
1. **一輪不變慢**：總數 ≤ 50，2.1.3 每一列的秒數不變（實際少 1～3 秒）。每板塊固定 10 檔（70 檔）時每一列慢約 40%（4200 ÷ 3000），連「只開熱力圖」都從 60 秒變 77 秒。
2. **延遲門檻會被撐大**：門檻 `max(120, 2 × 一輪)` 跟著一輪走，所以 70 檔在正常輪詢時被標延遲的比例仍是 0%；但門檻本身變成 240 秒（只開儀表板）～444 秒（最差），也就是一檔 7 分多鐘沒更新也不算延遲，盤中熱力圖就不像「盤中」。用舊的 120 秒門檻看，70 檔最差有 46% 的方塊超過 2 分鐘沒更新（49 檔 23%）。
3. **D7 畫面**：d-sectors 每列小方塊數 = `per_sector`。7 列 × 7 個 = 49 個方塊；7 個 16×16 方塊加間距寬 7×16＋6×2 = 124px，桌機 3 欄（內容 284，右側 60% 約 170）不用縮成 12×12；10 個要 178px，3 欄時一定要縮，7 列 × 10 = 70 個方塊在同一個模組也太密。
4. 收盤補抓每天仍 ≤ 50 次；h-map 盤中方塊數 ≤ 50，3.5 的 h-map 方塊數量基準不變（板塊數變多的影響見 2.4.4 v4 模擬）。

代價（照實寫）：
- **代表性**：7 個板塊時每板塊只看成交值前 7 名，少了第 8～10 名。台股多數板塊成交值集中在前幾名，但前 7 名占前 10 名成交值多少**未確認**（本機沒有 `daily_value` 資料，風險 12）。
- **等權平均的穩定**：7 檔平均的雜訊約是 10 檔的 √(10/7) ≈ 1.20 倍；缺 1 檔資料時影響 1/7 ≈ 14%（10 檔是 10%）。畫面本來就寫「代表股等權平均，非官方類股指數」，可接受。
- 從 5 個加到 6 個板塊時，原本 5 個板塊的代表股也會從 10 檔變 8 檔；設定頁與 d-sectors ⓘ 要寫出來（2.8 新句 `per_sector_reduced`、3.2 設定頁文字）。要每板塊 10 檔就追蹤 5 個以下。
- 若 Josh 要「7 個板塊也每板塊 10 檔」：只要把常數 `SECTOR_TOTAL_CAP` 改成 70，規格其他地方都用 `per_sector`、`sector_count` 變數寫，不用再改；代價是 2.1.3a 右側那幾欄。

### 改了哪裡
| 位置 | 怎麼改 |
|---|---|
| 0 節 | h-map 列改「最多 7 個板塊 × `per_sector` 檔（≤ 50）」；結論段加一句 v4 |
| 1.7 | d-sectors 每列小方塊數 = `per_sector`、最多 7 列 |
| 2.1.1 | 追蹤上限 7、`per_sector` 規則、總數 ≤ 50 |
| 2.1.2 | 一輪公式改用 S（代表股總數）：`T = max(60, ⌈S × 60 ÷ B⌉)` |
| 2.1.3a | 新增：5／6／7 個板塊與 70 檔的逐列秒數、延遲比例、`stale_after` |
| 2.1.5 | 收盤補抓仍 ≤ 50 次 |
| 2.3 | 「10 檔」改 `per_sector`，寫 7 檔的穩定度 |
| 2.4.4 | 板塊下限 7 個時 7.14%；手機盤後 `top` 改 `per_sector − 1`（新值 `top=mobile`）；7 個板塊的方塊模擬 |
| 2.6.1 | `sectors` 最多 7 個；`top` 加 `mobile` |
| 2.6.3 | 頂層加 `sector_count`、`sector_max`；寫明 `per_sector` 怎麼算（依追蹤板塊總數，不依這次 `sectors` 選了幾個） |
| 2.6.4 | 盤中、盤後、summary 盤中、summary 盤前 4 個範例加 `sector_count`、`sector_max`；新增 7 個板塊的 summary 範例 |
| 2.7 | h-toolbar 晶片最多 7 顆、手機 `top=mobile` |
| 2.8 | `reps_only` 改用 `{sector_count}`、`{per_sector}` 帶入；新句 `per_sector_reduced`、d-sectors 空狀態 `{sector_max}`；`top` 手機預設 |
| 3.2、3.4 | `_market.php` 常數與 `sector_per_sector()`、`sector_representatives()` LIMIT 5→7；`settings.php` 上限 5→7；影響與測試 |
| 3.5 | d-sectors、h-sectors 7 個板塊需要的高度（格子數待美術，表下 v4 註） |
| 4、5 | 風險 12、13；第 5 節第 8 點（要美術一起改的） |

### 程式要改的地方（照 935b880 實際程式）
- `api/_market.php`（236–264 行，板塊代表股那段）：
```php
const SECTOR_MAX = 7;          // 每人最多追蹤幾個板塊（v4，原 5）
const SECTOR_PER_MAX = 10;     // 每板塊代表股最多幾檔
const SECTOR_TOTAL_CAP = 50;   // 代表股總數上限：盤中一輪秒數（tech-spec 2.1.3）以它為準

/** 每板塊代表股檔數：1～5 個板塊 10、6 個 8、7 個 7（總數 ≤ SECTOR_TOTAL_CAP） */
function sector_per_sector(int $n): int
{
    return $n <= 0 ? SECTOR_PER_MAX : min(SECTOR_PER_MAX, intdiv(SECTOR_TOTAL_CAP, $n));
}

function sector_representatives(int $uid, ?int $perSector = null): array
{
    ...
    $st = $pdo->prepare('SELECT industry_code FROM user_sectors WHERE user_id = ? ORDER BY sort LIMIT ' . SECTOR_MAX); // 原 LIMIT 5
    ...
    $perSector ??= sector_per_sector(count($codes)); // 依「追蹤板塊總數」，不是呼叫端想看的子集合
    ...（其餘不變）
}
```
  函式上方註解「user_sectors，最多 5 個」「各取 10 檔」改成「最多 SECTOR_MAX 個」「各取 sector_per_sector() 檔」。原本第二個參數預設 10，現有呼叫端（`_engine.php` 151 行 `sectorSymbols()`）都沒帶第二個參數，改成 null＝自動後不用改呼叫端。
- `settings.php`：2 行註解「最多 5 個」→「最多 7 個」；38–39 行 `count($codes) > 5`、「最多追蹤 5 個板塊」→ `SECTOR_MAX`；178 行 `for ($i = 0; $i < 5; $i++)` → `SECTOR_MAX`（7 個選單）；174 行說明文字改成「最多 7 個產業。每板塊代表股為前一日成交值前 10 名；追蹤 6 個時每板塊 8 名、7 個時 7 名，總數維持 50 檔內，盤中更新速度不變（收盤後從證交所 STOCK_DAY_ALL 更新）。」（常數已經由 `_trade.php` → `_market.php` 載入）。
- `api/heatmap.php`（新）：`sectors` 參數最多 `SECTOR_MAX` 個；回 `sector_count`、`sector_max`、`per_sector`（2.6.3）。
- **不用改**：`api/_auth.php` `DEFAULT_SECTORS`（新使用者預設 5 個，每板塊 10 檔）；`api/_engine.php`（`sectorSymbols()` 每 600 秒重抓清單，改設定後最多 10 分鐘生效，清單變了 2.1.4 實測一輪自動重新起算）；`api/_ticker.php`（跑馬燈：全站所有人追蹤的板塊每板塊 3 檔、最多 30 檔，只讀 `daily_value`，不吃富果）。

### 沒改、要美術配合（第 5 節第 8 點）
- **d-sectors、h-sectors 最小高度**：7 列 × 36 = 252 > 桌機 3×6 的內容 195；手機 7 × 40 = 280 > 4×7 的 237。建議最小桌機 3×8（279）、手機 4×9（321；4×8 是 279，差 1px）。3.5 這張表依 PM 裁決 7 要和 art 7.3 逐格相同，v4 先不動格子數，只在表下寫數字，等美術定了兩份一起改。預設版面 d-sectors（桌機 4×6、手機 4×7）也放不下 7 列。
- art 0.4、1-7 的文字（「每板塊 10 檔」「10 個 16×16 小方塊」「5 個停點」「到設定頁選最多 5 個」）要改成 2.8 用變數帶入的版本。
- h-map 7 個板塊的最小尺寸要重跑（2.4.4 v4 模擬：桌機 6×10 有 1 塊寬 27 < 28；手機 4×15 有 3 塊 < 40×40）。
- h-toolbar 桌機 6×3：7 顆板塊晶片估算仍 3 列（96 ≤ 110，用 `check-layout-tech.js` 同一套估寬，名稱最長的 7 個也是 3 列），不用改。

### 驗證
- 秒數：2.1.3a 每一格用 node 照 `max(60, ⌈S × 60 ÷ B⌉)` 重算（S = 50／48／49／70）。
- 全部 ```json 範例（v3 的 10 段＋v4 新增 1 段 = 11 段）用 node `JSON.parse` 與 python `json.loads` 逐段解析。
- 3.5 格子數沒動：`node tools/check-layout-tech.js`（第 1 部分 15 列全「✓ 相同」、結束碼 0）、`node tools/check-layout.js`（結束碼 0）照舊通過；這兩支沒有算 7 個板塊的情況，7 個板塊的數字是另外用同一套算式算的（3.5 v4 註、2.4.4 v4 模擬）。
- `api/_market.php`、`settings.php`、`_engine.php`、`_auth.php`、`_ticker.php` 只讀，沒有改程式。

---

## v3 變更紀錄（回應 r2-art-on-tech 與 PM 第 2 輪裁決 r2-pm-decisions.md；第 2 次退回，最後一次）

### 錯誤（A2-T1～A2-T4，全改）
| 編號 | 怎麼改的 |
|---|---|
| A2-T1 最小尺寸 | 3.5 整張表改成和 art 7.3 逐格相同（15 列 × 桌機／手機），含本輪 PM 對美術的裁決 h-toolbar 桌機 **6×3**（T2-A1）、d-status 桌機 **3×4**（T2-A2）；比 v2 加大 14 格，列在 3.5 結尾，沒有變小的格。「內容區 px」改用和 art 7.4、`tools/min-size.js` 同一套算式：格子 px − 邊框 2 −（標題列 31）− **上下內距**（有標題列 16、無標題列 6、h-map 10），v2 少扣內距（h4 寫 127，實際 111；h1 寫 32，實際 26），已更正，並把每格的內容區 px 與「需要 px」寫進表。撤回 v2 的「h-toolbar 桌機一列、6～11 欄水平捲動」（改成桌機以控制為單位換行、最多 3 列；只有手機第二列水平捲動）與 h-status「前三項一行」（改成桌機 3 行、手機 4 行，PM 11 的句子都要看得到）。第 5 節第 3 點同步改寫：d-summary 4×7 美術已確認（r2-art-on-tech 二-4：內容 237，桌機需要 190、手機 215），不用 h8。 |
| A2-T2 一輪秒數 | 2.1.3 表 12 列逐列照 `T = max(60, ⌈3000 ÷ B⌉)` 重算：第 7 列 88→**89**、第 10 列 136→**137**，其餘 10 列原本就照進位、數字不變；2.1.2 的公式改寫成同一個進位式（v2 寫的是 `50 ÷ B × 60`，沒寫進位）；0 節「約 88 秒」→「約 89 秒」；2.1.3 例外說明 2×88 = 176 → 2×89 = 178。第 10 列舊門檻延遲比例 (137−120)÷137 = 12.4%，仍寫 12%。 |
| A2-T3 休市資料 | heatmap.php 回應的 `status` 物件加 `holiday_reason`、`holiday_name`、`next_trading_day`（和 status.php 同一個 `market_session()`）；2.6.3 列出 `status` 物件全部欄位；2.6.4 盤中、盤後兩個範例同步加欄位，另補休市日（2027-01-01）的回應；2.7 h-status 資料欄列出 `status.holiday_name`、`status.next_trading_day`。`summary=1` 不回 `status`（d-sectors 不顯示休市句）。 |
| A2-T4 d-summary 說明 | 1.1「兩個要讓 UI 知道的現有行為」第 1 點與 2.8 d-summary 列都改成 art 1-1 的 ⓘ 原文（總損益標籤旁 ⓘ 浮層，兩句，`{n}`、`{unpriced_cost}` 由 API 帶入）；拿掉 v2 總損益下方的兩行可見小字；`exit_cost_est` 的可見位置寫明是明細「預估賣出成本」一格。d-summary 維持 4×7。 |

### PM 第 2 輪裁決的附帶項
| 項目 | 怎麼改的 |
|---|---|
| summary 加 `per_sector`、寫明 `t[]` 排序 | 2.6.4 `summary=1` 盤中、盤前兩個範例都加 `per_sector`（d-sectors ⓘ「每板塊 10 檔」的 10 由它帶入）；2.6.3 寫明 `t[]` ＝ `sector_representatives()` 的順序：依 `size_basis_date` 那天成交值由大到小、同值依代號；完整回應的 `tiles[]` 也依 `trade_value` 由大到小（盤中＝前一交易日、盤後＝當天），沒有成交值的排最後。 |
| `no_data_reason` 文字對照 | 2.4.1 新增對照表（6 個值、判斷條件與順序、畫面文字），2.4.3、2.8 都引用這一張；文字和 art 3.3 的 4 句逐字相同（`not_yet`「今天還沒輪到」、`no_quote`「無今日資料」、`ex_rights`「除權息日」、`no_trade`「今日未成交」），另外 `bad_ref`→「無今日資料」（art v3 3.3 已列）、`no_session`→「今日未開盤」（沿用今日損益 `no_session` 的同一句；art 2-1 讓 pre／holiday 時「盤中」分段 disabled，畫面正常不會遇到，API 仍回，避免直接打 API 時誤寫成「今天還沒輪到」）。 |
| 手機盤後預設 `top=9` | 2.6.1 `top`、2.4.4、2.7 h-toolbar 寫明：手機版面盤後（追蹤板塊）由前端送 `top=9`（9 檔＋「其他」＝每板塊 10 塊，4×15 等面積最小 65×46、0 塊 < 40×40；T2-A3 算的 top=10＋其他＝11 塊有 5 塊 < 40×40）；API 預設仍是 30（`sectors=all` 10），桌機版面不送。2.8 加「每板塊依成交值前 {top} 檔」。 |

### 建議（A2-T5～A2-T13）
| 編號 | 採用？ | 怎麼改／理由（一行） |
|---|---|---|
| A2-T5 無資料文字與標記 | 採用 | 對照表見上一節；2.4.3 無資料的標記由「無」改成 art 3.3 的 1px --text-3 內框（N6 ≥ 5.50）。 |
| A2-T6 art 才有的句子 | 採用 | 2.8 一併列出 6 句，並寫明條件與帶入的欄位（`trade_date`、`top`、`status.last_quote_at`、`stale_after`）；「（2 輪）」只在 `round_seconds` 有值且 2 × `round_seconds` ≥ 120 時寫，其他寫「超過 120 秒」（和 art v3 0.4 同條件）；`top = 0` 寫「每板塊全部」；最新報價不是今天時加日期。 |
| A2-T7 summary `per_sector`、`t[]` 排序 | 採用 | 同附帶項。 |
| A2-T8 `prev_close_source` | 採用 | 2.6.3 列出三個值 `quote`／`twse_close`／`twse` 與意義；只有 `twse_close` 要 title。 |
| A2-T9 範例 coverage 不一致 | 採用 | 1.8 status.php 範例的 `sector_coverage` 改成和 2.6.4 heatmap 同一組（fresh 46、stale 3、nodata 1）。 |
| A2-T10 實測一輪的判斷 | 採用 | 2.1.4 條件改 `last["q:代號"] > roundStart`，並寫明原因（時間戳是整數秒，同一秒剛抓的幾檔會被當成新一輪已抓過）。 |
| A2-T11 列數規則 | 採用 | 1.4、1.5 改成「前端依模組高度顯示放得下的列，最後一列換成『共 n 檔…』／『還有 n 筆…』」，不寫死 5、不展開；API 照舊回全部。 |
| A2-T12 d-orders 依賴 status.php | 採用 | 1.10 寫明 status.php 在 d-status 或 d-orders 任一在版面上時都要發。 |
| A2-T13 手機盤後 top | 改用 PM 裁決 | PM 定 `top=9`（不是建議的 10），理由見附帶項。 |

### 我自己在 r2-tech-on-art 第七節說要改的
1. 3.5 照 art 7.3 加大、撤回水平捲動與第 5 節舊說法 → 已改（A2-T1）。
2. heatmap.php `status` 加休市欄位 → 已改（A2-T3）；完整回應加 `dates`（最近 60 個有盤後資料的日期，給 h-toolbar 日期選單，v2 只寫了 SQL 沒寫從哪個 API 拿）；`tiles[]`、`t[]` 排序 → 已寫（2.6.3）。
3. 2.4.3 無資料加內框 → 已改。
4. 2.8 d-summary 照 art、`no_data_reason` 對照、「前 {top} 檔」、null 時不寫「2 輪」 → 已改。
5. `session` 為 `pre`／`holiday` 時請求 `mode=live`：tile `no_data_reason = "no_session"`（文字「今日未開盤」）→ 已加進 2.4.1 對照表。
6. 手機盤後 `top=9`、更新 2.4.4 的模擬數字（手機 4×15）→ 已改。
7. 2.7 h-detail：☆／★ 由 `watchlist.php` GET 判斷（GET 只回清單，不登記報價需求、不吃富果額度）→ 已加。

### 驗證
- 全部 ```json 範例（10 段：1.1、1.2、1.8、1.9 各 1，2.6.4 盤中、收盤後差異、盤後、休市日差異、summary 盤中、summary 盤前 6 段）用 node `JSON.parse` 與 python `json.loads` 逐段解析，全部通過。
- 1.1 帳戶範例、2.6.4 漲跌停與面積權重數字沒動（r2-art-on-tech 第二節已驗算全對）。
- 3.5 的內容區 px 用 node 照上面的算式重算一次，和 art 7.4（美術 v3）逐格相同，含本輪新尺寸 h-toolbar 桌機 6×3 = 606×110、d-status 桌機 3×4 = 284×111。
- `node tools/check-layout-tech.js`（對 art v3、tech v3）：第 1 部分 15 列全「✓ 相同」、art 小於 tech 0 格；第 2 部分預設版面 4 組 ✓；第 3 部分 h-toolbar、d-status、h-status 全 ✓；結束碼 0。這支是我的腳本，v3 只改一處：d-status「桌機預設」那欄的高度改讀 art 7.1（原本固定 3，美術把預設改成 4×4 後會誤報 ✗）。`node tools/check-layout.js`（美術）也全 ✓。

---

## v2 變更紀錄（回應 r1-art-on-tech 與 PM 裁決）

### 錯誤（11 條全改）
| 編號 | 怎麼改的（一行） |
|---|---|
| A-T1 色階 | 2.4 改採美術 5 級＋漲停／跌停（.hm-d5….hm-u5、.hm-ul、.hm-dl），底色 --buy／--sell 與 --panel-2 color-mix，刪掉 --up／--down／--down-bg 當底色；無資料＝--panel-2 平底＋「—」、延遲＝原色＋斜線紋＋時鐘圖示（PM 裁決 2）；舊瀏覽器後備照 T-A19；漲跌停判斷改「等於」。 |
| A-T2 面積下限 | 2.4 板塊下限改 `min(12%, 50% ÷ 板塊數)`（PM 4）；面積改 √成交值（桌機）／等面積（手機）；個股下限 `max(w, 0.15 × 板塊平均 w)`；沒有成交值用板塊中位數。由 API 算好 `size`、`share`。 |
| A-T3 方塊欄位 | 2.6 每個 tile 固定回 `prev_close`、`limit_up`、`limit_down`、`trade_value`（＋`trade_value_date`，不隨面積規則變）、`updated_at`、`stale`、`no_data`；板塊回 `trade_value_sum`、`up/down/flat`、`avg_pct`（等權）。 |
| A-T4 summary | `summary=1` 固定 `scope=reps`，每板塊附精簡逐檔 `t[]`（symbol、name、change_pct、level、state）；盤前／休市回最近交易日的代表股（2.6.4）。 |
| A-T5 一輪秒數 | worker 每輪實測寫回 `app_state`（`sector_round:{uid}`，算法 2.1.4）；heatmap.php、status.php 回 `round_seconds`、`round_measured_at`、`oldest_age`。 |
| A-T6 市場狀態 | status.php 加 `session`（pre／open／closed／holiday）、`holiday_reason`、`holiday_name`、`next_trading_day`、`last_quote_at`；休市日判斷寫在 1.0（官方開休市表＋config＋當天實際沒交易資料）。 |
| A-T7 今日損益缺報價 | account_summary 加 `today_missing`（檔數），寫明 `missing_quote` 只看開盤時持有或現在持有的檔。 |
| A-T8 持倉更新時間 | account_summary 每檔持倉加 `updated_at`（＋`industry_name`）。 |
| A-T9 代號／名稱搜尋 | 新增 `GET api/symbols.php?q=`（只讀 symbols 表，最多 6 筆）；最近看過「存 8 筆、顯示 6 筆」。 |
| A-T10 只開儀表板 | 2.1.3 重算：只開儀表板時持倉＋自選會吃 20 次額度，k ≥ 20 檔時一輪約 86 秒；表格改成依情境列出（見 2.1.3）。 |
| A-T11 最小尺寸 | 3.5 改成桌機、手機兩組的單一張表（PM 7），以 r1-art-on-tech 統一表為起點，套用我在 r1-tech-on-art 第四節撤回的調整，再逐項 px 實算；並更正統一表 d-summary 的算法（少扣標題列 31px），桌機／手機都改 4×7。 |

### 建議（A-T12～A-T21）
| 編號 | 採用？ | 理由（一行） |
|---|---|---|
| A-T12 延遲門檻跟一輪走 | 採用 | PM 裁決 3：熱力圖 `stale_after = max(120, 2 × round_seconds)`；帳戶、持倉、自選維持 120 秒（`STALE_AFTER`）。我在 T-A34 原本反對，依 PM 裁決撤回。 |
| A-T13 點方塊互動 | 部分採用 | 依 PM 裁決 5（不是美術 v1 的「桌機直接去」）：有 h-detail 時單擊選取、雙擊／Enter 到看盤；沒有 h-detail 單擊直接去。T-A28 的實作細節保留。 |
| A-T14 equity 區間 | 採用 | PM 裁決 8：`range=1w|1m|3m|all`。 |
| A-T15 今天的點重複 | 採用 | `points` 最後一筆已是今天時 API 不回 `now`（`now: null`）。 |
| A-T16 沒報價時恆等式 | 採用 | 加 `unpriced_cost`；完整恆等式 `total_pnl = realized + unrealized + exit_cost_est − unpriced_cost`，畫面說明見 1.1。 |
| A-T17 d-alloc | 採用 | 前 4 名＋其他（圖表色只有 --s1～--s4）；positions 加 `industry_name`；沒報價的持股不畫（維持 tech 做法，美術已同意）。 |
| A-T18 收盤依據與順便跑模式 | 採用 | 回應加 `close_basis`（fugle_close／last_poll）；`engine = inline` 時 h-status 加一句背景不更新；文字列在 2.8。 |
| A-T19 無漲跌幅限制股票 | 不採用原寫法 | 改用「等於漲停價」判斷（T-A18），超過 10% 的新股自然不會被判漲停；資料庫沒有上市日期，不需要新旗標。 |
| A-T20 頁首「管理」、編輯版面 | 採用 | 「管理」留在右側按鈕（只有管理員看得到），導覽固定四項；「編輯版面」只在看盤頁（PM 裁決 6）。 |
| A-T21 盤後前 30 檔＋日期 | 採用 | API 加 `top`（追蹤板塊預設 30、`sectors=all` 預設 10），其餘合併成 `others`；日期選單維持最近 60 個交易日。 |

### PM 裁決對照（兩份規格都照這個寫）
| 裁決 | 本文位置 |
|---|---|
| 1 色階 5 級＋漲跌停、--buy／--sell 與 --panel-2、舊瀏覽器 T-A19 | 2.4.2 |
| 2 無資料與延遲兩種畫法 | 2.4.3 |
| 3 延遲門檻 max(120, 2×一輪)、round_seconds、oldest_age | 2.1.4、2.6、1.8 |
| 4 面積：桌機 √成交值、手機等面積、板塊下限 min(12%, 50%÷N)、「前一交易日成交值」文字 | 2.4.4、2.8 |
| 5 點方塊 | 2.6.6 |
| 6 第一階段固定版面、不做編輯版面 | 3.2、3.3 |
| 7 最小尺寸一張表、桌機／手機兩組 | 3.5 |
| 8 equity_snapshots、14:35、空狀態兩點虛線、1w／1m／3m／all | 1.2 |
| 9 今日損益、exit_cost_est、unpriced_count、畫面說明 | 1.1 |
| 10 盤中／盤後預設跟 mode=auto，同一套時段規則 | 1.0.3 |
| 11 畫面固定文字 | 2.8 |

### 我自己在 r1-tech-on-art 第四節說要改的
1. 3.5 最小尺寸：d-sectors 3×6；撤回 d-equity、d-positions、d-watch 的過嚴高度（改 5、4、4）；手機 d-status、d-shortcut、h-detail 接受寬 3；h-status 手機高 2。→ 已改（3.5）。
2. 2.4 色階 5 級、漲停判斷「等於」、面積 √成交值、無成交值用中位數。→ 已改。
3. tile 加 limit_up／limit_down／prev_close；summary 附精簡 tiles；status.php 加 session；新增 symbols.php。→ 已改。
4. `layout.js` meta 改成桌機、手機兩組最小尺寸。→ 寫在 3.2。

---

## 0. 先講結論

| 編號 | 資料結論（一行） | 新東西 | 多用富果？ |
|---|---|---|---|
| d-summary | 7 個數字直接對 `account_summary()['account']`；加今日損益、預估賣出成本、沒報價檔數與成本 | account_summary 加欄位 | 否（持股報價在自選持倉 20 次/分 額度內；見 2.1.3 對熱力圖的影響） |
| d-equity | 新表 `equity_snapshots`，交易日 14:35 後一筆；今天的點用即時 equity | 新表＋`api/equity.php` | 否（極少數情況收盤後補 1 次/檔，見 1.2） |
| d-alloc | `positions[].market_value` ＋ `cash`；前 4 名＋其他；可切「依板塊」 | positions 每列加 `industry_code`、`industry_name` | 否 |
| d-positions | `account_summary()['positions']`，每列有 `updated_at` | positions 每列加 `updated_at` | 否（同 d-summary） |
| d-orders | **第一階段不做（v5，Josh 桌機版面沒有它）**；原定 `orders.php?scope=today` 原樣 | 無 | 否 |
| d-watch | `watchlist.php` ＋ `quote.php?symbols=` 原樣 | 無 | 否（在 20 次/分 額度內，但會讓熱力圖一輪變慢，見 2.1.3） |
| d-sectors | `heatmap.php?mode=auto&summary=1`：板塊等權平均、漲跌平家數、每檔精簡資料 | `api/heatmap.php` | 否 |
| d-status | `api/status.php`：session（盤前／盤中／收盤後／休市）、最後報價時間、實測一輪秒數、額度 | `api/status.php`、開休市日匯入 | 否（開休市表是證交所 OpenAPI，一天一次） |
| d-shortcut | 代號／名稱搜尋＋最近看過、持股、自選 | `api/symbols.php`、localStorage `stockt.recent` | 否 |
| h-toolbar | 時段、板塊、面積規則、盤後範圍與日期 | 無 | 否 |
| h-map | 盤中＝追蹤板塊（最多 7 個，v4）× 每板塊 `per_sector` 檔上市代表股（1～5 個板塊 10 檔、6 個 8 檔、7 個 7 檔；合計 ≤ 50 檔）；盤後＝證交所 STOCK_DAY_ALL（只有上市） | `api/heatmap.php` | 否 |
| h-legend | 靜態色階＋面積規則一句話 | 無 | 否 |
| h-sectors | heatmap 回應的 `sectors[]` | 無 | 否 |
| h-detail | heatmap 回應的 tile（不另外打 quote.php） | 無 | 否 |
| h-status | heatmap 回應的 `session`、`round_seconds`、`coverage`、`rate`、`close_basis`、`top`、`status`（含 `holiday_name`、`next_trading_day`、`last_quote_at`） | 無 | 否 |
| h-search（v5） | 新 `api/sectors.php?q=` 建議全部產業（標追蹤中）；確認後 `heatmap.php?sectors=代碼` 只看那一個板塊；盤中選到未追蹤板塊 → 前一交易日收盤＋提示（2.9） | `api/sectors.php`、heatmap 回應多 `filter`、`mode_reason`、`tracked_summary` | 否（採 (a)，2.9.4） |

**熱力圖盤中一輪（實測值為準，下面是估算）：只開熱力圖 60 秒；只開儀表板、持倉＋自選 ≥ 20 檔約 86 秒；看盤頁＋K 線＋自選持倉 20 約 89 秒；再加 WebSocket 斷線與 3 檔掛單約 158 秒。** 延遲門檻跟著一輪走（max(120, 2×一輪)），正常輪詢時不會有方塊被標延遲；只有卡住（429、worker 停）時才會。計算在 2.1.3。**v4：追蹤 6～7 個板塊時每板塊自動減到 8／7 檔（總數 48／49 ≤ 50），上面的秒數不變（實際少 1～3 秒，2.1.3a）。**

**v5：只做桌機；第一階段 15 個元素＝Josh 桌機版面 14 個＋h-search（d-orders 不做）。篩選追蹤中板塊不改一輪秒數（只開熱力圖仍 60 秒）；篩選未追蹤板塊盤中顯示前一交易日收盤，零額外富果額度（2.1.3b、2.9.4）。Josh 版面 15 格全部 ≥ 最小尺寸（2.4.4a、3.5）。**

**本頁面全部只讀伺服器快取，前端不會打富果；儀表板與熱力圖本身不增加富果呼叫。** 但儀表板的 d-summary／d-positions／d-watch 會登記持倉與自選的報價需求（看盤頁本來也會），這會占用自選持倉的 20 次額度、間接讓熱力圖變慢（A-T10）。新增的外部呼叫只有：收盤補抓（2.1.5，富果，收盤後）、資產快照補價（1.2，富果，收盤後，通常 0 次）、證交所開休市表（1.0.2，一天一次，不是富果）。

---

## 1. 儀表板（dashboard.php）

### 1.0 共用：市場時段 session 與休市日（d-status、d-orders、heatmap 的 mode=auto 都用這一套）

#### 1.0.1 session 定義（台北時間）
| session | 條件 | 畫面文字（d-status、h-status 共用） |
|---|---|---|
| `pre` 盤前 | 交易日 00:00–09:00（含 08:30–09:00 收單） | 「盤前」 |
| `open` 盤中 | 交易日 09:00–13:30（現有 `is_trading_time()`） | 「盤中」 |
| `closed` 收盤後 | 交易日 13:30–24:00 | 「收盤」 |
| `holiday` 休市 | 不是交易日（週末、休市日、當天被判定沒有交易） | 「休市」（有名稱時「休市：行憲紀念日」） |

`config('force_market_open')`（開發用）為真時一律 `open`，和現有 `in_session()` 一致。

#### 1.0.2 休市日怎麼判斷（三個來源取聯集）
現況：`is_trading_day()` = 平日且不在 `config('holidays')`，而預設 `holidays` 是空陣列 → **目前國定假日會被當成交易日**（worker 會照樣輪詢）。v2 改成：

1. **證交所官方開休市表**（主要來源）。
   - 端點：`GET https://openapi.twse.com.tw/v1/holidaySchedule/holidaySchedule`（證交所 OpenAPI，免費、不用金鑰）。
   - 我讀到的內容（讀取工具回傳的存檔時間 2026-12-12 04:47 UTC）：欄位 `Name`、`Date`（民國 7 碼 `YYYMMDD`，例 `1160101`）、`Weekday`、`Description`；**回傳的是民國 116 年（2027）整年**，例：`1160101 中華民國開國紀念日`、`1160104 國曆新年開始交易日`、`1160201 農曆春節前最後交易日`、`1160202 市場無交易，僅辦理結算交割作業。`、`1161231 117年中華民國開國紀念日（補假）`。
   - 解析規則：`Date` 轉西元；`Name` 含「交易日」的（「開始交易日」「最後交易日」）**是交易日，不算休市**；其他平日的列都算休市（含「市場無交易，僅辦理結算交割作業」）；週末的列略過（週末本來就休）。
   - worker 新增 `daily_twse_holidays()`：每天一次（任何時段，失敗 6 小時後重試），結果**合併**存進 `app_state` `twse_holidays`（JSON：`{"2027-01-01":"中華民國開國紀念日",…}`），**只加不刪**——因為這個端點每年年底就換成下一年，舊年份要靠之前存下來的。另記 `twse_holidays_at`。
   - 網頁順便跑模式：`engine_inline_tick()` 每日段落也呼叫同一個函式（一天一次）。
2. **config `holidays`**（現有，手動）：官方表沒有涵蓋的日期手動補。**2026 年 12 月剩下的休市日要手動寫進這裡**：官方 OpenAPI 已經換成 116 年，我查不到 115 年版本的官方表（另試 `https://wwwc.twse.com.tw/holidaySchedule/holidaySchedule?response=html&queryYear=109`，回傳的仍是 116 年的表，歷年查詢參數**未確認**）。所以 2026-12-25（週五）是否休市，**未確認**，請安裝的人自己對照證交所網站 https://www.twse.com.tw/zh/holidaySchedule/holidaySchedule （頁面要 JS，有 CSV 下載）。
3. **當天實際沒有交易資料**（處理臨時休市，例如颱風）。實例：證交所新聞稿 2026-10-22 公告「臺灣證券交易所集中交易市場 115 年 10 月 23 日休市一天」（颱風，台北市停止上班），這種日期不會在年初的開休市表裡（https://www.twse.com.tw/staticFiles/news/news/tsecnews/8a8216d6a0fa351b01a1638507940202.pdf ，2026-12-13 讀取）。判斷：
   - 平日 09:10 後，該使用者今天 09:00 後從富果抓到的報價 ≥ 3 檔（`quote_cache.source = 'fugle'` 且 `fetched_at ≥ 今天 09:00`），而且**全部** `trade_date ≠ 今天`（富果 quote 的 `date` 是最後交易日）→ 寫 `app_state` `closed_today = 日期`（`reason: no_trade_data`）。
   - 平日 14:30 後 STOCK_DAY_ALL 回傳的資料日期 < 今天 → 同樣寫入（`reason: no_twse_data`）。
   - 模擬行情（mock）一律是今天的日期，不會觸發；這種情況只能靠 1、2。
   - 管理頁（admin.php）可手動按「今天休市」寫同一個 key（`reason: admin`），作為最後保險。

```
market_holidays() = keys(twse_holidays) ∪ config('holidays') ∪ { closed_today 的日期 }
is_trading_day(d) = 平日 且 d ∉ market_holidays()          ← 改這一個函式，worker、撮合、收單一起受益
holiday_reason    = weekend | twse_schedule | config | no_trade_data | no_twse_data | admin
```
影響：`is_trading_day()` 改了之後，休市日 worker 停止盤中輪詢、`is_order_window()` 為假（不收單），這是**修正既有問題**。第 3 項是事後判斷：颱風當天 09:00–09:10 之間系統仍以為開盤，掛單不會成交（富果報價不是今天的，`quote_is_today()` 為假，撮合本來就會跳過）。

#### 1.0.3 盤中／盤後預設（mode=auto，PM 裁決 10；美術規格照同一張表）
| session | 今天的 daily_value（STOCK_DAY_ALL）已匯入？ | heatmap `mode` | 資料 | 畫面時段標籤 |
|---|---|---|---|---|
| `pre` | — | `eod` | 最近交易日的盤後資料 | 「盤前 · 顯示 12/11 收盤」 |
| `open` | — | `live` | 代表股即時輪詢 | 「盤中」 |
| `closed` | 否（13:30 到約 14:30） | `live`，`closed: true` | 代表股最後一輪或收盤補抓 | 「收盤」＋依 `close_basis` 的說明（2.8；說明句只在 h-status，d-status 只顯示「收盤」） |
| `closed` | 是 | `eod` | 今天的證交所收盤資料 | 「收盤 · 證交所 12/14」 |
| `holiday` | — | `eod` | 最近交易日的盤後資料 | 「休市 · 顯示 12/11 收盤」 |

h-toolbar 的「盤中／盤後」切換預設跟回應的 `mode` 走；使用者手動切換後，該頁面停留期間不再自動切（重新整理才回到 auto）。

### 1.1 d-summary 帳戶概覽（必含）

#### 現有欄位對照（A1）
來源：`GET api/positions.php?quotes=1` → `data.account`（`_trade.php` 的 `account_summary()`）。

| 畫面上的數字 | 欄位 | 公式（照現有程式） |
|---|---|---|
| 總資產 | `equity` | `cash + market_value` |
| 總損益 | `total_pnl` | `equity − initial_cash` |
| 報酬率 | `return_pct` | `total_pnl ÷ initial_cash × 100`，小數 2 位 |
| 可用資金 | `available` | `cash − reserved` |
| 圈存 | `reserved` | 未結束買單 `orders.reserved` 加總（下單時寫死，不重算） |
| 持股市值 | `market_value` | Σ `round(最新價 × 股數)`（**毛額，沒扣賣出費用**；沒報價的持股不計入） |
| 未實現 | `unrealized` | Σ（市值 − 預估賣出手續費 − 預估證交稅 − 持有成本），只算有報價的 |
| 已實現 | `realized` | 依 fills 平均成本法重算（成本含買進手續費），重設後歸零 |
| （次要）現金 | `cash` | 含圈存 |
| （次要）初始資金 | `initial_cash` | |

#### account_summary() 要加的欄位（只加不改，看盤頁不受影響）
| 新欄位 | 定義 |
|---|---|
| `exit_cost_est` | Σ 有報價持股的 `calc_fee(市值, 零股?) + calc_tax(市值, 代號)` |
| `unpriced_count` | 持股中 `price` 為 null 的檔數 |
| `unpriced_cost` | 那些持股的持有成本合計（A-T16） |
| `stale_count` | 持股中 `stale = true` 的檔數（門檻 120 秒，`STALE_AFTER`） |
| `today_pnl`、`today_pct` | 見下；算不出來時 null |
| `open_equity` | 回推的今天開盤資產（除錯與說明用） |
| `today_basis` | `ok`／`no_session`（session 是 `pre` 或 `holiday`）／`missing_quote` |
| `today_missing` | `missing_quote` 的檔數（A-T7）；`ok` 時 0 |
| `positions[].updated_at` | `quote_cache.fetched_at` 轉台北時間 `YYYY-MM-DD HH:MM:SS`；沒報價 null（A-T8） |
| `positions[].industry_code`、`industry_name` | `symbols.industry_code`、`sectors.name`；`00` 或查不到 = `"00"`、`"其他"` |

#### 兩個要讓 UI 知道的現有行為（PM 裁決 9：畫面要說明）
1. **總損益 ≠ 已實現＋未實現**。完整恆等式（差 1～幾元是平均成本四捨五入）：
   ```
   total_pnl = realized + unrealized + exit_cost_est − unpriced_cost
   ```
   例：100 元買 1 張 → 現金少 100,142；現價 100 → total_pnl = −142、unrealized = −584、差 442 = 手續費 142 + 證交稅 300（美術審查已驗算）。
   畫面（照 art 1-1，PM 裁決 9）：`exit_cost_est` 是明細裡獨立一格「預估賣出成本」（13／500、不帶正負號）；說明放在**總損益標籤旁的 ⓘ 浮層**（`<button aria-expanded>`），文字是 2.8 d-summary 列（art 1-1 原文，兩句）。總損益下方**不放**可見小字（v2 寫的「已實現＋未實現（已扣預估賣出費稅 1,348）」作廢：它讀起來像「總損益＝已實現＋未實現」，正好是要說明不相等的那件事；放了手機 4×7 也放不下，215＋32 > 237）。
2. **沒有報價的持股市值算 0**，總資產會偏低；`unpriced_count`、`stale_count` 用來顯示「n 檔沒有報價／n 檔延遲」。

#### 今日損益：精確定義
模擬帳戶沒有入金出金（只有重設），從今天的成交回推「今天開盤時的帳戶」：
```
今天的成交 F = fills WHERE user_id = ? AND filled_at >= 今天 00:00（台北）
開盤現金   cash_open = cash_now
                     + Σ_買 (round(價×股) + fee)        ← 把今天買進花掉的錢加回來
                     − Σ_賣 (round(價×股) − fee − tax)  ← 把今天賣出收到的錢扣掉
開盤股數   shares_open[s] = shares_now[s] − Σ_買 股數[s] + Σ_賣 股數[s]
參考價     ref[s] = quote_cache.prev_close（= 富果 referencePrice，除權息日已調整），且該列 trade_date = 今天
開盤資產   open_equity = cash_open + Σ_s round(ref[s] × shares_open[s])
今日損益   today_pnl  = equity（現在）− open_equity；today_pct = today_pnl ÷ open_equity × 100（2 位）
```
- 需要報價的檔：`shares_open[s] > 0` 的要有今天的 `ref[s]`；現在持有的要有今天的現價。今天買今天賣光的不需要（A-T7）。缺任何一個 → `today_basis = missing_quote`、`today_missing = 缺的檔數`、`today_pnl = null`。
- 三個例子（今天新買、昨天持有、今天賣光）美術審查已手算驗證：+2,400、+858、+2,545。
- 今天重設過：fills 被刪、現金回初始 → open_equity = initial_cash，自動成立。
- 畫面：`today_basis ≠ ok` 時畫「—」並附原因（`no_session`「今日未開盤」／`missing_quote`「n 檔還沒有今天的報價」）。開盤後 ≤ 1 輪就會有。
- 頻率：收單時段 5 秒、其他 30 秒（`trading.js` 現有）。讀快取，不打富果。

#### 回應範例 `GET api/positions.php?quotes=1`（示意數字，已逐項驗算）
```json
{"ok":true,"data":{
  "account":{
    "initial_cash":1000000,"cash":696969,"reserved":30042,"available":666927,
    "market_value":305000,"equity":1001969,"unrealized":-1782,"realized":2403,
    "total_pnl":1969,"return_pct":0.20,"reset_at":"2026-12-01 09:12:00",
    "exit_cost_est":1348,"unpriced_count":0,"unpriced_cost":0,"stale_count":0,
    "open_equity":1002969,"today_pnl":-1000,"today_pct":-0.10,"today_basis":"ok","today_missing":0
  },
  "positions":[
    {"symbol":"2330","name":"台積電","shares":100,"avg_cost":1051.49,"cost":105149,
     "price":1085.0,"change_pct":1.40,"market_value":108500,"unrealized":2872,"unrealized_pct":2.73,
     "realized":0,"stale":false,"updated_at":"2026-12-14 10:31:28","industry_code":"24","industry_name":"半導體業"},
    {"symbol":"2603","name":"長榮","shares":1000,"avg_cost":200.285,"cost":200285,
     "price":196.5,"change_pct":-1.26,"market_value":196500,"unrealized":-4654,"unrealized_pct":-2.32,
     "realized":0,"stale":false,"updated_at":"2026-12-14 10:31:40","industry_code":"15","industry_name":"航運業"}
  ],
  "status":{"market_open":true,"order_window":true,"worker_alive":true,"source":"fugle","key_error":null,"now":"2026-12-14 10:32:05"}
}}
```
驗算：2330 零股 100 股 @1,050 → 金額 105,000、手續費 149 → 成本 105,149；現價 1,085 → 市值 108,500，預估賣出手續費 154、證交稅 325 → 未實現 2,872。2603 1 張 @200 → 成本 200,285；現價 196.5 → 市值 196,500，費 280、稅 589 → 未實現 −4,654。exit_cost_est = 154+325+280+589 = 1,348。另有一筆已賣光的交易已實現 +2,403 → cash = 1,000,000 − 105,149 − 200,285 + 2,403 = 696,969。total_pnl = 1,969 = 2,403 − 1,782 + 1,348 − 0 ✓。今日：參考價 2330 = 1,070、2603 = 199，今天沒成交 → open_equity = 696,969 + 107,000 + 199,000 = 1,002,969，today_pnl = −1,000（= +15×100 − 2.5×1,000）✓。

#### 富果額度
`positions.php?quotes=1` 會把持股登記成 `quote` 需求（`REQUEST_TTL` 120 秒）→ worker 在「自選／持倉每分鐘最多 20 次」額度裡每 60 秒更新一次。同一人開幾個分頁只算一次（依代號去重）。**這會占用 B（板塊可用額度），見 2.1.3。**

### 1.2 d-equity 資產走勢（新表）

#### 新表 `equity_snapshots`
```sql
CREATE TABLE IF NOT EXISTS equity_snapshots (
  user_id INTEGER NOT NULL REFERENCES users(id),
  date TEXT NOT NULL,                 -- 交易日 YYYY-MM-DD（台北）
  equity INTEGER NOT NULL,            -- cash + market_value（同 account_summary）
  cash INTEGER NOT NULL,
  market_value INTEGER NOT NULL,
  realized INTEGER NOT NULL,
  unrealized INTEGER NOT NULL,
  positions INTEGER NOT NULL,         -- 持股檔數
  partial INTEGER NOT NULL DEFAULT 0, -- 有幾檔不是用當天收盤價（>0 時圖上標示）
  created_at TEXT NOT NULL,
  PRIMARY KEY (user_id, date)
);
```
放進 `schema.sql`，也加進 `migrate_schema()` 的「後來新增的表」區塊。

#### 誰寫、何時寫（PM 裁決 8：14:35 後）
- worker 新增 `daily_equity_snapshots()`：**交易日**（1.0.2 的 `is_trading_day()`）14:35 後，且（今天的 STOCK_DAY_ALL 已匯入 或 已過 15:30）時，對每個有 `sim_accounts` 的人寫一筆，`INSERT OR REPLACE`，一天一次（`app_state` `equity_snap = 日期`）。
- 每檔持股的收盤價（依序）：① `daily_value`（今天）的 `close`；② `quote_cache.price` 且 `trade_date = 今天`、`fetched_at ≥ 今天 13:31`；③ 使用者有富果金鑰時收盤後補抓 1 次（通常是上櫃股；**唯一多用富果的地方**）；④ 都沒有：快取最後價格，`partial += 1`。
- 網頁順便跑模式：`engine_inline_tick()` 每日段落呼叫同一函式，該使用者 14:35 後第一次有請求時寫入（此模式沒有 STOCK_DAY_ALL，只能走 ②③④）。
- 非交易日不寫。重設帳戶：`reset_account()` 加 `DELETE FROM equity_snapshots WHERE user_id = ?`。

#### API：`GET api/equity.php?range=1w|1m|3m|all`（新；預設 1m）
| range | 起點 |
|---|---|
| `1w` | 今天往前 7 個日曆天 |
| `1m` | 上個月同一天 |
| `3m` | 3 個月前同一天 |
| `all` | 帳戶起點 |

- `start`：區間起點的資產。帳戶起點（`sim_accounts.reset_at`，沒重設過用 `users.created_at`）在區間內 → `{date, equity: initial_cash, reason: "reset"|"created"}`；否則取區間起點當天或之前最後一筆快照（`reason: "range"`）。
- `points`：區間內的快照，日期遞增。
- `now`：即時 equity；**`points` 最後一筆已是今天時回 `null`**（A-T15）。
```json
{"ok":true,"data":{
  "range":"1m","initial_cash":1000000,
  "start":{"date":"2026-12-01","equity":1000000,"reason":"reset"},
  "points":[
    {"date":"2026-12-09","equity":998420,"cash":696969,"market_value":301451,"partial":0},
    {"date":"2026-12-10","equity":1003115,"cash":696969,"market_value":306146,"partial":0},
    {"date":"2026-12-11","equity":1002969,"cash":696969,"market_value":306000,"partial":0}
  ],
  "now":{"equity":1001969,"at":"2026-12-14 10:32:05","stale_count":0,"unpriced_count":0}
}}
```
（12-11 的 1,002,969 和 1.1 範例的 `open_equity` 一致：12-11 收盤 2330 = 1,070、2603 = 199。）

#### 畫法要求（PM 裁決 8）
- 空狀態：沒有任何 `points` 時，畫 `start` 與 `now` 兩點的**虛線**，圖內文字「每天收盤後記一筆，明天起會有走勢」。
- `partial > 0` 的點：空心點＋提示「有 n 檔用的是收盤前最後報價」。
- 缺日：折線直接連過去，X 軸用實際日期，不補假資料。
- 圖表用 inline SVG 自己畫（不加套件）。
- 頻率：載入時一次、切區間時一次，之後每 10 分鐘；今天那點跟著帳戶 5／30 秒更新。富果：否。

### 1.3 d-alloc 持股配置
- 來源：同 d-summary 的 `positions[]` ＋ `account.cash`。
- 公式：每檔占比 = `market_value ÷ equity`；現金 = `cash ÷ equity`（可細分可用／圈存）。依市值排序，**前 4 名＋「其他」**（A-T17，圖表色 --s1～--s4）。`price` 為 null 的持股不畫，圖下註明「n 檔沒有報價未列入」（分母 equity 不含它們，用成本畫會超過 100%）。
- 依板塊：同 `industry_code` 加總，名稱用 `industry_name`，同樣前 4 名＋其他。
- 頻率、富果：同 d-summary（共用輪詢）。

### 1.4 d-positions 持倉摘要
- 來源：`positions[]`（含新的 `updated_at`）。依 `market_value` 由大到小；**前端依模組高度顯示放得下的列數**（不寫死、不展開、不捲動），放不下時最後一列換成「共 12 檔，到看盤頁看全部 ›」（照 art 1-4）。API 照舊回全部。點一列 → `index.php?symbol=代號`。
- `stale = true` 的列：現價後加「延」，title「最後更新 10:28:40」（取 `updated_at`；不是今天時寫 `12/11 13:30`）。
- 頻率、富果：同 d-summary。

### 1.5 d-orders 今日委託／成交
- **v5：第一階段不做（Josh 12-13 桌機版面沒有 d-orders）。** 它只用現有的 `orders.php?scope=today`，沒有只服務它的新 API 或查詢；不做的只有前端模組 `d-orders.js` 和 1.10 那一條輪詢。下面保留給第二階段。
- 來源：`GET api/orders.php?scope=today` 原樣（`orders[]`、`fills[]`）。
- 摘要：委託中 = `status IN (PENDING, PARTIAL)` 筆數；已成交、已撤單、已失效；今日成交金額 = Σ `round(fill.price × qty)`；今日費用 = Σ `fee + tax`。列表依時間新到舊，**前端依模組高度決定列數**，放不下時最後一列換成「還有 n 筆，到看盤頁 ›」（照 art 1-5）；撤單沿用 `orders.js`。`session = holiday` 時空狀態文字「今天休市」（status.php 的 session）。
- 頻率：收單時段 5 秒、其他 30 秒。富果：否（掛單股被優先輪詢是下單造成的）。

### 1.6 d-watch 自選股
- 來源：`GET api/watchlist.php` ＋ `GET api/quote.php?symbols=…`，沿用 `modules/watchlist.js` 的頻率（盤中每 `ceil(檔數/20)` 分鐘，休市至少 5 分鐘）。
- 富果：在 20 次/分 額度內，和看盤頁同時開不重複算；**但會占用板塊額度**（2.1.3）。
- 儀表板版只顯示、不新增／排序，點一列到看盤頁。

### 1.7 d-sectors 追蹤板塊摘要
- 來源：`GET api/heatmap.php?mode=auto&summary=1`（固定 `scope=reps`，回應見 2.6.4）：每板塊 `avg_pct`、`up/down/flat/nodata/stale`、每檔精簡 `t[]`（`per_sector` 個小方塊用：1～5 個板塊 10 個、6 個 8 個、7 個 7 個，v4；aria-label「2330 台積電 +1.40%」）。
- 排法（v5 照 art v4 1-7，Josh「等距展開」）：**每個板塊一欄**，欄寬＝（內容寬 − 欄距）÷ 板塊數、≥ 72；欄頭（板塊名＋平均）40＋欄內 `per_sector` 個小方塊 × 24（≥ 40×24 放得下代號）；最多 7 欄。最小 **6×9**（內容 598×321；需要 552×300，3.5）；Josh 版面 8×9（808×321）✓。
- 盤前／休市：`mode = eod`，畫最近交易日代表股的收盤漲跌，標題列右側「12/11 收盤」。
- 點一個板塊 → `heatmap.php?sector=代碼`；點小方塊 → `index.php?symbol=代號`。
- 頻率：盤中 30 秒，其他 10 分鐘。富果：否。

### 1.8 d-status 市場與資料狀態：新 `GET api/status.php`
只讀，不打富果。

| 欄位 | 來源 |
|---|---|
| `session`、`holiday_reason`、`holiday_name`、`next_trading_day` | 1.0；`next_trading_day` = 明天起第一個 `is_trading_day()` 的日期 |
| `market_open`、`order_window`、`worker_alive`、`source`、`key_error`、`now` | 現有 `market_status()` |
| `engine` | `worker`（心跳不是 inline 且 60 秒內）／`inline`／`down` |
| `heartbeat_age` | `now − app_state.worker_heartbeat.updated_at` |
| `last_quote_at` | 該使用者 `MAX(quote_cache.fetched_at)`，台北時間 `YYYY-MM-DD HH:MM:SS`；沒有 null |
| `rate_used`、`rate_limit`、`rate_plan_limit` | `rate_used($uid)`（過去 60 秒）、`config('fugle_rate_limit')`（55）、富果免費方案 60 |
| `eod_date` | `SELECT MAX(date) FROM daily_value` |
| `round_seconds`、`round_measured_at` | 2.1.4（今天沒有完整一輪 → null） |
| `sector_coverage` | `{total, fresh, stale, nodata, oldest_age, newest_age, stale_after}`（和 heatmap 的 `coverage` 同一個函式） |
| `holidays_updated_at` | `app_state.twse_holidays_at`（開休市表最後匯入時間；null 時 d-status 小字「休市日資料未匯入」） |

```json
{"ok":true,"data":{
  "session":"open","holiday_reason":null,"holiday_name":null,"next_trading_day":"2026-12-15",
  "market_open":true,"order_window":true,"worker_alive":true,"engine":"worker","heartbeat_age":1,
  "source":"fugle","key_error":null,"now":"2026-12-14 10:32:05",
  "last_quote_at":"2026-12-14 10:32:03",
  "rate_used":49,"rate_limit":55,"rate_plan_limit":60,
  "eod_date":"2026-12-11",
  "round_seconds":86,"round_measured_at":"2026-12-14 10:31:02",
  "sector_coverage":{"total":50,"fresh":46,"stale":3,"nodata":1,"oldest_age":205,"newest_age":2,"stale_after":172},
  "holidays_updated_at":"2026-12-14 07:58:11"
}}
```
（`sector_coverage` 和 2.6.4 heatmap 範例的 `coverage` 同一時間、同一組數字。）
休市日（例：2027-01-01）回應的差別：`"session":"holiday","holiday_reason":"twse_schedule","holiday_name":"中華民國開國紀念日","next_trading_day":"2027-01-04","market_open":false,"order_window":false,"round_seconds":null`。
頻率：15 秒。

### 1.9 d-shortcut 快速前往看盤
- 輸入框：代號或名稱，打字 200 ms 後呼叫新 `GET api/symbols.php?q=`（A-T9），下拉最多 6 筆，Enter／點選 → `index.php?symbol=代號`。
- 下方清單：最近看過（localStorage `stockt.recent`，看盤頁換股票時寫入，**存 8 筆、顯示 6 筆**；只動 `app.js` 一行）＋持股＋自選前幾檔。

#### 新 API：`GET api/symbols.php?q=`
- 要登入（`api_init()`）；只接受 GET；`q` 去空白後 1～20 字，否則 400。
- 只讀 `symbols` 表，不打富果、不登記需求。LIKE 參數要跳脫 `%`、`_`（`ESCAPE '\'`）。
- 排序：代號完全相同 → 代號開頭相同 → 名稱開頭相同 → 名稱包含；同級依代號。最多 6 筆。
- 限制：`symbols` 由 STOCK_DAY_ALL（上市）與富果 `/intraday/tickers`（要有人填金鑰）寫入；沒人填金鑰時**搜不到上櫃股名稱**，代號仍可直接輸入。
```json
{"ok":true,"data":{"q":"台積","items":[
  {"symbol":"2330","name":"台積電","market":"TSE","type":"EQUITY","match":"name_prefix"}
]}}
```
`match`：`code_exact`／`code_prefix`／`name_prefix`／`name_contains`。

### 1.10 儀表板前端輪詢總表（全部只讀快取）
| 請求 | 誰用 | 盤中 | 其他時間 |
|---|---|---|---|
| `positions.php?quotes=1` | d-summary、d-alloc、d-positions | 5 秒（收單時段） | 30 秒 |
| `orders.php?scope=today` | d-orders（**v5 第一階段不做，不發**） | 5 秒 | 30 秒 |
| `quote.php?symbols=` | d-watch | 60 秒起 | ≥ 5 分鐘 |
| `heatmap.php?mode=auto&summary=1` | d-sectors | 30 秒 | 10 分鐘 |
| `status.php` | d-status（d-orders 第一階段不做） | 15 秒 | 15 秒 |
| `equity.php?range=` | d-equity | 10 分鐘 | 10 分鐘 |
| `symbols.php?q=` | d-shortcut | 打字時 | 打字時 |
分頁隱藏時 `Poller` 暫停（現有行為）。元素不在版面上，對應請求就不發；例外：`status.php` 在 d-status **或 d-orders**（休市空狀態要用 `session`）任一在版面上時都要發，兩個都不在才不發。**v5：d-orders 第一階段不做，所以只看 d-status。**

---

## 2. 板塊熱力圖（heatmap.php）

### 2.1 盤中模式

#### 2.1.1 看得到哪些股票
- 追蹤板塊（`user_sectors`，最多 **7** 個，`SECTOR_MAX`；v4，原 5）× 每板塊 `per_sector` 檔代表股。`per_sector = min(10, ⌊50 ÷ 追蹤板塊數⌋)`（`sector_per_sector()`）：1～5 個板塊 10 檔、6 個 8 檔（共 48）、7 個 7 檔（共 49）。總數一律 ≤ 50（`SECTOR_TOTAL_CAP`），所以多追蹤板塊不會讓 2.1.3 的一輪變慢（2.1.3a）。
- 代表股一律用 `sector_representatives($uid)`（`daily_value` 最近一天成交值前 `per_sector` 名；沒資料就照代號），和 worker 輪詢同一個函式。
- `daily_value` 只有上市 → 代表股實際上只會是上市股票。畫面文字見 2.8。
- 不在這些代表股（≤ 50 檔）裡的股票盤中沒有報價可畫（富果免費方案沒有快照，2.5）。

#### 2.1.2 worker 實際怎麼排（`_engine.php` `tickRest()`）
worker 約每 1 秒 `tick()`。每人共用額度：`rate_used()` 算過去 60 秒所有富果 REST 呼叫，到 `fugle_rate_limit`（55）就擋。順序：
0. 看盤那檔（focus）：WebSocket 正常 600 秒 1 次；斷線或網頁順便跑模式每 5 秒 1 次 = 12 次/分。
1. 有掛單的股票：每檔 60 秒 1 次，沒有上限。
1.5 往前載入的歷史 K 線，沒有上限。
2. K 線：畫面上要分 K 的每檔 60 秒（1 分 K）。
3. 自選、持倉（有 `quote` 需求的）：每檔 60 秒，**每分鐘最多 20 次**（`QUOTE_BUDGET`）。儀表板的 d-summary、d-positions、d-watch 會產生這種需求。
4. 板塊代表股：`pollSectors()` 從游標接著輪，每檔至少隔 60 秒，`rate_used ≥ 55` 就停。和 3 共用 `q:代號` 時間戳，代表股剛好也在自選或持倉裡就不重複抓。

板塊每分鐘可用 `B = 55 − 其他用掉的`，一輪 `T = max(60, ⌈S × 60 ÷ B⌉)` 秒，S＝代表股總數＝追蹤板塊數 × `per_sector`（≤ 50，v4）；5 個板塊 S = 50 → `max(60, ⌈3000 ÷ B⌉)`，7 個板塊 S = 49 → `max(60, ⌈2940 ÷ B⌉)`（每檔至少隔 60 秒；**無條件進位**，2.1.3、2.1.3a 每一列都照這個式子算）。

#### 2.1.3 一輪多久（S = 50 檔＝5 個板塊；A-T10 更正；6～7 個板塊見 2.1.3a）
k = 持倉＋自選中有報價需求的檔數（去重；不含剛好是代表股的，保守起見下表不扣）；p = 有掛單的檔數。

| # | 情況 | 其他用掉（次/分） | B | 一輪 T（秒） | 延遲比例（舊門檻 120 秒）* | 延遲比例（v2 門檻 max(120, 2T)） |
|---|---|---|---|---|---|---|
| 1 | 只開熱力圖（或沒有持倉與自選），沒掛單 | 0 | 55 | **60** | 0% | 0% |
| 2 | 只開儀表板，k = 5 | 5 | 50 | **60** | 0% | 0% |
| 3 | 只開儀表板，k = 10 | 10 | 45 | **67** | 0% | 0% |
| 4 | 只開儀表板，k = 15 | 15 | 40 | **75** | 0% | 0% |
| 5 | 只開儀表板（或儀表板＋熱力圖），k ≥ 20 | 20 | 35 | **86** | 0% | 0% |
| 6 | 第 5 列＋3 檔掛單 | 23 | 32 | **94** | 0% | 0% |
| 7 | 看盤頁＋1 分 K＋自選持倉吃滿 20（PM 的例子） | 21 | 34 | **89** | 0% | 0% |
| 8 | 第 7 列＋3 檔掛單 | 24 | 31 | **97** | 0% | 0% |
| 9 | 第 8 列＋WebSocket 斷線（focus 12） | 36 | 19 | **158** | 24% | 0% |
| 10 | 網頁順便跑模式＋看盤頁＋K 線＋自選持倉 20 | 33 | 22 | **137**（偏保守；實際 focus 約 6 秒一次 → 其他 31、B 24 → 125） | 12% | 0% |
| 11 | 網頁順便跑模式＋只開儀表板，k ≥ 20 | 20 | 35 | **86**（只有分頁在前景時） | 0% | 0% |
| 12 | 理論極端：大量掛單或往前載入歷史 | ≥ 55 | 0 | 不更新 | 100% | 100% |

公式：`T = max(60, ⌈3000 ÷ (55 − min(k, 20) − p − 其他)⌉)`（⌈⌉＝無條件進位）。k ≤ 5 時 B ≥ 50，仍是 60 秒。
逐列驗算（v3）：3000÷55 = 54.55→60、÷50 = 60.00→60、÷45 = 66.67→67、÷40 = 75.00→75、÷35 = 85.71→86、÷32 = 93.75→94、÷34 = 88.24→**89**、÷31 = 96.77→97、÷19 = 157.89→158、÷22 = 136.36→**137**、÷35 = 85.71→86；舊門檻延遲比例 (158−120)÷158 = 24%、(137−120)÷137 = 12%。
\* 舊門檻比例 = `max(0, (T − 120) ÷ T)`（方塊年齡平均分布在 0～T）。v2 門檻 = 2T > T，所以**正常輪詢時沒有方塊會被標延遲**；會被標延遲的只剩「真的卡住」：429 暫停、worker 停、額度被擠到 0。
- 例外：一輪突然變慢的第一輪（例如 WebSocket 剛斷線，T 從 89 跳到 158），門檻還是上一輪的 2×89 = 178 秒，這一輪不會誤標；若從 60 跳到 158（門檻 120），會有約 24% 方塊短暫標延遲，下一輪實測寫回後消失。可接受，不另處理。
- 秒數沒算 HTTP 來回（估每次 0.1～0.5 秒），所以以**實測**為準（2.1.4）。
- 收到 429：`fugle_get()` 暫停到下一分鐘。
- 網頁順便跑模式：分頁在背景就完全不更新（畫面文字 2.8）。

#### 2.1.3a v4：追蹤 6～7 個板塊時（Josh 12-13：上限 7）
列號、情況、B 同 2.1.3。粗體是 v4 預設（總數上限 50）；最右三欄是「7 個板塊也每板塊 10 檔」（70 檔，不採用）的代價。

| # | B | 5 板塊 × 10 = 50 檔 | 6 板塊 × 8 = 48 檔 | **7 板塊 × 7 = 49 檔** | 7 板塊 × 10 = 70 檔 | 70 檔延遲比例（舊門檻 120） | 70 檔延遲比例（max(120, 2T)） | `stale_after`：50 → 49 → 70 檔 |
|---|---|---|---|---|---|---|---|---|
| 1 | 55 | 60 | 60 | **60** | 77 | 0% | 0% | 120 → 120 → 154 |
| 2 | 50 | 60 | 60 | **60** | 84 | 0% | 0% | 120 → 120 → 168 |
| 3 | 45 | 67 | 64 | **66** | 94 | 0% | 0% | 134 → 132 → 188 |
| 4 | 40 | 75 | 72 | **74** | 105 | 0% | 0% | 150 → 148 → 210 |
| 5 只開儀表板 k ≥ 20 | 35 | 86 | 83 | **84** | 120 | 0% | 0% | 172 → 168 → 240 |
| 6 | 32 | 94 | 90 | **92** | 132 | 9% | 0% | 188 → 184 → 264 |
| 7 看盤＋K 線＋自選持倉 20 | 34 | 89 | 85 | **87** | 124 | 3% | 0% | 178 → 174 → 248 |
| 8 | 31 | 97 | 93 | **95** | 136 | 12% | 0% | 194 → 190 → 272 |
| 9 最差（＋3 掛單＋WebSocket 斷線） | 19 | 158 | 152 | **155** | 222 | 46% | 0% | 316 → 310 → 444 |
| 10 | 22 | 137（實際 125） | 131（120） | **134（123）** | 191（175） | 37% | 0% | 274 → 268 → 382 |
| 11 | 35 | 86 | 83 | **84** | 120 | 0% | 0% | 172 → 168 → 240 |
| 12 | 0 | 不更新 | 不更新 | **不更新** | 不更新 | 100% | 100% | — |

逐列驗算：S = 49：2940÷55 = 53.45→60、÷50 = 58.80→60、÷45 = 65.33→66、÷40 = 73.50→74、÷35 = 84.00→84、÷32 = 91.88→92、÷34 = 86.47→87、÷31 = 94.84→95、÷19 = 154.74→155、÷22 = 133.64→134、÷24 = 122.50→123。S = 48：2880÷55 = 52.36→60、÷50 = 57.60→60、÷45 = 64.00→64、÷40 = 72.00→72、÷35 = 82.29→83、÷32 = 90.00→90、÷34 = 84.71→85、÷31 = 92.90→93、÷19 = 151.58→152、÷22 = 130.91→131、÷24 = 120.00→120。S = 70：4200÷55 = 76.36→77、÷50 = 84.00→84、÷45 = 93.33→94、÷40 = 105.00→105、÷35 = 120.00→120、÷32 = 131.25→132、÷34 = 123.53→124、÷31 = 135.48→136、÷19 = 221.05→222、÷22 = 190.91→191、÷24 = 175.00→175；舊門檻比例 (132−120)÷132 = 9.1%、(124−120)÷124 = 3.2%、(136−120)÷136 = 11.8%、(222−120)÷222 = 45.9%、(191−120)÷191 = 37.2%。
- 延遲門檻 `max(120, 2T)` 下，三種檔數在正常輪詢時都是 0% 被標延遲（2T > T）；差別在門檻本身：70 檔時最差 444 秒（7 分 24 秒）沒更新才算延遲，49 檔 310 秒。
- 一輪突然變慢的第一輪（2.1.3 例外）：49 檔從 60 跳到 155（門檻 120）約 23% 短暫標延遲；70 檔從 77 跳到 222（門檻 154）約 31%。
- 設定從 5 個改到 7 個板塊：worker 最多 600 秒後換新清單（`sectorSymbols()`），新清單的第一輪 2.1.4 重新起算，這段期間 `round_seconds` 是上一份清單的實測值。

#### 2.1.3b v5：7 個板塊＋h-search 篩選時的一輪秒數（只做桌機）
公式同 2.1.2：`T = max(60, ⌈S × 60 ÷ B⌉)`；7 個板塊 S = 49（`per_sector` 7）、5 個板塊 S = 50。`stale_after = max(120, 2T)`。篩選**不改** worker 輪什麼（2.9.4 採 (a)），所以「篩選中那一板塊」的更新間隔就是整輪 T。

| # | 情境 | 其他用掉（次/分） | B | **7 板塊 × 7 = 49：一輪 T** | `stale_after` | 篩選中那一板塊幾秒更新一次 | 若改成優先輪詢篩選板塊：那一板塊／其他 42 檔（第一階段不做） | 參考：5 板塊 × 10 = 50 |
|---|---|---|---|---|---|---|---|---|
| 1 | 只開儀表板，持倉＋自選 k = 5 | 5 | 50 | **60** | 120 | — | — | 60 |
| 2 | 只開儀表板，k ≥ 20（2.1.3 第 5 列） | 20 | 35 | **84** | 168 | — | — | 86 |
| 3 | 只開熱力圖頁，沒篩選（其他分頁隱藏超過 2 分鐘，需求已過期） | 0 | 55 | **60** | 120 | — | — | 60 |
| 4 | **熱力圖頁＋篩選追蹤中板塊** | 0 | 55 | **60** | 120 | **60** | 60／60（沒有差別） | 60 |
| 5 | 熱力圖＋儀表板兩個視窗並排（k ≥ 20）＋篩選追蹤中板塊 | 20 | 35 | **84** | 168 | 84 | 60／90 | 86 |
| 6 | **熱力圖頁＋篩選未追蹤板塊（採 (a)）** | 0 | 55 | **60**（追蹤板塊照常） | 120 | **不更新**：顯示前一交易日收盤（2.9.4） | — | 60 |
| 7 | 看盤頁（另一視窗）＋1 分 K＋自選持倉 20＋熱力圖篩選追蹤中板塊（2.1.3 第 7 列） | 21 | 34 | **87** | 174 | 87 | 60／94 | 89 |
| 8 | 第 7 列＋3 檔掛單 | 24 | 31 | **95** | 190 | 95 | 60／105 | 97 |
| 9 | **最差**：第 8 列＋WebSocket 斷線（看盤那檔每 5 秒，12 次/分） | 36 | 19 | **155** | 310 | 155 | 60／210 | 158 |

逐列驗算：S = 49：2940 ÷ 50 = 58.80 → 60、÷ 35 = 84.00 → 84、÷ 55 = 53.45 → 60、÷ 34 = 86.47 → 87、÷ 31 = 94.84 → 95、÷ 19 = 154.74 → 155。優先輪詢：篩選板塊 f = 7 檔每分鐘先拿 7 次，`max(60, ⌈7 × 60 ÷ B⌉)` = 60（B ≥ 7 都是）；其他 42 檔分剩下的 B − 7：2520 ÷ 48 = 52.50 → 60、÷ 28 = 90.00 → 90、÷ 27 = 93.33 → 94、÷ 24 = 105.00 → 105、÷ 12 = 210.00 → 210。S = 50：3000 ÷ 50 = 60、÷ 35 = 85.71 → 86、÷ 55 → 60、÷ 34 = 88.24 → 89、÷ 31 = 96.77 → 97、÷ 19 = 157.89 → 158。

**篩選追蹤中板塊時要不要優先輪詢那一板塊（Josh／PM 的問題）**：做得到，但第一階段不做。
- 最常見的情況（只開熱力圖頁，第 4 列）B = 55，一輪本來就是下限 60 秒，**優先輪詢不會更快**（每檔最快 60 秒一次是 `due("q:代號", 60)` 的下限，也是富果免費方案每分鐘 60 次的意義）。
- 只有另一個視窗同時開著儀表板或看盤（第 5、7～9 列）才有差：篩選板塊 84～155 秒 → 60 秒；代價是其他 42 檔 84～155 → 90～210 秒，`stale_after` 最差從 310 變 420 秒，另一個視窗的 d-sectors 會更慢。
- 要做的話：heatmap.php 不能寫需求（2.1.6），要另開一個「目前篩選板塊」的訊號（例 `app_state` `sector_focus:{uid}` = `{code, at}`，120 秒沒更新就失效）、`pollSectors()` 每輪先輪那一板塊，約 20 行；2.1.4 的實測一輪會變成「其他 42 檔」的那一輪。列第二階段選項。

篩選**未追蹤**板塊時若照 (b) 暫時插進輪詢會變多少，見 2.9.4 表（不採用）。


#### 2.1.4 實測一輪秒數（PM 裁決 3；A-T5）
在 `UserFeed` 加兩個狀態（也放進 `exportState()`，網頁順便跑模式才接得上）：`roundStart`（本輪開始時間）、`roundList`（本輪開始時的代表股清單）。
```
盤中（is_trading_time）每次 pollSectors() 結束時：
  若 roundStart 為 0 或代表股清單變了 → roundStart = now、roundList = 清單，結束
  若 roundList 每一檔的 last["q:代號"] > roundStart（代表股都至少抓過一次；被自選持倉層抓到的也算）：
      秒數 = now − roundStart
      state_set("sector_round:{uid}", json {"s":秒數,"n":檔數,"date":今天})
      roundStart = now
收盤（13:30）後不再更新；值保留到當天結束。
```
- 用「>」不用「≥」：`due()` 和 `last["q:代號"]` 是整數秒（`now_ts()` = `time()`），上一輪結束那一秒剛抓的幾檔 `last = roundStart`，用「≥」會被當成新一輪已抓過，下一輪實測會偏短（A2-T10）。
- API 讀法：`sector_round:{uid}` 的 `date = 今天` 才用，否則 `round_seconds = null`、`round_measured_at = null`。
- `stale_after = max(120, 2 × round_seconds)`；`round_seconds` 為 null 時 120。**只用在熱力圖的方塊與 coverage**；帳戶、持倉、自選的 `stale` 維持 120 秒。
- `coverage.oldest_age`：代表股中最舊的 `now − fetched_at`（只算今天有資料的）；`newest_age` 最新的。
- 畫面：「實測約 86 秒一輪」；`round_seconds = null` 時「實測一輪：—」（PM 裁決 3）。

#### 2.1.5 13:30 收盤那一段（要改 worker）
`is_trading_time()` 是 09:00–13:30，13:30 起板塊停止輪詢 → 停在收盤前最後一輪，而且 13:25–13:30 可能是試撮價；正式收盤要等 STOCK_DAY_ALL（14:30 後）。
worker 加「收盤補抓」：交易日 13:31～14:30，對 `fetched_at < 今天 13:31` 的代表股各抓 1 次（每天最多 50 次，額度閒置；v4 追蹤 7 個板塊時代表股 49 檔，仍 ≤ 50）。
回應的 `close_basis`：`mode = live` 且 `closed = true` 時，代表股的 `fetched_at` 全部 ≥ 13:31 → `fugle_close`；否則 `last_poll`。畫面文字見 2.8。

#### 2.1.6 不要做的事
- `heatmap.php` 不可以呼叫 `request_data()`（會擠進自選持倉的 20 次）。
- 盤中不提供「整個板塊全部成分股」（幾十到上百檔，一輪會好幾分鐘）。

### 2.2 盤後模式

#### 2.2.1 上市（現有資料，可以做）
- 來源：`daily_value`（worker 每個交易日 14:30 後從證交所 STOCK_DAY_ALL 匯入；`date, symbol, trade_value, close, change`）。PK (date, symbol) 不會刪，裝好後每天累積，可選日期。
- 漲跌幅：`pct = change ÷ (close − change) × 100`；參考價 `prev_close = close − change`；`close − change ≤ 0` 視為無資料。
- 證交所 Change 欄：`+15.0000`、`-1.5000`、`X0.0000`（X = 除權息）。v2：`daily_value` 加 `ex_mark INTEGER NOT NULL DEFAULT 0`（匯入時 Change 以 X 開頭寫 1）；這種方塊 `no_data = true`、`no_data_reason = "ex_rights"`，title「除權息日」（T-A18；除權息日漲跌價差的基準待實測）。停牌、沒成交（ClosingPrice `--`）現有解析會略過 → `no_data_reason = "no_trade"`。
- 範圍：`scope=all`（預設）＝追蹤板塊（v5 h-search 篩選時＝任何一個產業，2.9.3）全部上市成分股（`symbols.industry_code` 在追蹤板塊、`type = EQUITY`）；`scope=reps`＝只看代表股；`sectors=all`＝全部產業。
- 每板塊依成交值取前 `top` 檔（追蹤板塊預設 30、`sectors=all` 預設 10；`top=0` 不限；手機版面前端送 `top=mobile`＝`per_sector − 1`，5 個板塊以下 9、7 個 6，2.6.1、v4——**手機不做，Josh 12-13**），其餘合併為 `others`（A-T21、T-A32）。
- 頻率：載入一次，之後每 10 分鐘看有沒有新日期。富果：否。
- 證交所 OpenAPI（`https://openapi.twse.com.tw/v1/swagger.json`，存檔 2026-12-12 12:34 UTC）：`/exchangeReport/STOCK_DAY_ALL`「上市個股日成交資訊」，欄位 日期、證券代號、證券名稱、成交股數、成交金額、開盤價、最高價、最低價、收盤價、漲跌價差、成交筆數。

#### 2.2.2 產業分類的缺口（要補）
`symbols.industry_code` 只有 worker 用富果 `/intraday/tickers` 每天離峰更新（要有人填富果金鑰）；STOCK_DAY_ALL 匯入的新股票是 `00`；那段程式一律寫 `market = 'TSE'`。建議第二階段匯入上市公司基本資料補產業別（2.2.4 的 `listed_companies`）。

#### 2.2.3 上櫃：有免費官方資料，但端點細節「未確認」（不變）
- data.gov.tw 資料集 11370「上櫃股票行情」https://data.gov.tw/dataset/11370 、11371「上櫃股票收盤行情（不含定價）」https://data.gov.tw/dataset/11371 （2026-12-13 10:40 前後讀取），CSV 都在 www.tpex.org.tw，API 說明指向櫃買中心 OpenAPI https://www.tpex.org.tw/openapi/ 。
- **我直接開 www.tpex.org.tw 的 OpenAPI 頁、swagger.json 與 CSV 都讀取失敗**（同時段），實際路徑、欄位、漲跌欄格式「未確認」，列第二階段。畫面文字照 PM 裁決 11 寫「不含上櫃」（2.8）。
- 若之後要加：`daily_value` 加 `market`；`sector_representatives()` 要決定上櫃是否參加代表股排名。

#### 2.2.4 市值（發行股數）：有免費官方來源（第二階段，不變）
- 上市公司基本資料：https://data.gov.tw/dataset/18419 （每月，存檔 2026-12-12 19:13 UTC）CSV https://mopsfin.twse.com.tw/opendata/t187ap03_L.csv ；上櫃：https://data.gov.tw/dataset/25036 （每日，存檔 2026-12-12 08:57 UTC）CSV https://mopsfin.twse.com.tw/opendata/t187ap03_O.csv 。
- 用「已發行普通股數或TDR原股發行股數」欄，**不要用實收資本額 ÷ 面額**（含特別股；1101 台泥差 2 億股 ≈ 2.7%）。
```sql
CREATE TABLE IF NOT EXISTS listed_companies (
  symbol TEXT PRIMARY KEY,
  market TEXT NOT NULL CHECK (market IN ('TSE','OTC')),
  industry_code TEXT NOT NULL,
  shares_issued INTEGER,
  report_date TEXT,
  updated_at TEXT NOT NULL
);
```

#### 2.2.5 官方類股指數
證交所 `/exchangeReport/MI_INDEX` 是否逐列列出各類股指數**未確認**；第一版不依賴。

### 2.3 板塊平均漲跌：等權平均
```
avg_pct(板塊) = 平均（該板塊 state = ok 或 stale 的方塊的 change_pct），2 位小數；no_data 的不算
up／down／flat：change_pct > 0／< 0／= 0 的家數（含 stale）；nodata、stale 另計（stale 和 up/down/flat 重疊）
up + down + flat + nodata = count
盤後有 others 時，平均與家數算該板塊在 scope 內的全部成分股（含被合併的）
```
理由：盤中只有依成交值挑出的 `per_sector` 檔（7～10 檔，v4），再加權會變成「台積電一檔」；缺一檔時等權只少一檔的影響；好解釋。v4：7 檔時缺 1 檔影響 1/7 ≈ 14%（10 檔 10%），平均的雜訊約是 10 檔的 √(10/7) ≈ 1.2 倍，可接受。畫面：「代表股等權平均，非官方類股指數」。

### 2.4 顏色與面積規則（A3）

#### 2.4.1 狀態判斷（技術端負責，API 直接回 `level`、`state`）
| 狀態 | 盤中 | 盤後 |
|---|---|---|
| 漲停 `ul` | `abs(price − limit_up) < 1e-6`（`read_quote()` 已有 `limit_up`） | `abs(close − limit_up(close − change, 代號)) < 1e-6` |
| 跌停 `dl` | `abs(price − limit_down) < 1e-6` | 同理 |
| 無資料 `na` | `session` 為 `pre`／`holiday`、沒有 `quote_cache` 列、`price` null、`trade_date ≠ 今天`、或參考價算不出來（原因見下方對照表） | 當天 daily_value 沒有這檔、`ex_mark = 1`、或 `close − change ≤ 0` |
| 延遲（疊加） | `age > stale_after`（`max(120, 2 × round_seconds)`） | 不適用 |

用「等於」：沒有漲跌幅限制的新股漲超過 10% 時不會誤判成漲停（A-T19／T-A18）。
`no_data_reason` 對照表（v3；**畫面文字兩份規格同一張**：art 3.3、2-5 h-detail、2.8 都照這裡，由上到下取第一個符合的）：

| `no_data_reason` | 模式 | 什麼時候 | 畫面文字（方塊 title／aria-label、h-detail 第二行） |
|---|---|---|---|
| `no_session` | live | `session` 是 `pre`／`holiday` 卻請求 `mode=live`：今天沒有盤中資料。畫面正常不會送（art 2-1：這兩個時段「盤中」分段 disabled），只在直接打 API 或時段剛切換時出現 | 「今日未開盤」 |
| `no_quote` | live | `quote_cache` 沒有這檔，或 `price` 為 null | 「無今日資料」 |
| `not_yet` | live | 快取有這檔，但 `trade_date ≠ 今天`（代表股輪詢今天還沒抓到） | 「今天還沒輪到」 |
| `bad_ref` | live | 有價，但參考價算不出來（quote 的 `prev_close` 與前一交易日 `daily_value.close` 都沒有） | 「無今日資料」 |
| `no_trade` | eod | 板塊成分股在 `symbols` 裡，但當天 `daily_value` 沒有這檔（停牌、沒成交：ClosingPrice `--` 匯入時被略過） | 「今日未成交」 |
| `ex_rights` | eod | `daily_value.ex_mark = 1`（Change 欄 X 開頭） | 「除權息日」 |
| `bad_ref` | eod | `close − change ≤ 0` | 「無今日資料」 |

`no_data_reason` 為 null ⇔ `no_data = false`。方塊上一律只畫「—」，原因只在 title／aria 與 h-detail。

#### 2.4.2 色階（PM 裁決 1：採美術 5 級；實際 P 值與對比以 art-spec v2 第 3 節為準）
`x` = 四捨五入到 2 位的漲跌幅（方塊上的數字和顏色用同一個值）。API 回 `level`：

| level／class | 條件 | 底色 |
|---|---|---|
| `dl` .hm-dl 跌停 | 等於跌停價 | `--sell` 實心 |
| `d5` .hm-d5 | x ≤ −7 | `color-mix(in srgb, var(--sell) P5, var(--panel-2))` |
| `d4` .hm-d4 | −7 < x ≤ −5 | P4 |
| `d3` .hm-d3 | −5 < x ≤ −3 | P3 |
| `d2` .hm-d2 | −3 < x ≤ −1 | P2 |
| `d1` .hm-d1 | −1 < x < 0 | P1 |
| `flat` .hm-flat 平盤 | x = 0.00 | `--panel-2`，字「0.00%」不帶箭頭 |
| `u1`～`u5` .hm-u1～.hm-u5 | 0 < x < 1、1 ≤ x < 3、3 ≤ x < 5、5 ≤ x < 7、x ≥ 7 | `--buy` 混 `--panel-2`，P1～P5 |
| `ul` .hm-ul 漲停 | 等於漲停價 | `--buy` 實心 |
| `na` .hm-na 無資料 | 2.4.1 | 見 2.4.3 |

- 漲停優先於 u5／d5（漲停 9.97% 仍是 `ul`）。文字一律帶 ▲／▼ 與 ＋／−（「▲＋1.40%」「▼−2.15%」），不能只靠顏色（A5）。
- 不用 `--up`／`--down` 當大面積底色（美術實算 10 組全不及格）。
- **舊瀏覽器後備（T-A19）**：color-mix 要 Chrome 111／Firefox 113／Safari 16.2；不支援時 background 會失效成透明，淺色主題漲跌停會變成 --panel 字在 --panel 底上看不見。做法：(a) `.hm-ul{background:var(--buy)}`、`.hm-dl{background:var(--sell)}` 直接寫純色；(b) 1～5 級底色改用 `background:var(--panel-2)` 加 `::before{content:"";position:absolute;inset:0;background:var(--hm-hue);opacity:P}`（文字在 `::before` 之上，`z-index`）。sRGB 的 alpha 合成和 `color-mix(in srgb …)` 數學相同，contrast.js 的數字不用重算。

#### 2.4.3 無資料與延遲：兩種不同畫法（PM 裁決 2）
| | 底 | 文字 | 標記 | title／aria |
|---|---|---|---|---|
| 無資料 `na` | `--panel-2` 平底（不用斜紋） | `--text-3`「—」 | 1px `--text-3` 內框（art 3.3，N6 ≥ 5.50） | 依 `no_data_reason`，文字照 2.4.1 對照表（6 個值） |
| 延遲（疊在原 level 上） | 原色不變 | 原字色 | 斜線紋＋右上角時鐘小圖示 | 「資料延遲，10:28:40 更新」 |
- 斜線紋與時鐘圖示的顏色、透明度由美術定並實算（字要壓在可讀的底上）；技術端要求：斜線紋用 `::after`（`::before` 已給 2.4.2 的後備疊色），時鐘圖示是方塊內的 `<span class="hm-clock" aria-hidden="true">`。
- 無資料和平盤底色相同，靠文字（「—」對「0.00%」）＋無資料的內框分辨。

#### 2.4.4 面積（PM 裁決 4）
- 依據：**前一交易日成交值**（`daily_value.trade_value`，日期 = `sector_representatives()` 用的同一天 = `size_basis_date`）。盤後模式用當天成交值。
- 桌機：`w = √trade_value`（預設 `size=prev_value`）；工具列可切「等面積」`w = 1`（`size=equal`）。~~手機：等面積 `w = 1`、依版面模式自動送 `size=equal`~~——**手機不做（Josh 12-13）**。
- 個股：沒有成交值（`trade_value` null）→ `w` = 同板塊其他方塊 `w` 的中位數；成交值 0 或很小 → `w = max(w, 0.15 × 同板塊 w 平均)`。
- 板塊：`raw_share = Σw ÷ 全部 Σw`；下限 `floor = min(12%, 50% ÷ 板塊數)`（5 個板塊 10%、7 個 7.14%、30 個 1.67%，永遠有解）；低於下限的板塊拉到下限，其餘板塊按比例縮，重複到穩定（最多 N 次）。
- API 回每個 tile 的 `size`（= w）、每個板塊的 `size_sum`（Σw）與 `share`（最終占比），前端只跑 treemap，不自己算面積。
- 其他選項：`value`（√今日累計成交值，要 `quote_cache.trade_value`，第一階段可延後）、`cap`（市值，第二階段）。
- 版面演算法：兩層 squarified treemap（先切板塊再切個股），新檔 `assets/js/treemap.js`（約 100 行）。資料更新只換顏色；元素尺寸改變才重排。h-map 內容區留 5px 內距（T-A20，焦點環不被切）。
- **不做（Josh 12-13）**，只留紀錄：手機版面盤後（追蹤板塊）預設每板塊前 `per_sector − 1` 檔＋「其他」：前端送 `top=mobile`，API 換成 `per_sector − 1`（PM 第 2 輪裁決 T2-A3 的 `top=9` 就是 5 個板塊以下的值；v4 起跟 `per_sector` 走：6 個板塊 7、7 個 6）。這樣每板塊 `per_sector` 塊、總數 ≤ 50（5 板塊 50 塊、7 板塊 49 塊），和盤中一樣；top=10 時加上「其他」是 11 塊，4×15 會有 5 塊 < 40×40。桌機不送（API 預設 30）；`sectors=all` 不受影響（預設 10，本來就是方塊會變小的例外）。
- 模擬（示意成交值；art 7.4 `min-size.js`、`tools/treemap-sim-tech.js`）：桌機 6×10 √成交值 50 塊最小 38×27、0 塊 < 28×20；手機 4×15 等面積 50 塊最小 65×46、0 塊 < 40×40（手機不做，Josh 12-13）。
- v4 模擬（7 個板塊；用 `min-size.js` 同一套 treemap、下限 7.14%，另加 2 個示意板塊：電腦及週邊 60、30、20、15、10、8、6、5、4、3 億，光電 20、15、10、8、6、5、4、3、2、1.5 億）：每板塊 7 檔（49 塊）桌機 6×10 最小 27×58、**1 塊 < 28×20**（寬差 1px），6×11 起 0 塊；手機 4×15 最小 93×33、**3 塊 < 40×40**，4×18 仍 1 塊。每板塊 10 檔（70 塊）更差：桌機 6×10 最小 30×25、1 塊 < 28×20；手機 4×15 12 塊 < 40×40。是板塊數變多（區頭 20px × 7、下限變小）造成的，跟選哪一種檔數無關；h-map 最小尺寸交美術重跑（第 5 節第 8 點）。**v5 結果見 2.4.4a（美術已改 6×11；手機不做）。**

#### 2.4.4a v5：熱力圖頁最多 7 個板塊——h-map、h-sectors 在 Josh 版面與最小尺寸的驗證（只算桌機）
工具：`node tools/treemap-sim-tech.js`（v5 重寫；排版算法和 art 的 `min-size.js` 完全相同：√成交值、個股下限 0.15 × 板塊平均、板塊下限 min(12%, 50% ÷ 板塊數)、區頭 20、板塊縫 2、方塊縫 1；h-map 內容＝格子 − 邊框 2 − 標題列 31 − 內距 5×2）。下限：每塊 ≥ **28×20**（小於這個連 4 碼代號都放不下）。示意成交值同 2.4.4 v4（5 個預設板塊＋電腦及週邊、光電）。

**h-map，7 板塊 × 7 檔（49 塊）**：
| h-map 格子 | 內容 px | 示意值最小方塊 | < 28×20 | 等面積最小（保證值） | 判定 |
|---|---|---|---:|---|---|
| **Josh 9×17** | 922×663 | 49×89（通信網路業） | 0 | 116×96 | **✓** |
| 美術 v4 最小 6×10 | 608×369 | 27×58（航運業） | **1** | 36×100 | ✗（美術 v5 已改 6×11） |
| **美術 v5 最小 6×11**（＝3.5） | 608×411 | 43×36（通信網路業） | 0 | 110×37 | ✓ |
| 6×12 | 608×453 | 43×41 | 0 | 50×95 | ✓ |
| 7×10 | 713×369 | 25×74 | 1 | 42×100 | ✗（加寬不如加高） |

其他檔數（同一工具）：Josh 9×17 下 5×10、6×8、7×10（不採用的 70 塊）都 0 塊 < 28×20；6×10 下 6×8 也有 1 塊 19×68。

**篩選單一板塊（h-search，v5）**：Josh 9×17：盤中代表股 7 檔最小 260×167、盤後前 30 檔＋其他 47×73、盤後全部（示意 72 檔）41×61，全 ✓。最小 6×11 由美術算（art 2-2：盤中 79×219、盤後前 30＋其他 75×24）；6×10 下「盤後全部 72 檔」有 1 塊 17×50（使用者手動選「全部」才會，屬 2.4.4 的方塊變小例外）。（v5.1 註，art R4-S7：art 7.4 的 Josh 9×17「前 30＋其他」寫 68×68，和這裡的 47×73 不同，是因為兩支工具用的單一板塊**示意成交值不同**（art `min-size.js`、tech `treemap-sim-tech.js` 各自一組），排版算法相同；兩個數字都 ≥ 28×20，結論一樣，不是算錯。）

**示意值以外（風險 14）**：示意值是我挑的一組數字，為了看結論會不會只是剛好成立，另外用固定種子跑 2000 組隨機成交值（板塊規模 exp(N(0,1.2))、板塊內 exp(N(0,σ))）：

| σ（板塊內懸殊程度；每組最懸殊板塊的第 1 名 ÷ 第 7 名，中位數） | Josh 9×17 有方塊 < 28×20 的組 | 每組幾塊 | 占全部方塊 | 6×11 | 12×20（整頁寬，參考） |
|---|---|---|---|---|---|
| 0.8（約 22 倍） | 6.6% | 1～2 | 0.14% | 81.7% | 0.8% |
| 1.0（約 49 倍） | 19.0% | 1～3 | 0.44% | 92.4% | 5.0% |
| 1.3（約 156 倍） | 45.4% | 1～5 | 1.23% | 98.7% | 18.5% |

- 太小的幾乎都是「太窄」（w < 28，squarify 在小板塊切出細長條），不是面積不夠；把個股下限從 0.15 提到 0.4 也只少一半多（Josh 9×17、σ 1.0：380 → 153 組，另跑一次同一支工具得到），所以**任何格子數都保證不了**——√成交值的最小方塊由當天成交值決定。3.5 的最小尺寸照歷來做法用示意值判定；隨機結果列風險 14 給 PM（v5.1：PM r4-6 定案維持 √成交值為預設、保留等面積切換，列為已知限制，3.6）。
- 太小的方塊照樣畫（顏色＋`aria-label`＋可點、可用鍵盤選、h-detail 看得到），只是不放字（art 4.3 門檻 40×24 本來就比 28×20 大）。使用者覺得太小可以在 h-toolbar 切「等面積」：和資料無關，Josh 9×17 保證最小 116×96、6×11 保證 110×37。

**h-sectors**（每列 36；art v5 2-4：篩選到未追蹤板塊時置頂多 1 列＋分隔 9，最下註腳 20）：
| 格子 | 內容高 | 7 列＋未追蹤置頂列：8×36＋9＋20 ＝ 317 | 只有 7 列：7×36＋20 ＝ 272 |
|---|---|---|---|
| **Josh 3×10** | 363 | **✓**（多 46） | ✓ |
| 美術 v5 最小 3×9（＝3.5） | 321 | ✓ | ✓ |
| 3×8（v4 表下註的建議） | 279 | ✗（差 38） | ✓ |
寬 284 < 300：照 art 2-4 藏「成交值」，名次＋板塊名＋平均＋漲跌家數條放得下。

**Josh 版面其他格**（`check-layout-tech.js` 第 5 部分）：熱力圖 h-search 12×2（≥ 6×2）、h-toolbar 6×3（＝6×3）、h-status 6×3（≥ 6×2）、h-map 9×17（≥ 6×11）、h-detail 3×8（≥ 3×6）、h-sectors 3×10（≥ 3×9）、h-legend 9×1（≥ 8×1）；儀表板 8 格也全部 ≥ 3.5。**沒有不過的格子，不用交 PM 改 Josh 版面。**


### 2.5 富果免費方案限制（再核對過）
富果官方方案頁 https://developer.fugle.tw/pricing （2026-12-13 10:45 前後讀取）：日內行情 API 每分鐘 60 次；歷史行情每分鐘 60 次；行情快照**不提供**；WebSocket 1 條連線、5 個訂閱。日內報價 `GET /intraday/quote/{symbol}` 一次一檔（https://developer.fugle.tw/docs/data/http-api/intraday/quote/ ）。
程式的 `rate_used()` 把所有 REST 呼叫算在同一個 55 次裡（保留 5 次餘裕，比官方保守）。
結論：免費方案不可能盤中看全市場；盤中只能是追蹤板塊的代表股。

### 2.6 新 API：`GET api/heatmap.php`

#### 2.6.1 參數
| 參數 | 值 | 說明 |
|---|---|---|
| `mode` | `auto`（預設）／`live`／`eod` | auto 規則見 1.0.3 |
| `sectors` | 逗號分隔產業代碼／`all` | live 只能是 `user_sectors` 裡的，預設全部追蹤板塊；**v5（h-search）：只帶一個代碼且未追蹤、而 auto／live 判定盤中 → 改給前一交易日盤後（`mode = eod`、`mode_reason = untracked`，2.9.3）；帶多個代碼含未追蹤又是盤中 → 400「盤中只能看追蹤中的板塊」**；eod 任何合法代碼或 `all`；最多 7 個（`SECTOR_MAX`，v4；原 5；`all` 除外） |
| `scope` | `reps`／`all` | live 固定 `reps`；eod 預設 `all`；`summary=1` 固定 `reps`；v5 `mode_reason = untracked` 固定 `all` |
| `size` | `prev_value`（預設）／`equal`／`value`／`cap` | 2.4.4；`value`、`cap` 沒資料時退回 `prev_value`，回應 `size_rule` 寫實際用的。v5：預設一律 `prev_value`，`equal` 只在 h-toolbar 手動切「等面積」時送（手機版面自動送 `equal` 不做，Josh 12-13） |
| `top` | 整數 0～200（v5：`mobile` 不做，Josh 12-13；傳了回 400「每板塊檔數不正確」，下面手機部分只留紀錄） | 只限 eod；API 預設 30（`sectors=all` 時 10）；0 = 不限。**手機版面盤後（追蹤板塊）前端送 `top=mobile`**，API 換成 `per_sector − 1`（1～5 個板塊 9＝PM 裁決 T2-A3、6 個 7、7 個 6；v4）；`sectors=all` 時 `mobile` 當成預設 10。和 `size=equal` 一樣依版面模式 desktop／mobile 決定，不看視窗寬；回應的 `top` 一律是換算後的整數。使用者在 h-toolbar「每板塊」選單切換後送選的值 |
| `date` | `YYYY-MM-DD` | 只限 eod；預設 `MAX(daily_value.date)`；不存在的日期回 404 |
| `summary` | `1` | d-sectors 用的精簡回應（2.6.4） |
驗證：代碼查 `sectors` 表、日期正規式、整數範圍。只接受 GET。走 `api_init()`（要登入）。v5 寫明：`sectors` 每個代碼先過 `/^\d{2}$/`、去重、最多 `SECTOR_MAX` 個，再用 `WHERE code IN (?,?,…)`（佔位符個數＝代碼數）參數化查存在，不存在 400「找不到這個產業代碼」；使用者輸入不拼進 SQL（2.9.2）。

#### 2.6.2 從哪裡讀
`user_sectors`、`sectors`、`symbols`、`daily_value`、`quote_cache`（**只讀 `user_id = 自己`**，富果規定行情不可給別人）、`api_calls`（`rate_used`）、`app_state`（心跳、`sector_round:{uid}`、休市資料）。**不呼叫富果、證交所、`request_data()`。**

#### 2.6.3 回應欄位
頂層：`mode`、`closed`、`close_basis`（`fugle_close`／`last_poll`／null）、`session`、`as_of`、`trade_date`、`universe`、`sector_count`（v4）、`sector_max`（v4）、`per_sector`、`top`、`market`、`source`、`size_rule`、`size_basis_date`、`sector_floor`、`stale_after`、`round_seconds`、`round_measured_at`、`avg_rule`、`notes[]`（畫面固定文字的代碼，對照 2.8）、`dates`（v3）、`sectors[]`、`coverage`、`rate`、`status`。

- **v5 新欄位（h-search，2.9.3）**：`filter`＝`{code, name, tracked, live}`（帶單一 `sectors` 代碼時；不篩選或 `sectors=all` 時 null）；`mode_reason`＝null／`"untracked"`（盤中篩選未追蹤板塊、改給盤後時）；`tracked_summary[]`（只有 `filter` ≠ null 時回）＝同一個請求拿掉 `sectors` 時的 `sectors[]`、每板塊不含 `tiles`／`others`，給 h-sectors 篩選中仍列全部追蹤板塊。`notes[]` 新代碼：`untracked_live`、`untracked_live_full`、`untracked_closed`、`sector_no_eod`（2.8）。**v5.1（PM r4-1）：`mode_reason = untracked` 時 `notes[]` ＝盤中那組（`reps_only`、`free_plan`、`no_otc`、`size_prev_value`，收盤後再加 `close_*`）＋一個 `untracked_*`，不回 `eod_twse`、`size_day_value`；`per_sector` 照追蹤板塊回。**`summary=1` 不回這三個欄位（d-sectors 不篩選）。
- `sector_count`（v4）：這個使用者追蹤的板塊數（`user_sectors` 筆數，0～7）；`sector_max`（v4）：上限 `SECTOR_MAX` = 7。兩個 `summary=1` 也回（d-sectors 空狀態與 ⓘ 用）。
- `per_sector`（v4 寫明）：`universe = reps`（盤中，或 `scope=reps`、`summary=1`）時 = `sector_per_sector(sector_count)`：1～5 個板塊 10、6 個 8、7 個 7。**依追蹤板塊總數算，不依這次 `sectors` 參數選了幾個**（worker 輪的是全部追蹤板塊；點 d-sectors 一列用 `?sector=24` 只看一個板塊時也是 7，不會變 10）。`universe = all`（盤後全部成分股）時 null；**v5.1 例外：`mode_reason = untracked` 時照追蹤板塊回 `sector_per_sector(sector_count)`**（和 `coverage`、`round_seconds` 一樣描述 worker 的追蹤板塊，h-status 的 `reps_only` 句要用，2.9.3）。
- `dates`（v3，`summary=1` 不回）：`SELECT DISTINCT date FROM daily_value ORDER BY date DESC LIMIT 60`，日期遞減，給 h-toolbar 盤後日期選單；live 也回，切到盤後不用再打一次。
- `status` 物件（v3 補齊；和 status.php 同一個 `market_session()`、`market_status()`，`summary=1` 不回）：

| 欄位 | 說明 |
|---|---|
| `session` | `pre`／`open`／`closed`／`holiday`（1.0.1） |
| `holiday_reason` | `session = holiday` 時 `weekend`／`twse_schedule`／`config`／`no_trade_data`／`no_twse_data`／`admin`（1.0.2）；否則 null |
| `holiday_name` | 休市名稱（`twse_holidays` 的值，例「中華民國開國紀念日」）；週末、config、臨時休市沒有名稱時 null；非休市 null |
| `next_trading_day` | 明天起第一個 `is_trading_day()` 的日期 `YYYY-MM-DD`；一律有值 |
| `market_open`、`order_window`、`worker_alive`、`source`、`key_error`、`now` | 現有 `market_status()` |
| `engine` | `worker`／`inline`／`down`（1.8） |
| `last_quote_at` | 該使用者 `MAX(quote_cache.fetched_at)`，台北時間；沒有 null |

h-status 的休市句「休市（{holiday_name}），下個交易日 {next_trading_day 的 MM/DD}」只用這個物件，不另外打 status.php；`holiday_name` 為 null 時「休市，下個交易日 01/04」。

排序（v3）：
- 完整回應 `sectors[].tiles[]`：依 `trade_value` 由大到小（盤中＝前一交易日成交值，也就是 `sector_representatives()` 的順序；盤後＝當天成交值，取前 `top` 檔也照這個順序）；`trade_value` null 的排最後；同值依代號。
- `summary=1` 的 `t[]`：＝`sector_representatives()` 的順序，依 `size_basis_date` 那天成交值由大到小、同值依代號（盤前／休市也是同一份清單、同一順序）。

板塊：`code`、`name`、`avg_pct`、`up`、`down`、`flat`、`nodata`、`stale`、`count`、`trade_value_sum`、`trade_value_date`、`size_sum`、`share`、`others`（eod 才有，沒有合併時 null）、`tiles[]`。

tile（盤中）：
| 欄位 | 說明 |
|---|---|
| `symbol`、`name` | |
| `price`、`change`、`change_pct` | 盤中 quote_cache；沒資料 null |
| `prev_close`、`prev_close_source` | 盤中：quote_cache 的 `prev_close`（今天的參考價），`prev_close_source = "quote"`；沒有時用前一交易日 `daily_value.close`，`prev_close_source = "twse_close"`（可能未含除權息調整，h-detail 昨收加 title）。盤後：`close − change`，`prev_close_source = "twse"`。三個值只有這三種；`prev_close` 為 null 時 `prev_close_source` 也是 null |
| `limit_up`、`limit_down` | `limit_up(prev_close, 代號)`、`limit_down(...)`；`prev_close` null 時 null |
| `limit` | `up`／`down`／`none` |
| `level` | 2.4.2 |
| `state` | `ok`／`stale`／`nodata` |
| `stale`、`no_data`、`no_data_reason` | 布林、布林、2.4.1 |
| `trade_value`、`trade_value_date` | 前一交易日成交值（元）與日期；**不隨 `size` 參數變** |
| `size` | 面積權重 w（隨 `size` 參數） |
| `open`、`high`、`low`、`volume` | 盤中才有（量單位：張） |
| `fetched_at`、`updated_at`、`age` | unix 秒、`YYYY-MM-DD HH:MM:SS`、秒 |

tile（盤後）：同上，但 `price` = 收盤、`prev_close` = `close − change`、`trade_value` = 當天成交值（`trade_value_date = trade_date`）、沒有 `open/high/low/volume/fetched_at/updated_at/age`、`state` 只有 `ok`／`nodata`、`stale` 恆為 false。

#### 2.6.4 回應範例
**盤中（完整）**——示意成交值，每板塊只列出部分方塊：
```json
{"ok":true,"data":{
  "mode":"live","closed":false,"close_basis":null,"session":"open",
  "as_of":"2026-12-14 10:32:05","trade_date":"2026-12-14",
  "universe":"reps","sector_count":5,"sector_max":7,"per_sector":10,"top":null,"market":"TSE","source":"fugle",
  "size_rule":"prev_value","size_basis_date":"2026-12-11","sector_floor":0.10,
  "stale_after":172,"round_seconds":86,"round_measured_at":"2026-12-14 10:31:02",
  "avg_rule":"equal",
  "notes":["reps_only","no_otc","free_plan","size_prev_value"],
  "dates":["2026-12-11","2026-12-10","2026-12-09"],
  "sectors":[
    {"code":"24","name":"半導體業","avg_pct":1.23,"up":7,"down":1,"flat":1,"nodata":1,"stale":1,"count":10,
     "trade_value_sum":182300000000,"trade_value_date":"2026-12-11","size_sum":1021455,"share":0.31,"others":null,
     "tiles":[
       {"symbol":"2330","name":"台積電","price":1085.0,"change":15.0,"change_pct":1.40,
        "prev_close":1070.0,"prev_close_source":"quote","limit_up":1175.0,"limit_down":963.0,"limit":"none",
        "level":"u2","state":"ok","stale":false,"no_data":false,"no_data_reason":null,
        "trade_value":95300000000,"trade_value_date":"2026-12-11","size":308707,
        "open":1075.0,"high":1090.0,"low":1070.0,"volume":23110,
        "fetched_at":1797215488,"updated_at":"2026-12-14 10:31:28","age":37},
       {"symbol":"2454","name":"聯發科","price":1320.0,"change":20.0,"change_pct":1.54,
        "prev_close":1300.0,"prev_close_source":"quote","limit_up":1430.0,"limit_down":1170.0,"limit":"none",
        "level":"u2","state":"stale","stale":true,"no_data":false,"no_data_reason":null,
        "trade_value":18200000000,"trade_value_date":"2026-12-11","size":134907,
        "open":1305.0,"high":1325.0,"low":1300.0,"volume":3120,
        "fetched_at":1797215320,"updated_at":"2026-12-14 10:28:40","age":205},
       {"symbol":"2303","name":"聯電","price":null,"change":null,"change_pct":null,
        "prev_close":48.0,"prev_close_source":"twse_close","limit_up":52.8,"limit_down":43.2,"limit":"none",
        "level":"na","state":"nodata","stale":false,"no_data":true,"no_data_reason":"not_yet",
        "trade_value":4210000000,"trade_value_date":"2026-12-11","size":64885,
        "open":null,"high":null,"low":null,"volume":null,
        "fetched_at":null,"updated_at":null,"age":null}
     ]}
  ],
  "coverage":{"total":50,"fresh":46,"stale":3,"nodata":1,"oldest_age":205,"newest_age":2,"stale_after":172},
  "rate":{"used":49,"limit":55,"plan_limit":60},
  "status":{"session":"open","holiday_reason":null,"holiday_name":null,"next_trading_day":"2026-12-15",
            "market_open":true,"order_window":true,"worker_alive":true,"engine":"worker",
            "source":"fugle","key_error":null,"now":"2026-12-14 10:32:05","last_quote_at":"2026-12-14 10:32:03"}
}}
```
（`dates` 實際最多 60 個，這裡只列 3 個。`stale_after` 172 = 2 × 86；2454 的 age 205 > 172 → stale。2330 漲停 1,175 = 1,070 × 1.1 = 1,177 取到升降單位 5；跌停 963。）

**收盤後、還沒匯入證交所資料（13:45）**——和盤中同結構，差別：
```json
{"mode":"live","closed":true,"close_basis":"fugle_close","session":"closed",
 "notes":["reps_only","no_otc","free_plan","size_prev_value","close_fugle"], "...":"其餘同盤中"}
```

**盤後**（`mode=eod`，預設 `scope=all`、`top=30`）：
```json
{"ok":true,"data":{
  "mode":"eod","closed":true,"close_basis":null,"session":"pre",
  "as_of":"2026-12-14 08:45:10","trade_date":"2026-12-11",
  "universe":"all","sector_count":5,"sector_max":7,"per_sector":null,"top":30,"market":"TSE","source":"twse_stock_day_all",
  "size_rule":"prev_value","size_basis_date":"2026-12-11","sector_floor":0.10,
  "stale_after":null,"round_seconds":null,"round_measured_at":null,"avg_rule":"equal",
  "notes":["eod_twse","no_otc","size_day_value"],
  "dates":["2026-12-11","2026-12-10","2026-12-09"],
  "sectors":[
    {"code":"24","name":"半導體業","avg_pct":0.42,"up":38,"down":27,"flat":7,"nodata":0,"stale":0,"count":72,
     "trade_value_sum":214600000000,"trade_value_date":"2026-12-11","size_sum":1688204,"share":0.34,
     "others":{"count":42,"trade_value_sum":3150000000,"avg_pct":-0.31,"up":15,"down":22,"flat":5,"size":56124},
     "tiles":[
       {"symbol":"2330","name":"台積電","price":1070.0,"change":10.0,"change_pct":0.94,
        "prev_close":1060.0,"prev_close_source":"twse","limit_up":1165.0,"limit_down":954.0,"limit":"none",
        "level":"u1","state":"ok","stale":false,"no_data":false,"no_data_reason":null,
        "trade_value":95300000000,"trade_value_date":"2026-12-11","size":308707}
     ]}
  ],
  "coverage":{"total":72,"fresh":72,"stale":0,"nodata":0,"oldest_age":null,"newest_age":null,"stale_after":null},
  "rate":{"used":0,"limit":55,"plan_limit":60},
  "status":{"session":"pre","holiday_reason":null,"holiday_name":null,"next_trading_day":"2026-12-15",
            "market_open":false,"order_window":true,"worker_alive":true,"engine":"worker",
            "source":"fugle","key_error":null,"now":"2026-12-14 08:45:10","last_quote_at":"2026-12-11 14:02:11"}
}}
```
`others.size` = 合併方塊的面積權重（√合計成交值，按一般方塊規則），畫成 .hm-flat「其他 42 檔」，點了 = 該板塊 `top=0`。
（**不做（Josh 12-13）**，只留紀錄：手機版面盤後送 `top=mobile` 時，5 個板塊 `top` 回 9、每板塊 `tiles[]` 9 檔，`others.count` 多 1；v4 追蹤 7 個板塊時 `top` 回 6、`tiles[]` 6 檔。）

**休市日（2027-01-01，`mode=auto` → eod）**——和盤後同結構，差別：
```json
{"mode":"eod","closed":true,"close_basis":null,"session":"holiday",
 "as_of":"2027-01-01 10:00:00","trade_date":"2026-12-31","size_basis_date":"2026-12-31",
 "notes":["eod_twse","no_otc","size_day_value"],
 "dates":["2026-12-31","2026-12-30","2026-12-29"],
 "rate":{"used":0,"limit":55,"plan_limit":60},
 "status":{"session":"holiday","holiday_reason":"twse_schedule","holiday_name":"中華民國開國紀念日","next_trading_day":"2027-01-04",
           "market_open":false,"order_window":false,"worker_alive":true,"engine":"worker",
           "source":"fugle","key_error":null,"now":"2027-01-01 10:00:00","last_quote_at":"2026-12-31 14:02:11"},
 "...":"sectors、coverage 等其餘欄位同盤後範例"}
```
h-status：「休市 · 顯示 12/31 收盤」｜「休市（中華民國開國紀念日），下個交易日 01/04」（`status.holiday_name`、`status.next_trading_day`）。

**`summary=1`（d-sectors）**——盤中：
```json
{"ok":true,"data":{
  "mode":"live","closed":false,"session":"open","as_of":"2026-12-14 10:32:05","trade_date":"2026-12-14",
  "universe":"reps","sector_count":5,"sector_max":7,"per_sector":10,"round_seconds":86,"stale_after":172,
  "coverage":{"total":50,"fresh":46,"stale":3,"nodata":1,"oldest_age":205,"newest_age":2,"stale_after":172},
  "sectors":[
    {"code":"24","name":"半導體業","avg_pct":1.23,"up":7,"down":1,"flat":1,"nodata":1,"stale":1,"count":10,
     "t":[
       {"symbol":"2330","name":"台積電","change_pct":1.40,"level":"u2","state":"ok"},
       {"symbol":"2454","name":"聯發科","change_pct":1.54,"level":"u2","state":"stale"},
       {"symbol":"2303","name":"聯電","change_pct":null,"level":"na","state":"nodata"}
     ]}
  ]
}}
```
`summary=1` 的 `t[]` 依前一交易日成交值由大到小（上例 953 億、182 億、42.1 億，＝`sector_representatives()` 的順序）；`per_sector` 是每板塊代表股檔數（v4：1～5 個板塊 10、6 個 8、7 個 7，見 2.6.3），d-sectors ⓘ「每板塊 {per_sector} 檔」由它帶入，不用 `coverage.total`（那是全部代表股合計，≤ 50）。

**`summary=1` 盤前／休市**：`mode` = `eod`、`trade_date` = 最近交易日、`t[]` 一樣是那 `per_sector` 檔**代表股**（`sector_representatives()` 的清單，用盤後收盤漲跌上色），`round_seconds`、`stale_after` 為 null：
```json
{"ok":true,"data":{
  "mode":"eod","closed":true,"session":"pre","as_of":"2026-12-14 08:45:10","trade_date":"2026-12-11",
  "universe":"reps","sector_count":5,"sector_max":7,"per_sector":10,"round_seconds":null,"stale_after":null,
  "coverage":{"total":50,"fresh":50,"stale":0,"nodata":0,"oldest_age":null,"newest_age":null,"stale_after":null},
  "sectors":[
    {"code":"24","name":"半導體業","avg_pct":0.71,"up":6,"down":3,"flat":1,"nodata":0,"stale":0,"count":10,
     "t":[{"symbol":"2330","name":"台積電","change_pct":0.94,"level":"u1","state":"ok"}]}
  ]
}}
```

**`summary=1` 追蹤 7 個板塊（v4）**——盤中，情況同 2.1.3a 第 5 列（只開儀表板、k ≥ 20 → 實測約 84 秒）；和 5 個板塊的差別只有 `sector_count`、`per_sector`、`coverage.total`、每板塊 `count`／`t[]` 是 7：
```json
{"ok":true,"data":{
  "mode":"live","closed":false,"session":"open","as_of":"2026-12-14 10:32:05","trade_date":"2026-12-14",
  "universe":"reps","sector_count":7,"sector_max":7,"per_sector":7,"round_seconds":84,"stale_after":168,
  "coverage":{"total":49,"fresh":47,"stale":1,"nodata":1,"oldest_age":170,"newest_age":2,"stale_after":168},
  "sectors":[
    {"code":"24","name":"半導體業","avg_pct":1.31,"up":5,"down":1,"flat":0,"nodata":1,"stale":1,"count":7,
     "t":[
       {"symbol":"2330","name":"台積電","change_pct":1.40,"level":"u2","state":"ok"},
       {"symbol":"2454","name":"聯發科","change_pct":1.54,"level":"u2","state":"stale"},
       {"symbol":"2303","name":"聯電","change_pct":null,"level":"na","state":"nodata"}
     ]}
  ]
}}
```
（每板塊只列出部分 `t[]`；`up + down + flat + nodata = count` = 5＋1＋0＋1 = 7，`fresh + stale + nodata` = 47＋1＋1 = 49 = `coverage.total`；`oldest_age` 170 > `stale_after` 168 的那一檔就是 `stale` 1。）

**v5：盤中篩選未追蹤板塊**（`GET api/heatmap.php?sectors=22`；追蹤 7 個板塊、22 生技醫療業不在其中；10:32；採 (a)，2.9.4）——`mode` 被改成 `eod`、`mode_reason = "untracked"`；`tiles` 只列 1 檔、`tracked_summary` 只列 1 個板塊（v5.1：`notes`、`per_sector` 改成盤中那組，PM r4-1）：
```json
{"ok":true,"data":{
  "mode":"eod","mode_reason":"untracked","closed":false,"close_basis":null,"session":"open",
  "as_of":"2026-12-14 10:32:05","trade_date":"2026-12-11",
  "universe":"all","sector_count":7,"sector_max":7,"per_sector":7,"top":30,"market":"TSE","source":"twse_stock_day_all",
  "size_rule":"prev_value","size_basis_date":"2026-12-11","sector_floor":0.12,
  "stale_after":168,"round_seconds":84,"round_measured_at":"2026-12-14 10:31:02",
  "avg_rule":"equal",
  "notes":["untracked_live","reps_only","free_plan","no_otc","size_prev_value"],
  "filter":{"code":"22","name":"生技醫療業","tracked":false,"live":false},
  "sectors":[
    {"code":"22","name":"生技醫療業","avg_pct":-0.42,"up":40,"down":45,"flat":10,"nodata":3,"stale":0,"count":98,
     "trade_value_sum":21850000000,"trade_value_date":"2026-12-11","size_sum":1188530,"share":1.0,
     "others":{"count":68,"trade_value_sum":3600000000,"avg_pct":-0.55,"up":28,"down":31,"flat":9,"size":60000},
     "tiles":[
       {"symbol":"1795","name":"美時","price":296.5,"change":-3.5,"change_pct":-1.17,
        "prev_close":300.0,"prev_close_source":"twse","limit_up":330.0,"limit_down":270.0,"limit":"none",
        "level":"d2","state":"ok","stale":false,"no_data":false,"no_data_reason":null,
        "trade_value":1250000000,"trade_value_date":"2026-12-11","size":35355}
     ]}
  ],
  "tracked_summary":[
    {"code":"24","name":"半導體業","avg_pct":1.31,"up":5,"down":1,"flat":0,"nodata":1,"stale":1,"count":7,
     "trade_value_sum":158200000000,"trade_value_date":"2026-12-11"}
  ],
  "coverage":{"total":49,"fresh":47,"stale":1,"nodata":1,"oldest_age":170,"newest_age":2,"stale_after":168},
  "rate":{"used":49,"limit":55,"plan_limit":60}
}}
```
（`count` 98 = `up + down + flat + nodata` = 40＋45＋10＋3；前 30 檔 `tiles`＋`others` 68 檔 = 98；`others` 的 28＋31＋9 = 68。`size` = √成交值：√1,250,000,000 ≈ 35355、`others.size` = √3,600,000,000 = 60000。`sector_floor` 對單一板塊沒有作用（`share` 恆為 1）。`coverage`、`round_seconds`、`stale_after`、`per_sector`（7）描述的是 worker 輪的 7 個追蹤板塊（2.1.3b 第 2 列的情況），不是這個板塊。`status`、`dates` 照完整回應，這裡省略。）
（v5.1，PM r4-1：`notes` ＝盤中那組（`reps_only`、`free_plan`、`no_otc`、`size_prev_value`）＋ h-search 用的 `untracked_live`；**不含 `eod_twse`、`top`**——h-status 照盤中畫。`notes` 是整頁共用的句子代碼，各元素只畫 2.8「出現在」欄列給自己的代碼：h-status 畫 `reps_only`、`no_otc`、`size_prev_value`（ⓘ 放 `free_plan`），h-search 畫 `untracked_live`。面積句用 `size_prev_value`「面積：前一交易日成交值（12/11）」而不是 `size_day_value`「當日成交值」：12/11 對盤中的使用者就是前一交易日，h-legend 和 h-status 同一個說法（art 建議 R4-S2），`size_rule` 也是 `prev_value`。）

**錯誤**：`{"ok":false,"error":"板塊代碼不正確"}`（400）、`{"ok":false,"error":"沒有這一天的盤後資料"}`（404）、沒登入 401（`api_init()` 現有行為）。v5：`{"ok":false,"error":"找不到這個產業代碼"}`（400，`sectors` 合法格式但 `sectors` 表沒有）、`{"ok":false,"error":"盤中只能看追蹤中的板塊"}`（400，多個代碼含未追蹤又是盤中）、`{"ok":false,"error":"每板塊檔數不正確"}`（400，`top` 不是 0～200 的整數，含 `mobile`）。

#### 2.6.5 頻率
盤中每 15 秒讀一次（只讀 SQLite，最多 50 列）；盤後載入一次＋每 10 分鐘。

#### 2.6.6 點方塊（PM 裁決 5；v5 只做桌機）
| 版面上有 h-detail？ | 單擊／單點 | 雙擊／雙點 | Enter | Space |
|---|---|---|---|---|
| 有 | 選取，h-detail 顯示該檔（內有「到看盤 ›」按鈕） | 到 `index.php?symbol=代號` | 到看盤 | 選取 |
| 沒有 | 到看盤 | — | 到看盤 | 到看盤 |
- 「有沒有 h-detail」看熱力圖版面檔裡有沒有 `h-detail`（v5 只有桌機；Josh 版面有 h-detail，第一階段一律走第一列「有」）。
- 方塊是 `<a href="index.php?symbol=…">`（可中鍵開新分頁）；有 h-detail 時主鍵單擊 `preventDefault()` 改成選取，`dblclick` 才導頁。方塊加 `touch-action: manipulation`，手機雙點不會被當成縮放（手機不做；觸控筆電無害，保留）。
- h-detail 的資料就是回應裡的 tile，**不另外打 `quote.php`**（會登記需求、吃額度）。
- T-A28 細節：roving tabindex（0／−1）、`aria-current="true"`；Space、PageUp／PageDown 在方塊上 `preventDefault()`；h-sectors 的列是 `<button>`。

### 2.7 h-* 元素資料
| 編號 | 資料 | 頻率 | 富果 |
|---|---|---|---|
| h-search（v5） | `api/sectors.php?q=` 的 `q`（正規化後，沒結果句的 `{q}`）、`session`、`items[]`、`more`（下拉）；篩選後讀 heatmap 回應的 `filter`、`mode_reason`、`session`、`trade_date`、`top`、`per_sector`、`sector_count`、`sector_max`、**`sectors[0].count`（`{n}`）、`sectors[0].others`（v5.1）** 決定第 2 列句子（2.8、2.9） | 打字停 200 ms；同一 q 前端快取 10 分鐘 | 否 |
| h-toolbar | 時段（跟 `mode`）、追蹤板塊（`user_sectors`＋`sectors`，最多 7 顆晶片，v4）、面積規則（預設 √成交值，可切等面積；手機預設等面積不做）、盤後範圍（`top`：桌機預設 30、手機版面預設送 `top=mobile`〔不做，Josh 12-13〕）與日期（回應的 `dates`，最近 60 個）、「到設定改追蹤板塊」連結。桌機以控制為單位換行（最多 3 列，6×3）（手機第二列水平捲動：不做，Josh 12-13）；v5：選了未追蹤板塊時晶片都不按下（art 2-8）；**v5.1（PM r4-1）：`mode_reason = untracked` 時時段分段停在「盤中」，盤後專用控制（每板塊、日期選單、「全部上市產業」晶片）不出現**（v5.2 補「全部上市產業」，R5-T4；art 2-1） | 載入時 | 否 |
| h-map | `sectors[].tiles[]`、`share`、`others` | 盤中 15 秒、盤後 10 分 | 否 |
| h-legend | 靜態：色階 13 格＋無資料、延遲示意；面積規則一句話（**v5.1：照 `notes[]` 裡的 `size_*` 代碼**，不自己用 `mode` 判斷；`mode_reason = untracked` 時是 `size_prev_value`）；色票 title 家數只算篩選的板塊（art 2-3） | — | 否 |
| h-sectors | `sectors[]`：avg_pct 排序、`trade_value_sum`、漲跌平家數、延遲檔數；點一列 → 地圖只看那個板塊。**v5 篩選中**：列表用 `tracked_summary[]`（仍列全部追蹤板塊）；篩選未追蹤板塊時置頂列用 `sectors[0]`（盤中是前一交易日的數字，art 2-4） | 同 h-map | 否 |
| h-detail | 選取方塊：價、漲跌、昨收 `prev_close`（`prev_close_source = twse_close` 加 title）、漲停 `limit_up`、跌停 `limit_down`、`trade_value`（標日期）、盤中開高低量、`updated_at`；`no_data` 時依 `no_data_reason` 顯示 2.4.1 的文字；「到看盤 ›」；☆／★ 由 `watchlist.php` GET 判斷（只回清單，不登記報價需求、不吃富果額度） | 同 h-map | 否 |
| h-status | `session`／`mode`、`as_of` 或 `trade_date`、`round_seconds`、`stale_after`、`coverage`、`rate`、`close_basis`、`top`、`status.engine`、`status.last_quote_at`、**`status.holiday_name`、`status.next_trading_day`**（休市句，v3）、`notes[]` 對應的文字（2.8）；**v5.1（PM r4-1）：`mode_reason = untracked` 時照盤中畫**（`session`、`last_quote_at`、`reps_only`〔`sector_count`、`per_sector`〕、`round_seconds`、`coverage.stale`，描述全部追蹤板塊），不用 `eod_twse`、`top`；篩選不加句（art 2-6、2-8） | 同 h-map | 否 |

### 2.8 畫面固定文字（PM 裁決 11；美術規格用同一份字串，v3 補齊 art 才有的句子）
| 代碼／條件 | 出現在 | 文字 |
|---|---|---|
| `reps_only`（live） | h-status、h-legend、d-sectors ⓘ | 「只含追蹤的 {sector_count} 個板塊、每板塊 {per_sector} 檔上市代表股（依前一交易日成交值挑選）」（v4：兩個數字都由 API 帶入，例「只含追蹤的 7 個板塊、每板塊 7 檔上市代表股（依前一交易日成交值挑選）」） |
| `per_sector_reduced`（v4；**v5.2：（`universe = reps` 或 `mode_reason = untracked`）且 `per_sector` < 10**，R5-T3：untracked 回應 `universe = "all"`，但 h-status 照盤中畫） | h-status ⓘ、d-sectors ⓘ（接在 `reps_only` 後） | 「追蹤超過 5 個板塊時，每板塊減為 {per_sector} 檔，總數維持 50 檔內，更新速度不變」 |
| 沒有追蹤板塊（`sector_count = 0`） | d-sectors 空狀態、h-map 空狀態 | 「還沒有追蹤板塊，到設定頁選最多 {sector_max} 個 ›」（v4：`sector_max` = 7） |
| `no_otc`（一律） | h-status、d-sectors ⓘ | 「不含上櫃：上櫃的免費盤後資料來源尚未確認」 |
| `free_plan`（live） | h-status ⓘ、d-status ⓘ | 「富果免費方案每分鐘 60 次，本站保留餘裕只用 55 次；自選與持倉最多占 20 次，其餘輪流更新代表股」 |
| `round_seconds` | h-status、d-status | 有值：「實測約 86 秒一輪」；null：「實測一輪：—」 |
| 延遲說明（`stale_after`） | h-status ⓘ | `round_seconds` 有值且 2 × `round_seconds` ≥ 120：「延遲＝超過 {stale_after} 秒（2 輪）沒更新。」；其他（`round_seconds` 為 null 等，門檻其實是 120）：「延遲＝超過 120 秒沒更新。」（不寫「（2 輪）」） |
| `size_prev_value` | h-legend、h-status | 「面積：前一交易日成交值（12/11），取平方根」 |
| `size_equal` | h-legend | 「面積：等面積」 |
| `size_day_value`（eod；**v5.1：`mode_reason = untracked` 除外，改回 `size_prev_value`**，art R4-S2） | h-legend | 「面積：當日成交值（12/11），取平方根」 |
| `close_fugle`（live、closed、`close_basis = fugle_close`） | h-status | 「收盤後富果報價；正式收盤價以證交所 14:30 後公布為準」 |
| `close_last_poll`（live、closed、`close_basis = last_poll`） | h-status | 「13:30 後顯示的是收盤前最後一輪報價，不是正式收盤價」 |
| `eod_twse`（eod；**v5.1：`mode_reason = untracked` 不回**，PM r4-1） | h-status | 「盤後：證交所收盤資料（12/11），只有上市」 |
| `top`（eod；v5.1：`mode_reason = untracked` 不畫） | h-status | 「每板塊依成交值前 {top} 檔」（`top` 由回應帶入：桌機預設 30；手機預設 `per_sector − 1` 不做，Josh 12-13）；`top = 0`：「每板塊全部」 |
| eod、`session = closed`、`trade_date ≠ 今天`（手動切盤後、今天還沒匯入） | h-status 第一項 | 「今天（12/14）的盤後資料約 14:30 後匯入，目前顯示 12/11」（`as_of` 的日期、`trade_date`） |
| 盤後匯入時間 | h-status ⓘ | 「盤後資料每天約 14:30 後由證交所匯入一次。」 |
| **不做（Josh 12-13）**：手機版面方塊會小於 40×40（切到前 30／全部，或面積改平方根） | 切換當下 h-map 上方 toast（3 秒）＋ h-status ⓘ 第一句（PM 依 art 3.3 統一） | 「方塊較小時請用『列表』檢視或點板塊放大」 |
| 最新報價（`last_quote_at`） | d-status、h-status | 是今天：「最新報價 10:32:03」；不是今天：「最新報價 12/11 14:02」；null：「最新報價 —」。h-status 收盤後寫「最後報價 13:29:58」 |
| `engine = inline` | h-status、d-status | 「未開啟行情程式：分頁在背景時不會更新」 |
| `engine = down`／`worker_alive = false` | 頁首橫幅（現有 .feed-down） | 「行情程式停止」 |
| 同上 | h-status（整段改成這句） | 「⚠ 行情程式停止，方塊停在 13:24:58」（`status.last_quote_at`） |
| `session = holiday` | h-status、d-status | 「休市（中華民國開國紀念日），下個交易日 01/04」（heatmap.php `status.holiday_name`、`status.next_trading_day`；status.php 同名欄位；`holiday_name` null 時「休市，下個交易日 01/04」） |
| `avg_rule = equal` | h-sectors、d-sectors ⓘ | 「代表股等權平均，非官方類股指數」 |
| 延遲方塊 title | h-map | 「資料延遲，10:28:40 更新」 |
| 無資料方塊 `no_data_reason` | h-map title／aria、h-detail | 2.4.1 對照表：`no_session`「今日未開盤」、`no_quote`「無今日資料」、`not_yet`「今天還沒輪到」、`bad_ref`「無今日資料」、`no_trade`「今日未成交」、`ex_rights`「除權息日」 |
| d-summary ⓘ（總損益標籤旁，art 1-1 原文） | d-summary | 「總損益＝總資產−起始模擬資金（1,000,000，12/01 重設）。未實現損益已先扣『現在賣掉』的手續費與證交稅，所以 總損益＝累計已實現＋未實現＋預估賣出成本。」；`unpriced_count > 0` 時加一句「另有 {n} 檔沒有報價，成本 {unpriced_cost} 未計入市值，上式會差這些成本。」（`initial_cash`、`reset_at`、`unpriced_count`、`unpriced_cost` 由 API 帶入） |
| `untracked_live`（v5；`mode_reason = untracked`、`session = open`、`sector_count < sector_max`） | h-search 第 2 列＋連結「加入追蹤 ›」（→ `settings.php#sectors`） | 「盤中只有前一交易日（12/11）收盤資料；未追蹤的板塊不會盤中更新」 |
| `untracked_live_full`（v5；同上但 `sector_count = sector_max`） | h-search 第 2 列＋連結「改追蹤板塊 ›」 | 「盤中只有前一交易日（12/11）收盤資料；已追蹤 7 個板塊（上限）」 |
| `untracked_closed`（v5；`mode_reason = untracked`、`session = closed`） | h-search 第 2 列＋連結（同上兩句的規則） | 「收盤後還沒匯入今天的資料，目前是前一交易日（12/11）收盤」 |
| 上面三句的 `title`（v5.1，art 2-7、R4-T2、R4-S1） | h-search 第 2 列 | **`title` ＝ 第 2 列提示句＋「。」＋說明前半＋「。」＋說明後半**（提示句被 … 截斷時 title 仍有全文）。說明前半依連結與時段四選一：未滿 7 個＋`session = open`「加入追蹤後約 10 分鐘內開始盤中更新（追蹤 6～7 個板塊時每板塊代表股減為 8／7 檔）」；已滿 7 個＋`open`「先在設定頁換掉一個追蹤板塊，約 10 分鐘內開始盤中更新」；未滿 7 個＋`closed`「加入追蹤後，下個交易日起盤中更新（追蹤 6～7 個板塊時每板塊代表股減為 8／7 檔）」；已滿 7 個＋`closed`「先在設定頁換掉一個追蹤板塊，下個交易日起盤中更新」。說明後半共用：「盤中不幫未追蹤的板塊另外輪詢：富果免費方案每分鐘只有 55 次可用，已經全部分給追蹤的板塊。」例（`untracked_live`）：「盤中只有前一交易日（12/11）收盤資料；未追蹤的板塊不會盤中更新。加入追蹤後約 10 分鐘內開始盤中更新（追蹤 6～7 個板塊時每板塊代表股減為 8／7 檔）。盤中不幫未追蹤的板塊另外輪詢：富果免費方案每分鐘只有 55 次可用，已經全部分給追蹤的板塊。」 |
| `sector_no_eod`（v5；篩選的產業那天 0 檔） | h-map 空狀態 | 「12/11 沒有{name}的上市股票資料（上櫃尚未支援）」 |
| 下拉「沒有上市資料」（v5；`eod_count = 0`） | h-search 下拉，**產業名後面**（v5.1 更正：不是列尾；列尾留給「追蹤中」徽章與「篩選中」，art 2-7） | 「沒有上市資料」（12 --text-3） |
| 下拉 `more` > 0（v5） | h-search 下拉最後一列 | 「還有 {more} 個產業，請多打幾個字」 |
| 網址 `?sector=` 不合法或不存在（v5） | h-search 第 2 列 | 「找不到這個產業代碼」 |
| sectors.php 錯誤（v5.1，R4-T4） | h-search 下拉錯誤列 | **400**：一列 --danger「⚠ 」＋API 的 `error`，即「⚠ 搜尋字太長（最多 20 字）」或「⚠ 搜尋字格式不正確」；按確認／Enter 不改篩選；第 2 列不用「找不到「{q}」…」那句（原因是太長不是找不到，PM r4-7；第 2 列句子照 art v5.1 2-7）。**其他錯誤**（逾時、5xx、JSON 解析失敗、網路斷；v5.2 改，R5-T2）：下拉只有一列**可選的** option（`role="option"`、有 id，裡面**不放按鈕**——焦點一直在輸入框）--danger「⚠ 讀取失敗，按 Enter 重試」；↓／↑ 選到它（`aria-activedescendant`、`aria-selected="true"`）按 Enter、滑鼠點它，或沒選列時按確認／Enter＝重打一次，篩選不變；成功後下拉換成結果，仍失敗就留著錯誤列（art 2-7，PM r4-7）。400 的錯誤列不能選（↓↑ 跳過）。**401** 照現有 `api.js` 行為（導回登入）。 |
| 超過 20 字按確認／Enter（v5.2，R5-T2；API 400） | h-search 第 2 列 | 「搜尋字太長（最多 20 字），篩選沒有改變」（原因是太長，不用『找不到』那句；PM r4-7） |
| 讀取失敗後重試成功（讀屏；v5.2，R5-T2） | h-search `aria-live="polite"` 區 | 「已重新讀取產業清單」 |
| h-search 預設（沒篩選） | h-search 第 2 列 | 「例：半導、24。按確認或 Enter 只看這個板塊」 |
| h-search 沒結果（`items` 空） | 下拉／第 2 列 | 下拉「找不到「{q}」的產業」；第 2 列「找不到「{q}」，篩選沒有改變；可打代碼（例：24）或名稱（例：半導）」 |
| h-search 查詢中 | 下拉 | 「搜尋中…」（--text-3） |
| 篩選中・盤中（`filter.live = true`，追蹤中板塊） | h-search 第 2 列 | 「只顯示 {name} 的 {per_sector} 檔代表股；按「清除」回到全部追蹤板塊」 |
| 篩選中・盤後（`mode = eod` 且 `mode_reason = null`，任何產業）、`top > 0` 且 `sectors[0].others ≠ null` | h-search 第 2 列 | 「只顯示 {name} 依成交值前 {top} 檔＋其他；按「清除」回到全部追蹤板塊」 |
| 篩選中・盤後、`top = 0` **或 `sectors[0].others = null`**（產業總檔數 ≤ `top`，例 34 電子商務 4 檔；PM r4-4、art R4-S6） | h-search 第 2 列 | 「只顯示 {name} 全部 {n} 檔；按「清除」回到全部追蹤板塊」（v5.2 補後半句，R5-T1） |
| 篩選套用／清除（讀屏） | h-search `aria-live="polite"` 區 | 「已篩選：{name}，熱力圖只顯示這個板塊」／「已清除板塊篩選，顯示全部追蹤板塊」 |
| 篩選後選取被清掉 | h-detail 空狀態 | 「目前只看 {name}；點一個方塊看個股資訊」 |
| 下拉每列 `aria-label`（v5.1，PM r4-2） | h-search 下拉 `role="option"` | 「{code} {name}，追蹤中」或「{code} {name}，未追蹤」＋（未追蹤且 `session = open`）「，盤中只有前一交易日資料」＋（`eod_count = 0`）「，沒有上市資料」＋（目前篩選的產業）「，篩選中」。例「22 生技醫療業，未追蹤，盤中只有前一交易日資料」。**畫面不加「盤中只有前一交易日」小字**（art 2-7），aria-label 要含列上全部可見文字 |
| 上面 h-search 句子的變數（v5.1，R4-T3） | — | `{name}`＝`filter.name`；`{per_sector}`＝回應 `per_sector`；`{top}`＝回應 `top`；**`{n}`＝`sectors[0].count`**；`{q}`＝sectors.php 回的 `q`（正規化後的輸入）；`{more}`＝sectors.php `more`；日期（12/11）＝`trade_date` 的 MM/DD；7＝`sector_max`。字串原文以 art 0.4、2-7 為準 |
日期、檔數一律由 API 欄位帶入（`size_basis_date`、`trade_date`、`next_trading_day`、`top`、`per_sector`、`sector_count`、`sector_max`、`stale_after`），不寫死。

### 2.9 h-search「H7 板塊搜尋」（v5 新元素；PM r3、art v5 2-7／2-8）
Josh 原話（N1 備註）：「板塊搜尋，按下確認後，熱力圖只會顯示該板塊裡的對應股票」。外觀、狀態、鍵盤照 art 2-7；四個入口（h-search、h-toolbar 晶片、h-map 區頭、h-sectors 列）共用一個篩選狀態照 art 2-8。本節定資料與查詢。只做桌機。

#### 2.9.1 流程
1. 第一次聚焦輸入框：`GET api/sectors.php?q=`（空字串）→ 下拉列出全部 35 個產業（追蹤中在前）。
2. 打字：停 200 ms（`SEARCH_DEBOUNCE_MS`）後 `GET api/sectors.php?q=…`；同一個 q 10 分鐘內用前端快取，不再打。
3. 確認（按鈕、Enter、點建議列）：照 art 2-7 的 Enter 規則選出一個產業代碼 → 篩選狀態設成 `{code, name, tracked}` → `GET api/heatmap.php?sectors=代碼`（其他參數 `mode`、`size`、`top`、`date` 照 h-toolbar 目前的值）。之後 15 秒（盤中）／10 分鐘（盤後）的輪詢都帶同一個 `sectors`。
4. 清除：篩選狀態清空，下一次請求不帶 `sectors`（＝全部追蹤板塊）。入口（v5.1 列全，art 2-4、2-7、2-8、第 5 節）：h-search「清除」按鈕；Esc（h-search 篩選中、或熱力圖頁其他地方）；h-toolbar 晶片「全部」；h-toolbar 盤後「全部上市產業」（＝清除篩選，再帶 `sectors=all`）；h-sectors 再點目前選中的那一列；h-map 區頭再點一次（`aria-pressed="true"` 那一個）。
5. 進頁網址 `heatmap.php?sector=24`：前端讀 `URLSearchParams`（壞編碼如 `%E0` 讓讀取丟例外時也當成不合法），符合 `/^\d{2}$/` 才當成篩選；不符合 → 不帶 `sectors` 請求、h-search 第 2 列顯示「找不到這個產業代碼」；帶了但 API 回 400「找不到這個產業代碼」→ **清掉篩選狀態，立刻再發一次不帶 `sectors` 的請求畫全部追蹤板塊**（v5.1，art R4-S3；不停在錯誤畫面），第 2 列顯示該句，直到使用者下一次套用或清除。篩選不寫回網址、不存（art 2-8）。

#### 2.9.2 新 API：`GET api/sectors.php?q=`
- **權限**：`api_init()`（沒登入 401「未登入」）；`require_method('GET')`（其他 405）。`tracked` 依登入者的 `user_sectors`。`api_init()` 現有的 `engine_inline_tick()` 照舊（有節流；富果呼叫仍受 `rate_used()` 55 次管，打字不會多打富果）。
- **參數 `q`**（可省略＝空字串）：
  1. 不是字串（例 `q[]=1`）→ 400「搜尋字格式不正確」；原始長度 > 200 bytes → 400「搜尋字太長（最多 20 字）」（先擋掉超長字串，不做後面處理）。
  2. 正規化：`mb_convert_kana($q, 'as', 'UTF-8')`（全形數字、空白轉半形）→ 去掉控制字元 → 前後去空白 → 連續空白合成一個。
  3. 正規化後 `mb_strlen > 20`（`SECTOR_SEARCH_MAX_LEN`）→ 400「搜尋字太長（最多 20 字）」。最長產業名「電腦及週邊設備業」8 字，20 字夠用。
  4. 開頭是「兩位數字＋空白」（套用後輸入框顯示「24 半導體業」，使用者再按確認）→ 只用那兩位數字。
- **比對**（在 PHP 裡做，不在 SQL 裡）：`SELECT code, name FROM sectors`（35 列，不含使用者輸入）讀出來後逐筆比：
  | 等級 `match` | 條件 |
  |---|---|
  | `code_exact` | q 全是數字，且 = 代碼 |
  | `code_prefix` | q 全是數字，代碼以 q 開頭（實際只有打 1 位數時，例「2」→ 20～29） |
  | `name_prefix` | 名稱以 q 開頭（`mb_strpos($name, $q) === 0`；打全名也在這一級） |
  | `name_contains` | 名稱包含 q（`mb_strpos !== false`） |
  數字 q 只比代碼（「24」不會比到名稱）；其他只比名稱。產業名沒有英文，不用處理大小寫。
- **排序**：等級（上表順序）→ 同一級追蹤中在前 → 代碼由小到大（＝art 2-7 下拉的排序）。
- **上限**：q 非空最多 12 筆（`SECTOR_SEARCH_LIMIT`；下拉一次顯示 8 列、其餘捲動），多的數目放 `more`；q 空字串回全部 35 筆、`more` = 0、每筆 `match` = null。
- **回應**：
  | 欄位 | 說明 |
  |---|---|
  | `q` | 正規化後的字串 |
  | `session` | `market_session()`（`pre`／`open`／`closed`／`holiday`），前端判斷未追蹤列的 `aria-label` 要不要加「，盤中只有前一交易日資料」（**畫面不加字**，art 2-7、PM r4-2；組法見 2.8） |
  | `sector_count`、`sector_max` | 同 heatmap.php（0～7、7） |
  | `eod_date` | `MAX(daily_value.date)`；沒有任何盤後資料 null |
  | `items[]` | `code`、`name`、`tracked`（布林）、`match`、`eod_count`（`eod_date` 那天這個產業有幾檔上市股票有成交資料；沒有盤後資料時 0） |
  | `more` | 沒列出的筆數（整數） |
- **錯誤格式**：沿用 `json_err()`：`{"ok":false,"error":"搜尋字太長（最多 20 字）"}`（400）；格式不對 400「搜尋字格式不正確」；401、405 同現有 API。沒有符合的回 200、`items: []`（前端顯示 art 的「找不到「{q}」的產業」）。
- **快取**：
  - 伺服器：`eod_count` 用一個 GROUP BY 算（`SELECT s.industry_code, COUNT(*) FROM daily_value d JOIN symbols s ON s.symbol = d.symbol WHERE d.date = ? GROUP BY s.industry_code`，參數化），結果存 `app_state` `sector_counts` = `{eod_date, symbols_at, counts}`；`eod_date` 或 `MAX(symbols.updated_at)` 變了才重算（一天約一次）。`sectors`、`user_sectors` 每次直接讀（35 列＋最多 7 列）。
  - 前端：`Map<正規化 q, {at, data}>`，10 分鐘（`SEARCH_CACHE_MS`）；分頁從隱藏回來（`visibilitychange`）或使用者存了設定頁（不同頁面，回來會重新載入）就清掉，追蹤狀態不會舊太久。
- **防抖與競態**：200 ms 防抖；每次發新請求前 `AbortController.abort()` 前一個，並用遞增序號丟掉晚到的舊回應；輸入法組字中（`compositionstart`～`compositionend`）不發請求，`compositionend` 後才開始計時；按確認／Enter 時先取消防抖計時器，用目前輸入值同步比對（快取有就用快取，沒有就立刻發一次）。
- **SQL 注入**：使用者輸入**完全不進 SQL**（比對在 PHP）；`eod_count` 的日期用 `?` 參數。heatmap.php 的 `sectors` 照 2.6.1：每個代碼先過 `/^\d{2}$/`、去重、最多 `SECTOR_MAX` 個，再 `WHERE code IN (` + `implode(',', array_fill(0, count($codes), '?'))` + `)` 參數化查存在。前端畫下拉、晶片、提示句一律 `textContent`，不用 `innerHTML`（產業名與 q 都可能被當 HTML）。
- **範例**（追蹤 24、28、15、17、27、26、25 共 7 個；盤中；`q=電`，9 筆全列出）：
```json
{"ok":true,"data":{
  "q":"電","session":"open","sector_count":7,"sector_max":7,"eod_date":"2026-12-11","more":0,
  "items":[
    {"code":"25","name":"電腦及週邊設備業","tracked":true,"match":"name_prefix","eod_count":61},
    {"code":"28","name":"電子零組件業","tracked":true,"match":"name_prefix","eod_count":178},
    {"code":"05","name":"電機機械","tracked":false,"match":"name_prefix","eod_count":76},
    {"code":"06","name":"電器電纜","tracked":false,"match":"name_prefix","eod_count":15},
    {"code":"29","name":"電子通路業","tracked":false,"match":"name_prefix","eod_count":21},
    {"code":"34","name":"電子商務","tracked":false,"match":"name_prefix","eod_count":4},
    {"code":"26","name":"光電業","tracked":true,"match":"name_contains","eod_count":51},
    {"code":"23","name":"油電燃氣業","tracked":false,"match":"name_contains","eod_count":13},
    {"code":"31","name":"其他電子業","tracked":false,"match":"name_contains","eod_count":40}
  ]
}}
```
（`eod_count` 是示意數字；順序已用 seed.php 的 35 個產業逐筆核對。其他例子：「半導」→ 24；「24」→ 24（`code_exact`）；「2」→ 24～28 五個追蹤中在前，再 20～23、29（10 筆）；「業」→ 21 筆，列 12 筆、`more` 9。）

#### 2.9.3 確認後怎麼查：`api/heatmap.php?sectors=代碼`
沿用 2.6 的 `sectors` 參數，放一個代碼。和不篩選的差別：
| 情況 | `mode` | 地圖內容（`sectors[]` 只有這一個板塊，`share` = 1） | `filter` | `mode_reason` |
|---|---|---|---|---|
| 盤中，追蹤中板塊 | `live` | 該板塊 `per_sector` 檔代表股（7 個板塊時 7 檔，**不會變 10**，2.6.3） | `{code, name, tracked:true, live:true}` | null |
| 盤中（`session = open`，或 `closed` 但今天的 STOCK_DAY_ALL 還沒匯入），**未追蹤板塊** | **`eod`**（強制，採 (a)，2.9.4） | 最新一天 `daily_value`（前一交易日）的全部上市成分股，前 `top` 檔＋其他（`scope` 強制 `all`，`top` 預設 30） | `{…, tracked:false, live:false}` | `"untracked"` |
| 盤後（使用者選盤後，或 auto 判定 eod），任何產業 | `eod` | 同上，日期照 `date` | `{…, live:false}` | null |
| 盤前、休市 | `eod`（auto 本來就是） | 同上 | 同上 | null |
- 新欄位 `tracked_summary[]`（只有 `filter` ≠ null 時回）：**同一個請求拿掉 `sectors` 參數時的 `sectors[]`**（同 `mode`、`scope`、`date`；`mode_reason = untracked` 時用 auto 原本判定的 live），每個追蹤板塊只回 `code`、`name`、`avg_pct`、`up`、`down`、`flat`、`nodata`、`stale`、`count`、`trade_value_sum`、`trade_value_date`，不含 `tiles`／`others`。給 h-sectors：篩選中仍列全部追蹤板塊（art 2-4），未追蹤置頂列用 `sectors[0]`。多算一次只讀 ≤ 49 列 `quote_cache`。
- `coverage`、`rate`、`round_seconds`、`stale_after`、`status` 照常（描述 worker 的全部追蹤板塊）；`mode_reason = untracked` 時 `coverage` 也照追蹤板塊回（h-status 的 `reps_only` 句仍成立，art 2-8：h-status 不加句）。
- 一次帶多個代碼且含未追蹤、又是 live → 400「盤中只能看追蹤中的板塊」（第一階段畫面不會送多個；單一代碼一律照上表）。代碼不存在 → 400「找不到這個產業代碼」。
- **`mode_reason = untracked` 時各元素（v5.1，PM r4-1）**：h-toolbar 時段分段仍停在「盤中」（使用者沒有切盤後），盤後專用控制（每板塊、日期選單、「全部上市產業」晶片；v5.2 補後者，R5-T4）不出現，所以前端不送 `top`、`date`、`sectors=all`（API 用預設 `top` 30、最新一天）；**h-status 照盤中畫**（`session`、`status.last_quote_at`、`reps_only`〔`sector_count`、`per_sector`〕、`round_seconds`、`coverage.stale` 描述全部追蹤板塊，art 2-6、2-8 不加句），回應 `notes[]` 是盤中那組（不含 `eod_twse`、`top`，2.6.4 範例；13:30 後 `session = closed` 時 `closed`、`close_basis` 照 auto 原本判定的 live 回，h-status 畫收盤後那組、`notes` 多 `close_fugle`／`close_last_poll`）；h-search 第 2 列換成 2.8 的 `untracked_live`／`untracked_live_full`／`untracked_closed`。切回盤後再切盤中都保留篩選（art 2-8）。
- 地圖、h-detail 照 `mode = eod` 畫（`state` 只有 `ok`／`nodata`，沒有延遲）；h-legend 色票照常，面積句照 `notes[]` 的 `size_prev_value`（2.6.4、art R4-S2）；**不另加樣式**（art 2-7 只要求照 `level`／`state`）。
- 頻率：`mode_reason = untracked` 時資料一天只變一次，前端照盤後 10 分鐘輪詢（`HEATMAP_EOD_MS`）；但 `tracked_summary` 是盤中資料，h-sectors 要 15 秒——**為了簡單，篩選未追蹤時整個請求仍 15 秒**（只讀 SQLite，≤ 49＋前 30 檔），不分兩條。

#### 2.9.4 盤中查未追蹤板塊：採 (a)，不採 (b)
| | (a) 前一交易日收盤＋提示（**採用**） | (b) 暫時插進輪詢 |
|---|---|---|
| 多用富果 | **0** | 每輪多 `per_sector` 檔：7 個板塊時 S 49 → 56，5 個板塊時 50 → 60 |
| 一輪（全部追蹤板塊一起變慢） | 不變（2.1.3b） | 7 板塊：B 55：60 → **62**；B 35：84 → **96**；B 34：87 → **99**；B 19：155 → **177**（`stale_after` 124／192／198／354）；5 板塊：60 → 66、86 → 103、89 → 106、158 → 190 |
| 看到什麼 | **整個板塊**全部上市成分股（前 30 檔＋其他），前一交易日收盤 | 只有前一交易日成交值前 `per_sector` 檔（7 檔），盤中價 |
| 多久開始 | 立刻 | `sectorSymbols()` 清單快取 600 秒：最慢 10 分鐘後才開始輪，第一輪再 60～177 秒；使用者多半已經離開 |
| 什麼時候移除 | — | 要定（例：heatmap.php 120 秒沒再帶這個代碼就移除）；目前 heatmap.php 不寫任何東西（2.1.6、2.6.2），要新開需求通道：`worker_requests.kind` 的 CHECK 只允許 `focus`／`quote`／`candles`，加種類要 SQLite 重建表，或另用 `app_state` |
| 另一種 (b2)：當成第 8 個板塊、總數仍 ≤ 50 | — | 8 個板塊 × `⌊50 ÷ 8⌋` = 6 檔 = 48：秒數不變，但**每個追蹤板塊都從 7 檔掉到 6 檔**，換清單又要等 600 秒 |
理由：
1. **額度已經分完**：富果免費方案 55 次/分扣掉自選持倉後全部給追蹤板塊（S ≤ 50 是 v4 定的不變量）；(b) 會讓「已經追蹤的板塊」全部變慢 3%～20%，等於拿使用者真正在追的板塊去換一個暫時看看的板塊。(a) 讓 2.1.3a、2.1.3b、`stale_after`、d-sectors 全部不用改。
2. **(b) 來得太慢、做起來大**：最慢 10 分鐘才開始；要新需求通道（改表或 app_state）、移除規則、heatmap.php 變成會寫資料；(a) 只是 heatmap.php 在一個條件下改走盤後那一支 `heatmap_eod()`（2.6 本來就要做）。
3. **(a) 資訊反而比較完整**：整個板塊的前一交易日收盤（含排名與成交值），(b) 只有 7 檔。
4. **和既有行為一致**：13:30～14:30 還沒匯入當天資料時，盤後本來就顯示前一交易日；只是多一個 `mode_reason` 告訴畫面為什麼。
5. **要盤中更新的正路**：到設定頁加入追蹤（最多 7 個），worker 最慢 600 秒後開始輪；滿 7 個要先換掉一個。提示句的連結就是去做這件事。

**給畫面的提示文字（h-search 第 2 列，art 2-7 預留 36 字＋連結；2.8 同步）**：
| 代碼 | 條件 | 第 2 列文字 | 連結（--accent，→ `settings.php#sectors`） |
|---|---|---|---|
| `untracked_live` | `mode_reason = untracked`、`session = open`、`sector_count < 7` | 「盤中只有前一交易日（12/11）收盤資料；未追蹤的板塊不會盤中更新」 | 「加入追蹤 ›」 |
| `untracked_live_full` | 同上但 `sector_count = 7` | 「盤中只有前一交易日（12/11）收盤資料；已追蹤 7 個板塊（上限）」 | 「改追蹤板塊 ›」 |
| `untracked_closed` | `mode_reason = untracked`、`session = closed`（13:30 後、今天還沒匯入） | 「收盤後還沒匯入今天的資料，目前是前一交易日（12/11）收盤」 | 「加入追蹤 ›」（滿 7 個用「改追蹤板塊 ›」） |
- 日期＝回應的 `trade_date`（MM/DD）；7＝`sector_max`。三句最寬約 31 個中文字寬，≤ 36（`check-layout-tech.js` 5c 驗）。
- 第 2 列 `title`（v5.1，art 2-7、R4-T2）＝ **第 2 列提示句＋「。」＋說明**（說明依「未滿／已滿 7 個 × 盤中／收盤後」四選一，後半共用；全文見 2.8）。提示句被 … 截斷時，滑鼠停留／讀屏仍看得到完整提示句。
- 下拉建議的未追蹤列（v5.1，PM r4-2、art 2-7）：**畫面不加字**；`aria-label` 一定要有，`session = open` 時含「，盤中只有前一交易日資料」，例「22 生技醫療業，未追蹤，盤中只有前一交易日資料」（組法見 2.8：aria-label 含列上全部可見文字）。
- 錨點：`settings.php` 追蹤板塊那個表單加 `id="sectors"`（現在沒有錨點）。

#### 2.9.5 盤後與上櫃
- 盤後任何產業都查得到：`daily_value`（證交所 STOCK_DAY_ALL）JOIN `symbols.industry_code`；**只有上市**（STOCK_DAY_ALL 不含上櫃，2.2.3 上櫃來源未確認）。
- 上櫃怎麼標：(1) h-status 照舊 `no_otc`「不含上櫃：上櫃的免費盤後資料來源尚未確認」，篩選時也顯示；(2) `eod_count = 0` 的產業（例：幾乎全是上櫃的產業，或還沒有富果金鑰、`industry_code` 都是 `00` 時，風險 6）下拉該列**產業名後面**加 12px --text-3「沒有上市資料」（v5.1 更正，art 2-7）；確認後 h-map 空狀態「12/11 沒有{name}的上市股票資料（上櫃尚未支援）」（代碼 `sector_no_eod`）。不另外判斷「這個產業有多少上櫃股」：`daily_tickers()` 會把上櫃標成 TSE（風險 6），`symbols.market` 不可靠。
- 盤後篩選追蹤中或未追蹤板塊畫法相同（前 `top` 檔＋其他，桌機預設 30；**工具列「每板塊」可改 前 9 檔／前 30 檔／全部（`top=9／30／0`，art 2-1、PM r4-3）**）。單一板塊在 Josh 9×17 下前 30＋其他最小 47×73、全部（示意 72 檔）41×61（2.4.4a；示意值和 art 7.4 不同，見該節）。

---

## 3. 新增／修改清單與影響

### 3.1 資料表
| 項目 | 新／改 | 階段 | 影響 |
|---|---|---|---|
| `equity_snapshots` | 新表 | 第一階段 | schema.sql＋migrate_schema；reset_account 加刪除 |
| `daily_value.ex_mark` | 加欄位 | 第一階段 | migrate_schema `$add`；`twse_parse_stock_day_all()` 多回 Change 是否 X 開頭 |
| `app_state` 新 key | `twse_holidays`、`twse_holidays_at`、`closed_today`、`sector_round:{uid}`、`equity_snap`、**`sector_counts`（v5，2.9.2）** | 第一階段 | 不改表 |
| `quote_cache.trade_value` | 加欄位 | 可延後（只有「今日成交值」面積用） | `write_quote()`、`fugle_quote()` 讀 `total.tradeValue` |
| `listed_companies` | 新表 | 第二階段 | 盤後產業分類、市值 |
| `daily_value.market` | 加欄位 | 第二階段（上櫃確認後） | |
| `page_layouts(user_id, page, device, layout, schema_version, updated_at)` | 新表 | 第二階段（每人自訂） | 現有 `user_layouts` 的 device 有 CHECK，另開表，看盤頁不動 |

### 3.2 API／後端函式
| 項目 | 新／改 |
|---|---|
| `api/heatmap.php` | 新（2.6） |
| `api/equity.php` | 新（1.2） |
| `api/status.php` | 新（1.8） |
| `api/symbols.php` | 新（1.9） |
| `api/sectors.php` | **新（v5，2.9.2）** |
| `_market.php` `sector_search()`、`sector_counts()`、heatmap 篩選（`filter`、`mode_reason`、`tracked_summary`）；常數 `SECTOR_SEARCH_MAX_LEN`（20）、`SECTOR_SEARCH_LIMIT`（12） | **新（v5，2.9）** |
| `_trade.php` `account_summary()` | 加欄位（1.1），只加不改 |
| `_trade.php` `reset_account()` | 加刪 equity_snapshots |
| `_market.php` `is_trading_day()` | 改：休市日 = 官方表 ∪ config ∪ closed_today（1.0.2） |
| `_market.php` 常數 `SECTOR_MAX`（7）、`SECTOR_PER_MAX`（10）、`SECTOR_TOTAL_CAP`（50）＋新函式 `sector_per_sector()` | 新（v4，程式見 v4 變更紀錄） |
| `_market.php` `sector_representatives()` | 改（v4）：SQL 的 `LIMIT 5` → `'... LIMIT ' . SECTOR_MAX`；第二參數預設 10 → null＝`sector_per_sector(追蹤板塊數)`；註解「最多 5 個」「各取 10 檔」一起改 |
| `settings.php` | 改（v4）：上限 5 → `SECTOR_MAX`（驗證、錯誤訊息、選單迴圈 7 個、說明文字、檔頭註解）；**v5：追蹤板塊表單加 `id="sectors"`** |
| `_market.php` 新函式 `market_session()`、`market_holidays()`、`heatmap_live()`、`heatmap_eod()`、`sector_stats()`、`heatmap_sizes()`、`sector_round()` | 新（heatmap.php、status.php 共用） |
| `_engine.php` `daily_twse_holidays()`、`daily_equity_snapshots()`、`detect_closed_today()` | 新，worker 主迴圈每日作業與 `engine_inline_tick()` 都呼叫 |
| `_engine.php` `pollSectors()` | 改：實測一輪（2.1.4），`exportState()`／`importState()` 加 `roundStart`、`roundList` |
| `_engine.php` 收盤補抓 | 改 `tickRest()`：13:31–14:30 對代表股補 1 次 |
| `admin.php` | 加「今天休市」按鈕（寫 `closed_today`） |
| `_layout.php` | 第一階段不改：儀表板、熱力圖用 Josh 在互動頁定的固定版面（`config/default-layout-dashboard.json`、`default-layout-heatmap.json`，格式同 default-layout.json，PM 裁決 6） |
| `assets/js/layout.js` | ~~meta 的最小尺寸改成 `{desktop:{w,h}, mobile:{w,h}}`~~ **v5 只做桌機：最小尺寸只要桌機 `{w,h}`，數字照 3.5 桌機欄**；儀表板與熱力圖以唯讀模式使用（沒有拖拉、沒有「編輯版面」）。v5.1（art R4-S10）：新頁裝置固定 `desktop`（不因視窗 < 768 切 `mobile`、不打 `layout.php`）；版面檔沒有 `mobile` key 不能報錯；元素 meta 加 h-search（H7「板塊搜尋」、無標題列 `.no-head`、最小 6×2）；細節見 3.6 |

### 3.3 頁面與導覽
| 項目 | 內容 |
|---|---|
| `dashboard.php` | 新。沒登入 → home.php |
| `heatmap.php` | 新。`?sector=代碼` 直接聚焦一個板塊（v5：＝h-search 篩選，任何產業都可，2.9.1） |
| 共用頁首 | 新 `api/_page.php` 的 `page_header(string $active)`：品牌、導覽「儀表板｜看盤｜熱力圖｜設定」（固定四項；手機四等分不做，Josh 12-13）、右側深淺切換、管理員才有的「管理」按鈕、登出（A-T20）。「編輯版面」只在看盤頁（PM 裁決 6） |
| 登入後導向 | `login.php` 兩處 `Location: index.php` → `dashboard.php`；`register.php` 已登入時 → `dashboard.php`（新註冊仍去 settings.php?welcome=1）；`home.php`、`_entry.php` 的「進入看盤」→「進入儀表板」（PM 預設，Josh 可改） |
| JS | 新 `dashboard.js`、`heatmap.js`、`treemap.js`、`modules/d-*.js`（v5 不含 d-orders）、`modules/h-*.js`（v5 含 h-search）；重用 `util.js`、`api.js`、`store.js`、`poller.js`、`trading.js`、`layout.js` |
| CSS | 只用 schemes.css／theme.css 現有變數；熱力圖 class `.hm-*` 照 art-spec v2 |

### 3.4 對現有程式的影響
- 看盤頁：只換共用頁首；`app.js` 多寫一行 `stockt.recent`。
- account_summary 只加欄位，`modules/account.js`、`positions.js` 不受影響。
- `is_trading_day()` 改了：國定假日、颱風日不再輪詢、不收單（修正既有問題）；`tests/` 要補休市日案例。
- worker：多四個每日作業（開休市表、偵測臨時休市、快照、收盤補抓）；收盤補抓每天最多 50 次富果（收盤後）。
- v4 追蹤板塊上限 7：設定頁多 2 個選單；已追蹤 5 個以下的人完全不受影響（`per_sector` 仍 10）；加到 6～7 個時原有板塊的代表股從 10 檔變 8／7 檔，worker 最多 600 秒後換清單。`_auth.php` `DEFAULT_SECTORS` 不改（新使用者預設 5 個）；`_engine.php`、`_ticker.php` 不改。
- 測試要加（v4）：`sector_per_sector()` 0～7 個板塊（10、10、10、10、10、10、8、7）；設定 8 個板塊被擋；heatmap `sectors` 帶 8 個回 400；**`top=mobile` 回 400「每板塊檔數不正確」（v5.1 改；手機不做，2.6.1；不寫換算測試）**；7 個板塊時 `?sector=24` 的 `per_sector` 仍是 7。
- v5（h-search）：worker、富果呼叫、資料表都不變（採 (a)）；heatmap.php 多一個篩選分支、多回 `tracked_summary`（只讀）；新 `api/sectors.php` 只讀 `sectors`、`user_sectors`、`app_state`；`settings.php` 加錨點。測試見 3.6。
- 測試要加：今日損益（今天買、今天賣光、今天重設、除權息參考價、缺報價）；heatmap 盤中／盤後／缺資料／延遲／面積下限；實測一輪；session 四種＋三種休市來源；symbols 搜尋與 LIKE 跳脫；equity 區間與 `now` 省略。現有 `_setup.php`、`fake_fugle.js` 可沿用。

### 3.5 元素最小尺寸（PM 裁決 7：兩份規格與互動版面頁共用這一張表；v3 起和 art 7.3 逐格相同；v5 只做桌機）
數字＝art 7.3，含 PM 第 2 輪裁決 T2-A1 h-toolbar 桌機 **6×3**、T2-A2 d-status 桌機 **3×4**。之後若兩份再有不同，以 art 7.3 為準，tech 跟著改。
換算（和 art 7.4、`tools/min-size.js` 同一套）：
- 格子高 = h×34 + (h−1)×8；**內容高 = 格子高 − 邊框 2 −（有標題列再扣 31）− 上下內距**（有標題列 8＋8 = 16；無標題列 3＋3 = 6；h-map 5＋5 = 10；art 0.1）。有標題列：h3 = 69、h4 = 111、h5 = 153、h6 = 195、h7 = 237；無標題列：h1 = 26、h2 = 68、h3 = 110；h-map：h10 = 369、h15 = 579。
- 內容寬：桌機 1280 視窗（12 欄、每欄 96.75）、手機 360（4 欄、每欄 80）；內容寬 = w×欄寬 + (w−1)×8 − 2 − 左右內距（有標題列 20、無標題列 12、h-map 10），小數捨去。桌機 3 欄 284、4 欄 389、6 欄 606（h-map 608）、8 欄 816；手機 3 欄 234、4 欄 322（無標題列 330、h-map 332）。
- v2 的「內容高 = h×34 + (h−1)×8 − 2 − 31」少扣內距（h4 寫 127，實際 111；h1 寫 32，實際 26），v3 更正。

| 編號 | 桌機 w×h | 手機 w×h（不做，Josh 12-13；只留和 art 對照） | 標題列 | 內容區 px 桌機 | 內容區 px 手機（不做） | 需要高 px（桌機／手機） | 依據（一定要看得到的內容） |
|---|---|---|---|---|---|---|---|
| d-summary | 4×7 | 4×7 | 有 | 389×237 | 322×237 | 190／215 | 窄版排法（< 620）：概覽列＋今日損益＋2 欄明細 4 列＋註腳（桌機 1 行、手機 2 行）；說明在 ⓘ，不放可見小字（A2-T4） |
| d-equity | 4×6 | 4×6 | 有 | 389×195 | 322×195 | 184／190 | 區間文字 16＋圖高下限 150（手機：晶片列 46＋圖 110）＋X 軸 14 |
| d-alloc | 3×6 | 4×7 | 有 | 284×195 | 322×237 | 184／230 | 橫條 16＋8＋圖例 6 列 × 24＋註腳 16；手機多晶片列 46 |
| d-positions | 4×5 | 4×5 | 有 | 389×153 | 322×153 | 120／144 | v5.1（R4-T7，和 art 7.4 相同）：表頭＋2 列 × 36（列高 36，未實現固定兩行，art 1-4、T2-A4）＋「共 n 檔」列；手機（不做）2 列 × 40 |
| d-orders | 4×4 | 4×5 | 有 | 389×111 | 322×153 | 84／150 | **v5 第一階段不做**（Josh 版面沒有；本列只為和 art 7.4 一致）。v5.1：表頭＋1 列 × 36（最小 4×4 是窄版，列高 36）＋「還有 n 筆」列；手機（不做）：分頁列 46＋表頭＋1 列＋「還有 n 筆」列 |
| d-watch | 3×4 | 4×5 | 有 | 284×111 | 322×153 | 108／144 | 表頭＋3 列（桌機 28、手機 40） |
| d-sectors | 6×9 | 4×16 | 有 | 598×321 | 322×615 | 300／— | v5（art v4 1-7，Josh 等距展開、最多 7 個板塊）：每板塊一欄、欄寬 ≥ 72，欄頭 40＋`per_sector` 個方塊 × 24（1～5 個板塊 10 個）＝ 300；7 欄一列要寬 7 × 72＋6 × 8 ＝ 552。Josh 8×9（808×321）✓ |
| d-status | 3×4 | 3×4 | 有 | 284×111 | 234×111 | 92／92 | 照 art 1-8：第 1 項不換行（截斷＋title），第 2 項最多 2 行（line-clamp 2，再長截斷＋title），第 3 項 1 行 → 最多 4 行 × 20＋3 × 4 = 92 ≤ 111（T2-A2；最寬組合「模擬行情 · 未開啟行情程式：… 休市日資料未匯入」約 410px，3 欄 284、手機 234 都是 2 行） |
| d-shortcut | 3×3 | 3×4 | 有 | 284×69 | 234×111 | 68／86 | 輸入框 36（手機 40）＋晶片一列 28（手機 40）＋間距 |
| h-toolbar | 6×3 | 4×3 | 無 | 606×110 | 330×110 | 96／86 | 桌機以控制為單位換行，盤後最多 3 列：3 × 28＋2 × 6 = 96（T2-A1：晶片用 API 的完整板塊名、select 寬＝最長選項字寬＋38）；手機：第一列 時段＋面積＋檢視，第二列 板塊晶片與盤後選單單列水平捲動，40＋6＋40 = 86 |
| h-map | 6×11 | 4×15 | 有（內距 5） | 608×411 | 332×579 | — | v5：7 板塊 × 7 檔 √成交值示意值最小 43×36、0 塊 < 28×20（6×10 有 1 塊 27×58）；篩選單一板塊另算（2.4.4a）。Josh 9×17（922×663）最小 49×89 ✓。隨機資料無法保證，風險 14 |
| h-legend | 8×1 | 4×2 | 無 | 816×26 | 330×68 | 20／44 | 桌機一行 15 格 × 44＋8；手機兩行（7 格／6 格＋沒資料、延遲）× 20＋4 |
| h-sectors | 3×9 | 4×7 | 有 | 284×321 | 322×237 | 317／— | v5：7 個板塊各一列＋篩選到未追蹤板塊時置頂 1 列：8 × 36＋分隔 9＋註腳 20 ＝ 317（art 2-4）；內容 < 300 藏成交值。Josh 3×10（284×363）✓ |
| h-detail | 3×6 | 3×6 | 有 | 284×195 | 234×195 | 161／165 | 代號列＋現價＋漲跌＋至少 2 列明細＋按鈕（其餘明細模組內捲動，按鈕固定在底） |
| h-status | 6×2 | 4×3 | 無 | 606×68 | 330×110 | 62／84 | PM 11 的句子都要看得到（含「未開啟行情程式」）：桌機 3 行、手機 4 行（行高 18、行距 4）；v5 篩選不加句（art 2-8） |
| h-search | 6×2 | — | 無 | 606×68 | — | 60／— | v5 新元素（art 2-7）：第 1 列最寬 600（篩選中、最長產業名「電腦及週邊設備業」、未追蹤徽章）；第 2 列一行（提示 ≤ 36 字＋連結）；36＋6＋18 ＝ 60。5 欄（501）放不下。Josh 12×2（1235×68）✓ |

- **v5 註（取代 v4 註）**：v4 註「d-sectors、h-sectors 7 列要 3×8」已由美術定案：d-sectors 改成每板塊一欄（art v4 1-7）→ **6×9**；h-sectors 算進「未追蹤板塊置頂列」→ **3×9**（3×8 的 279 < 317）；h-map 7 板塊 → **6×11**（2.4.4a）；新增 h-search **6×2**。上表 4 列已改成和 art v5 7.3 相同。手機欄只留和 art 對照，不實作、不驗收（Josh 12-13）。
- **v5：Josh 桌機版面（`final-layout.json`，不改）逐格對上表**（`check-layout-tech.js` 第 5 部分）：
  | 頁 | 元素 | Josh | 最小 | |
|---|---|---|---|---|
  | 儀表板 | d-summary | 12×7 | 4×7 | ✓ |
  | 儀表板 | d-equity | 8×7 | 4×6 | ✓ |
  | 儀表板 | d-shortcut | 4×3 | 3×3 | ✓ |
  | 儀表板 | d-status | 4×4 | 3×4 | ✓ |
  | 儀表板 | d-positions | 8×6 | 4×5 | ✓ |
  | 儀表板 | d-alloc | 4×6 | 3×6 | ✓ |
  | 儀表板 | d-sectors | 8×9 | 6×9 | ✓ |
  | 儀表板 | d-watch | 4×9 | 3×4 | ✓ |
  | 熱力圖 | h-search（N1） | 12×2 | 6×2 | ✓ |
  | 熱力圖 | h-toolbar | 6×3 | 6×3 | ✓ |
  | 熱力圖 | h-status | 6×3 | 6×2 | ✓ |
  | 熱力圖 | h-map | 9×17 | 6×11 | ✓ |
  | 熱力圖 | h-detail | 3×8 | 3×6 | ✓ |
  | 熱力圖 | h-sectors | 3×10 | 3×9 | ✓ |
  | 熱力圖 | h-legend | 9×1 | 8×1 | ✓ |
  15 格全部 ✓，**沒有不過的格子要交 PM**；Josh 版面沒有 d-orders（第一階段不做）。
- 表上的數字只是「最小」，不代表不能刪：互動版面頁所有元素都可刪除、加回（A7、PM 裁決 6）。
- v3 比 v2 加大的格（14 格，全部照 art 7.3）：d-equity 桌機／手機高 5→6；d-alloc 手機高 6→7；d-positions 桌機／手機高 4→5；d-orders 手機高 4→5；d-watch 手機高 4→5；d-sectors 手機高 6→7；**d-status 桌機高 3→4**；**h-toolbar 桌機高 1→3**；h-map 手機高 12→15；h-sectors 手機高 6→7；h-status 桌機高 1→2、手機高 2→3。沒有變小的格。
- 撤回 v2 的說法：h-toolbar 桌機 6×1＋「6～11 欄不換行、水平捲動」（把「列表」等控制藏進捲動裡不好找，改成換行、6×3）；h-status 桌機「前三項一行」（PM 11 的句子會被擠掉，改 6×2、3 行）；d-equity、d-positions、d-watch 撤回成較小高度的那次調整（px 實算放不下）。
- **v5：預設版面＝Josh 的 `final-layout.json` 桌機（N1 → h-search），已滿足上表，不用再改。** 以下是 v3 的紀錄：預設版面要跟著改的（美術 7.1、7.2，以美術定的為準）：儀表板桌機 d-status 4×3 → 高 ≥ 4（例：d-status 4×4＋d-shortcut 4×3，右欄總高仍 7、和 d-summary 對齊）；熱力圖桌機 h-toolbar 6×2 → 6×3（h-status 並排時一起改 6×3，或改排法）。
- 自檢：`node tools/check-layout-tech.js` 第 1 部分讀這張表的第 1～3 欄（id、桌機 w×h、手機 w×h）和 art 7.3 逐格比，應 16 列（v5 含 h-search）桌機全「✓ 相同」；第 2 部分預設版面 ≥ 下限（art v5 只有桌機）；第 3 部分 h-toolbar 盤後列數、d-status 第 2 行用 art 7.3 的尺寸重算；**第 5 部分（v5）Josh 版面 ≥ 本表與 art 7.3、h-sectors 317 ≤ 363、h-search 第 1 列與提示句寬度**。`node tools/check-layout.js`（美術）比 7.3 ≥ 本表。

### 3.6 實作交接清單（v5；只含桌機，第一階段 15 個元素）
範圍：儀表板 d-summary、d-equity、d-shortcut、d-status、d-positions、d-alloc、d-sectors、d-watch；熱力圖 h-search、h-toolbar、h-status、h-map、h-detail、h-sectors、h-legend。位置與大小＝`final-layout.json` 的桌機（N1 → h-search），固定、唯讀。**不做**：d-orders（第一階段）、所有手機版面與 RWD（Josh 12-13）、每人自訂版面、優先輪詢篩選板塊、(b) 暫時輪詢。路徑以 repo 為準（`htdocs/stock/…`、`stock_data/…`）。

**新增檔案（頁面、API、設定、測試）**
| 檔案 | 內容 | 規格 |
|---|---|---|
| `htdocs/stock/dashboard.php` | 儀表板頁；沒登入 → home.php；**`<body class="pg-dash">`**（v5.1：art 3.6 的新頁 `.ds.stale`／`.ds.mock` 樣式靠這個 class 限定在新頁，看盤頁不受影響）；載入 `style.css`、`page_header('dashboard')`、`dashboard.js` | 1、3.3、art 0.1、3.6 |
| `htdocs/stock/heatmap.php` | 熱力圖頁；`?sector=代碼` 進頁就篩選；**`<body class="pg-hm">`**（v5.1，同上）；載入 `page_header('heatmap')`、`heatmap.js` | 2、2.9.1、art 3.6 |
| `htdocs/stock/api/_page.php` | `page_header(string $active)` 共用頁首（桌機） | 3.3 |
| `htdocs/stock/api/heatmap.php` | 熱力圖資料（含 v5 `filter`、`mode_reason`、`tracked_summary`；v5.1 `mode_reason = untracked` 時 `notes[]` 回盤中那組、`per_sector` 照追蹤板塊） | 2.6、2.9.3 |
| `htdocs/stock/api/sectors.php` | **v5** 產業搜尋 | 2.9.2 |
| `htdocs/stock/api/status.php` | d-status | 1.8 |
| `htdocs/stock/api/equity.php` | d-equity | 1.2 |
| `htdocs/stock/api/symbols.php` | d-shortcut 代號搜尋 | 1.9 |
| `htdocs/stock/config/default-layout-dashboard.json`、`default-layout-heatmap.json` | 只有 `grid.desktop`＋`desktop`（沒有 `mobile` key）；內容＝`final-layout.json`（N1 → h-search） | 3.5 |
| `tests/heatmap_test.php`、`tests/sectors_test.php`、`tests/status_test.php`、`tests/equity_test.php`、`tests/treemap.test.js`、**`tests/h-search.test.js`（v5.1）** | 3.4 列的案例（`top=mobile` 測 400，不測換算）＋v5／v5.1 案例（下面） | 3.4 |

**前端檔（逐模組；v5.1，R4-T9、art R4-S9）**——每個模組都是 `Modules.register(id, {title, header, mount})`（現有 layout.js 寫法），字串一律 `textContent`。
| 檔案 | 第一階段要做的事 | 規格 |
|---|---|---|
| `htdocs/stock/assets/js/dashboard.js` | 頁面進入點：讀 `config/default-layout-dashboard.json`，用 layout.js 唯讀固定版面掛 8 個模組（沒有 d-orders）；**每個 `.mod` 掛一個 ResizeObserver，依模組內容寬切 `.is-narrow`（< 480px）／`.is-wide`（≥ 480px）**（art 0.1；d-summary 620、d-sectors 自己的門檻在模組內另判斷）；輪詢照 1.10（不打 `orders.php`） | 1.10、art 0.1 |
| `htdocs/stock/assets/js/heatmap.js` | 頁面進入點：讀 `config/default-layout-heatmap.json` 掛 7 個模組；同樣的 ResizeObserver `.is-narrow`／`.is-wide`；一個 `heatmap.php` 回應全頁共用；**篩選狀態 `{code, name, tracked}` 放這裡**（四個入口＋網址 `?sector=`、壞編碼、400 退回全部，2.9.1）；輪詢 `HEATMAP_LIVE_MS`／`HEATMAP_EOD_MS`（篩選未追蹤仍 15000）；頁面層 Esc＝清除篩選 | 2.6.5、2.9.1、2.9.3、art 2-8、5 |
| `htdocs/stock/assets/js/treemap.js` | 兩層 squarified treemap（`size`、`share`、`others`）；篩選時單一板塊佔滿內容區、頂端區頭 20 | 2.4.4、art 4.2 |
| `htdocs/stock/assets/js/modules/d-summary.js` | 概覽列＋今日損益＋明細；ⓘ 句含 `unpriced_count` 那句 | 1.1、2.8、art 1-1 |
| `htdocs/stock/assets/js/modules/d-equity.js` | `equity.php?range=`，區間晶片在標題列 | 1.2、art 1-2 |
| `htdocs/stock/assets/js/modules/d-alloc.js` | 個股／板塊配置橫條＋圖例 | 1.3、art 1-3 |
| `htdocs/stock/assets/js/modules/d-positions.js` | 表格列高 36（未實現固定兩行）；放不下的最後一列換「共 n 檔，到看盤頁看全部 ›」；`.is-narrow` 藏股數、市值 | 1.4、3.5、art 1-4 |
| `htdocs/stock/assets/js/modules/d-watch.js` | `watchlist.php`＋`quote.php?symbols=`，列高 28 | 1.6、art 1-6 |
| `htdocs/stock/assets/js/modules/d-sectors.js` | `heatmap.php?summary=1`；每板塊一欄、等距展開、最多 7 欄，每欄 `per_sector` 個小方塊；欄頭連 `heatmap.php?sector=代碼`；空狀態用 `sector_max` | 1.7、2.8、art 1-7 |
| `htdocs/stock/assets/js/modules/d-status.js` | `status.php`；三行規則（第 2 行最多 2 行） | 1.8、art 1-8 |
| `htdocs/stock/assets/js/modules/d-shortcut.js` | `symbols.php?q=`（`SEARCH_DEBOUNCE_MS` 共用）＋最近看過 | 1.9、art 1-9 |
| `htdocs/stock/assets/js/modules/h-search.js`（**v5**） | 第 1 列：`<label>`＋輸入框＋「確認」（空白 disabled）＋篩選中晶片（代碼、名稱、追蹤中／未追蹤徽章）＋「清除」；`api/sectors.php?q=`（防抖 200 ms、`AbortController`＋序號丟舊回應、組字中不發、前端快取 10 分鐘、`visibilitychange` 清快取）；**下拉 `position:fixed` 掛 body**、`role="listbox"`／`option`、combobox 鍵盤（↓↑ 循環、Enter 規則、Esc 三段、Tab、mousedown `preventDefault`）；未追蹤列畫面不加字、只放 aria-label（2.8 組法）；「沒有上市資料」在產業名後面；`more` 列不能選；錯誤列（400 照 `error`、不能選；**其他錯誤是一列可選的 option「⚠ 讀取失敗，按 Enter 重試」，裡面不放按鈕**，↓ 選到按 Enter、點它或沒選列時按確認＝重打一次，v5.2）；第 2 列依狀態換句（含太長「搜尋字太長（最多 20 字），篩選沒有改變」，v5.2）、`title`＝提示句＋「。」＋說明；`aria-live="polite"` 宣讀套用／清除／重試成功「已重新讀取產業清單」（v5.2） | 2.8、2.9、art 2-7 |
| `htdocs/stock/assets/js/modules/h-toolbar.js` | 時段分段（跟 `mode`；`mode_reason = untracked` 仍停「盤中」、盤後專用控制〔每板塊、日期、「全部上市產業」〕不出現）；晶片 `aria-pressed` 跟篩選（未追蹤時全部不按下；「全部」＝清除）；面積 select；盤後「每板塊：前 9 檔｜前 30 檔｜全部」（`top=9／30／0`）、日期 select（`dates`）、「全部上市產業」；檢視 方塊｜列表；桌機 flex-wrap 換行不捲動 | 2.7、2.9.3、2.9.5、art 2-1 |
| `htdocs/stock/assets/js/modules/h-map.js` | 方塊 `<a>`（level／state class、延遲紋、時鐘）、區頭（再點＝清除，`aria-pressed`）、點方塊 2.6.6、roving tabindex；篩選只排一個板塊；`sector_no_eod` 空狀態 | 2.6.6、2.9.5、art 2-2、4、5 |
| `htdocs/stock/assets/js/modules/h-legend.js` | 13 格色票＋沒資料、延遲示意；色票 title 家數只算篩選的板塊；面積句照 `notes[]` 的 `size_*` | 2.7、2.8、art 2-3 |
| `htdocs/stock/assets/js/modules/h-sectors.js` | 不篩選用 `sectors[]`；**篩選中用 `tracked_summary[]` 列全部追蹤板塊**＋選中列（`aria-current`、左 2px）；**篩選未追蹤板塊時置頂列**（資料 `sectors[0]`；名次「—」、「未追蹤」徽章、下面 1px 分隔線）；再點選中列＝清除；內容寬 < 300 藏成交值 | 2.7、2.9.3、art 2-4 |
| `htdocs/stock/assets/js/modules/h-detail.js` | 選取方塊的 tile 資料（不打 `quote.php`）；篩選後選取不在板塊內就取消，顯示「目前只看 {name}；點一個方塊看個股資訊」；☆／★ 用 `watchlist.php` GET | 2.6.6、2.7、art 2-5 |
| `htdocs/stock/assets/js/modules/h-status.js` | `notes[]`＋`status` 物件 → 2.8 句子，3 行；篩選不加句；**`mode_reason = untracked` 照盤中畫**（PM r4-1）；ⓘ 的 `per_sector_reduced` 條件照 2.8（含 `mode_reason = untracked`，v5.2）；ⓘ 浮層 | 2.7、2.8、2.9.3、art 2-6 |

**修改檔案**
| 檔案 | 改什麼 |
|---|---|
| `htdocs/stock/api/_market.php` | 常數 `SECTOR_MAX`、`SECTOR_PER_MAX`、`SECTOR_TOTAL_CAP`、**`SECTOR_SEARCH_MAX_LEN`、`SECTOR_SEARCH_LIMIT`**；`sector_per_sector()`；`sector_representatives()`（`LIMIT 5` → `SECTOR_MAX`、預設檔數）；`is_trading_day()`、`market_holidays()`、`market_session()`；`heatmap_live()`、`heatmap_eod()`、`sector_stats()`、`heatmap_sizes()`、`sector_round()`；**v5** `sector_search()`、`sector_counts()`、heatmap 的篩選（`filter`、`mode_reason`、`tracked_summary`） |
| `htdocs/stock/api/_engine.php` | `pollSectors()` 實測一輪；`daily_twse_holidays()`、`daily_equity_snapshots()`、`detect_closed_today()`；收盤補抓（`tickRest()`）。**v5 不改**（篩選不影響輪詢） |
| `htdocs/stock/api/_trade.php` | `account_summary()` 加欄位、positions 每列加 `industry_code`／`industry_name`／`updated_at`；`reset_account()` 刪 `equity_snapshots` |
| `htdocs/stock/api/_bootstrap.php` | `migrate_schema()`：`equity_snapshots` 表、`daily_value.ex_mark` 欄 |
| `stock_data/schema.sql` | 同上兩項 |
| `stock_data/worker.php` | 每日作業（99～101 行那一段）加呼叫 `daily_twse_holidays()`、`detect_closed_today()`、`daily_equity_snapshots()` |
| `htdocs/stock/settings.php` | 追蹤上限 5 → `SECTOR_MAX`（驗證、訊息、7 個選單、說明、檔頭註解）；**v5** 追蹤板塊表單加 `id="sectors"`（h-search「加入追蹤 ›」的錨點） |
| `htdocs/stock/admin.php` | 「今天休市」按鈕 |
| `htdocs/stock/login.php`、`register.php`、`home.php`、`api/_entry.php`、`index.php` | 登入後導向 dashboard.php、「進入儀表板」、看盤頁換共用頁首 |
| `htdocs/stock/assets/js/app.js` | 寫 `stockt.recent` |
| `htdocs/stock/assets/js/layout.js` | 新頁用**唯讀固定版面**（不拖拉、不編輯）；最小尺寸只用桌機（`{w,h}`，數字照 3.5 桌機欄）。v5.1（art R4-S10）：新頁的裝置**固定 `desktop`**——不照現有 `deviceNow()`（視窗 < 768 切 `mobile`）換版面、不打 `layout.php`，視窗變寬變窄只重排（`layoutAll()`）；版面設定檔讀 `grid.desktop`＋`desktop`，**沒有 `mobile` key 不能報錯**；元素 meta 加 h-search：編號 H7、名稱「板塊搜尋」、無標題列（`header: false` → `.mod.no-head`）、最小 6×2。看盤頁現有行為不動 |
| `htdocs/stock/assets/css/style.css` | v5.1（R4-T9）：**art 3.6 的 CSS 原樣貼入**（含 `@supports not (color-mix…)` 後備、`.hm-*` 方塊／延遲紋／焦點環、區頭、`.hs-*`、`.al-cash`，以及 `.pg-dash`／`.pg-hm` 範圍的 `.ds.stale`／`.ds.mock`：--panel 底＋1px currentColor 內框）；另加 `.topnav`、`.kpi`、`.dsx`／`.dsl`／`.dsk`、**`.sx-*`（h-search，art 2-7）**、新頁內容內距（有標題列 8px 10px、無標題列 3px 6px、h-map 5px，art 0.1）、`.is-narrow`／`.is-wide` 的窄版排法；只用現有變數。規格：art 0.1、3.6、2-7 |
| 不改 | `api/_auth.php`（`DEFAULT_SECTORS` 仍 5 個）、`api/_ticker.php`、`api/orders.php`（d-orders 不做）、看盤頁模組 |

**新常數**
| 名稱 | 值 | 在哪 | 說明 |
|---|---|---|---|
| `SECTOR_MAX` | 7 | `_market.php` | v4 |
| `SECTOR_PER_MAX` | 10 | `_market.php` | v4 |
| `SECTOR_TOTAL_CAP` | 50 | `_market.php` | v4 |
| `SECTOR_SEARCH_MAX_LEN` | 20 | `_market.php` | **v5**，搜尋字上限（正規化後 `mb_strlen`） |
| `SECTOR_SEARCH_LIMIT` | 12 | `_market.php` | **v5**，非空搜尋最多回幾筆 |
| `EOD_TOP_DEFAULT`、`EOD_TOP_ALL_DEFAULT` | 30、10 | `_market.php` | 盤後每板塊前幾檔（追蹤板塊／`sectors=all`），2.6.1 |
| `SEARCH_DEBOUNCE_MS` | 200 | `h-search.js`（d-shortcut 共用） | **v5** |
| `SEARCH_CACHE_MS` | 600000 | `h-search.js` | **v5**，前端快取 10 分鐘 |
| `HEATMAP_LIVE_MS`、`HEATMAP_EOD_MS` | 15000、600000 | `heatmap.js` | 2.6.5；篩選未追蹤時仍用 15000（2.9.3） |

**資料表**
| 項目 | 新／改 | 階段 |
|---|---|---|
| `equity_snapshots` | 新表 | 第一階段 |
| `daily_value.ex_mark` | 加欄位 | 第一階段 |
| `app_state` key：`twse_holidays`、`twse_holidays_at`、`closed_today`、`sector_round:{uid}`、`equity_snap`、**`sector_counts`（v5）** | 新 key，不改表 | 第一階段 |
| v5 本身 | **沒有新表、沒有改欄位**（`sectors`、`user_sectors`、`symbols`、`daily_value` 照舊；採 (a) 所以 `worker_requests` 也不改） | — |
| `quote_cache.trade_value`、`listed_companies`、`daily_value.market`、`page_layouts` | 3.1 | 可延後／第二階段 |

**v5 要加的測試**：`sectors.php` 沒登入 401、POST 405、`q[]` 400、21 字 400、全形「２４」＝24、「24 半導體業」＝24、「電」的 9 筆順序（2.9.2 範例）、「業」12 筆＋`more` 9、空字串 35 筆；`heatmap.php?sectors=22`（未追蹤）盤中回 `mode = eod`、`mode_reason = untracked`、`tracked_summary` 7 筆是 live；`sectors=24`（追蹤中）盤中 `per_sector` 7、`tracked_summary` 有回；`sectors=99` 400；`sectors=24,22` 盤中 400、盤後 200；`sectors=2' OR 1=1` 400（正規式先擋）；`eod_count = 0` 的產業回空 `tiles`。
**v5.1 加的測試**：`heatmap.php?top=mobile` 回 400「每板塊檔數不正確」（手機不做，不測換算）；`sectors=22`（未追蹤）盤中的 `notes` ＝含 `untracked_live`、`reps_only`、`size_prev_value`，**不含 `eod_twse`、`size_day_value`**，`per_sector` ＝ 7（追蹤 7 個時）；追蹤滿 7 個時 `notes` 是 `untracked_live_full`、13:30 後未匯入是 `untracked_closed`；盤後總檔數 ≤ `top` 的產業（測試資料放 4 檔，例 34 電子商務）`others` 為 null、`count` ＝檔數；`sectors.php` 400 的 `error` 兩種字串原文。前端 `tests/h-search.test.js`（純函式）：第 2 列句子選擇（7 種狀態，含 `others = null` 用「全部 {n} 檔」）、`title` 組法（四種說明前半）、下拉 `aria-label` 組法（追蹤中／未追蹤×盤中×沒有上市資料×篩選中）、`?sector=` 壞編碼與 `/^\d{2}$/` 判斷。
**v5.2 加的測試**（R5-T2、R5-T3）：`tests/h-search.test.js` 第 2 列句子選擇加「太長」一種（共 8 種；`others = null` 那句含後半句）；其他錯誤時下拉只有 1 列 `role="option"`、有 id、裡面沒有 `<button>`、文字「⚠ 讀取失敗，按 Enter 重試」、↓ 選得到（400 錯誤列 ↓ 跳過）；重試成功 `aria-live` 是「已重新讀取產業清單」。h-status 純函式：`mode_reason = untracked`、`universe = all`、`per_sector` 7 → ⓘ 有 `per_sector_reduced`；`universe = reps`、`per_sector` 10 → 沒有。

**已知限制（交接時一併告知；v5.1）**
1. **√成交值面積偶有窄方塊**（風險 14，PM r4-6）：預設面積維持 √成交值，保留「等面積」切換；某些交易日 Josh 9×17 會有 1～3 塊寬 < 28px，照 art 4.3 不放代號，仍可點、可用鍵盤、h-detail 看得到。不改尺寸、不改版面，不算缺陷。
2. **盤中篩選未追蹤板塊只有前一交易日收盤**（2.9.4 採 (a)，風險 15）：要盤中更新只能到設定頁加入追蹤（最多 7 個）。
3. **只有上市**：上櫃資料來源未確認（2.2.3）；幾乎全是上櫃的產業篩選後是 `sector_no_eod` 空狀態。

---

## 4. 風險與待實測

### 風險
1. **板塊被擠掉**：掛單與往前載入歷史沒有上限，極端時板塊額度為 0、全部延遲。可選：`tickRest()` 給板塊保底 15 次/分。
2. **儀表板拖慢熱力圖**（A-T10）：持倉＋自選 ≥ 20 檔時，只開儀表板一輪也要約 86 秒（7 個板塊 × 7 檔約 84 秒）；畫面用實測值顯示，不會誤導。
3. **收盤價**：沒做收盤補抓時 13:30–14:30 是收盤前最後一輪；畫面已有文字（2.8）。
4. **休市日**：官方表每年底換成下一年，要 worker 在當年還有效時存下來；**2026 年 12 月剩下的休市日目前只能手動寫 config**（未確認 12/25 是否休市）。臨時休市要 09:10 後才偵測得到；模擬行情偵測不到。
5. **網頁順便跑模式**：沒有 STOCK_DAY_ALL、沒有 WebSocket、背景不更新、快照只在有開網頁的日子。報告展示時一定要開 worker。
6. **產業分類依賴富果金鑰**：沒人填金鑰時 `industry_code` 幾乎都是 `00`，代表股退回照代號；`daily_tickers()` 把上櫃標成 TSE。第二階段 `listed_companies` 解決。
7. **代表股只有上市**：上櫃多的板塊代表性打折，畫面已寫。
8. **模擬不發股利**：長期走勢偏低（既有限制）。
9. **總損益與已實現＋未實現對不上**：用 `exit_cost_est`、`unpriced_cost` 說明（1.1）。
10. **盤後全部產業**：每產業前 10 檔約 380 個方塊，DOM 絕對定位可；若卡頓改 canvas。
11. **一輪突然變慢的第一輪**可能短暫標延遲（2.1.3），下一輪消失。
12. **追蹤 6～7 個板塊（v4）**：每板塊代表股減為 8／7 檔，代表性與等權平均的穩定度略降（2.3）；前 7 名占前 10 名成交值多少**未確認**（本機沒有 `daily_value` 資料），裝好跑幾天後可用 `daily_value` 查一次再決定要不要把 `SECTOR_TOTAL_CAP` 調高。
13. **盤後桌機 7 個板塊（v4）**：預設 `top=30` → 最多 7 × 31 = 217 塊（5 個板塊 155 塊）；和 `sectors=all`（約 380 塊）一樣屬方塊變小的情況，API 預設不改，h-map 預設尺寸交美術看。
14. **√成交值面積在某些交易日會有窄方塊（v5；v5.1 依 PM r4-6 定案，列為已知限制）**：Josh 9×17 下 7 板塊 × 7 檔用示意值每塊 ≥ 28×20，但用 2000 組隨機成交值（固定種子）跑，板塊內懸殊程度中等（第 1 名約第 7 名 49 倍）時約 19% 的組有 1～3 塊寬 < 28（占全部方塊 0.44%）；任何格子數都保證不了（12×20 整頁寬仍 5%）。**PM 裁決（r4-6）：維持 √成交值為預設面積，保留 h-toolbar「等面積」切換（Josh 9×17 保證 ≥ 116×96）；窄方塊照 art 4.3 不放代號，仍有顏色、可點、可用鍵盤選、h-detail 看得到；列入交接的已知限制，不再改最小尺寸、不改 Josh 版面。**（3.6 已知限制）
15. **盤中篩選未追蹤板塊看到的是前一交易日（v5）**：使用者可能以為是即時；靠 h-search 第 2 列提示（＋`title` 全文）＋h-sectors 置頂列的「未追蹤」徽章＋方塊沒有延遲紋說明（v5.1：h-status 照盤中畫、不放盤後句，PM r4-1）。要即時只能加入追蹤（最多 7 個）。

### 待實測
1. 富果 `total.tradeValue` 單位（推算是元）。
2. 富果 REST 來回時間、60 次/分 是滑動視窗還是整分鐘、日內與歷史是否分開計算。
3. STOCK_DAY_ALL 每天幾點更新到當天。
4. 櫃買中心 OpenAPI 上櫃收盤行情路徑與欄位（讀取失敗，**未確認**）。
5. `t187ap03_L.csv`／`_O.csv` 編碼與格式；上櫃產業代碼是否與 01–38 一致。
6. `MI_INDEX` 是否含各類股指數。
7. 除權息日 STOCK_DAY_ALL 漲跌價差的基準。
8. 證交所開休市表：年底換年的確切日期；歷年查詢（`queryYear`）是否可用（**未確認**，我試的回傳仍是 116 年）；`Name` 含「交易日」才是交易日這條規則，要拿一整年的表逐列核對。
9. 颱風臨時休市當天，富果 `/intraday/quote` 回傳的 `date` 是否確實是前一交易日（偵測規則依賴它）。
10. （v5）用實際 `daily_value` 跑 `treemap-sim-tech.js`（把示意值換成追蹤板塊前 7 檔的實際成交值），看 Josh 9×17 一個月裡有幾天出現 < 28×20 的方塊（風險 14；PM r4-6 已定案，這項只是追蹤已知限制的實際頻率，不會改預設）。

---

## 5. 需要美術總監配合的地方
1. 色階 P 值與對比：art-spec 第 3 節（技術端已照 5 級＋漲跌停寫判斷與 `level`）；舊瀏覽器後備的 `::before` 疊色寫法請一起放進 3.6 CSS。
2. 延遲的斜線紋＋時鐘圖示樣式與對比（PM 裁決 2）；斜線紋用 `::after`。無資料方塊的 1px --text-3 內框照 art 3.3。
3. 最小尺寸：v3 的 3.5 已和 art 7.3 逐格相同（含本輪的 h-toolbar 桌機 6×3、d-status 桌機 3×4）。d-summary 4×7 已由美術確認放得下（r2-art-on-tech 二-4：內容 237，桌機需要 190、手機 215），**不用 h8**；前提是 d-summary 說明放 ⓘ、不放可見小字（A2-T4，已照 art 1-1 改）。預設版面請照 3.5 結尾那兩處調整，改完跑 `check-layout-tech.js` 與 `check-layout.js`。
4. 2.8 的固定文字請原樣用（日期、檔數由 API 帶）；`no_data_reason` 的畫面文字照 2.4.1 對照表（art v3 3.3 已有 5 個值；`no_session` 因 art 2-1 讓「盤中」分段在 pre／holiday disabled，畫面正常不會遇到，要不要列進 3.3 由美術決定，文字若列就用「今日未開盤」）。
5. 點方塊照 2.6.6（PM 裁決 5）。
6. d-shortcut 下拉建議最多 6 筆、最近看過顯示 6 筆。
7. **不做（Josh 12-13）**，只留紀錄：手機版面盤後預設 `top=9`（2.6.1；v4 起前端送 `top=mobile`＝`per_sector − 1`，5 個板塊以下仍是 9）；h-toolbar「每板塊」選單的選項由美術定（要含裝置預設值），前端把選的值送 `top`；h-status「每板塊依成交值前 {top} 檔」用回應的 `top`。**v5.1（桌機，有效）**：選項定案＝art 2-1「前 9 檔｜前 30 檔｜全部」（`top=9／30／0`，桌機預設 30；PM r4-3），2.9.5 已跟著改。
8. **v4（Josh 12-13：追蹤板塊上限 7）要美術一起改的**（v5：美術 v4／v5 已全部處理；手機部分不做）：
   - d-sectors、h-sectors 最小尺寸與預設版面：7 個板塊要桌機 3×8、手機 4×9（或壓低列高），3.5 表下 v4 註；定案後 art 7.3 與本文 3.5 一起改。
   - art 0.4「只含追蹤板塊的上市代表股（每板塊 10 檔…）」改成 2.8 的 `{sector_count}`、`{per_sector}` 版本，並加 `per_sector_reduced` 一句；art 1-7「10 個 16×16 小方塊」→ `per_sector` 個（7 個時寬 124px，3 欄也不用縮成 12×12，要不要保留 < 300 縮小規則由美術定）、「5 個停點」→ 最多 7 個、空狀態「到設定頁選最多 5 個」→ `{sector_max}`。
   - h-map 7 個板塊的最小尺寸重跑（2.4.4 v4 模擬：桌機 6×10 有 1 塊寬 27、手機 4×15 有 3 塊 < 40×40）。
   - h-toolbar「每板塊」選單的手機預設值改成 `per_sector − 1`（選單選項由美術定，要含這個值）。

9. **v5（PM r3：h-search、只做桌機）要美術對齊的**：
   - **提示句**（2.9.4、2.8）：已對齊（art v5.1 0.4、2-4、2-7）——h-search 第 2 列用 `untracked_live`／`untracked_live_full`／`untracked_closed` 三句（最寬約 31 字 ≤ 36），art 與互動版面頁已經是這三句。`title` ＝提示句＋「。」＋說明（v5.1，說明四選一，2.8）。
   - **連結字**：滿 7 個板塊時「加入追蹤 ›」改「改追蹤板塊 ›」（加不進去了，要先換掉一個）；連結目標 `settings.php#sectors`（技術會加錨點）。
   - **狀態**：盤中篩選未追蹤時回應 `mode = eod`、`mode_reason = untracked`：h-toolbar 時段分段**仍停在「盤中」**、盤後專用控制（每板塊、日期、「全部上市產業」）不出現；h-status 照盤中畫（v5.1，PM r4-1；art 2-6、2-8 不加句）；h-map 照 eod 畫（沒有延遲紋）；h-sectors 置頂列用前一交易日數字。已對齊（art v5.1 0.4、2-4、2-7）。
   - **新句**：下拉 `eod_count = 0` 產業名後面「沒有上市資料」、`more` 列「還有 {more} 個產業，請多打幾個字」、h-map 空狀態 `sector_no_eod`、`?sector=` 錯誤「找不到這個產業代碼」——樣式由美術定，字串照 2.8。未追蹤列畫面不加字、只放 aria-label（v5.1，PM r4-2）。
   - **尺寸**：3.5 已和 art v5 7.3 逐格相同（d-sectors 6×9、h-map 6×11、h-sectors 3×9、h-search 6×2）。art `check-layout.js` 讀 tech 3.5 的正規式要讓手機欄接受「—」（h-search 那列），否則會一直註記「tech 3.5 待補」。
   - **風險 14**：Josh 9×17 在某些交易日仍可能有 1～3 塊窄方塊；art 4.3 字的門檻 40×24 本來就會讓它們不放字，不用另外設計，只是請知道。PM r4-6 已定案（維持 √成交值＋等面積切換，已知限制）。

---
資料來源（讀取時間：2026-12-13 台北 10:35–11:05；有標「存檔」的是讀取工具回傳的頁面存檔時間）：
- 富果方案：https://developer.fugle.tw/pricing
- 富果日內報價文件：https://developer.fugle.tw/docs/data/http-api/intraday/quote/
- 證交所 OpenAPI swagger：https://openapi.twse.com.tw/v1/swagger.json （存檔 2026-12-12 12:34 UTC）
- 證交所開休市日期 OpenAPI：https://openapi.twse.com.tw/v1/holidaySchedule/holidaySchedule （存檔 2026-12-12 04:47 UTC，內容為民國 116 年）
- 證交所開休市日期頁：https://www.twse.com.tw/zh/holidaySchedule/holidaySchedule （2026-12-13 11:00 前後讀取，表格要 JS 載入，讀不到日期）；https://wwwc.twse.com.tw/holidaySchedule/holidaySchedule?response=html&queryYear=109 （回傳 116 年的表）
- 證交所新聞稿（115 年 10 月 23 日颱風休市）：https://www.twse.com.tw/staticFiles/news/news/tsecnews/8a8216d6a0fa351b01a1638507940202.pdf
- 上市公司基本資料：https://data.gov.tw/dataset/18419 （存檔 2026-12-12 19:13 UTC）、https://mopsfin.twse.com.tw/opendata/t187ap03_L.csv （存檔 2026-12-11 02:00 UTC）
- 上櫃公司基本資料：https://data.gov.tw/dataset/25036 （存檔 2026-12-12 08:57 UTC）、https://mopsfin.twse.com.tw/opendata/t187ap03_O.csv （存檔 2026-12-12 14:31 UTC）
- 上櫃股票行情：https://data.gov.tw/dataset/11370 ；上櫃股票收盤行情：https://data.gov.tw/dataset/11371
- 櫃買中心 OpenAPI：https://www.tpex.org.tw/openapi/ （**讀取失敗，內容未確認**）
