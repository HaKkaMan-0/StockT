/*
 * 定時讀伺服器快取。頁籤隱藏時暫停，回來時立刻補一次。
 *   const stop = Poller.every('focus', 3000, fn)     // fn 可以是 async；上一次還沒做完就跳過
 *   Poller.now('focus')                              // 立刻跑一次
 */
(function () {
  'use strict';
  const tasks = new Map();

  function schedule(t) {
    clearTimeout(t.timer);
    t.timer = setTimeout(() => run(t), typeof t.ms === 'function' ? t.ms() : t.ms);
  }

  async function run(t) {
    if (!tasks.has(t.name) || tasks.get(t.name) !== t) return;
    if (document.hidden) { t.missed = true; return; }
    if (!t.busy) {
      t.busy = true;
      try { await t.fn(); } catch (e) { console.warn(`[${t.name}]`, e.message); }
      t.busy = false;
    }
    if (tasks.get(t.name) === t) schedule(t);
  }

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) return;
    tasks.forEach((t) => { if (t.missed) { t.missed = false; run(t); } });
  });

  window.Poller = {
    /** ms 可以是數字或回傳數字的函式（例如盤中 60 秒、休市 10 分鐘） */
    every(name, ms, fn, { immediate = true } = {}) {
      this.stop(name);
      const t = { name, ms, fn, timer: null, busy: false, missed: false };
      tasks.set(name, t);
      if (immediate) run(t); else schedule(t);
      return () => this.stop(name);
    },
    stop(name) {
      const t = tasks.get(name);
      if (t) { clearTimeout(t.timer); tasks.delete(name); }
    },
    now(name) {
      const t = tasks.get(name);
      if (t) { clearTimeout(t.timer); run(t); }
    },
  };
})();
