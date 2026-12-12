/* 五檔：買賣各五檔，量用長條表示。點價格帶入下單區。 */
Modules.register('orderbook', {
  title: '五檔',
  mount(body, ctx) {
    const { el, price, tone } = U;
    const staleTag = el('span', { class: 'ds stale', hidden: true });
    ctx.head?.append(staleTag);
    const table = el('table', { class: 'book' });
    const foot = el('div', { class: 'book-foot muted tiny' });
    body.append(table, foot);

    function row(side, lvl, max, ref, sym) {
      if (!lvl) return el('tr', { class: side }, el('td', { class: 'p' }, ''), el('td', { class: 'v' }, ''));
      const pct = max ? Math.round((lvl.size / max) * 100) : 0;
      return el('tr', { class: side, title: '點一下帶入下單價格', onclick: () => Store.set('orderPrice', lvl.price) },
        el('td', { class: 'p ' + tone(lvl.price - ref) }, price(lvl.price, sym)),
        el('td', { class: 'v', style: `--w:${pct}%` }, lvl.size.toLocaleString()),
      );
    }

    function render() {
      const q = Store.get('quote');
      const sym = Store.get('symbol');
      const asks = (q?.asks || []).slice(0, 5);
      const bids = (q?.bids || []).slice(0, 5);
      const max = Math.max(1, ...asks.map((a) => a.size), ...bids.map((b) => b.size));
      const ref = q?.prev_close ?? 0;
      const rows = [];
      for (let i = 4; i >= 0; i--) rows.push(row('ask', asks[i], max, ref, sym));
      rows.push(el('tr', { class: 'mid' }, el('td', { colspan: 2, class: tone(q?.change) }, q ? `成交 ${price(q.price, sym)}` : '—')));
      for (let i = 0; i < 5; i++) rows.push(row('bid', bids[i], max, ref, sym));
      table.replaceChildren(el('thead', {}, el('tr', {}, el('th', {}, '價格'), el('th', {}, '量（張）'))), el('tbody', {}, rows));
      const sa = asks.reduce((s, a) => s + a.size, 0);
      const sb = bids.reduce((s, b) => s + b.size, 0);
      foot.textContent = q ? `委賣 ${sa.toLocaleString()}　委買 ${sb.toLocaleString()}` : '';
      staleTag.hidden = !(q?.stale && !Store.get('feedDown'));
      staleTag.textContent = q?.stale ? `延遲 · ${q.updated.slice(0, 5)} 更新` : '';
    }
    const offs = [Store.on('quote', render), Store.on('feedDown', render)];
    render();
    return { destroy: () => { offs.forEach((f) => f()); staleTag.remove(); } };
  },
});
