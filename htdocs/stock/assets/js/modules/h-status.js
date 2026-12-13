/* h-status 資料狀態（art 2-6、tech 2.8）：一段 12px 文字，依優先順序排；ⓘ 浮層放額度與延遲說明。篩選不加句。
   HStatusText 是純函式（tests/h-search.test.js 在 node 裡測）。 */
(function (root) {
  'use strict';
  /** ⓘ 要不要接「每板塊減為 n 檔」：（universe = reps 或 mode_reason = untracked）且 per_sector < 10（tech 2.8、v5.2） */
  const perSectorReduced = (d) => (d.universe === 'reps' || d.mode_reason === 'untracked') && d.per_sector !== null && d.per_sector < 10;
  const api = { perSectorReduced };
  if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }
  root.HStatusText = api;

Modules.register('h-status', {
  title: '資料狀態',
  header: false,
  mount(body) {
    const { el } = U;
    const box = el('div', { class: 'hst' });
    body.appendChild(box);
    const SESSION = { pre: '盤前', open: '盤中', closed: '收盤', holiday: '休市' };
    const sizeText = (d, code) => code === 'size_equal' ? '面積：等面積'
      : code === 'size_day_value' ? `面積：當日成交值（${D.mmdd(d.size_basis_date)}），取平方根`
        : `面積：前一交易日成交值（${D.mmdd(d.size_basis_date)}），取平方根`;
    const tag = (t, open) => el('span', { class: 'st ' + (open ? 'pt' : 'neu') }, t);

    function render() {
      const d = HM.state.data;
      if (!d) { box.replaceChildren(HM.state.error ? D.error(() => HM.refresh()) : D.skeleton(2)); return; }
      const st = d.status || {};
      const notes = d.notes || [];
      if (st.worker_alive === false || st.engine === 'down') {
        box.replaceChildren(el('span', { class: 'danger' }, `⚠ 行情程式停止，方塊停在 ${D.quoteTime(st.last_quote_at)}`));
        return;
      }
      const liveLike = d.mode === 'live' || d.mode_reason === 'untracked';
      const items = [];
      const sizeCode = notes.find((n) => n.startsWith('size_'));
      if (liveLike) {
        const closed = d.session === 'closed';
        items.push(tag(closed ? '收盤' : '盤中', !closed));
        items.push(el('span', { class: 'num' }, `${closed ? '最後報價' : '最新報價'} ${D.quoteTime(st.last_quote_at)}`));
        if (notes.includes('close_fugle')) items.push(el('span', {}, '收盤後富果報價；正式收盤價以證交所 14:30 後公布為準'));
        if (notes.includes('close_last_poll')) items.push(el('span', {}, '13:30 後顯示的是收盤前最後一輪報價，不是正式收盤價'));
        items.push(el('span', {}, `只含追蹤的 ${d.sector_count} 個板塊、每板塊 ${d.per_sector} 檔上市代表股（依前一交易日成交值挑選）`));
        items.push(el('span', {}, d.round_seconds ? `實測約 ${d.round_seconds} 秒一輪` : '實測一輪：—'));
        if (d.coverage?.stale > 0 && !d.mode_reason) items.push(el('span', { class: 'warn' }, `延遲 ${d.coverage.stale} 檔`));
        else if (d.mode_reason === 'untracked' && d.coverage?.stale > 0) items.push(el('span', { class: 'warn' }, `延遲 ${d.coverage.stale} 檔`));
      } else {
        const today = (d.as_of || '').slice(0, 10);
        let label = d.session === 'pre' ? `盤前 · 顯示 ${D.mmdd(d.trade_date)} 收盤` : d.session === 'holiday' ? `休市 · 顯示 ${D.mmdd(d.trade_date)} 收盤` : `收盤 · 證交所 ${D.mmdd(d.trade_date)}`;
        if (d.session === 'closed' && d.trade_date !== today) label = `今天（${D.mmdd(today)}）的盤後資料約 14:30 後匯入，目前顯示 ${D.mmdd(d.trade_date)}`;
        if (d.session === 'open') label = `盤後 · 證交所 ${D.mmdd(d.trade_date)}`;
        items.push(tag(label, false));
        if (d.session === 'holiday') items.push(el('span', {}, `休市${st.holiday_name ? `（${st.holiday_name}）` : ''}，下個交易日 ${D.mmdd(st.next_trading_day)}`));
        items.push(el('span', {}, `盤後：證交所收盤資料（${D.mmdd(d.trade_date)}），只有上市`));
        // 盤後順序（art 2-6）：時段｜休市｜盤後句｜不含上櫃｜每板塊｜面積｜ⓘ
        items.push(el('span', {}, '不含上櫃：上櫃的免費盤後資料來源尚未確認'));
        items.push(el('span', {}, d.top === 0 ? '每板塊全部' : `每板塊依成交值前 ${d.top} 檔`));
        if (sizeCode) items.push(el('span', {}, sizeText(d, sizeCode)));
      }
      if (liveLike) {
        if (sizeCode) items.push(el('span', {}, sizeText(d, sizeCode)));
        items.push(el('span', {}, '不含上櫃：上櫃的免費盤後資料來源尚未確認'));
      }
      if (st.engine === 'inline') items.push(el('span', {}, '未開啟行情程式：分頁在背景時不會更新'));
      items.push(D.info(() => {
        const l = [];
        if (perSectorReduced(d)) l.push(`追蹤超過 5 個板塊時，每板塊減為 ${d.per_sector} 檔，總數維持 50 檔內，更新速度不變`);
        l.push('富果免費方案每分鐘 60 次，本站保留餘裕只用 55 次；自選與持倉最多占 20 次，其餘輪流更新代表股。');
        l.push(d.round_seconds && 2 * d.round_seconds >= 120 ? `延遲＝超過 ${d.stale_after} 秒（2 輪）沒更新。` : '延遲＝超過 120 秒沒更新。');
        l.push('盤後資料每天約 14:30 後由證交所匯入一次。');
        return l;
      }, '資料說明'));
      if (HM.state.error) items.unshift(el('span', { class: 'danger', title: HM.state.error }, '⚠ 讀取失敗'));
      box.replaceChildren(...items);
    }
    const off = HM.on('data', render);
    render();
    return { destroy: off };
  },
});
})(typeof window !== 'undefined' ? window : globalThis);
