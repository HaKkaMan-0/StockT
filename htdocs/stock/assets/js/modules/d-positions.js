/* d-positions 持倉摘要（art 1-4、tech 1.4）：依市值大到小；放得下幾列就畫幾列，放不下最後一列換「共 n 檔，到看盤頁看全部 ›」。 */
Modules.register('d-positions', {
  title: '持倉摘要',
  mount(body, ctx) {
    const { el } = U;
    const stale = el('span', { class: 'ds stale', hidden: true }, '延遲');
    const errMark = el('span', { class: 'danger', hidden: true }, '⚠');
    D.headRight(ctx).append(errMark, stale);
    body.append(D.skeleton(3));
    let pos = null;
    const offErr = D.accountErrors(body, errMark, () => pos !== null);
    const ROW = 36, HEAD = 25;

    function staleTitle(p) {
      const t = p.updated_at || '';
      return `最後更新 ${t.slice(0, 10) === D.today() ? t.slice(11, 19) : `${D.mmdd(t)} ${t.slice(11, 16)}`}`;
    }
    function render() {
      if (!pos) return;
      if (!pos.length) {
        body.replaceChildren(D.empty('目前沒有持股', ['去看盤下單 ›', 'index.php']));
        stale.hidden = true;
        return;
      }
      const rows = [...pos].sort((a, b) => (b.market_value ?? -1) - (a.market_value ?? -1));
      const fit = Math.max(1, Math.floor((body.clientHeight - HEAD) / ROW));
      const show = rows.length > fit ? rows.slice(0, fit - 1) : rows;
      const go = (s) => { location.href = `index.php?symbol=${encodeURIComponent(s)}`; };
      const tb = el('tbody', {}, ...show.map((p) => {
        const none = p.price === null;
        const dash = () => el('span', { class: 'tx3' }, '—');
        return el('tr', { class: 'rw', style: `height:${ROW}px`, onclick: () => go(p.symbol) },
          el('td', { class: 'sym' }, el('a', { href: `index.php?symbol=${encodeURIComponent(p.symbol)}` }, el('b', {}, p.symbol), el('span', {}, p.name))),
          el('td', { class: 'wide' }, p.shares.toLocaleString('zh-TW')),
          el('td', {}, none ? dash() : U.price(p.price, p.symbol), p.stale && !none ? el('span', { class: 'warn', style: 'font-size:12px;margin-left:2px', title: staleTitle(p) }, '延') : null),
          el('td', { class: none ? '' : D.tone(p.change_pct) }, none ? dash() : D.apct(p.change_pct)),
          el('td', { class: 'wide' }, none ? dash() : D.money(p.market_value)),
          el('td', { class: 'two ' + (none ? '' : D.tone(p.unrealized)) }, none ? dash() : [D.smoney(p.unrealized), el('small', {}, D.spct(p.unrealized_pct))]));
      }));
      if (rows.length > show.length) {
        tb.appendChild(el('tr', { class: 'more', style: `height:${ROW}px` }, el('td', { colspan: 6 }, el('a', { href: 'index.php' }, `共 ${rows.length} 檔，到看盤頁看全部 ›`))));
      }
      const th = (t, cls) => el('th', { class: cls || '' }, t);
      body.replaceChildren(el('table', { class: 'dt' },
        el('colgroup', {}, el('col', { style: 'width:30%' }), el('col', { class: 'wide' }), el('col'), el('col'), el('col', { class: 'wide' }), el('col')),
        el('thead', {}, el('tr', {}, th('股票'), th('股數', 'wide'), th('現價'), th('漲跌%'), th('市值', 'wide'), th('未實現'))), tb));
      stale.hidden = !rows.some((p) => p.stale && p.price !== null) || Store.get('feedDown');
      stale.textContent = D.staleText(rows.filter((p) => p.stale && p.price !== null).map((p) => p.updated_at));
    }
    const off = Store.on('positions', (p) => { pos = p; render(); });
    const release = Trading.use('account', { quotes: true });
    return { destroy() { off(); offErr(); release(); }, resize: render };
  },
});
