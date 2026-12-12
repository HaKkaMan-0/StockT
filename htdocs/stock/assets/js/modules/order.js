/*
 * 下單區：買／賣、整股／零股、限價／市價（零股只能限價）、價格（升降單位加減、跌停／平盤／漲停）、數量。
 * 顯示可用現金或可賣股數、預估金額與費用。點五檔帶入價格。
 */
Modules.register('order', {
  title: '下單區',
  mount(body) {
    const { el, money, price: fmtPrice } = U;
    const st = { side: 'B', board: 'lot', type: 'LIMIT' };
    const seg = (key, options) => {
      const box = el('div', { class: 'seg order-seg' });
      options.forEach(([v, label, cls]) => box.append(el('button', { type: 'button', class: cls || '', dataset: { v }, onclick: () => { st[key] = v; sync(); } }, label)));
      return box;
    };
    const sideSeg = seg('side', [['B', '買進', 'b'], ['S', '賣出', 's']]);
    const boardSeg = seg('board', [['lot', '整股'], ['odd', '零股']]);
    const typeSeg = seg('type', [['LIMIT', '限價'], ['MARKET', '市價']]);
    const priceIn = el('input', { inputmode: 'decimal', autocomplete: 'off', 'aria-label': '價格' });
    const qtyIn = el('input', { type: 'number', min: 1, step: 1, value: 1, 'aria-label': '數量' });
    const qtyUnit = el('span', { class: 'unit' }, '張');
    const head = el('div', { class: 'order-head' });
    const info = el('div', { class: 'order-info muted tiny' });
    const est = el('div', { class: 'order-est tiny' });
    const submit = el('button', { type: 'submit', class: 'btn order-submit' });
    const note = el('div', { class: 'ord-note', hidden: true });
    const msg = el('div', { class: 'msg', role: 'status' });

    const stepPrice = (dir) => {
      const q = Store.get('quote');
      let p = parseFloat(priceIn.value) || q?.price || 0;
      const sym = Store.get('symbol');
      const t = dir > 0 ? U.tickSize(p, sym) : U.tickSize(p - 1e-9, sym);
      p = U.roundTick(Math.max(0.01, p + dir * t), sym);
      if (q?.limit_up) p = Math.min(p, q.limit_up);
      if (q?.limit_down) p = Math.max(p, q.limit_down);
      priceIn.value = p;
      sync();
    };
    const quick = (label, key) => el('button', { type: 'button', class: 'btn small', onclick: () => {
      const q = Store.get('quote');
      const v = key === 'flat' ? q?.prev_close : q?.[key];
      if (v) { priceIn.value = v; st.type = 'LIMIT'; sync(); }
    } }, label);

    // 精簡排版：預設版面只有 8 列高（約 330px）
    const form = el('form', { class: 'order-form', onsubmit: onSubmit },
      el('div', { class: 'order-top' }, head, info),
      el('div', { class: 'order-row' }, sideSeg, boardSeg),
      el('div', { class: 'order-row' }, typeSeg, el('div', { class: 'order-quick' }, quick('跌停', 'limit_down'), quick('平盤', 'flat'), quick('漲停', 'limit_up'))),
      el('div', { class: 'stepper' }, el('span', { class: 'unit pre' }, '價'),
        el('button', { type: 'button', onclick: () => stepPrice(-1) }, '−'), priceIn, el('button', { type: 'button', onclick: () => stepPrice(1) }, '＋')),
      el('div', { class: 'stepper' }, el('span', { class: 'unit pre' }, '量'),
        el('button', { type: 'button', onclick: () => { qtyIn.value = Math.max(1, (parseInt(qtyIn.value, 10) || 1) - 1); sync(); } }, '−'), qtyIn, qtyUnit,
        el('button', { type: 'button', onclick: () => { qtyIn.value = (parseInt(qtyIn.value, 10) || 0) + 1; sync(); } }, '＋')),
      note, est, submit, msg);
    body.append(form);
    priceIn.addEventListener('input', () => sync());
    qtyIn.addEventListener('input', () => sync());

    function shares() {
      const n = parseInt(qtyIn.value, 10) || 0;
      return st.board === 'lot' ? n * 1000 : n;
    }
        const fee = (amount) => Math.max(Math.floor(amount * 0.001425 + 1e-9), st.board === 'odd' ? 1 : 20);

    function sync() {
      const q0 = Store.get('quote');
      const status = Store.get('status') || {};
      // 審查 T3：報價延遲（或還不是今天的報價）時市價暫停，限價照常
      const marketBlocked = !!q0 && (q0.stale || q0.is_today === false);
      if ((st.board === 'odd' || marketBlocked) && st.type === 'MARKET') st.type = 'LIMIT';
      [[sideSeg, 'side'], [boardSeg, 'board'], [typeSeg, 'type']].forEach(([box, key]) =>
        box.querySelectorAll('button').forEach((b) => b.classList.toggle('active', b.dataset.v === st[key])));
      typeSeg.querySelector('[data-v="MARKET"]').disabled = st.board === 'odd' || marketBlocked;
      note.hidden = !marketBlocked;
      note.textContent = marketBlocked ? '⚠ 報價延遲，市價單暫停，限價單照常' : '';
      const workerDown = status.worker_alive === false;
      priceIn.disabled = st.type === 'MARKET';
      qtyIn.max = st.board === 'lot' ? 499 : 999;
      qtyUnit.textContent = st.board === 'lot' ? '張' : '股';
      // 審查 T3：行情程式停止時不能下單（伺服器也會擋）
      submit.disabled = workerDown;
      submit.textContent = workerDown ? '行情程式停止中，暫停下單' : st.side === 'B' ? '買進' : '賣出';
      submit.className = 'btn order-submit ' + (st.side === 'B' ? 'buy' : 'sell');

      const sym = Store.get('symbol');
      const q = Store.get('quote');
      head.replaceChildren(el('b', {}, sym || ''), ' ', el('span', { class: 'muted' }, q?.name || Store.get('symbolName') || ''), ' ',
        el('span', { class: U.tone(q?.change) }, fmtPrice(q?.price, sym)));
      const acc = Store.get('account');
      const pos = (Store.get('positions') || []).find((p) => p.symbol === sym);
      info.textContent = st.side === 'B'
        ? `可用 ${money(acc?.available)}`
        : `持有 ${(pos?.shares ?? 0).toLocaleString()} 股`;

      const n = shares();
      const p = st.type === 'MARKET' ? (st.side === 'B' ? q?.asks?.[0]?.price ?? q?.price : q?.bids?.[0]?.price ?? q?.price) : parseFloat(priceIn.value);
      if (!n || !p) { est.textContent = ''; return; }
      const amount = Math.round(p * n);
      const f = fee(amount);
      const tax = st.side === 'S' ? Math.floor(amount * (U.isEtf(sym) ? 0.001 : 0.003) + 1e-9) : 0;
      const total = st.side === 'B' ? amount + f : amount - f - tax;
      est.textContent = `${st.type === 'MARKET' ? '約 ' : ''}${money(amount)} 元｜手續費 ${money(f)}${tax ? `｜證交稅 ${money(tax)}` : ''}｜${st.side === 'B' ? '需' : '入帳'} ${money(total)} 元`
        + (st.side === 'B' && st.type === 'MARKET' && q?.limit_up ? `（圈存以漲停 ${fmtPrice(q.limit_up, sym)} 估）` : '');
    }

    async function onSubmit(e) {
      e.preventDefault();
      const body = { action: 'place', symbol: Store.get('symbol'), side: st.side, type: st.type, qty: shares() };
      if (st.type === 'LIMIT') body.price = parseFloat(priceIn.value);
      submit.disabled = true;
      msg.className = 'msg';
      try {
        const o = await API.post('orders.php', body);
        msg.textContent = `${o.status === 'FILLED' ? '已成交' : '已委託'}：${o.side === 'B' ? '買' : '賣'} ${o.symbol} ${o.qty_shares >= 1000 ? o.qty_shares / 1000 + ' 張' : o.qty_shares + ' 股'}`;
        msg.classList.add('ok');
        Trading.refresh();
      } catch (err) {
        msg.textContent = err.message;
        msg.classList.add('err');
      } finally {
        sync();
      }
    }

    let lastSym = null;
    const offs = [
      Store.on('quote', (q) => {
        if (q && Store.get('symbol') !== lastSym) { lastSym = Store.get('symbol'); priceIn.value = q.price ?? ''; }
        sync();
      }),
      Store.on('symbol', () => { priceIn.value = ''; msg.textContent = ''; sync(); }),
      Store.on('orderPrice', (p) => { if (p) { priceIn.value = p; st.type = 'LIMIT'; sync(); } }),
      Store.on('account', sync), Store.on('positions', sync), Store.on('status', sync),
      Trading.use('account'),
    ];
    sync();
    return { destroy: () => offs.forEach((f) => f()) };
  },
});
