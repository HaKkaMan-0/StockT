/* h-detail 選取個股資訊（art 2-5、tech 2.7）：用 heatmap 回應裡的方塊資料（不另外打 quote.php）；☆／★ 用 watchlist.php。 */
Modules.register('h-detail', {
  title: '選取個股資訊',
  mount(body, ctx) {
    const { el } = U;
    const right = D.headRight(ctx);
    let watch = null;
    async function loadWatch() {
      try { watch = new Set((await API.get('watchlist.php')).map((r) => r.symbol)); } catch (e) { watch = new Set(); }
      render();
    }
    function find(sym) {
      const d = HM.state.data;
      for (const s of d?.sectors || []) for (const t of s.tiles) if (t.symbol === sym) return { t, s };
      return null;
    }
    function render() {
      const s = HM.state;
      const d = s.data;
      right.replaceChildren();
      if (!s.selected) {
        body.replaceChildren(D.empty(s.filter && s.filter.name && d?.filter ? `目前只看 ${s.filter.name}；點一個方塊看個股資訊` : '點一個方塊看個股資訊；雙擊直接到看盤'));
        return;
      }
      const f = find(s.selected);
      if (!f) {
        body.replaceChildren(D.empty(s.filter ? `目前只看 ${s.filter.name}；點一個方塊看個股資訊` : '點一個方塊看個股資訊；雙擊直接到看盤'));
        return;
      }
      const { t, s: sec } = f;
      const isEod = d.mode === 'eod';
      if (d.status?.source === 'mock' && !isEod) right.appendChild(el('span', { class: 'ds mock' }, '模擬行情'));
      if (t.state === 'stale') right.appendChild(el('span', { class: 'ds stale' }, `延遲 · ${(t.updated_at || '').slice(11, 16)} 更新`));
      const lim = t.level === 'ul' || t.level === 'dl';
      const top = el('div', { class: 'top' }, el('b', {}, t.symbol), el('span', { class: 'nm' }, t.name), el('span', { class: 'st neu' }, sec.name));
      let px, ch;
      if (t.no_data) {
        px = el('div', { class: 'px tx3' }, '—');
        ch = el('div', { class: 'ch tx3' }, D.NO_DATA[t.no_data_reason] || '無今日資料');
      } else {
        px = el('div', {}, el('span', { class: `px ${lim ? 'lim ' + t.level : D.tone(t.change)}` }, U.price(t.price, t.symbol)), lim ? el('span', { class: D.tone(t.change), style: 'margin-left:6px;font-weight:600' }, t.level === 'ul' ? '漲停' : '跌停') : '');
        ch = el('div', { class: 'ch ' + D.tone(t.change) }, `${t.change > 0 ? '▲' : t.change < 0 ? '▼' : ''} ${U.price(Math.abs(t.change), t.symbol)}（${D.spct(t.change_pct)}）`);
      }
      const dd = (k, v, title) => el('div', { title: title || null }, el('dt', {}, k), el('dd', {}, v));
      const rows = [];
      const prevTitle = t.prev_close_source === 'twse_close' ? '前一交易日收盤，可能未含除權息調整' : null;
      if (isEod) {
        const chg = t.change === null ? '—' : `${t.change > 0 ? '▲ ' : t.change < 0 ? '▼ ' : ''}${U.price(Math.abs(t.change), t.symbol)}`;
        rows.push(dd('收盤', U.price(t.price, t.symbol)), el('div', {}, el('dt', {}, '漲跌'), el('dd', { class: D.tone(t.change) }, chg)), dd('昨收', U.price(t.prev_close, t.symbol)),
          dd(`成交值（${D.mmdd(t.trade_value_date)}）`, D.yi(t.trade_value)), dd('漲停價', U.price(t.limit_up, t.symbol)), dd('跌停價', U.price(t.limit_down, t.symbol)));
      } else {
        rows.push(dd('昨收', U.price(t.prev_close, t.symbol), prevTitle), dd('開盤', U.price(t.open, t.symbol)), dd('最高', U.price(t.high, t.symbol)), dd('最低', U.price(t.low, t.symbol)),
          dd('成交量（張）', t.volume === null ? '—' : t.volume.toLocaleString('zh-TW')), dd(`成交值（${D.mmdd(t.trade_value_date)}）`, D.yi(t.trade_value)),
          dd('漲停價', U.price(t.limit_up, t.symbol)), dd('跌停價', U.price(t.limit_down, t.symbol)),
          el('div', { class: 'full' }, el('dt', {}, '更新時間'), el('dd', {}, t.updated_at ? `${t.updated_at.slice(11, 19)} · ${t.age} 秒前` : '—')));
      }
      const dl = el('dl', { class: 'dlx' }, ...rows);
      const inWatch = watch?.has(t.symbol);
      const star = el('button', { class: 'btn', type: 'button', disabled: watch === null, onclick: async () => {
        try {
          await API.post('watchlist.php', { action: inWatch ? 'remove' : 'add', symbol: t.symbol });
          await loadWatch();
        } catch (e) { alert(e.message); }
      } }, inWatch ? '★ 已在自選' : '☆ 加入自選');
      body.replaceChildren(el('div', { class: 'hdt' }, top, px, ch, dl,
        isEod ? el('div', { class: 'foot' }, '盤後資料只有收盤價、漲跌與成交值') : null,
        el('div', { class: 'bt' }, el('a', { class: 'btn pri', href: `index.php?symbol=${encodeURIComponent(t.symbol)}` }, `到看盤 ${t.symbol} ›`), star)));
    }
    const offs = [HM.on('data', render), HM.on('select', render), HM.on('filter', render)];
    loadWatch();
    render();
    return { destroy() { offs.forEach((f) => f()); } };
  },
});
