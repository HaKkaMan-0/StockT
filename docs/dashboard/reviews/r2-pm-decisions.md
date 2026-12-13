# PM 第 2 輪裁決（2026-12-13）— 第 2 次退回，也是最後一次

美術（r2-tech-on-art.md 錯誤 3 條）：
- T2-A1 h-toolbar：桌機最小尺寸改 6×3，不用水平捲動藏控制項；預設版面跟著改。
- T2-A2 d-status：桌機最小尺寸改 3×4；第 2 行文字過長時截斷＋title 顯示全文；0.3 註明收盤時只顯示「收盤」。
- T2-A3 h-map 手機盤後：預設 top=9（前 9 檔＋其他）。
- 附帶：7.3 的「12 格」改正；採用 r2 建議中不需要大改的（d-sectors 不要 <a> 包 <a>、no_data_reason 文字對照與技術一致、沒有實測值時不寫「（2 輪）」、最新報價不是今天要加日期）。

技術（r2-art-on-tech.md 錯誤 4 條）：
- A2-T1 最小尺寸表改成和 art 7.3 完全一致（含本輪美術新改的 h-toolbar 桌機 6×3、d-status 桌機 3×4），算式扣內距 16px，第 5 節說明一起改。
- A2-T2 一輪秒數表依 ⌈⌉ 重算（89、137…），0 節同步。
- A2-T3 heatmap.php 的 status 加 holiday_name、next_trading_day。
- A2-T4 d-summary 說明文字改用 art 1-1 的 ⓘ 原文。
- 附帶：summary 加 per_sector 並寫明 t[] 排序；no_data_reason 每個值的畫面文字對照表（與美術一致）；手機盤後預設 top=9。

改完後兩邊以 tools/ 腳本自檢；若仍有錯誤不再退回，由 PM 列給 Josh 決定。
