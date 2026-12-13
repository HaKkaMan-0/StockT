/* d-alloc 持股配置（art 1-3、tech 1.3）：100% 橫條＋圖例；個股／板塊；前 4 名＋其他＋現金；分母 equity。 */
Modules.register('d-alloc', {
  title: '持股配置',
  mount(body, ctx) {
    const { el } = U;
    let by = 'stock';
    const modes = [['stock', '個股'], ['sector', '板塊']];
    const chips = el('span', { class: 'hd-chips', role: 'group', 'aria-label': '配置依據' });
    modes.forEach(([k, t]) => chips.appendChild(el('button', { type: 'button', 'aria-pressed': String(k === by), onclick: () => { by = k; [...chips.children].forEach((b, i) => b.setAttribute('aria-pressed', String(modes[i][0] === k))); render(); } }, t)));
    const errMark = el('span', { class: 'danger', hidden: true }, '⚠');
    D.headRight(ctx).append(errMark, chips);
    body.append(D.skeleton(3));
    let acct = null;
    let pos = null;
    const offErr = D.accountErrors(body, errMark, () => acct !== null);
    const COLORS = ['var(--s1)', 'var(--s2)', 'var(--s3)', 'var(--s4)'];

    function render() {
      if (!acct || !pos) return;
      const eq = acct.equity || 1;
      const priced = pos.filter((p) => p.price !== null && p.market_value !== null);
      const unpriced = pos.length - priced.length;
      let groups;
      if (by === 'stock') {
        groups = priced.map((p) => ({ key: p.symbol, code: p.symbol, name: p.name, v: p.market_value }));
      } else {
        const m = new Map();
        priced.forEach((p) => {
          const g = m.get(p.industry_code) || { key: p.industry_code, code: '', name: p.industry_name, v: 0 };
          g.v += p.market_value;
          m.set(p.industry_code, g);
        });
        groups = [...m.values()];
      }
      groups.sort((a, b) => b.v - a.v);
      const segs = groups.slice(0, 4).map((g, i) => ({ ...g, color: COLORS[i] }));
      if (groups.length > 4) {
        const rest = groups.slice(4);
        segs.push({ key: 'other', code: '', name: `其他 ${rest.length} ${by === 'stock' ? '檔' : '個板塊'}`, v: rest.reduce((s, g) => s + g.v, 0), color: 'var(--text-3)' });
      }
      segs.push({ key: 'cash', code: '', name: '現金', v: acct.cash, cash: true });
      const bar = el('div', { class: 'al-bar', role: 'img', 'aria-label': segs.map((s) => `${s.code ? s.code + ' ' : ''}${s.name} ${((s.v / eq) * 100).toFixed(1)}%`).join('、') },
        ...segs.filter((s) => s.v > 0).map((s) => el('i', { class: s.cash ? 'al-cash' : '', style: `flex:${s.v} 0 0;${s.cash ? '' : `background:${s.color}`}` })));
      const list = el('ul', { class: 'al-list' }, ...segs.map((s) => el('li', {},
        el('span', { class: 'sw' + (s.cash ? ' al-cash' : ''), style: s.cash ? '' : `background:${s.color}` }),
        el('span', { class: 'nm' }, s.code ? el('b', {}, s.code) : null, s.code ? ' ' : '', el('span', { style: s.code ? '' : 'color:var(--text)' }, s.name)),
        el('span', { class: 'pc' }, `${((s.v / eq) * 100).toFixed(1)}%`),
        el('span', { class: 'amt' }, D.money(s.v)))));
      const notes = [];
      if (!pos.length) notes.push(el('div', { class: 'foot' }, '目前沒有持股，全部是現金'));
      if (unpriced > 0) notes.push(el('div', { class: 'foot' }, `${unpriced} 檔沒有報價，未列入`));
      body.replaceChildren(bar, list, ...notes);
    }
    const off1 = Store.on('account', (a) => { acct = a; render(); });
    const off2 = Store.on('positions', (p) => { pos = p; render(); });
    const release = Trading.use('account', { quotes: true });
    return { destroy() { off1(); off2(); offErr(); release(); }, resize: render };
  },
});
