/* h-legend 色階圖例（art 2-3）：13 格色票＋沒資料、延遲示意；title 寫目前畫面上的家數（篩選時只算該板塊）。 */
Modules.register('h-legend', {
  title: '色階圖例',
  header: false,
  mount(body) {
    const { el } = U;
    const box = el('div', { class: 'hlg', role: 'list', 'aria-label': '色階圖例' });
    body.appendChild(box);
    const CELLS = [['dl', '跌停', '跌停'], ['d5', '≤−7', '≤ −7%'], ['d4', '−7~−5', '−7% ~ −5%'], ['d3', '−5~−3', '−5% ~ −3%'], ['d2', '−3~−1', '−3% ~ −1%'], ['d1', '−1~0', '−1% ~ 0%'],
      ['flat', '0', '平盤'], ['u1', '0~+1', '0% ~ +1%'], ['u2', '+1~+3', '+1% ~ +3%'], ['u3', '+3~+5', '+3% ~ +5%'], ['u4', '+5~+7', '+5% ~ +7%'], ['u5', '≥+7', '≥ +7%'], ['ul', '漲停', '漲停']];
    function render() {
      const d = HM.state.data;
      const counts = {};
      let stale = 0;
      (d?.sectors || []).forEach((s) => s.tiles.forEach((t) => { counts[t.level] = (counts[t.level] || 0) + 1; if (t.state === 'stale') stale++; }));
      const cell = (cls, text, title, extra) => el('span', { class: `hm-tile hm-${cls}${extra || ''}`, role: 'listitem', title, 'aria-label': title }, text);
      const items = CELLS.map(([lv, t, full]) => cell(lv, t, `${full}：${counts[lv] || 0} 檔`));
      items.push(el('span', { class: 'gap' }), cell('na', '沒資料', `沒資料：${counts.na || 0} 檔`));
      const st = cell('u2', '延遲', `延遲：${stale} 檔`, ' hm-stale hlg-stale');
      st.appendChild(D.clock());
      items.push(st);
      const sizeCode = (d?.notes || []).find((n) => n.startsWith('size_'));
      if (d && sizeCode && body.clientWidth >= 912) {
        const t = sizeCode === 'size_equal' ? '面積：等面積' : sizeCode === 'size_day_value' ? `面積：當日成交值（${D.mmdd(d.size_basis_date)}），取平方根` : `面積：前一交易日成交值（${D.mmdd(d.size_basis_date)}），取平方根`;
        items.push(el('span', { class: 'sz', title: t }, t));
      }
      box.replaceChildren(...items);
    }
    const off = HM.on('data', render);
    render();
    return { destroy: off, resize: render };
  },
});
