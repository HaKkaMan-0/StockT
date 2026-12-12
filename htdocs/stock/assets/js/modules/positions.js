/* 持倉損益：點一列換成目前股票。未實現已扣預估賣出手續費與證交稅；均價含買進手續費。 */
Modules.register('positions', {
  title: '持倉損益',
  mount(body) {
    const { el, money, signed, tone, price } = U;
    const table = el('table', { class: 'grid-table' });
    body.append(table);
    function render(rows) {
      const head = el('thead', {}, el('tr', {}, ...['代號', '名稱', '股數', '均價', '現價', '市值', '未實現', '報酬率', '已實現'].map((h) => el('th', {}, h))));
      const list = (rows || []).map((p) => el('tr', { class: 'click', title: '換成這檔', onclick: () => Store.set('symbol', p.symbol) },
        el('td', {}, p.symbol), el('td', {}, p.name),
        el('td', {}, p.shares.toLocaleString()), el('td', {}, Number(p.avg_cost).toFixed(2)),
        el('td', { class: tone(p.change_pct) }, price(p.price, p.symbol), p.stale ? el('span', { class: 'muted', title: '報價延遲' }, ' ⚠') : null),
        el('td', {}, money(p.market_value)),
        el('td', { class: tone(p.unrealized) }, signed(p.unrealized)),
        el('td', { class: tone(p.unrealized_pct) }, p.unrealized_pct === null ? '—' : signed(p.unrealized_pct, 2) + '%'),
        el('td', { class: tone(p.realized) }, signed(p.realized))));
      table.replaceChildren(head, el('tbody', {}, list.length ? list : el('tr', {}, el('td', { colspan: 9, class: 'muted center' }, rows ? '目前沒有持股' : '載入中…'))));
    }
    const offs = [Store.on('positions', render), Trading.use('account', { quotes: true })];
    render(Store.get('positions'));
    return { destroy: () => offs.forEach((f) => f()) };
  },
});
