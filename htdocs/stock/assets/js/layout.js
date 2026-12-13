/*
 * 版面引擎（不用套件）：12 欄網格（手機 4 欄，寬度 < 768px），每個模組 {id, x, y, w, h, opts?}。
 * 平常版面固定；按「編輯版面」才可以拖曳、調整大小、移除、從模組庫加入、儲存／取消／重設。
 * 拖曳時重疊的模組往下推，放開後整體往上靠齊。只掛載版面上有的模組（沒放的不抓資料）。
 *
 * 模組寫法（assets/js/modules/*.js）：
 *   Modules.register('quote', { title: '商品資訊列', header: false,
 *     mount(el, ctx) { ...; return { destroy() {}, resize() {} } } })
 *   ctx.opts：這個模組存在版面裡的設定；ctx.saveOpts(opts)：存回版面（K 線的多圖分割用）
 */
(function () {
  'use strict';

  const registry = {};
  window.Modules = {
    register(id, def) { registry[id] = def; },
    get: (id) => registry[id],
    all: () => registry,
  };

  const MOBILE_MAX = 768;
  const L = {
    root: null,
    device: null,
    grid: null,
    items: [],
    meta: {},
    mounted: new Map(), // id -> {el, body, inst}
    editing: false,
    snapshot: null,
    isDefault: true,
  };

  const $ = (sel, root = document) => root.querySelector(sel);
  const clone = (x) => JSON.parse(JSON.stringify(x));
  const deviceNow = () => (window.innerWidth < MOBILE_MAX ? 'mobile' : 'desktop');

  // ---------------------------------------------------------------- 幾何

  function colWidth() {
    const { cols, gap } = L.grid;
    return (L.root.clientWidth - (cols - 1) * gap) / cols;
  }

  function place(el, it) {
    const { rowHeight, gap } = L.grid;
    const cw = colWidth();
    el.style.left = `${it.x * (cw + gap)}px`;
    el.style.top = `${it.y * (rowHeight + gap)}px`;
    el.style.width = `${it.w * cw + (it.w - 1) * gap}px`;
    el.style.height = `${it.h * rowHeight + (it.h - 1) * gap}px`;
  }

  function layoutAll() {
    const { rowHeight, gap } = L.grid;
    const bottom = L.items.reduce((m, it) => Math.max(m, it.y + it.h), 0);
    L.root.style.height = `${bottom * (rowHeight + gap)}px`;
    L.items.forEach((it) => {
      const m = L.mounted.get(it.id);
      if (m) place(m.el, it);
    });
    L.mounted.forEach((m) => m.inst?.resize?.());
  }

  const overlap = (a, b) => a !== b && a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;

  /** 把和 moved 重疊的模組往下推（連鎖） */
  function pushDown(moved) {
    for (const it of L.items) {
      if (overlap(moved, it)) {
        it.y = moved.y + moved.h;
        pushDown(it);
      }
    }
  }

  /** 由上往下，每個模組盡量往上靠 */
  function compact(fixed) {
    const sorted = [...L.items].sort((a, b) => a.y - b.y || a.x - b.x);
    for (const it of sorted) {
      if (it === fixed) continue;
      while (it.y > 0) {
        it.y--;
        if (L.items.some((o) => overlap(it, o))) { it.y++; break; }
      }
    }
  }

  function minSize(id) {
    const m = L.meta[id] || { minW: 2, minH: 2 };
    return { w: Math.min(m.minW, L.grid.cols), h: m.minH };
  }

  // ---------------------------------------------------------------- 掛載

  function mount(it) {
    const def = registry[it.id];
    const el = document.createElement('section');
    el.className = 'mod' + (def?.header === false ? ' no-head' : '');
    el.dataset.id = it.id;
    el.innerHTML = `
      <header class="mod-head"><span class="mod-drag" title="拖曳移動">⠿</span><span class="mod-title"></span>
        <button class="mod-remove" type="button" title="移除這個模組" aria-label="移除">×</button></header>
      <div class="mod-body"></div>
      <div class="mod-resize" title="拖曳調整大小"></div>`;
    $('.mod-title', el).textContent = def?.title || it.id;
    el.setAttribute('aria-label', def?.title || it.id);
    L.root.appendChild(el);
    const body = $('.mod-body', el);
    let inst = null;
    if (def) {
      const ctx = {
        device: L.device,
        head: $('.mod-head', el),
        opts: clone(it.opts || {}),
        saveOpts(opts) {
          it.opts = clone(opts);
          if (!L.editing) persist().catch((e) => console.warn('版面儲存失敗', e.message));
        },
      };
      try {
        inst = def.mount(body, ctx) || null;
      } catch (e) {
        console.error(e);
        body.textContent = `模組載入失敗：${e.message}`;
      }
    } else {
      body.textContent = `未知的模組：${it.id}`;
    }
    L.mounted.set(it.id, { el, body, inst });
    wireEdit(el, it);
    place(el, it);
  }

  function unmount(id) {
    const m = L.mounted.get(id);
    if (!m) return;
    try { m.inst?.destroy?.(); } catch (e) { console.error(e); }
    m.el.remove();
    L.mounted.delete(id);
  }

  function remountAll() {
    [...L.mounted.keys()].forEach(unmount);
    L.items.forEach(mount);
    layoutAll();
  }

  // ---------------------------------------------------------------- 編輯

  function wireEdit(el, it) {
    const drag = (handle, onMove) => {
      handle.addEventListener('pointerdown', (e) => {
        if (!L.editing || e.button !== 0) return;
        e.preventDefault();
        handle.setPointerCapture(e.pointerId);
        const start = { px: e.clientX, py: e.clientY, x: it.x, y: it.y, w: it.w, h: it.h };
        el.classList.add('dragging');
        const move = (ev) => {
          const cw = colWidth() + L.grid.gap;
          const rh = L.grid.rowHeight + L.grid.gap;
          onMove(start, Math.round((ev.clientX - start.px) / cw), Math.round((ev.clientY - start.py) / rh));
          pushDown(it);
          compact(it);
          layoutAll();
        };
        const up = () => {
          el.classList.remove('dragging');
          handle.removeEventListener('pointermove', move);
          handle.removeEventListener('pointerup', up);
          handle.removeEventListener('pointercancel', up);
          compact(null);
          layoutAll();
        };
        handle.addEventListener('pointermove', move);
        handle.addEventListener('pointerup', up);
        handle.addEventListener('pointercancel', up);
      });
    };
    drag($('.mod-head', el), (s, dx, dy) => {
      it.x = Math.max(0, Math.min(L.grid.cols - it.w, s.x + dx));
      it.y = Math.max(0, s.y + dy);
    });
    drag($('.mod-resize', el), (s, dx, dy) => {
      const min = minSize(it.id);
      it.w = Math.max(min.w, Math.min(L.grid.cols - it.x, s.w + dx));
      it.h = Math.max(min.h, Math.min(60, s.h + dy));
    });
    $('.mod-remove', el).addEventListener('click', () => {
      L.items = L.items.filter((x) => x !== it);
      unmount(it.id);
      compact(null);
      layoutAll();
      renderLibrary();
    });
  }

  function addModule(id) {
    const def = L.device === 'mobile' ? null : clone(window.__defaultLayout?.desktop?.find((d) => d.id === id) || null);
    const min = minSize(id);
    const bottom = L.items.reduce((m, it) => Math.max(m, it.y + it.h), 0);
    const it = { id, x: 0, y: bottom, w: Math.max(min.w, def?.w ?? Math.min(L.grid.cols, 4)), h: Math.max(min.h, def?.h ?? 5) };
    it.w = Math.min(it.w, L.grid.cols);
    L.items.push(it);
    mount(it);
    layoutAll();
    renderLibrary();
    L.mounted.get(id)?.el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  function renderLibrary() {
    const box = $('#layout-library');
    if (!box) return;
    const used = new Set(L.items.map((i) => i.id));
    const free = Object.keys(L.meta).filter((id) => !used.has(id));
    box.replaceChildren(...(free.length ? free.map((id) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn small';
      b.textContent = '＋ ' + (registry[id]?.title || id);
      b.addEventListener('click', () => addModule(id));
      return b;
    }) : [Object.assign(document.createElement('span'), { className: 'muted tiny', textContent: '所有模組都在版面上了' })]));
  }

  function setEditing(on) {
    L.editing = on;
    document.body.classList.toggle('editing', on);
    $('#layout-bar').hidden = !on;
    $('#layout-edit').hidden = on;
    if (on) {
      L.snapshot = clone(L.items);
      renderLibrary();
    }
  }

  async function persist() {
    const data = await API.post('layout.php', { device: L.device, items: L.items });
    L.isDefault = data.is_default;
    return data;
  }

  // ---------------------------------------------------------------- 載入

  async function load(device) {
    const data = await API.get('layout.php?device=' + device);
    L.device = device;
    L.grid = data.grid;
    L.items = data.items;
    L.meta = data.modules;
    L.isDefault = data.is_default;
    document.body.dataset.device = device;
    remountAll();
  }

  async function init(root) {
    L.root = root;
    window.__defaultLayout = await fetch('config/default-layout.json').then((r) => r.json()).catch(() => null);
    await load(deviceNow());

    let t = null;
    window.addEventListener('resize', () => {
      clearTimeout(t);
      t = setTimeout(() => {
        if (deviceNow() !== L.device && !L.editing) load(deviceNow());
        else layoutAll();
      }, 150);
    });

    $('#layout-edit').addEventListener('click', () => setEditing(true));
    $('#layout-cancel').addEventListener('click', () => {
      L.items = L.snapshot;
      setEditing(false);
      remountAll();
    });
    $('#layout-save').addEventListener('click', async () => {
      try {
        await persist();
        setEditing(false);
      } catch (e) {
        alert('版面儲存失敗：' + e.message);
      }
    });
    $('#layout-reset').addEventListener('click', async () => {
      if (!confirm(`把${L.device === 'mobile' ? '手機' : '電腦'}版面重設成預設？`)) return;
      await API.del('layout.php?device=' + L.device);
      setEditing(false);
      await load(L.device);
    });
  }

  /**
   * 唯讀固定版面（儀表板、熱力圖第一階段，tech 3.6）：讀版面設定檔的 grid.desktop＋desktop，
   * 裝置固定 desktop（不因視窗變窄切手機、不打 layout.php），沒有拖拉與「編輯版面」；視窗變寬變窄只重排。
   * 每個模組依內容寬加 .is-narrow（< 480px）／.is-wide（art 0.1）。
   */
  async function initStatic(root, url) {
    L.root = root;
    L.device = 'desktop';
    const cfg = await fetch(url).then((r) => {
      if (!r.ok) throw new Error(`版面設定檔讀取失敗（HTTP ${r.status}）`);
      return r.json();
    });
    L.grid = cfg.grid?.desktop || { cols: 12, rowHeight: 34, gap: 8 };
    L.items = Array.isArray(cfg.desktop) ? cfg.desktop : [];
    L.meta = {};
    document.body.dataset.device = 'desktop';
    remountAll();
    const ro = new ResizeObserver((entries) => {
      entries.forEach((e) => {
        const mod = e.target.closest('.mod');
        const w = e.contentRect.width;
        mod.classList.toggle('is-narrow', w < 480);
        mod.classList.toggle('is-wide', w >= 480);
      });
    });
    L.mounted.forEach((m) => ro.observe(m.body));
    let t = null;
    window.addEventListener('resize', () => {
      clearTimeout(t);
      t = setTimeout(layoutAll, 150);
    });
    return L;
  }

  window.Layout = { init, initStatic, get state() { return L; } };
})();
