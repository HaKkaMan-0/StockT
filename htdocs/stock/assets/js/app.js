/*
 * 看盤主頁啟動：目前股票與刻度、看盤那檔每 3 秒讀快取、頂端狀態列、版面引擎。
 */
(function () {
  'use strict';
  const { el } = U;
  // 首頁跑馬燈點一檔會帶 ?symbol=，用完從網址拿掉（重新整理不會一直切回去）
  const fromUrl = (new URLSearchParams(location.search).get('symbol') || '').toUpperCase();
  if (fromUrl) history.replaceState(null, '', location.pathname);
  const saved = U.validSymbol(fromUrl) ? fromUrl : localStorage.getItem('stockt.symbol');
  Store.set('symbol', saved && U.validSymbol(saved) ? saved : '2330');
  if (U.validSymbol(fromUrl)) localStorage.setItem('stockt.symbol', fromUrl);
  const tf = localStorage.getItem('stockt.tf');
  Store.set('tf', KChart.TIMEFRAMES.includes(tf) ? tf : 'D');

  const remember = (s) => { try { const r = JSON.parse(localStorage.getItem('stockt.recent') || '[]').filter((x) => x !== s); localStorage.setItem('stockt.recent', JSON.stringify([s, ...r].slice(0, 8))); } catch (e) { /* 忽略 */ } };
  remember(Store.get('symbol'));
  Store.on('symbol', (s) => {
    localStorage.setItem('stockt.symbol', s);
    remember(s); // 儀表板 d-shortcut「最近看過」（存 8 筆、顯示 6 筆）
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

  // 頂端狀態列（美術規範：正常時不顯示「即時」；盤中用 .ds.live）
  const statusBox = document.getElementById('status');
  const feed = document.getElementById('status-banner');
  Store.on('status', (s) => {
    const items = [s.market_open ? el('span', { class: 'ds live' }, '盤中') : el('span', { class: 'muted tiny' }, s.order_window ? '盤前收單' : '休市')];
    if (s.key_error) items.push(el('a', { class: 'badge warn', href: 'settings.php' }, s.key_error));
    statusBox.replaceChildren(...items);
    // worker 停止：頁面頂端整條橫幅（手機 sticky），各模組不再各自顯示延遲標籤
    const down = s.worker_alive === false;
    if (down !== Store.get('feedDown')) Store.set('feedDown', down);
    feed.className = down ? 'feed-down' : '';
    feed.replaceChildren(...(down ? [
      el('b', {}, '行情程式停止'),
      el('span', {}, '報價與 K 線不會更新，暫停下單（撤單照常）。'),
      el('span', {}, '請在命令列執行 php stock_data/worker.php'),
    ] : []));
  });

  // 深色／淺色主題（按鈕顯示要切換過去的那個）
  const themeBtn = document.getElementById('theme-toggle');
  const labelTheme = () => { themeBtn.textContent = KChart.theme() === 'light' ? '深色' : '淺色'; };
  Store.set('theme', KChart.theme());
  labelTheme();
  themeBtn.addEventListener('click', () => {
    const next = KChart.theme() === 'light' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', next);
    localStorage.setItem('stockt.theme', next);
    Store.set('theme', next);
    labelTheme();
  });

  Layout.init(document.getElementById('grid')).catch((e) => {
    document.getElementById('grid').textContent = '版面載入失敗：' + e.message;
  });
})();
