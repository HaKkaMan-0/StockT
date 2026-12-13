/*
 * 儀表板、熱力圖共用：深淺切換、頁首狀態與「行情程式停止」橫幅（看盤頁由 app.js 自己處理）。
 * 各頁把 status.php／heatmap.php 的狀態放進 Store('status')。
 */
(function () {
  'use strict';
  const { el } = U;
  const themeBtn = document.getElementById('theme-toggle');
  const root = document.documentElement;
  const theme = () => (root.getAttribute('data-theme') === 'light' ? 'light' : 'dark');
  const label = () => { themeBtn.textContent = theme() === 'light' ? '深色' : '淺色'; };
  label();
  Store.set('theme', theme());
  themeBtn.addEventListener('click', () => {
    const next = theme() === 'light' ? 'dark' : 'light';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('stockt.theme', next); } catch (e) { /* 只在這次有效 */ }
    Store.set('theme', next);
    label();
  });

  const box = document.getElementById('status');
  const feed = document.getElementById('status-banner');
  Store.on('status', (s) => {
    if (!s) return;
    const items = [];
    if (s.market_open) items.push(el('span', { class: 'ds live' }, '盤中'));
    if (s.key_error) items.push(el('a', { class: 'badge warn', href: 'settings.php' }, s.key_error));
    box.replaceChildren(...items);
    const down = s.worker_alive === false;
    if (down !== Store.get('feedDown')) Store.set('feedDown', down);
    feed.className = down ? 'feed-down' : '';
    feed.replaceChildren(...(down ? [el('b', {}, '行情程式停止'), el('span', {}, '報價不會更新。')] : []));
  });
})();
