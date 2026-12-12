/* 商品資訊列：目前股票的代號、名稱、價格、漲跌、開高低、量、漲跌停、更新時間（超過 2 分鐘標「資料延遲」）。可輸入代號換股票。 */
Modules.register('quote', {
  title: '商品資訊列',
  header: false,
  mount(body) {
    const { el, price, signed, tone, money } = U;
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
    const last = el('span', { class: 'q-last' }, '—');
    const chg = el('span', { class: 'q-chg' });
    const meta = el('div', { class: 'q-meta muted' });
    const badges = el('div', { class: 'q-badges' });
    body.append(el('div', { class: 'quote-mod' }, form, el('div', { class: 'q-main' }, sym, name, last, chg), meta, badges));

    function render() {
      const q = Store.get('quote');
      const st = Store.get('status') || {};
      sym.textContent = Store.get('symbol') || '';
      name.textContent = q?.name || Store.get('symbolName') || '';
      last.textContent = price(q?.price, q?.symbol);
      last.className = 'q-last ' + tone(q?.change);
      chg.textContent = q && q.change !== null ? `${signed(q.change, 2)}（${signed(q.change_pct, 2)}%）` : '';
      chg.className = 'q-chg ' + tone(q?.change);
      meta.replaceChildren(
        ...[['開', q?.open], ['高', q?.high], ['低', q?.low], ['昨收', q?.prev_close]].map(([k, v]) => el('span', {}, k, ' ', el('b', {}, price(v, q?.symbol)))),
        el('span', {}, '量 ', el('b', {}, money(q?.volume)), ' 張'),
        el('span', {}, '漲停 ', el('b', { class: 'up' }, price(q?.limit_up, q?.symbol)), ' 跌停 ', el('b', { class: 'down' }, price(q?.limit_down, q?.symbol))),
      );
      const b = [];
      if (q) b.push(el('span', { class: 'badge' + (q.stale ? ' warn' : '') }, q.stale ? `資料延遲（${q.updated}）` : `更新 ${q.updated}`));
      else b.push(el('span', { class: 'badge warn' }, st.worker_alive === false ? '等待 worker 啟動' : '資料準備中…'));
      if (q?.source === 'mock') b.push(el('span', { class: 'badge', title: '沒有設定富果金鑰，價格是程式產生的模擬資料' }, '模擬行情'));
      badges.replaceChildren(...b);
    }
    const offs = [Store.on('quote', render), Store.on('status', render), Store.on('symbol', render)];
    render();
    return { destroy: () => offs.forEach((f) => f()) };
  },
});
