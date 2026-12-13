/* h-sectors 板塊排行（art 2-4）：依平均漲跌排序；點一列＝篩選（再點選中列＝清除）；篩選未追蹤板塊時置頂一列。 */
Modules.register('h-sectors', {
  title: '板塊排行',
  mount(body) {
    const { el } = U;
    function row(s, rank, current, extraBadge) {
      const total = s.up + s.down + s.flat || 1;
      const bar = el('span', { class: 'hs-bar', 'aria-hidden': 'true' },
        el('i', { class: 'u', style: `flex:${s.up}` }), el('i', { class: 'f', style: `flex:${s.flat}` }), el('i', { class: 'd', style: `flex:${s.down}` }));
      return el('li', {}, el('button', { class: 'hs-row', type: 'button', 'aria-current': current ? 'true' : null,
        'aria-label': `${s.name}，${D.avgWords(s.avg_pct)}，上漲 ${s.up} 檔、平盤 ${s.flat} 檔、下跌 ${s.down} 檔`,
        onclick: () => {
          if (current) { HM.clearFilter(); HM.announce?.('已清除板塊篩選，顯示全部追蹤板塊'); }
          else { HM.setFilter({ code: s.code, name: s.name, tracked: !extraBadge }); HM.announce?.(`已篩選：${s.name}，熱力圖只顯示這個板塊`); }
        } },
      el('span', { class: 'r1' }, el('span', { class: 'rk' }, rank), el('span', { class: 'nm' }, s.name), extraBadge ? el('span', { class: 'badge-t un' }, '未追蹤') : null,
        el('span', { class: 'av ' + D.tone(s.avg_pct) }, s.avg_pct === null ? '—' : D.apct(s.avg_pct))),
      el('span', { class: 'r2' }, total ? bar : null, `▲${s.up} ＝${s.flat} ▼${s.down}`,
        el('span', { class: 'tv' }, s.trade_value_sum ? `成交值 ${Math.round(s.trade_value_sum / 1e8).toLocaleString('zh-TW')} 億（${D.mmdd(s.trade_value_date)}）` : ''))));
    }
    function render() {
      const s = HM.state;
      const d = s.data;
      if (!d) { body.replaceChildren(s.error ? D.error(() => HM.refresh()) : D.skeleton(6)); return; }
      body.classList.toggle('hs-narrow', body.clientWidth < 300);
      const f = s.filter;
      const list = d.tracked_summary || (f ? [] : d.sectors);
      if (!list.length && !f) {
        body.replaceChildren(D.empty(s.all ? '全部上市產業：請看熱力圖' : '', s.all ? null : [`還沒有追蹤板塊，到設定頁選最多 ${d.sector_max} 個 ›`, 'settings.php#sectors']));
        return;
      }
      const sorted = [...list].sort((a, b) => (b.avg_pct ?? -1e9) - (a.avg_pct ?? -1e9));
      const ul = el('ul', { class: 'hs-list' });
      const untrackedTop = f && d.filter && !d.filter.tracked && d.sectors[0];
      if (untrackedTop) {
        ul.appendChild(row(d.sectors[0], '—', true, true));
        ul.appendChild(el('li', { class: 'hs-sep', role: 'separator' }));
      }
      sorted.forEach((x, i) => ul.appendChild(row(x, i + 1, !!f && f.code === x.code && !untrackedTop, false)));
      body.replaceChildren(ul, el('div', { class: 'hs-foot' }, '代表股等權平均，非官方類股指數'));
    }
    const offs = [HM.on('data', render), HM.on('filter', render)];
    render();
    return { destroy() { offs.forEach((f) => f()); }, resize: render };
  },
});
