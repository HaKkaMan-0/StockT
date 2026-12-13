/* d-shortcut 快速前往看盤（art 1-9、tech 1.9）：symbols.php?q= 下拉（position:fixed 掛 body）＋最近看過（stockt.recent）。 */
Modules.register('d-shortcut', {
  title: '快速前往看盤',
  mount(body) {
    const { el } = U;
    const DEBOUNCE = 200;
    const listId = 'sc-list-' + Math.random().toString(36).slice(2, 7);
    const input = el('input', { type: 'text', placeholder: '代號或名稱，例：2330', 'aria-label': '代號或名稱', role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': listId, autocomplete: 'off', maxlength: 20 });
    const go = el('button', { class: 'btn pri', type: 'button' }, '看盤');
    const chips = el('div', { class: 'sc-chips' });
    body.append(el('div', { class: 'sc-row' }, input, go), chips);
    const dd = el('ul', { class: 'ddl', id: listId, role: 'listbox', hidden: true });
    document.body.appendChild(dd);
    let items = [];
    let sel = -1;
    let timer = null;
    let seq = 0;
    let ctrl = null;

    const goto = (sym) => { location.href = `index.php?symbol=${encodeURIComponent(sym)}`; };
    function close() { dd.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); sel = -1; }
    function place() {
      const r = input.getBoundingClientRect();
      dd.style.left = `${r.left}px`;
      dd.style.top = `${r.bottom + 4}px`;
      dd.style.width = `${Math.max(r.width, 240)}px`;
    }
    function show(rows, msg) {
      dd.replaceChildren(...(msg ? [el('li', { class: 'dis' }, msg)] : rows.map((it, i) => el('li', { class: 'opt', role: 'option', id: `${listId}-${i}`, 'aria-selected': String(i === sel), onmousedown: (e) => { e.preventDefault(); goto(it.symbol); } },
        el('span', { class: 'cd', style: 'width:52px' }, it.symbol), el('span', { class: 'nm' }, it.name)))));
      place();
      dd.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }
    async function search() {
      const q = input.value.trim();
      if (!q) { close(); return; }
      const my = ++seq;
      ctrl?.abort();
      ctrl = new AbortController();
      try {
        const res = await fetch('api/symbols.php?q=' + encodeURIComponent(q), { signal: ctrl.signal, credentials: 'same-origin' });
        const j = await res.json();
        if (my !== seq) return;
        if (!j.ok) { show([], '⚠ ' + j.error); items = []; return; }
        items = j.data.items;
        sel = -1;
        show(items, items.length ? null : `找不到「${j.data.q}」`);
      } catch (e) { if (e.name !== 'AbortError' && my === seq) show([], '⚠ 讀取失敗'); }
    }
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, DEBOUNCE); });
    input.addEventListener('keydown', (e) => {
      if (e.isComposing) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (!items.length) return;
        e.preventDefault();
        sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        show(items);
        input.setAttribute('aria-activedescendant', `${listId}-${sel}`);
      } else if (e.key === 'Enter') {
        e.preventDefault();
        submit();
      } else if (e.key === 'Escape') close();
    });
    input.addEventListener('blur', () => setTimeout(close, 120));
    function submit() {
      const q = input.value.trim().toUpperCase();
      if (sel >= 0 && items[sel]) goto(items[sel].symbol);
      else if (U.validSymbol(q)) goto(q);
      else if (items[0]) goto(items[0].symbol);
    }
    go.addEventListener('click', submit);
    window.addEventListener('scroll', () => { if (!dd.hidden) place(); }, true);

    function renderChips(pos) {
      let recent = [];
      try { recent = JSON.parse(localStorage.getItem('stockt.recent') || '[]'); } catch (e) { recent = []; }
      let label = '最近：';
      let list = recent.slice(0, 6);
      if (!list.length && pos?.length) { label = '持股：'; list = pos.map((p) => p.symbol).slice(0, 6); }
      chips.hidden = !list.length;
      chips.replaceChildren(el('span', {}, label), ...list.map((s) => el('a', { href: `index.php?symbol=${encodeURIComponent(s)}` }, s)));
    }
    renderChips(null);
    const off = Store.on('positions', renderChips);
    return { destroy() { off(); dd.remove(); } };
  },
});
