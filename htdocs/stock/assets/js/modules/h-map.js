/*
 * h-map 熱力圖主體（art 2-2、4、5；tech 2.4、2.6.6）：DOM 絕對定位的 <a> 方塊（level／state class、延遲紋與時鐘），
 * 區頭 <button>（點＝篩選、再點＝清除），兩層 squarified treemap（treemap.js）。
 * 報價更新只換 class 與文字，不重排、不搶焦點；結構（板塊、方塊、面積、尺寸）變了才重排。
 * 點方塊：有 h-detail 時單擊選取、雙擊／Enter 到看盤；Space 選取；方向鍵、Home／End、PageUp／PageDown 移動（roving tabindex）。
 */
Modules.register('h-map', {
  title: '熱力圖主體',
  mount(body, ctx) {
    const { el } = U;
    const map = el('div', { class: 'hm-map' });
    const skip = el('a', { class: 'hm-skip', href: '#', onclick: (e) => { e.preventDefault(); document.querySelector('.mod[data-id="h-sectors"] button')?.focus(); } }, '跳到板塊排行');
    body.append(skip, map);
    let tiles = new Map();   // symbol → {a, tile, rect, sector}
    let order = [];          // 方塊（鍵盤順序）
    let structKey = '';
    let focusSym = null;

    const eod = () => HM.state.data?.mode === 'eod';
    /** 方塊上的字（art 4.3）：回傳 [代號字級, 名稱字級, 漲跌字級] 或 null */
    // art 4.3：由大到小試；代號＋10 或漲跌＋10 放不下就往下一級（實際字寬），代號與漲跌不截斷
    const LEVELS = [[200, 110, 20, 15, 15], [120, 64, 16, 13, 13], [96, 54, 13, 12, 12], [56, 40, 13, 0, 12], [40, 24, 12, 0, 0]];
    function textLevel(w, h, t) {
      const room = w - 10 - (t.state === 'stale' ? 12 : 0);
      const pct = D.tilePctFor(t, w);
      for (const [mw, mh, c, n, p] of LEVELS) {
        if (w < mw || h < mh) continue;
        if (D.textWidth(t.symbol, c, 600) > room) continue;
        if (p && D.textWidth(pct, p, 500) > room) continue;
        return [c, n, p, pct];
      }
      return null;
    }
    function fillTile(a, t, rect) {
      const cls = `hm-tile hm-${t.level}${t.state === 'stale' ? ' hm-stale' : ''}`;
      if (a.className !== cls) a.className = cls;
      const label = D.tileLabel(t, eod());
      a.setAttribute('aria-label', label);
      a.removeAttribute('title');
      a.replaceChildren();
      const lv = textLevel(rect.w, rect.h, t);
      if (lv) {
        a.appendChild(el('span', { class: 'l c', style: `font-size:${lv[0]}px` }, t.symbol));
        if (lv[1]) a.appendChild(el('span', { class: 'l n', style: `font-size:${lv[1]}px` }, t.name));
        if (lv[2]) a.appendChild(el('span', { class: 'l p', style: `font-size:${lv[2]}px` }, lv[3]));
      }
      if (t.state === 'stale' && rect.w >= 24 && rect.h >= 24) a.appendChild(D.clock());
      if (HM.state.selected === t.symbol) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
    }
    function othersTile(o, sector, rect) {
      // 「其他 n 檔」點了＝該板塊切到全部（top=0）；盤中篩選未追蹤板塊時不送 top（盤後控制不出現），所以不能點
      const canExpand = HM.state.data?.mode_reason !== 'untracked';
      const a = el(canExpand ? 'a' : 'span', { class: 'hm-tile hm-flat', href: canExpand ? '#' : null, style: `left:${rect.x}px;top:${rect.y}px;width:${rect.w}px;height:${rect.h}px`, tabindex: canExpand ? '-1' : null,
        'aria-label': `${sector.name} 其他 ${o.count} 檔，平均 ${D.spct(o.avg_pct)}${canExpand ? '；按一下看全部' : ''}`,
        onclick: canExpand ? (e) => { e.preventDefault(); HM.state.mode = HM.state.mode || 'eod'; HM.state.top = 0; HM.setFilter({ code: sector.code, name: sector.name, tracked: HM.state.data?.filter ? HM.state.data.filter.tracked : true }); } : null });
      if (rect.w >= 40 && rect.h >= 24) a.append(el('span', { class: 'l c', style: 'font-size:12px' }, `其他 ${o.count} 檔`), rect.h >= 40 ? el('span', { class: 'l p', style: 'font-size:12px' }, D.spct(o.avg_pct)) : '');
      a.addEventListener('mousemove', (e) => D.tip.show(e, [`${sector.name} 其他 ${o.count} 檔`, `平均 ${D.spct(o.avg_pct)}`, `成交值 ${D.yi(o.trade_value_sum)}`]));
      a.addEventListener('mouseleave', () => D.tip.hide());
      return a;
    }
    function tipLines(t) {
      const lines = [`${t.symbol} ${t.name}`];
      if (t.no_data) lines.push(D.NO_DATA[t.no_data_reason] || '無今日資料');
      else lines.push(`${U.price(t.price, t.symbol)}　${D.tilePct(t, false)}`);
      if (t.trade_value !== null && t.trade_value !== undefined) lines.push(`成交值 ${D.yi(t.trade_value)}（${D.mmdd(t.trade_value_date)}）`);
      if (t.updated_at) lines.push(`更新 ${t.updated_at.slice(11, 19)}`);
      return lines;
    }
    const go = (sym) => { location.href = `index.php?symbol=${encodeURIComponent(sym)}`; };
    function select(sym) {
      HM.select(sym);
      tiles.forEach((x) => { if (x.tile.symbol === sym) x.a.setAttribute('aria-current', 'true'); else x.a.removeAttribute('aria-current'); });
    }
    function setFocus(sym, move = true) {
      tiles.forEach((x, s) => x.a.setAttribute('tabindex', s === sym ? '0' : '-1'));
      focusSym = sym;
      if (move) tiles.get(sym)?.a.focus();
    }
    function nearest(from, dir) {
      const c = (r) => [r.x + r.w / 2, r.y + r.h / 2];
      const [fx, fy] = c(from.rect);
      let best = null, bestD = Infinity;
      order.forEach((x) => {
        if (x === from) return;
        const [x2, y2] = c(x.rect);
        const dx = x2 - fx, dy = y2 - fy;
        const ok = dir === 'ArrowRight' ? dx > 0 : dir === 'ArrowLeft' ? dx < 0 : dir === 'ArrowDown' ? dy > 0 : dy < 0;
        if (!ok) return;
        const dist = Math.hypot(dx, dy);
        if (dist < bestD) { bestD = dist; best = x; }
      });
      return best;
    }

    function empty(text, link) {
      tiles = new Map(); order = []; structKey = '';
      map.replaceChildren(D.empty(text, link));
    }
    const errMark = el('span', { class: 'danger', hidden: true }, '⚠');
    D.headRight(ctx).append(errMark);
    function build() {
      const s = HM.state;
      const d = s.data;
      errMark.hidden = !(s.error && d);
      errMark.title = s.error || '';
      if (!d) {
        if (s.error) { tiles = new Map(); order = []; structKey = ''; map.replaceChildren(D.error(() => HM.refresh())); }
        else if (!map.firstChild) map.replaceChildren(D.skeleton(3));
        return;
      }
      if (s.view === 'list') { renderList(d); return; }
      if (!d.sectors.length) {
        if (!d.sector_count && !s.filter && !s.all) empty('', [`還沒有追蹤板塊，到設定頁選最多 ${d.sector_max} 個 ›`, 'settings.php#sectors']);
        else empty(s.error ? '⚠ 讀取失敗' : '沒有資料');
        return;
      }
      if (d.filter && d.sectors.length === 1 && d.sectors[0].count === 0) {
        empty(`${D.mmdd(d.trade_date)} 沒有${d.filter.name}的上市股票資料（上櫃尚未支援）`);
        return;
      }
      const W = map.clientWidth, H = map.clientHeight;
      const key = JSON.stringify([W, H, d.mode, d.mode_reason, d.size_rule, d.trade_date, d.sectors.map((x) => [x.code, x.share, x.others?.size, x.tiles.map((t) => [t.symbol, t.size])])]);
      if (key === structKey) {
        // 只換顏色與文字
        d.sectors.forEach((sec) => sec.tiles.forEach((t) => {
          const x = tiles.get(t.symbol);
          if (x) { x.tile = t; fillTile(x.a, t, x.rect); }
        }));
        d.sectors.forEach((sec) => {
          const h = map.querySelector(`.hm-sec-head[data-code="${sec.code}"]`);
          if (h) fillHead(h, sec, h._rect);
        });
        return;
      }
      structKey = key;
      const blocks = Treemap.layout(d.sectors, { x: 0, y: 0, w: W, h: H });
      const nodes = [];
      tiles = new Map();
      order = [];
      blocks.forEach((b) => {
        const sec = b.sector;
        const group = el('div', { role: 'group', 'aria-label': `${sec.name}，${D.avgWords(sec.avg_pct)}，上漲 ${sec.up} 檔、下跌 ${sec.down} 檔、平盤 ${sec.flat} 檔` });
        const pressed = !!HM.state.filter && HM.state.filter.code === sec.code;
        const head = el('button', { class: 'hm-sec-head', type: 'button', 'data-code': sec.code, 'aria-pressed': String(pressed),
          title: pressed ? '再點一次或按 Esc 回全部追蹤板塊' : `只看${sec.name}`,
          style: `left:${b.head.x}px;top:${b.head.y}px;width:${b.head.w}px;height:${b.head.h}px`,
          onclick: () => {
            if (pressed) { HM.clearFilter(); HM.announce?.('已清除板塊篩選，顯示全部追蹤板塊'); }
            else { HM.setFilter({ code: sec.code, name: sec.name, tracked: HM.state.data?.filter ? HM.state.data.filter.tracked : true }); HM.announce?.(`已篩選：${sec.name}，熱力圖只顯示這個板塊`); }
          } });
        head._rect = b.rect;
        fillHead(head, sec, b.rect);
        group.appendChild(head);
        b.tiles.forEach(({ tile: t, rect }) => {
          if (t.others) { group.appendChild(othersTile(t.others, sec, rect)); return; }
          const a = el('a', { href: `index.php?symbol=${encodeURIComponent(t.symbol)}`, tabindex: '-1', style: `left:${rect.x}px;top:${rect.y}px;width:${rect.w}px;height:${rect.h}px` });
          const x = { a, tile: t, rect, sector: sec.code };
          tiles.set(t.symbol, x);
          order.push(x);
          fillTile(a, t, rect);
          let clickTimer = null;
          a.addEventListener('click', (e) => {
            if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
            if (!HM.hasDetail()) return; // 沒有 h-detail：直接到看盤
            e.preventDefault();
            setFocus(t.symbol, false);
            select(x.tile.symbol);
          });
          a.addEventListener('dblclick', (e) => { e.preventDefault(); clearTimeout(clickTimer); go(t.symbol); });
          a.addEventListener('mousemove', (e) => D.tip.show(e, tipLines(x.tile)));
          a.addEventListener('mouseleave', () => D.tip.hide());
          a.addEventListener('focus', () => { focusSym = t.symbol; });
          group.appendChild(a);
        });
        nodes.push(group);
      });
      map.replaceChildren(...nodes);
      const first = tiles.has(focusSym) ? focusSym : order[0]?.tile.symbol;
      if (first) setFocus(first, false);
      if (HM.state.selected && !tiles.has(HM.state.selected) && HM.state.filter) HM.select(null);
    }
    function fillHead(h, sec, rect) {
      const tight = rect.h < 60 || rect.w < 80;
      const name = tight ? sec.name.slice(0, 2) : sec.name;
      h.replaceChildren(el('span', { class: 'nm' }, name), el('span', { class: 'av ' + D.tone(sec.avg_pct) }, sec.avg_pct === null ? '—' : D.apct(sec.avg_pct)),
        tight || rect.w < 220 ? '' : el('span', { class: 'cnt' }, `▲${sec.up} ▼${sec.down} ＝${sec.flat}`));
    }
    function renderList(d) {
      structKey = '';
      tiles = new Map(); order = [];
      const rows = [];
      d.sectors.forEach((s) => s.tiles.forEach((t) => rows.push({ t, s })));
      rows.sort((a, b) => (b.t.change_pct ?? -1e9) - (a.t.change_pct ?? -1e9));
      const tb = el('tbody', {}, ...rows.map(({ t, s }) => el('tr', { class: 'rw', onclick: () => go(t.symbol) },
        el('td', { class: 'sym' }, el('a', { href: `index.php?symbol=${encodeURIComponent(t.symbol)}` }, el('b', {}, t.symbol), el('span', {}, t.name))),
        el('td', { style: 'text-align:left' }, s.name),
        el('td', {}, t.no_data ? '—' : U.price(t.price, t.symbol)),
        el('td', { class: t.no_data ? 'tx3' : D.tone(t.change_pct) }, t.no_data ? (D.NO_DATA[t.no_data_reason] || '—') : D.apct(t.change_pct)),
        el('td', {}, t.trade_value !== null ? `${D.yi(t.trade_value)}（${D.mmdd(t.trade_value_date)}）` : '—'))));
      map.replaceChildren(el('div', { class: 'hm-list' }, el('table', { class: 'dt' },
        el('thead', {}, el('tr', {}, ...['股票', '板塊', eod() ? '收盤價' : '成交價', '漲跌%', '成交值'].map((h, i) => el('th', { style: i === 1 ? 'text-align:left' : '' }, h)))), tb)));
    }

    map.addEventListener('keydown', (e) => {
      const cur = tiles.get(focusSym);
      if (!cur || !e.target.classList.contains('hm-tile')) return;
      const k = e.key;
      if (k === 'Enter') { e.preventDefault(); go(cur.tile.symbol); return; }
      if (k === ' ') { e.preventDefault(); if (HM.hasDetail()) select(cur.tile.symbol); else go(cur.tile.symbol); return; }
      if (k === 'Escape' && HM.state.selected) { e.preventDefault(); e.stopPropagation(); select(null); return; }
      let next = null;
      if (k.startsWith('Arrow')) next = nearest(cur, k);
      else if (k === 'Home' || k === 'End') {
        const same = order.filter((x) => x.sector === cur.sector);
        next = k === 'Home' ? same[0] : same[same.length - 1];
      } else if (k === 'PageDown' || k === 'PageUp') {
        const secs = [...new Set(order.map((x) => x.sector))];
        const i = secs.indexOf(cur.sector) + (k === 'PageDown' ? 1 : -1);
        if (i >= 0 && i < secs.length) next = order.find((x) => x.sector === secs[i]);
      } else return;
      e.preventDefault();
      if (next) setFocus(next.tile.symbol);
    });

    const ro = new ResizeObserver(() => { clearTimeout(ro.t); ro.t = setTimeout(build, 150); });
    ro.observe(map);
    const offs = [HM.on('data', build), HM.on('view', build), HM.on('filter', () => { structKey = ''; }), HM.on('select', () => {
      tiles.forEach((x) => { if (x.tile.symbol === HM.state.selected) x.a.setAttribute('aria-current', 'true'); else x.a.removeAttribute('aria-current'); });
    })];
    build();
    return { destroy() { offs.forEach((f) => f()); ro.disconnect(); }, resize: build };
  },
});
