/*
 * h-search 板塊搜尋（art 2-7、tech 2.9；v5 新元素 H7，無標題列）。
 * 打字 200ms 防抖 → api/sectors.php?q=（AbortController＋序號丟掉晚到的回應、組字中不發、前端快取 10 分鐘、
 * 分頁回來清快取）；確認後篩選熱力圖（HM.setFilter）。下拉 position:fixed 掛 body，combobox 鍵盤。
 * 下面的 HSearchText 是純函式（tests/h-search.test.js 在 node 裡測）。
 */
(function (root) {
  'use strict';
  const SEARCH_DEBOUNCE_MS = 200;
  const SEARCH_CACHE_MS = 600000;

  const mmdd = (d) => (d ? `${d.slice(5, 7)}/${d.slice(8, 10)}` : '');
  const TAIL = '盤中不幫未追蹤的板塊另外輪詢：富果免費方案每分鐘只有 55 次可用，已經全部分給追蹤的板塊。';

  /** 第 2 列：{text, title, link:[文字, 網址]|null}（tech 2.8、art 2-7 的狀態表） */
  function row2(s) {
    const def = '例：半導、24。按確認或 Enter 只看這個板塊';
    if (s.tooLong) return { text: '搜尋字太長（最多 20 字），篩選沒有改變', title: null, link: null };
    if (s.notFound !== null && s.notFound !== undefined) return { text: `找不到「${s.notFound}」，篩選沒有改變；可打代碼（例：24）或名稱（例：半導）`, title: null, link: null };
    if (s.urlError) return { text: s.urlError, title: null, link: null };
    const d = s.data;
    const f = s.filter;
    if (!f || !d || !d.filter) return { text: def, title: null, link: null };
    const name = d.filter.name;
    if (d.mode_reason === 'untracked') {
      const full = d.sector_count >= d.sector_max;
      const date = mmdd(d.trade_date);
      const closed = d.session === 'closed';
      const text = closed ? `收盤後還沒匯入今天的資料，目前是前一交易日（${date}）收盤`
        : full ? `盤中只有前一交易日（${date}）收盤資料；已追蹤 ${d.sector_max} 個板塊（上限）`
          : `盤中只有前一交易日（${date}）收盤資料；未追蹤的板塊不會盤中更新`;
      const head = !full && !closed ? '加入追蹤後約 10 分鐘內開始盤中更新（追蹤 6～7 個板塊時每板塊代表股減為 8／7 檔）'
        : full && !closed ? '先在設定頁換掉一個追蹤板塊，約 10 分鐘內開始盤中更新'
          : !full ? '加入追蹤後，下個交易日起盤中更新（追蹤 6～7 個板塊時每板塊代表股減為 8／7 檔）'
            : '先在設定頁換掉一個追蹤板塊，下個交易日起盤中更新';
      return { text, title: `${text}。${head}。${TAIL}`, link: [full ? '改追蹤板塊 ›' : '加入追蹤 ›', 'settings.php#sectors'] };
    }
    const back = '按「清除」回到全部追蹤板塊';
    if (d.mode === 'live') return { text: `只顯示 ${name} 的 ${d.per_sector} 檔代表股；${back}`, title: null, link: null };
    const sec = d.sectors && d.sectors[0];
    if (d.top > 0 && sec && sec.others) return { text: `只顯示 ${name} 依成交值前 ${d.top} 檔＋其他；${back}`, title: null, link: null };
    return { text: `只顯示 ${name} 全部 ${sec ? sec.count : 0} 檔；${back}`, title: null, link: null };
  }

  /** 下拉每列的 aria-label（含列上全部可見文字，PM r4-2） */
  function optionLabel(it, session, filterCode) {
    let s = `${it.code} ${it.name}，${it.tracked ? '追蹤中' : '未追蹤'}`;
    if (!it.tracked && session === 'open') s += '，盤中只有前一交易日資料';
    if (it.eod_count === 0) s += '，沒有上市資料';
    if (filterCode && it.code === filterCode) s += '，篩選中';
    return s;
  }

  /** 網址 ?sector= 的值是否合法（壞編碼由呼叫端 try/catch） */
  const validSectorParam = (v) => typeof v === 'string' && /^\d{2}$/.test(v);

  /** Enter／確認時從目前輸入挑一個產業：完全相同代碼、全名、「兩位代碼＋空白」，否則建議第一列 */
  function pickForEnter(input, items) {
    const q = String(input || '').trim();
    const m = q.match(/^(\d{2})(\s|$)/);
    if (m) return items.find((it) => it.code === m[1]) || null;
    return items.find((it) => it.name === q) || items[0] || null;
  }

  /** 前端快取鍵：和伺服器同樣正規化（全形英數空白轉半形、去控制字元、去頭尾空白、連續空白合一） */
  function normQ(q) {
    return String(q || '').replace(/[\uFF01-\uFF5E]/g, (c) => String.fromCharCode(c.charCodeAt(0) - 0xFEE0)).replace(/\u3000/g, ' ')
      .replace(/[\u0000-\u001F\u007F]/g, '').trim().replace(/\s+/g, ' ');
  }

  /** sectors.php 的結果 → 下拉的列（kind：item 可選、err 可選〔讀取失敗，Enter 重試〕、bad／none／more／loading 不能選） */
  function resultRows(r) {
    if (r.ok) {
      const out = r.ok.items.map((it) => ({ kind: 'item', it }));
      if (!r.ok.items.length) out.push({ kind: 'none', text: `找不到「${r.ok.q}」的產業` });
      if (r.ok.more > 0) out.push({ kind: 'more', text: `還有 ${r.ok.more} 個產業，請多打幾個字` });
      return out;
    }
    if (r.bad) return [{ kind: 'bad', text: '⚠ ' + r.bad }];
    return [{ kind: 'err', text: '⚠ 讀取失敗，按 Enter 重試' }];
  }
  /** ↓／↑：在可選的列之間移動，頭尾循環；沒有可選的列回 -1 */
  function moveSel(rows, sel, down) {
    const idx = rows.map((r, i) => (r.kind === 'item' || r.kind === 'err' ? i : -1)).filter((i) => i >= 0);
    if (!idx.length) return -1;
    const cur = idx.indexOf(sel);
    if (cur < 0) return down ? idx[0] : idx[idx.length - 1];
    return down ? idx[(cur + 1) % idx.length] : idx[(cur - 1 + idx.length) % idx.length];
  }

  const api = { row2, optionLabel, validSectorParam, pickForEnter, normQ, resultRows, moveSel };
  if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }
  root.HSearchText = api;

  Modules.register('h-search', {
    title: '板塊搜尋',
    header: false,
    mount(body) {
      const { el } = U;
      const uid = 'hsx' + Math.random().toString(36).slice(2, 7);
      const input = el('input', { id: uid + '-in', type: 'text', placeholder: '產業名稱或代碼', role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': uid + '-ls', autocomplete: 'off', maxlength: 40 });
      const ok = el('button', { class: 'btn pri', type: 'button', disabled: true }, '確認');
      const chip = el('span', { class: 'sx-chip', hidden: true });
      const clear = el('button', { class: 'btn', type: 'button', hidden: true, 'aria-label': '清除板塊篩選，回到全部追蹤板塊' }, '清除');
      const msg = el('span', { class: 'msg' });
      const link = el('a', { hidden: true });
      const live = el('div', { class: 'sr-only', 'aria-live': 'polite' });
      body.append(el('div', { class: 'sx' },
        el('div', { class: 'sx-r1' }, el('label', { for: uid + '-in' }, '板塊搜尋'), input, ok, chip, clear),
        el('div', { class: 'sx-r2' }, msg, link)), live);
      const dd = el('ul', { class: 'ddl', id: uid + '-ls', role: 'listbox', 'aria-label': '產業建議', hidden: true });
      document.body.appendChild(dd);

      const cache = new Map(); // 正規化前的 q → {at, data}
      let rows = [];          // 目前下拉的列：{kind:'item'|'more'|'loading'|'none'|'bad'|'err', it?, text}
      let sel = -1;
      let timer = null;
      let seq = 0;
      let ctrl = null;
      let composing = false;
      let lastData = null;    // 最近一次 sectors.php 回應
      const note = { tooLong: false, notFound: null };
      const announce = (t) => { live.textContent = ''; setTimeout(() => { live.textContent = t; }, 30); };
      HM.announce = announce;

      function place() {
        const r = input.getBoundingClientRect();
        dd.style.left = `${r.left}px`;
        dd.style.top = `${r.bottom + 4}px`;
        dd.style.width = `${Math.max(r.width, 280)}px`;
      }
      function openList() { place(); dd.hidden = false; input.setAttribute('aria-expanded', 'true'); }
      function closeList() { dd.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); sel = -1; }
      function highlight(name, q) {
        const i = q && !/^\d+$/.test(q) ? name.indexOf(q) : -1;
        if (i < 0) return [name];
        return [name.slice(0, i), el('mark', {}, name.slice(i, i + q.length)), name.slice(i + q.length)];
      }
      function drawList() {
        const f = HM.state.filter;
        dd.replaceChildren(...rows.map((r, i) => {
          if (r.kind === 'item') {
            const it = r.it;
            return el('li', { class: 'opt', role: 'option', id: `${uid}-o${i}`, 'aria-selected': String(i === sel), 'aria-label': optionLabel(it, lastData?.session, f?.code),
              onmousedown: (e) => { e.preventDefault(); apply(it); } },
            el('span', { class: 'cd' }, it.code), el('span', { class: 'nm' }, ...highlight(it.name, lastData?.q)),
            it.eod_count === 0 ? el('span', { class: 'no-eod' }, '沒有上市資料') : null,
            el('span', { class: 'tail' }, it.tracked ? el('span', { class: 'badge-t' }, '追蹤中') : null, f && f.code === it.code ? el('span', { class: 'sel-tag' }, '篩選中') : null));
          }
          if (r.kind === 'err') {
            return el('li', { class: 'opt bad', role: 'option', id: `${uid}-o${i}`, 'aria-selected': String(i === sel), onmousedown: (e) => { e.preventDefault(); retry(); } }, r.text);
          }
          return el('li', { class: 'dis' + (r.kind === 'bad' ? ' bad' : ''), role: 'option', 'aria-disabled': 'true', id: `${uid}-o${i}` }, r.text);
        }));
        if (sel >= 0) {
          input.setAttribute('aria-activedescendant', `${uid}-o${sel}`);
          dd.children[sel]?.scrollIntoView({ block: 'nearest' });
        } else input.removeAttribute('aria-activedescendant');
      }
      function setRows(r) { rows = r; sel = -1; drawList(); openList(); }

      const fromData = (d) => resultRows({ ok: d });
      /** 查詢：回傳 {ok:data}｜{bad:訊息(400)}｜{err:true} */
      async function fetchQ(raw) {
        const q = normQ(raw);
        const my = ++seq;      // 命中快取也要讓進行中的舊請求作廢（晚到的不能蓋掉新的）
        ctrl?.abort();
        const c = cache.get(q);
        if (c && Date.now() - c.at < SEARCH_CACHE_MS) return { ok: c.data };
        ctrl = new AbortController();
        try {
          const res = await fetch('api/sectors.php?q=' + encodeURIComponent(q), { signal: ctrl.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
          if (res.status === 401) { location.href = 'login.php'; return { stale: true }; }
          const j = await res.json();
          if (my !== seq) return { stale: true };
          if (res.status === 400) return { bad: j.error };
          if (!j.ok) return { err: true };
          cache.set(q, { at: Date.now(), data: j.data });
          return { ok: j.data };
        } catch (e) {
          if (e.name === 'AbortError' || my !== seq) return { stale: true };
          return { err: true };
        }
      }
      async function suggest(showLoading = true) {
        const q = input.value;
        if (showLoading && !cache.has(normQ(q))) setRows([{ kind: 'loading', text: '搜尋中…' }]);
        const r = await fetchQ(q);
        if (r.stale) return r;
        if (r.ok) lastData = r.ok;
        setRows(resultRows(r));
        return r;
      }
      async function retry() {
        const r = await suggest(false);
        if (r.ok) announce('已重新讀取產業清單');
      }

      function apply(it) {
        closeList();
        note.tooLong = false;
        note.notFound = null;
        input.value = `${it.code} ${it.name}`;
        ok.disabled = false;
        HM.setFilter({ code: it.code, name: it.name, tracked: it.tracked });
        focusQuiet();
        announce(`已篩選：${it.name}，熱力圖只顯示這個板塊`);
        renderState();
      }
      function clearFilter() {
        input.value = '';
        ok.disabled = true;
        note.tooLong = false;
        note.notFound = null;
        if (HM.clearFilter()) announce('已清除板塊篩選，顯示全部追蹤板塊');
        focusQuiet();
        renderState();
      }
      async function confirm() {
        clearTimeout(timer);
        if (sel >= 0 && rows[sel]) {
          const r = rows[sel];
          if (r.kind === 'item') return apply(r.it);
          if (r.kind === 'err') return retry();
        }
        const q = input.value;
        if (!q.trim()) return;
        const r = await fetchQ(q);
        if (r.stale) return;
        if (r.bad) {
          note.tooLong = /太長/.test(r.bad);
          note.notFound = null;
          setRows([{ kind: 'bad', text: '⚠ ' + r.bad }]);
          renderState();
          return;
        }
        if (r.err) { setRows([{ kind: 'err', text: '⚠ 讀取失敗，按 Enter 重試' }]); return; }
        lastData = r.ok;
        const it = pickForEnter(q, r.ok.items);
        if (it) return apply(it);
        note.notFound = r.ok.q;
        note.tooLong = false;
        setRows(fromData(r.ok));
        renderState();
      }

      // 程式聚焦（套用／清除後焦點回輸入框）不打開下拉
      let quietFocus = false;
      const focusQuiet = () => { quietFocus = true; input.focus(); setTimeout(() => { quietFocus = false; }, 0); };
      input.addEventListener('focus', () => {
        // 使用者第一次聚焦、輸入框空白：列出全部 35 個
        if (!input.value && !quietFocus) suggest();
      });
      input.addEventListener('mousedown', () => { if (!input.value && dd.hidden && document.activeElement === input) suggest(); });
      input.addEventListener('compositionstart', () => { composing = true; });
      input.addEventListener('compositionend', () => { composing = false; schedule(); });
      input.addEventListener('input', () => {
        ok.disabled = !input.value.trim();
        if (note.notFound !== null || note.tooLong) { note.notFound = null; note.tooLong = false; renderState(); }
        if (!composing) schedule();
      });
      function schedule() { clearTimeout(timer); timer = setTimeout(() => suggest(), SEARCH_DEBOUNCE_MS); }
      input.addEventListener('keydown', (e) => {
        if (e.isComposing || composing) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          if (dd.hidden) { suggest(); return; }
          const next = moveSel(rows, sel, e.key === 'ArrowDown');
          if (next < 0) return;
          sel = next;
          drawList();
        } else if (e.key === 'Enter') {
          e.preventDefault();
          confirm();
        } else if (e.key === 'Escape') {
          e.preventDefault();
          e.stopPropagation();
          if (!dd.hidden) closeList();
          else if (HM.state.filter) clearFilter();
          else if (input.value) { input.value = ''; ok.disabled = true; }
        } else if (e.key === 'Tab') closeList();
      });
      input.addEventListener('blur', () => setTimeout(() => { if (document.activeElement !== input) closeList(); }, 150));
      ok.addEventListener('click', confirm);
      clear.addEventListener('click', clearFilter);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) cache.clear(); });
      window.addEventListener('resize', () => { if (!dd.hidden) place(); });

      function renderState() {
        const s = HM.state;
        const f = s.filter;
        chip.hidden = !f;
        clear.hidden = !f;
        if (f) {
          const tracked = s.data?.filter ? s.data.filter.tracked : f.tracked;
          chip.replaceChildren(el('span', { class: 'k' }, '篩選中'), el('span', { class: 'cd' }, f.code), el('span', { class: 'nm', title: f.name }, f.name || ''),
            tracked === null || tracked === undefined ? null : el('span', { class: 'badge-t' + (tracked ? '' : ' un') }, tracked ? '追蹤中' : '未追蹤'));
          if (f.name && document.activeElement !== input && !input.value) { input.value = `${f.code} ${f.name}`; ok.disabled = false; }
        }
        const r = row2({ ...note, urlError: s.urlError, filter: f, data: s.data });
        msg.textContent = r.text;
        const ttl = r.title || r.text;
        msg.parentElement.title = ttl;
        link.hidden = !r.link;
        if (r.link) { link.textContent = r.link[0]; link.href = r.link[1]; }
      }
      const off1 = HM.on('data', renderState);
      const off2 = HM.on('filter', (s) => {
        if (!s.filter) { input.value = ''; ok.disabled = true; }
        else if (s.filter.name) { input.value = `${s.filter.code} ${s.filter.name}`; ok.disabled = false; }
        renderState();
      });
      renderState();
      return { destroy() { off1(); off2(); dd.remove(); } };
    },
  });
})(typeof window !== 'undefined' ? window : globalThis);
