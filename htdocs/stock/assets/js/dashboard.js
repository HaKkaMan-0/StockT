/*
 * 儀表板（dashboard.php）進入點：唯讀固定版面（config/default-layout-dashboard.json＝Josh 的桌機版面），
 * 掛 8 個模組（d-orders 第一階段不做）。輪詢照 tech-spec 1.10：帳戶 5／30 秒（Trading）、狀態 15 秒、
 * 板塊 30 秒／10 分、資產走勢 10 分、自選股照看盤頁的頻率。全部只讀伺服器快取。
 */
(function () {
  'use strict';
  Layout.initStatic(document.getElementById('grid'), 'config/default-layout-dashboard.json').catch((e) => {
    document.getElementById('grid').textContent = '版面載入失敗：' + e.message;
  });
})();
