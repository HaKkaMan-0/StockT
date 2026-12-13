/*
 * 板塊熱力圖（heatmap.php）進入點：唯讀固定版面（config/default-layout-heatmap.json＝Josh 的桌機版面，N1 → h-search），
 * 7 個模組共用一份 heatmap.php 回應與一個篩選狀態（art 2-8、tech 2.9.1）。
 *   HM.state：filter {code,name,tracked}｜null、mode（使用者手動切的 live／eod，null＝auto）、size、top、date、all（全部上市產業）、view、selected
 *   HM.on('data'|'filter'|'select'|'view', fn)；HM.setFilter(f)、HM.clearFilter()、HM.set(k, v)、HM.refresh()
 * 輪詢：盤中（或篩選未追蹤）15 秒、盤後 10 分鐘（HEATMAP_LIVE_MS、HEATMAP_EOD_MS）。只讀伺服器快取。
 */
(function () {
  'use strict';
  const HEATMAP_LIVE_MS = 15000;
  const HEATMAP_EOD_MS = 600000;
  const subs = {};
  const state = { filter: null, mode: null, size: 'prev_value', top: null, date: null, all: false, view: 'map', selected: null, urlError: null, data: null, error: null, loading: true };
  const emit = (k) => (subs[k] || []).slice().forEach((fn) => { try { fn(state); } catch (e) { console.error(e); } });

  // 進頁網址 ?sector=24（壞編碼、不合法 → 不篩選、h-search 第 2 列「找不到這個產業代碼」）
  try {
    const raw = new URLSearchParams(location.search).get('sector');
    if (raw !== null) {
      if (/^\d{2}$/.test(raw)) state.filter = { code: raw, name: '', tracked: null, fromUrl: true };
      else state.urlError = '找不到這個產業代碼';
    }
  } catch (e) {
    state.urlError = '找不到這個產業代碼';
  }

  function query() {
    const p = new URLSearchParams();
    if (state.mode) p.set('mode', state.mode);
    if (state.filter) p.set('sectors', state.filter.code);
    else if (state.all) p.set('sectors', 'all');
    if (state.size !== 'prev_value') p.set('size', state.size);
    // 盤後專用參數（每板塊、日期）只在「這次要的是盤後」時送：使用者切了盤後，或 auto 而目前是一般盤後（不是盤中篩選未追蹤）
    const eodControls = state.mode === 'eod' || (!state.mode && state.data && state.data.mode === 'eod' && state.data.mode_reason !== 'untracked');
    if (eodControls) {
      if (state.top !== null) p.set('top', String(state.top));
      if (state.date) p.set('date', state.date);
    }
    return p.toString();
  }

  // 請求進行中改了條件（篩選、工具列）：舊回應丟掉、做完立刻用新條件再要一次（tech 2.9.1、2.9.2）
  let busy = false;
  let pending = false;
  async function load() {
    busy = true;
    try { await loadOnce(); } finally {
      busy = false;
      if (pending) { pending = false; setTimeout(() => Poller.now('heatmap'), 0); }
    }
  }
  async function loadOnce() {
    const q = query();
    const filterAt = state.filter ? state.filter.code : null;
    try {
      const d = await API.get('heatmap.php' + (q ? '?' + q : ''));
      if (query() !== q || (state.filter ? state.filter.code : null) !== filterAt) { pending = true; return; } // 條件變了：這份是舊的
      state.error = null;
      if (state.filter && d.filter) {
        state.filter = { code: d.filter.code, name: d.filter.name, tracked: d.filter.tracked };
      }
      state.data = d;
      state.loading = false;
      Store.set('status', d.status);
      emit('data');
    } catch (e) {
      if (query() !== q || (state.filter ? state.filter.code : null) !== filterAt) { pending = true; return; } // 舊請求的錯誤：不動新條件
      if (state.filter && /找不到這個產業代碼/.test(e.message)) {
        // 帶了不存在的代碼：清掉篩選、立刻再要一次全部追蹤板塊（tech 2.9.1 第 5 點）
        state.filter = null;
        state.urlError = '找不到這個產業代碼';
        emit('filter');
        return loadOnce();
      }
      state.error = e.message;
      state.loading = false;
      emit('data');
    }
  }
  const every = () => {
    const d = state.data;
    if (!d) return HEATMAP_LIVE_MS;
    return d.mode === 'live' || d.mode_reason === 'untracked' ? HEATMAP_LIVE_MS : HEATMAP_EOD_MS;
  };

  window.HM = {
    state,
    on(k, fn) { (subs[k] = subs[k] || []).push(fn); return () => { subs[k] = subs[k].filter((f) => f !== fn); }; },
    refresh() { if (busy) pending = true; else Poller.now('heatmap'); },
    setFilter(f) {
      state.filter = { code: f.code, name: f.name, tracked: f.tracked };
      state.urlError = null;
      state.all = false;
      emit('filter');
      HM.refresh();
    },
    clearFilter() {
      if (!state.filter && !state.all) return false;
      state.filter = null;
      state.all = false;
      emit('filter');
      HM.refresh();
      return true;
    },
    set(k, v) {
      state[k] = v;
      if (k === 'view') { emit('view'); return; }
      if (k === 'selected') { emit('select'); return; }
      HM.refresh();
    },
    select(sym) { state.selected = sym; emit('select'); },
    /** 版面上有沒有 h-detail（決定方塊單擊是選取還是到看盤，art 5） */
    hasDetail: () => !!document.querySelector('.mod[data-id="h-detail"]'),
  };

  // 頁面層 Esc＝清除篩選（h-search、h-map 自己的 Esc 會先處理並 stopPropagation）
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || e.defaultPrevented) return;
    if (document.querySelector('.info-pop')) return;
    const t = e.target;
    if (t && /INPUT|SELECT|TEXTAREA/.test(t.tagName)) return;
    if (HM.clearFilter()) HM.announce?.('已清除板塊篩選，顯示全部追蹤板塊');
  });

  Layout.initStatic(document.getElementById('grid'), 'config/default-layout-heatmap.json')
    .then(() => Poller.every('heatmap', every, load))
    .catch((e) => { document.getElementById('grid').textContent = '版面載入失敗：' + e.message; });
})();
