/* d-summary 帳戶概覽（art 1-1、tech 1.1）：總資產、總損益、今日損益、可用資金、持股市值＋明細與註腳。 */
Modules.register('d-summary', {
  title: '帳戶概覽',
  mount(body, ctx) {
    const { el } = U;
    const right = D.headRight(ctx);
    const stale = el('span', { class: 'ds stale', hidden: true });
    const errMark = el('span', { class: 'danger', hidden: true }, '⚠');
    right.append(errMark, stale, el('a', { href: 'index.php' }, '看盤 ›'));
    body.append(D.skeleton(3));
    let acct = null;
    let pos = [];
    const offErr = D.accountErrors(body, errMark, () => !!acct);
    const ro = new ResizeObserver(() => render());
    ro.observe(body);

    function totalInfo() {
      return D.info(() => {
        const a = acct;
        const reset = a.reset_at ? `${D.mmdd(a.reset_at)} 重設` : '開戶';
        const lines = [`總損益＝總資產−起始模擬資金（${D.money(a.initial_cash)}，${reset}）。未實現損益已先扣『現在賣掉』的手續費與證交稅，所以 總損益＝累計已實現＋未實現＋預估賣出成本。`];
        if (a.unpriced_count > 0) lines[0] += `另有 ${a.unpriced_count} 檔沒有報價，成本 ${D.money(a.unpriced_cost)} 未計入市值，上式會差這些成本。`;
        return lines;
      }, '總損益說明');
    }
    function todayNode(big) {
      const a = acct;
      if (a.today_basis !== 'ok') {
        return [el('div', { class: 'v' }, '—'), el('div', { class: 'note' }, a.today_basis === 'no_session' ? '今日未開盤' : `${a.today_missing} 檔還沒有今天的報價`)];
      }
      return big
        ? [el('div', { class: 'v ' + D.tone(a.today_pnl) }, D.smoney(a.today_pnl)), el('div', { class: 'sub ' + D.tone(a.today_pnl) }, D.spct(a.today_pct))]
        : [el('span', { class: D.tone(a.today_pnl) }, `${D.smoney(a.today_pnl)}（${D.spct(a.today_pct)}）`)];
    }
    function footNode() {
      const a = acct;
      const parts = [];
      if (a.stale_count > 0 && a.unpriced_count > 0) parts.push(`${a.stale_count} 檔延遲（以最後成交價計）、${a.unpriced_count} 檔沒報價（未計入市值）`);
      else if (a.stale_count > 0) parts.push(`${a.stale_count} 檔報價延遲，市值以最後成交價計`);
      else if (a.unpriced_count > 0) parts.push(`${a.unpriced_count} 檔沒有報價，未計入市值`);
      return parts;
    }
    function render() {
      if (!acct) return;
      const a = acct;
      const wide = body.clientWidth >= 620;
      const star = a.stale_count > 0 || a.unpriced_count > 0 ? el('span', { class: 'warn' }, '*') : null;
      const lb = (t, extra) => el('div', { class: 'lb' }, t, extra || null);
      const details = [
        ['現金', D.money(a.cash), ''],
        ['圈存中', a.reserved > 0 ? [D.money(a.reserved), el('span', { class: 'tx3' }, '（掛單中）')] : D.money(a.reserved), ''],
        ['未實現損益', D.smoney(a.unrealized), D.tone(a.unrealized)],
        ['累計已實現', D.smoney(a.realized), D.tone(a.realized)],
        ['預估賣出成本', D.money(a.exit_cost_est), ''],
      ];
      const foot = footNode();
      const origin = `起始模擬資金 ${D.money(a.initial_cash)}${a.reset_at ? ` · ${a.reset_at.slice(0, 10)} 重設` : ''}`;
      if (wide) {
        body.replaceChildren(
          el('div', { class: 'kpis' },
            el('div', { class: 'kpi' }, lb('總資產'), el('div', { class: 'v big num' }, D.money(a.equity))),
            el('div', { class: 'kpi' }, lb('總損益', totalInfo()), el('div', { class: 'v ' + D.tone(a.total_pnl) }, D.smoney(a.total_pnl)), el('div', { class: 'sub ' + D.tone(a.total_pnl) }, D.spct(a.return_pct))),
            el('div', { class: 'kpi' }, lb('今日損益'), ...todayNode(true)),
            el('div', { class: 'kpi' }, lb('可用資金'), el('div', { class: 'v' }, D.money(a.available))),
            el('div', { class: 'kpi' }, lb('持股市值'), el('div', { class: 'v' }, D.money(a.market_value), star))),
          el('dl', { class: 'dl5' }, ...details.map(([k, v, c]) => el('div', {}, el('dt', {}, k), el('dd', { class: c }, v)))),
          el('div', { class: 'foot' }, ...(foot.length ? [el('span', { class: 'star' }, '* '), foot.join('；'), ' · '] : []), origin));
      } else {
        const rows = [['可用資金', D.money(a.available), ''], ['持股市值', [D.money(a.market_value), star ? el('span', { class: 'warn' }, '*') : null], ''], ...details];
        body.replaceChildren(
          el('div', { style: 'display:flex;align-items:baseline;justify-content:space-between;gap:8px' },
            el('div', {}, el('div', { class: 'lb tx2', style: 'font-size:12px' }, '總資產'), el('div', { class: 'v', style: 'font-size:24px;font-weight:700' }, D.money(a.equity))),
            el('div', { style: 'text-align:right' }, el('div', { class: 'lb tx2', style: 'font-size:12px;display:flex;gap:4px;justify-content:flex-end' }, '總損益', totalInfo()),
              el('div', { class: D.tone(a.total_pnl), style: 'font-size:18px;font-weight:600' }, `${D.smoney(a.total_pnl)}（${D.spct(a.return_pct)}）`))),
          el('div', { style: 'text-align:right;font-size:13px' }, '今日 ', ...todayNode(false)),
          el('dl', { class: 'dl5', style: 'grid-template-columns:1fr 1fr' }, ...rows.map(([k, v, c]) => el('div', { style: 'flex-direction:row;justify-content:space-between' }, el('dt', {}, k), el('dd', { class: c }, v)))),
          el('div', { class: 'foot' }, foot.length ? [el('span', { class: 'star' }, '* '), foot.join('；')] : ''));
      }
      stale.hidden = !(a.stale_count > 0) || Store.get('feedDown');
      stale.textContent = D.staleText(pos.filter((p) => p.stale && p.price !== null).map((p) => p.updated_at));
    }
    const off = Store.on('account', (a) => { acct = a; render(); });
    const offP = Store.on('positions', (p) => { pos = p || []; render(); });
    const release = Trading.use('account', { quotes: true });
    return { destroy() { off(); offP(); offErr(); release(); ro.disconnect(); }, resize: render };
  },
});
