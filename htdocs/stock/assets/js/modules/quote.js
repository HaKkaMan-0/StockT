/* 商品資訊列：目前股票的代號、名稱、價格、漲跌、開高低、量、漲跌停、更新時間（超過 2 分鐘標「資料延遲」）。可輸入代號換股票。 */
Modules.register('quote', {
  title: '商品資訊列',
  header: false,
  mount(body) {
    const { el, price, signed, tone, money, arrow } = U;
    const input = el('input', { class: 'q-input', placeholder: '代號', maxlength: 7, 'aria-label': '輸入股票代號' });
    const form = el('form', { class: 'q-search', onsubmit: (e) => {
      e.preventDefault();
      const s = input.value.trim().toUpperCase();
      if (!U.validSymbol(s)) { input.classList.add('bad'); return; }
      input.classList.remove('bad');
      input.value = '';
      input.blur();
      Store.set('symbol', s);
    } }, input);
    const sym = el('span', { class: 'q-symbol' });
    const name = el('span', { class: 'q-name' });
    const mock = el('span', { class: 'ds mock', title: '沒有設定富果金鑰，價格是程式產生的模擬資料', hidden: true }, '模擬行情');
    const last = el('span', { class: 'q-last' }, '—');
    const chg = el('span', { class: 'q-chg' });
    const meta = el('div', { class: 'q-meta muted' });
    const badges = el('div', { class: 'q-badges' });
    body.append(el('div', { class: 'quote-mod' }, form, el('div', { class: 'q-main' }, sym, name, mock, last, chg), meta, badges));

    function render() {
      const q = Store.get('quote');
      const st = Store.get('status') || {};
      sym.textContent = Store.get('symbol') || '';
      name.textContent = q?.name || Store.get('symbolName') || '';
      last.textContent = price(q?.price, q?.symbol);
      last.className = 'q-last ' + tone(q?.change);
      chg.textContent = q && q.change !== null ? `${arrow(q.change, U.decimals(q.price ?? 0, q.symbol))}（${signed(q.change_pct, 2)}%）` : '';
      mock.hidden = q?.source !== 'mock';
      chg.className = 'q-chg ' + tone(q?.change);
      meta.replaceChildren(
        ...[['開', q?.open], ['高', q?.high], ['低', q?.low], ['昨收', q?.prev_close]].map(([k, v]) => el('span', {}, k, ' ', el('b', {}, price(v, q?.symbol)))),
        el('span', {}, '量 ', el('b', {}, money(q?.volume)), ' 張'),
        el('span', {}, '漲停 ', el('b', { class: 'up' }, price(q?.limit_up, q?.symbol)), ' 跌停 ', el('b', { class: 'down' }, price(q?.limit_down, q?.symbol))),
      );
      // 資料狀態（美術規範）：延遲才顯示 .ds.stale；worker 停止時由頁面頂端橫幅統一提示
      const b = [];
      if (q && q.stale && !Store.get('feedDown')) b.push(el('span', { class: 'ds stale' }, `延遲 · ${q.updated.slice(0, 5)} 更新`));
      else if (q) b.push(el('span', { class: 'muted tiny num' }, `${q.updated} 更新`));
      else if (!Store.get('feedDown')) b.push(el('span', { class: 'muted tiny' }, '資料準備中…'));
      badges.replaceChildren(...b);
    }
    const offs = [Store.on('quote', render), Store.on('status', render), Store.on('symbol', render), Store.on('feedDown', render)];
    render();
    return { destroy: () => offs.forEach((f) => f()) };
  },
});
