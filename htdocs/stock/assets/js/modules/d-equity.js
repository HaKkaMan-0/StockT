/* d-equity 資產走勢（art 1-2、tech 1.2）：equity.php?range=，inline SVG（高於起始 --up、低於 --down，交叉點切段）。 */
Modules.register('d-equity', {
  title: '資產走勢',
  mount(body, ctx) {
    const { el } = U;
    const NS = 'http://www.w3.org/2000/svg';
    const ranges = [['1w', '1週'], ['1m', '1月'], ['3m', '3月'], ['all', '全部']];
    let range = '1m';
    let pick = () => {};
    let data = null;
    let nowEq = null; // 今天的點跟著帳戶 5／30 秒更新
    const chips = el('span', { class: 'hd-chips', role: 'group', 'aria-label': '區間' });
    ranges.forEach(([k, t]) => chips.appendChild(el('button', { type: 'button', 'aria-pressed': String(k === range), onclick: () => pick(k) }, t)));
    const errMark = el('span', { class: 'danger', hidden: true, title: '' }, '⚠');
    D.headRight(ctx).append(errMark, chips);
    body.append(D.skeleton(3));

    const svgEl = (tag, attrs) => {
      const n = document.createElementNS(NS, tag);
      for (const k in attrs) n.setAttribute(k, attrs[k]);
      return n;
    };

    function render() {
      if (!data) return;
      const W = Math.max(120, body.clientWidth);
      const H = Math.max(110, body.clientHeight - 20);
      const start = data.start;
      const pts = data.points.map((p) => ({ date: p.date, eq: p.equity, partial: p.partial }));
      const now = data.now ? { date: (data.now.at || '').slice(0, 10), eq: nowEq ?? data.now.equity, partial: 0, now: true } : null;
      const series = [{ date: start.date, eq: start.equity, partial: 0, start: true }, ...pts.filter((p) => p.date > start.date || (p.date === start.date && start.reason === 'range'))];
      if (now) series.push(now);
      const base = data.initial_cash;
      const last = series[series.length - 1];
      const diff = last.eq - start.equity;
      const top = el('div', { class: 'eq-top' }, el('span', { class: 'tx2' }, '區間 '), el('span', { class: D.tone(diff) }, `${D.smoney(diff)}（${D.spct(start.equity ? (diff / start.equity) * 100 : 0)}）`));
      // 座標
      const padR = 64, padB = 16, padT = 6;
      const t0 = Date.parse(series[0].date);
      const t1 = Math.max(Date.parse(last.date), t0 + 864e5);
      const vals = series.map((p) => p.eq).concat([base]);
      let lo = Math.min(...vals), hi = Math.max(...vals);
      if (hi - lo < 1000) { lo -= 500; hi += 500; }
      const pad = (hi - lo) * 0.1;
      lo -= pad; hi += pad;
      const X = (d) => ((Date.parse(d) - t0) / (t1 - t0)) * (W - padR);
      const Y = (v) => padT + (1 - (v - lo) / (hi - lo)) * (H - padT - padB);
      const svg = svgEl('svg', { class: 'eq-svg', width: W, height: H, viewBox: `0 0 ${W} ${H}`, role: 'img', 'aria-label': `資產走勢，區間 ${D.smoney(diff)}` });
      // 格線與 Y 軸
      for (let i = 0; i <= 3; i++) {
        const v = lo + ((hi - lo) * i) / 3;
        svg.append(svgEl('line', { x1: 0, x2: W - padR, y1: Y(v), y2: Y(v), stroke: 'var(--line)', 'stroke-dasharray': '2 4' }));
        const tx = svgEl('text', { x: W - padR + 4, y: Y(v) + 4 });
        tx.textContent = Math.round(v).toLocaleString('zh-TW');
        svg.append(tx);
      }
      // 基準線（起始資金）
      svg.append(svgEl('line', { x1: 0, x2: W - padR, y1: Y(base), y2: Y(base), stroke: 'var(--text-3)', 'stroke-dasharray': '3 3' }));
      const bt = svgEl('text', { x: W - padR - 4, y: Y(base) - 4, 'text-anchor': 'end' });
      bt.textContent = `起始 ${D.money(base)}`;
      svg.append(bt);
      // X 軸日期（頭、尾、中間）
      // X 軸日期：頭、尾，中間有空間才放（不重疊）
      const marks = [[series[0], 'start'], [last, 'end']];
      const mid = series[Math.floor(series.length / 2)];
      if (series.length > 2 && X(mid.date) - X(series[0].date) > 60 && X(last.date) - X(mid.date) > 60) marks.splice(1, 0, [mid, 'middle']);
      if (marks.length === 2 && X(last.date) - X(series[0].date) < 50) marks.pop();
      marks.forEach(([p, anchor]) => {
        const tx = svgEl('text', { x: anchor === 'end' ? W - padR : anchor === 'start' ? 0 : X(p.date), y: H - 2, 'text-anchor': anchor });
        tx.textContent = D.mmdd(p.date);
        svg.append(tx);
      });
      if (!pts.length) {
        // 空狀態：start 與 now 兩點虛線
        svg.append(svgEl('line', { x1: X(series[0].date), y1: Y(series[0].eq), x2: X(last.date), y2: Y(last.eq), stroke: 'var(--text-2)', 'stroke-dasharray': '4 4', 'stroke-width': 1.5 }));
        [series[0], last].forEach((p) => svg.append(svgEl('circle', { cx: X(p.date), cy: Y(p.eq), r: 3, fill: 'var(--text-2)' })));
        const m = svgEl('text', { x: (W - padR) / 2, y: Math.max(padT + 14, Y(base) - 28), 'text-anchor': 'middle', class: 'eq-empty' });
        m.textContent = '每天收盤後記一筆，明天起會有走勢';
        svg.append(m);
      } else {
        // 折線＋填色（在和基準線的交叉點切段）
        for (let i = 1; i < series.length; i++) {
          const a = series[i - 1], b = series[i];
          const segs = [];
          const da = a.eq - base, db = b.eq - base;
          if (da * db < 0) {
            const r = da / (da - db);
            const xm = X(a.date) + (X(b.date) - X(a.date)) * r;
            segs.push([X(a.date), a.eq, xm, base, da]);
            segs.push([xm, base, X(b.date), b.eq, db]);
          } else segs.push([X(a.date), a.eq, X(b.date), b.eq, da + db]);
          segs.forEach(([x1, v1, x2, v2, s]) => {
            const up = s >= 0;
            svg.append(svgEl('path', { d: `M${x1},${Y(base)}L${x1},${Y(v1)}L${x2},${Y(v2)}L${x2},${Y(base)}Z`, fill: up ? 'var(--up-bg)' : 'var(--down-bg)' }));
            svg.append(svgEl('line', { x1, y1: Y(v1), x2, y2: Y(v2), stroke: up ? 'var(--up)' : 'var(--down)', 'stroke-width': 1.5 }));
          });
        }
        series.forEach((p) => {
          if (p.start) return;
          const col = p.eq >= base ? 'var(--up)' : 'var(--down)';
          svg.append(svgEl('circle', p.partial > 0
            ? { cx: X(p.date), cy: Y(p.eq), r: 3, fill: 'var(--panel)', stroke: col, 'stroke-width': 1.5 }
            : { cx: X(p.date), cy: Y(p.eq), r: 3, fill: col }));
        });
      }
      // 最後一點的數字（--panel 小底塊上）
      // 起始資金標籤放在基準線下方，最後一點的數字放在 --panel 小底塊上（不壓填色、不和起始標籤重疊）
      bt.setAttribute('y', Y(base) + 13);
      const lx = Math.min(W - padR - 4, X(last.date));
      const ly = Y(last.eq) - 8 < padT + 10 ? Y(last.eq) + 16 : Y(last.eq) - 8;
      const label = svgEl('text', { x: lx - 4, y: ly, 'text-anchor': 'end', style: `font-size:12px;font-weight:600;fill:var(--${last.eq > base ? 'up' : last.eq < base ? 'down' : 'flat'})` });
      label.textContent = D.money(last.eq);
      svg.append(label);
      requestAnimationFrame(() => {
        try {
          const bb = label.getBBox();
          const bg = svgEl('rect', { x: bb.x - 3, y: bb.y - 1, width: bb.width + 6, height: bb.height + 2, rx: 3, fill: 'var(--panel)' });
          svg.insertBefore(bg, label);
        } catch (e) { /* 不在畫面上時 getBBox 會失敗 */ }
      });
      // hover 十字線
      const cross = svgEl('line', { y1: 0, y2: H - padB, stroke: 'var(--text-3)', 'stroke-dasharray': '2 2', visibility: 'hidden' });
      svg.append(cross);
      svg.addEventListener('mousemove', (e) => {
        const r = svg.getBoundingClientRect();
        const x = e.clientX - r.left;
        let best = series[0];
        series.forEach((p) => { if (Math.abs(X(p.date) - x) < Math.abs(X(best.date) - x)) best = p; });
        cross.setAttribute('x1', X(best.date)); cross.setAttribute('x2', X(best.date)); cross.setAttribute('visibility', 'visible');
        const d = best.eq - start.equity;
        D.tip.show(e, [best.now ? `今天 ${D.mmdd(best.date)}` : D.mmdd(best.date), `總資產 ${D.money(best.eq)}`, `相對起始 ${D.smoney(d)}`, best.partial > 0 ? `有 ${best.partial} 檔用的是收盤前最後報價` : '']);
      });
      svg.addEventListener('mouseleave', () => { cross.setAttribute('visibility', 'hidden'); D.tip.hide(); });
      body.replaceChildren(top, svg);
    }

    let busy = false;
    let again = false;
    pick = (k) => { range = k; [...chips.children].forEach((b, i) => b.setAttribute('aria-pressed', String(ranges[i][0] === k))); if (busy) again = true; else Poller.now('d-equity'); };
    Poller.every('d-equity', 600000, async () => {
      busy = true;
      const want = range;
      try {
        const d = await API.get(`equity.php?range=${want}`);
        if (want !== range) { again = true; return; } // 請求中切了區間：丟掉舊的
        data = d;
        nowEq = null;
        errMark.hidden = true;
        render();
      } catch (e) {
        if (!data) body.replaceChildren(D.error(() => Poller.now('d-equity')));
        else { errMark.hidden = false; errMark.title = e.message; }
      } finally {
        busy = false;
        if (again) { again = false; setTimeout(() => Poller.now('d-equity'), 0); }
      }
    });
    const off = Store.on('account', (a) => { if (data?.now) { nowEq = a.equity; render(); } });
    const release = Trading.use('account', { quotes: true });
    return { destroy() { Poller.stop('d-equity'); off(); release(); }, resize: render };
  },
});
