/* d-sectors 追蹤板塊摘要（art 1-7、tech 1.7）：每板塊一欄、等距展開（最多 7 欄），欄頭連熱力圖，per_sector 個等大方塊連看盤。 */
Modules.register('d-sectors', {
  title: '追蹤板塊',
  mount(body, ctx) {
    const { el } = U;
    const right = D.headRight(ctx);
    const date = el('span', { class: 'tx3', hidden: true });
    const stale = el('span', { class: 'ds stale', hidden: true }, '延遲');
    let data = null;
    const info = D.info(() => {
      if (!data) return [];
      const l = [`只含追蹤的 ${data.sector_count} 個板塊、每板塊 ${data.per_sector} 檔上市代表股（依前一交易日成交值挑選）`];
      if (data.per_sector < 10) l.push(`追蹤超過 5 個板塊時，每板塊減為 ${data.per_sector} 檔，總數維持 50 檔內，更新速度不變`);
      l.push('不含上櫃：上櫃的免費盤後資料來源尚未確認', '代表股等權平均，非官方類股指數');
      return l;
    }, '追蹤板塊說明');
    right.append(stale, date, info, el('a', { href: 'heatmap.php' }, '完整熱力圖 ›'));
    body.append(D.skeleton(3));

    function fits(w, s) { return s.length; }
    function tileText(t, w, h, tile) {
      // art 1-7：高 < 24 或寬 < 40 不放字；代號 → 漲跌 → 名稱
      if (h < 24 || w < 40) return;
      const fs = h >= 34 && w >= 120 ? 13 : 12;
      tile.style.fontSize = fs + 'px';
      const em = fs;
      let room = w - 10 - (t.state === 'stale' ? 12 : 0);
      const code = t.symbol;
      room -= code.length * 0.62 * em;
      if (room < 0) return;
      tile.appendChild(el('span', { class: 'c' }, code));
      const full = D.tilePct(t, false);
      const short = t.level === 'ul' || t.level === 'dl' ? D.tilePct(t, true) : D.tilePct(t, true);
      const widthOf = (s) => [...s].reduce((a, ch) => a + (/[一-鿿▲▼]/.test(ch) ? 1 : 0.6) * em, 0);
      let pct = null;
      if (widthOf(full) + 6 <= room) pct = full; else if (widthOf(short) + 6 <= room) pct = short;
      if (pct !== null) room -= widthOf(pct) + 6;
      if (room >= 2 * em + 6) tile.appendChild(el('span', { class: 'n' }, t.name));
      if (pct !== null) tile.appendChild(el('span', { class: 'p' }, pct));
    }
    function render() {
      if (!data) return;
      date.hidden = data.mode !== 'eod';
      date.textContent = `${D.mmdd(data.trade_date)} 收盤`;
      stale.hidden = !data.sectors.some((s) => s.stale > 0) || Store.get('feedDown');
      if (!data.sector_count) {
        body.replaceChildren(D.empty('', [`還沒有追蹤板塊，到設定頁選最多 ${data.sector_max} 個 ›`, 'settings.php#sectors']));
        return;
      }
      const W = body.clientWidth;
      const H = body.clientHeight;
      const n = data.sectors.length;
      let cols = n;
      if ((W - (n - 1) * 8) / n < 72) cols = Math.max(1, Math.min(n, Math.floor((W + 8) / 80)));
      const rowsN = Math.ceil(n / cols);
      const colH = (H - (rowsN - 1) * 8) / rowsN;
      const colW = (W - (cols - 1) * 8) / cols;
      const per = Math.max(1, data.per_sector);
      const th = Math.max(8, Math.floor((colH - 40 - 2 - (per - 1) * 2) / per));
      const grid = el('div', { class: 'dsg', style: `grid-template-columns:repeat(${cols},minmax(0,1fr))` });
      data.sectors.forEach((s) => {
        const counts = `▲${s.up} ▼${s.down} ＝${s.flat}`;
        const head = el('a', { class: 'dsl', href: `heatmap.php?sector=${s.code}`, title: s.name, 'aria-label': `${s.name}，平均${s.avg_pct > 0 ? '上漲' : s.avg_pct < 0 ? '下跌' : ''} ${D.spct(s.avg_pct)}，上漲 ${s.up} 檔、下跌 ${s.down} 檔、平盤 ${s.flat} 檔` },
          el('span', { class: 'nm' }, s.name),
          el('span', { class: 'av' }, el('span', { class: D.tone(s.avg_pct) }, s.avg_pct === null ? '—' : D.apct(s.avg_pct)), colW >= 150 ? el('span', { class: 'cnt' }, counts) : null));
        const col = el('div', { class: 'dsx', role: 'group', 'aria-label': s.name }, head);
        s.t.forEach((t) => {
          const tile = el('a', { class: `hm-tile dsk hm-${t.level}${t.state === 'stale' ? ' hm-stale' : ''}`, href: `index.php?symbol=${encodeURIComponent(t.symbol)}`, tabindex: '-1', style: `--th:${th}px`, title: D.tileLabel(t, data.mode === 'eod'), 'aria-label': D.tileLabel(t, data.mode === 'eod') });
          tileText(t, colW, th, tile);
          if (t.state === 'stale' && th >= 24 && colW >= 24) tile.appendChild(D.clock());
          col.appendChild(tile);
        });
        grid.appendChild(col);
      });
      body.replaceChildren(grid);
    }
    const every = () => (data?.mode === 'live' ? 30000 : 600000);
    Poller.every('d-sectors', every, async () => {
      try {
        data = await API.get('heatmap.php?mode=auto&summary=1');
        render();
      } catch (e) {
        if (!data) body.replaceChildren(D.error(() => Poller.now('d-sectors')));
      }
    });
    return { destroy() { Poller.stop('d-sectors'); }, resize: render };
  },
});
