/* d-watch 自選股（art 1-6、tech 1.6）：只顯示；點一列到看盤。頻率同看盤頁（盤中每 ⌈檔數/20⌉ 分鐘，休市至少 5 分鐘）。 */
Modules.register('d-watch', {
  title: '自選股',
  mount(body, ctx) {
    const { el } = U;
    const stale = el('span', { class: 'ds stale', hidden: true }, '延遲');
    D.headRight(ctx).append(stale);
    body.append(D.skeleton(3));
    let rows = null;
    let quotes = {};
    const ROW = 28, HEAD = 25;

    function render() {
      if (!rows) return;
      if (!rows.length) { body.replaceChildren(D.empty('還沒有自選股，在看盤頁按 ☆ 加入')); return; }
      const fit = Math.max(1, Math.floor((body.clientHeight - HEAD) / ROW));
      const narrow = body.clientWidth < 300;
      const tb = el('tbody', {}, ...rows.slice(0, fit).map((r) => {
        const q = quotes[r.symbol];
        return el('tr', { class: 'rw', style: `height:${ROW}px`, onclick: () => { location.href = `index.php?symbol=${encodeURIComponent(r.symbol)}`; } },
          el('td', { class: 'sym' }, el('a', { href: `index.php?symbol=${encodeURIComponent(r.symbol)}` }, el('b', {}, r.symbol), narrow ? null : el('span', {}, q?.name || r.name || ''))),
          el('td', { class: D.tone(q?.change) }, q ? U.price(q.price, r.symbol) : '—'),
          el('td', { class: D.tone(q?.change_pct) }, q ? D.apct(q.change_pct) : '—'));
      }));
      body.replaceChildren(el('table', { class: 'dt' }, el('thead', {}, el('tr', {}, el('th', {}, '股票'), el('th', {}, '成交價'), el('th', {}, '漲跌%'))), tb));
      stale.hidden = !Object.values(quotes).some((q) => q?.stale) || Store.get('feedDown');
      stale.textContent = D.staleText(Object.values(quotes).filter((q) => q?.stale).map((q) => q.updated));
    }
    async function load() {
      try {
        rows = await API.get('watchlist.php');
        if (rows.length) {
          const d = await API.get('quote.php?symbols=' + rows.map((r) => r.symbol).join(','));
          quotes = d.quotes || {};
          Store.set('status', d.status);
        }
        render();
      } catch (e) {
        if (!rows) body.replaceChildren(D.error(() => Poller.now('d-watch')));
      }
    }
    const every = () => {
      const n = rows?.length || 1;
      return Store.get('status')?.market_open ? Math.max(60000, Math.ceil(n / 20) * 60000) : 300000;
    };
    Poller.every('d-watch', every, load);
    return { destroy() { Poller.stop('d-watch'); }, resize: render };
  },
});
