/* 共用小工具：建立 DOM（一律用 textContent，不用 innerHTML 放資料）、數字格式、台股升降單位 */
(function () {
  'use strict';
  function el(tag, attrs = {}, ...children) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'dataset') Object.assign(n.dataset, v);
      else if (k.startsWith('on') && typeof v === 'function') n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v === true ? '' : v);
    }
    for (const c of children.flat()) {
      if (c === null || c === undefined || c === false) continue;
      n.append(c instanceof Node ? c : document.createTextNode(String(c)));
    }
    return n;
  }
  // 負號用「−」（U+2212），和連字號區分
  const minus = (s) => s.replace(/^-/, '−');
  const money = (v) => (v === null || v === undefined ? '—' : minus(Math.round(v).toLocaleString('zh-TW')));
  const signed = (v, d = 0) => (v === null || v === undefined ? '—' : (v > 0 ? '+' : '') + (d ? minus(Number(v).toFixed(d)) : money(v)));
  const tone = (v) => (v > 0 ? 'up' : v < 0 ? 'down' : 'flat');
  /** 漲跌加箭頭：▲ 1.50 / ▼ 1.50 */
  const arrow = (v, d = 2) => (v === null || v === undefined ? '—' : v > 0 ? `▲ ${Number(v).toFixed(d)}` : v < 0 ? `▼ ${Math.abs(v).toFixed(d)}` : Number(0).toFixed(d));
  const isEtf = (sym) => /^00/.test(sym || '');

  /** 台股升降單位；ETF：50 元以下 0.01、以上 0.05（審查 S1，與 _market.php 一致） */
  function tickSize(p, sym) {
    if (isEtf(sym)) return p < 50 ? 0.01 : 0.05;
    if (p < 10) return 0.01;
    if (p < 50) return 0.05;
    if (p < 100) return 0.1;
    if (p < 500) return 0.5;
    if (p < 1000) return 1;
    return 5;
  }
  const roundTick = (p, sym) => { const t = tickSize(p, sym); return Math.round(Math.round(p / t) * t * 100) / 100; };
  /** 小數位數跟升降單位走（審查 D2）：1 元以上 0 位、0.1／0.5 為 1 位、其他 2 位 */
  const decimals = (p, sym) => { const t = tickSize(p, sym); return t >= 1 ? 0 : t >= 0.1 ? 1 : 2; };
  /** 價格：固定小數位（例如 0050 顯示 190.05、2330 顯示 1,005） */
  const price = (v, sym) => {
    if (v === null || v === undefined) return '—';
    const d = decimals(Number(v), sym);
    return minus(Number(v).toLocaleString('zh-TW', { minimumFractionDigits: d, maximumFractionDigits: d }));
  };
  const validSymbol = (s) => /^[0-9]{4,6}[A-Z]?$/.test(s);

  /**
   * 日期與價格範圍：兩點（{timestamp, value, dataIndex}）之間的根數、天數、價差、漲跌幅（以第一點為基準）。
   * label 例：「12 根・16 天｜▲ 15.5（+8.10%）」
   */
  function rangeStats(a, b, sym) {
    const bars = a && b && Number.isFinite(a.dataIndex) && Number.isFinite(b.dataIndex) ? Math.abs(b.dataIndex - a.dataIndex) : null;
    const days = a?.timestamp && b?.timestamp ? Math.round(Math.abs(b.timestamp - a.timestamp) / 864e5 * 10) / 10 : null;
    const change = (b?.value ?? 0) - (a?.value ?? 0);
    const pct = a?.value ? (change / a.value) * 100 : 0;
    const d = decimals(Math.max(Math.abs(a?.value ?? 0), Math.abs(b?.value ?? 0)), sym);
    const arrowTxt = change > 0 ? `▲ ${change.toFixed(d)}` : change < 0 ? `▼ ${Math.abs(change).toFixed(d)}` : (0).toFixed(d);
    const pctTxt = (pct > 0 ? '+' : pct < 0 ? '−' : '') + Math.abs(pct).toFixed(2) + '%';
    const parts = [];
    if (bars !== null) parts.push(`${bars} 根`);
    if (days !== null) parts.push(`${days} 天`);
    return { bars, days, change, pct, label: `${parts.join('・')}｜${arrowTxt}（${pctTxt}）` };
  }
  window.U = { el, money, signed, tone, arrow, price, tickSize, roundTick, decimals, isEtf, validSymbol, rangeStats };
})();
