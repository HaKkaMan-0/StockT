/* 自選股：點一下換目前股票；拖曳排序；× 移除。報價每 60 秒讀一次快取（只有這個模組在版面上才會抓）。 */
Modules.register('watchlist', {
  title: '自選股',
  mount(body) {
    const { el, price, signed, tone } = U;
    const input = el('input', { placeholder: '代號，例如 2330', maxlength: 7 });
    const msg = el('span', { class: 'msg tiny' });
    const list = el('ul', { class: 'wl-list' });
    body.append(el('form', { class: 'wl-add', onsubmit: async (e) => {
      e.preventDefault();
      const s = input.value.trim().toUpperCase();
      if (!U.validSymbol(s)) { msg.textContent = '代號格式不對'; return; }
      try {
        rows = await API.post('watchlist.php', { action: 'add', symbol: s });
        input.value = '';
        msg.textContent = '';
        render();
        Poller.now('watchlist-quotes');
      } catch (err) { msg.textContent = err.message; }
    } }, input, el('button', { class: 'btn small', type: 'submit' }, '加入')), msg, list);

    let rows = [];
    let quotes = {};
    let dragging = null;

    function render() {
      const cur = Store.get('symbol');
      list.replaceChildren(...rows.map((r) => {
        const q = quotes[r.symbol];
        return el('li', { class: r.symbol === cur ? 'active' : '', draggable: 'true', dataset: { symbol: r.symbol }, onclick: () => Store.set('symbol', r.symbol) },
          el('div', { class: 'wl-name' }, el('b', {}, r.symbol), ' ', el('span', { class: 'muted' }, q?.name || r.name || '')),
          el('div', { class: 'wl-price ' + tone(q?.change) }, price(q?.price, r.symbol), el('small', {}, q?.change_pct === null || q?.change_pct === undefined ? '' : signed(q.change_pct, 2) + '%')),
          el('button', { class: 'wl-remove', type: 'button', title: '移除', 'aria-label': `移除 ${r.symbol}`, onclick: async (ev) => {
            ev.stopPropagation();
            rows = await API.post('watchlist.php', { action: 'remove', symbol: r.symbol });
            render();
          } }, '×'));
      }));
    }

    list.addEventListener('dragstart', (e) => { dragging = e.target.closest('li'); dragging?.classList.add('dragging'); });
    list.addEventListener('dragover', (e) => {
      e.preventDefault();
      const over = e.target.closest('li');
      if (!dragging || !over || over === dragging) return;
      const r = over.getBoundingClientRect();
      list.insertBefore(dragging, e.clientY > r.top + r.height / 2 ? over.nextSibling : over);
    });
    list.addEventListener('dragend', async () => {
      dragging?.classList.remove('dragging');
      dragging = null;
      rows = await API.post('watchlist.php', { action: 'reorder', symbols: [...list.children].map((li) => li.dataset.symbol) });
      render();
    });

    (async () => {
      rows = await API.get('watchlist.php');
      render();
      // 審查 D3：每分鐘花在自選股的富果呼叫不超過 20 次 → 檔數多就放慢（worker 端也有同樣上限）
      const every = () => {
        const perMin = Math.max(1, Math.ceil(rows.length / 20));
        return Store.get('status')?.market_open ? perMin * 60000 : Math.max(300000, perMin * 60000);
      };
      Poller.every('watchlist-quotes', every, async () => {
        if (!rows.length) return;
        const d = await API.get('quote.php?symbols=' + rows.map((r) => r.symbol).join(','));
        quotes = d.quotes;
        render();
      });
    })();
    const off = Store.on('symbol', render);
    return { destroy() { off(); Poller.stop('watchlist-quotes'); } };
  },
});
