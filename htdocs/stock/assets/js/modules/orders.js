/* 委託／成交：今天的委託（未成交可撤單）與成交明細 */
Modules.register('orders', {
  title: '委託／成交',
  mount(body) {
    const { el, money, price } = U;
    let tab = 'orders';
    const tabs = el('div', { class: 'seg small' },
      el('button', { type: 'button', dataset: { t: 'orders' }, onclick: () => { tab = 'orders'; render(); } }, '委託'),
      el('button', { type: 'button', dataset: { t: 'fills' }, onclick: () => { tab = 'fills'; render(); } }, '成交'));
    const table = el('table', { class: 'grid-table' });
    body.append(el('div', { class: 'pad-x' }, tabs), table);
    const STATUS = { PENDING: '委託中', PARTIAL: '部分成交', FILLED: '已成交', CANCELLED: '已撤單', EXPIRED: '已失效' };
    const qty = (n) => (n >= 1000 && n % 1000 === 0 ? `${n / 1000} 張` : `${n} 股`);
    const time = (s) => (s || '').slice(11, 19);

    function render() {
      tabs.querySelectorAll('button').forEach((b) => b.classList.toggle('active', b.dataset.t === tab));
      if (tab === 'orders') {
        const rows = Store.get('orders');
        const list = (rows || []).map((o) => el('tr', { class: ['FILLED', 'PENDING', 'PARTIAL'].includes(o.status) ? '' : 'dim' },
          el('td', {}, time(o.created_at)), el('td', {}, `${o.symbol} ${o.name || ''}`),
          el('td', { class: o.side === 'B' ? 'up' : 'down' }, o.side === 'B' ? '買' : '賣'),
          el('td', {}, o.type === 'MARKET' ? '市價' : price(o.price, o.symbol)), el('td', {}, qty(o.qty_shares)),
          el('td', {}, STATUS[o.status] || o.status), el('td', {}, o.fill_price === null ? '' : price(o.fill_price, o.symbol)),
          el('td', {}, ['PENDING', 'PARTIAL'].includes(o.status) ? el('button', { class: 'btn small', type: 'button', onclick: async () => {
            try { await API.post('orders.php', { action: 'cancel', order_id: o.id }); } catch (e) { alert(e.message); }
            Trading.refresh();
          } }, '撤單') : '')));
        table.replaceChildren(el('thead', {}, el('tr', {}, ...['時間', '股票', '買賣', '價格', '數量', '狀態', '成交價', ''].map((h) => el('th', {}, h)))),
          el('tbody', {}, list.length ? list : el('tr', {}, el('td', { colspan: 8, class: 'muted center' }, rows ? '今天沒有委託' : '載入中…'))));
      } else {
        const rows = Store.get('fills');
        const list = (rows || []).map((f) => el('tr', {},
          el('td', {}, time(f.filled_at)), el('td', {}, `${f.symbol} ${f.name || ''}`),
          el('td', { class: f.side === 'B' ? 'up' : 'down' }, f.side === 'B' ? '買' : '賣'),
          el('td', {}, price(f.price, f.symbol)), el('td', {}, qty(f.qty_shares)), el('td', {}, money(f.price * f.qty_shares)),
          el('td', {}, money(f.fee)), el('td', {}, money(f.tax))));
        table.replaceChildren(el('thead', {}, el('tr', {}, ...['時間', '股票', '買賣', '成交價', '數量', '金額', '手續費', '證交稅'].map((h) => el('th', {}, h)))),
          el('tbody', {}, list.length ? list : el('tr', {}, el('td', { colspan: 8, class: 'muted center' }, rows ? '今天沒有成交' : '載入中…'))));
      }
    }
    const offs = [Store.on('orders', render), Store.on('fills', render), Trading.use('orders')];
    render();
    return { destroy: () => offs.forEach((f) => f()) };
  },
});
