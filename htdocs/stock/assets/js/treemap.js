/*
 * 兩層 squarified treemap（Bruls, Huizing & van Wijk 2000；art-spec 4.2、tech 2.4.4）：
 *   第一層板塊（面積＝API 的 share），第二層個股（面積＝API 的 size；「其他 n 檔」＝others.size）。
 *   板塊間縫 2px、方塊間縫 1px、區頭 20px；座標取整數。前端不自己算面積。
 *   Treemap.layout(sectors, {x, y, w, h}) → [{sector, rect, head, tiles:[{tile, rect}]}]
 * 也在 node 裡跑（tests/treemap.test.js）。
 */
(function (root) {
  'use strict';
  const HEAD = 20;
  const SECTOR_GAP = 2;
  const TILE_GAP = 1;

  const worst = (row, side, scale) => {
    const s = row.reduce((a, b) => a + b, 0) * scale;
    if (s <= 0) return Infinity;
    const mx = Math.max(...row) * scale;
    const mn = Math.min(...row) * scale;
    return Math.max((side * side * mx) / (s * s), (s * s) / (side * side * mn));
  };

  /** values 已由大到小；回傳和 values 同順序的浮點矩形 */
  function squarify(values, x, y, w, h) {
    const total = values.reduce((a, b) => a + b, 0);
    const out = new Array(values.length);
    if (!values.length || total <= 0 || w <= 0 || h <= 0) {
      values.forEach((_, i) => { out[i] = { x, y, w: 0, h: 0 }; });
      return out;
    }
    const scale = (w * h) / total;
    let i = 0;
    let rx = x, ry = y, rw = w, rh = h;
    while (i < values.length) {
      const side = Math.min(rw, rh);
      const row = [values[i]];
      let j = i + 1;
      while (j < values.length && worst([...row, values[j]], side, scale) <= worst(row, side, scale)) {
        row.push(values[j]);
        j++;
      }
      const area = row.reduce((a, b) => a + b, 0) * scale;
      if (rw >= rh) {
        const colW = area / rh;
        let yy = ry;
        row.forEach((v, k) => {
          const hh = (v * scale) / colW;
          out[i + k] = { x: rx, y: yy, w: colW, h: hh };
          yy += hh;
        });
        rx += colW; rw -= colW;
      } else {
        const rowH = area / rw;
        let xx = rx;
        row.forEach((v, k) => {
          const ww = (v * scale) / rowH;
          out[i + k] = { x: xx, y: ry, w: ww, h: rowH };
          xx += ww;
        });
        ry += rowH; rh -= rowH;
      }
      i = j;
    }
    return out;
  }

  /** 浮點矩形 → 整數，扣掉縫（右、下邊留 gap，貼邊的不留） */
  function snap(r, gap, outer) {
    const x0 = Math.round(r.x), y0 = Math.round(r.y);
    const x1 = Math.round(r.x + r.w), y1 = Math.round(r.y + r.h);
    const right = x1 < Math.round(outer.x + outer.w) ? gap : 0;
    const bottom = y1 < Math.round(outer.y + outer.h) ? gap : 0;
    return { x: x0, y: y0, w: Math.max(0, x1 - x0 - right), h: Math.max(0, y1 - y0 - bottom) };
  }

  function layout(sectors, box) {
    const secs = sectors.map((s, idx) => ({ s, idx, v: sectors.length === 1 ? 1 : Math.max(0, Number(s.share) || 0) }))
      .filter((x) => x.v > 0 || sectors.length === 1)
      .sort((a, b) => b.v - a.v || a.idx - b.idx);
    const rects = squarify(secs.map((x) => x.v), box.x, box.y, box.w, box.h);
    return secs.map((x, k) => {
      const rect = snap(rects[k], SECTOR_GAP, box);
      const head = { x: rect.x, y: rect.y, w: rect.w, h: Math.min(HEAD, rect.h) };
      const inner = { x: rect.x, y: rect.y + HEAD, w: rect.w, h: Math.max(0, rect.h - HEAD) };
      const items = (x.s.tiles || []).map((t) => ({ tile: t, v: Math.max(1e-9, Number(t.size) || 0) }));
      if (x.s.others) items.push({ tile: { others: x.s.others, sector: x.s.code }, v: Math.max(1e-9, Number(x.s.others.size) || 0) });
      const order = items.map((it, i) => ({ ...it, i })).sort((a, b) => b.v - a.v || a.i - b.i);
      const tr = squarify(order.map((o) => o.v), inner.x, inner.y, inner.w, inner.h);
      return {
        sector: x.s, rect, head,
        tiles: order.map((o, i) => ({ tile: o.tile, rect: snap(tr[i], TILE_GAP, inner) })),
      };
    });
  }

  const api = { layout, squarify, HEAD };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.Treemap = api;
})(typeof window !== 'undefined' ? window : globalThis);
