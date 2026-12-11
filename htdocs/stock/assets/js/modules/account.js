/* 帳戶資產：總資產、現金、圈存、可用、市值、未實現、已實現、總損益與報酬率 */
Modules.register('account', {
  title: '帳戶資產',
  mount(body) {
    const { el, money, signed, tone } = U;
    const box = el('div', { class: 'acct' });
    body.append(box);
    function render(a) {
      if (!a) { box.replaceChildren(el('p', { class: 'muted tiny pad' }, '載入中…')); return; }
      const row = (k, v, cls = '') => el('div', { class: 'acct-row' }, el('span', { class: 'muted' }, k), el('b', { class: cls }, v));
      box.replaceChildren(
        el('div', { class: 'acct-equity' }, el('span', { class: 'muted tiny' }, '總資產'), el('b', { class: tone(a.total_pnl) }, money(a.equity)),
          el('span', { class: 'tiny ' + tone(a.total_pnl) }, `${signed(a.total_pnl)}（${signed(a.return_pct, 2)}%）`)),
        row('現金', money(a.cash)), row('圈存', money(a.reserved)), row('可用', money(a.available)),
        row('股票市值', money(a.market_value)),
        row('未實現', signed(a.unrealized), tone(a.unrealized)), row('已實現', signed(a.realized), tone(a.realized)),
        el('div', { class: 'muted tiny pad' }, `初始資金 ${money(a.initial_cash)}`),
      );
    }
    const offs = [Store.on('account', render), Trading.use('account', { quotes: true })];
    render(Store.get('account'));
    return { destroy: () => offs.forEach((f) => f()) };
  },
});
