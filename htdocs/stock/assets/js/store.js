/*
 * 共用狀態（簡單的發布／訂閱）。主要的鍵：
 *   symbol      目前股票（點自選股會換；商品資訊列、K 線第一格、指標、五檔、下單區一起換）
 *   tf          K 線第一格的刻度（刻度切換模組控制）
 *   quote       目前股票的報價（每 3 秒）
 *   status      {market_open, order_window, worker_alive, source, key_error}
 *   orderPrice  點五檔帶入下單價格
 *   mainChart   K 線第一格（給指標副圖同步用）
 *   account / positions / orders   第 5 步
 */
(function () {
  'use strict';
  const state = {};
  const subs = {};

  window.Store = {
    get: (k) => state[k],
    set(k, v) {
      state[k] = v;
      (subs[k] || []).slice().forEach((fn) => {
        try { fn(v); } catch (e) { console.error(e); }
      });
    },
    /** 訂閱；回傳取消訂閱的函式 */
    on(k, fn) {
      (subs[k] = subs[k] || []).push(fn);
      return () => { subs[k] = subs[k].filter((f) => f !== fn); };
    },
    emit(k) { this.set(k, state[k]); },
  };
})();
