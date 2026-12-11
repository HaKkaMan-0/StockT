/*
 * 看盤主頁啟動：目前股票與刻度、看盤那檔每 3 秒讀快取、頂端狀態列、版面引擎。
 */
(function () {
  'use strict';
  const { el } = U;
  const saved = localStorage.getItem('stockt.symbol');
  Store.set('symbol', saved && U.validSymbol(saved) ? saved : '2330');
  const tf = localStorage.getItem('stockt.tf');
  Store.set('tf', KChart.TIMEFRAMES.includes(tf) ? tf : 'D');

  Store.on('symbol', (s) => {
    localStorage.setItem('stockt.symbol', s);
    Store.set('quote', null);
    Store.set('symbolName', null);
    Store.set('orderPrice', null);
    Poller.now('focus');
  });
  Store.on('tf', (t) => localStorage.setItem('stockt.tf', t));

  // 看盤那檔：每 3 秒讀伺服器快取（worker 用 WebSocket 推送更新快取）
  Poller.every('focus', 3000, async () => {
    const sym = Store.get('symbol');
    const d = await API.get(`quote.php?symbol=${encodeURIComponent(sym)}&focus=1`);
    if (sym !== Store.get('symbol')) return;
    Store.set('status', d.status);
    if (d.name) Store.set('symbolName', d.name);
    Store.set('quote', d.quote);
  });

  // 頂端狀態列
  const statusBox = document.getElementById('status');
  Store.on('status', (s) => {
    const items = [el('span', { class: 'badge' + (s.market_open ? ' live' : '') }, s.market_open ? '盤中' : s.order_window ? '盤前收單' : '休市')];
    if (!s.worker_alive) items.push(el('span', { class: 'badge warn', title: '請在命令列執行 php stock_data/worker.php' }, 'worker 沒在跑，資料不會更新'));
    if (s.key_error) items.push(el('a', { class: 'badge warn', href: 'settings.php' }, s.key_error));
    if (s.source === 'mock') items.push(el('a', { class: 'badge', href: 'settings.php', title: '到設定填富果金鑰改用真實行情' }, '模擬行情'));
    statusBox.replaceChildren(...items);
  });

  Layout.init(document.getElementById('grid')).catch((e) => {
    document.getElementById('grid').textContent = '版面載入失敗：' + e.message;
  });
})();
