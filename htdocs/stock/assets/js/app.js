/*
 * 看盤頁主程式：API 呼叫、輪詢、畫面更新。
 * 輪詢節奏（HANDOFF 第 6 節）：報價與五檔約 2 秒（只在交易時段、頁籤可見時）、
 * 分 K 60 秒、日 K 開頁讀一次；帳戶與委託 10 秒。
 */
(function () {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const CSRF = $('meta[name="csrf-token"]').content;
  // K 線刻度：分 K 與 4H（240）走 candles.php，日 D、週 W 走 daily.php
  const TIMEFRAMES = ['1', '5', '15', '60', '240', 'D', 'W'];
  const isDailyTf = (tf) => tf === 'D' || tf === 'W';

  const state = {
    symbol: localStorage.getItem('stockt.symbol') || null,
    tf: TIMEFRAMES.includes(localStorage.getItem('stockt.tf')) ? localStorage.getItem('stockt.tf') : 'D',
    side: 'buy',
    type: 'limit',
    quote: null,
    marketOpen: false,
    settings: { fee_rate: 0.001425, fee_discount: 1, fee_min: 20 },
    positions: [],
    orderFilter: 'open',
    timers: {},
  };

  // ------------------------------------------------------------------ 工具

  async function api(path, body) {
    const opts = { headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (body !== undefined) {
      opts.method = 'POST';
      opts.headers['Content-Type'] = 'application/json';
      opts.headers['X-CSRF-Token'] = CSRF;
      opts.body = JSON.stringify(body);
    }
    let res;
    try {
      res = await fetch('api/' + path, opts);
    } catch (e) {
      throw new Error('連線失敗，請確認 Apache 是否在執行');
    }
    if (res.status === 401) {
      location.href = 'login.php';
      throw new Error('未登入');
    }
    let json;
    try {
      json = await res.json();
    } catch (e) {
      throw new Error(`伺服器回傳格式錯誤（HTTP ${res.status}）`);
    }
    if (!json.ok) throw new Error(json.error || '未知錯誤');
    return json.data;
  }

  function el(tag, attrs = {}, ...children) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'dataset') Object.assign(n.dataset, v);
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v === true ? '' : v);
    }
    for (const c of children.flat()) {
      if (c === null || c === undefined) continue;
      n.append(c instanceof Node ? c : document.createTextNode(String(c)));
    }
    return n;
  }

  const money = (v) => (v === null || v === undefined ? '—' : Math.round(v).toLocaleString('zh-TW'));
  const signed = (v, d = 0) => (v === null || v === undefined ? '—' : (v > 0 ? '+' : '') + (d ? Number(v).toFixed(d) : money(v)));
  const tone = (v) => (v > 0 ? 'up' : v < 0 ? 'down' : '');
  const price = (v) => (v === null || v === undefined ? '—' : Number(v).toLocaleString('zh-TW', { maximumFractionDigits: 2 }));

  function tickSize(p) {
    if (p < 10) return 0.01;
    if (p < 50) return 0.05;
    if (p < 100) return 0.1;
    if (p < 500) return 0.5;
    if (p < 1000) return 1;
    return 5;
  }
  const roundTick = (p) => {
    const t = tickSize(p);
    return Math.round(Math.round(p / t) * t * 100) / 100;
  };

  function calcFee(amount) {
    const s = state.settings;
    return Math.max(Math.round(amount * s.fee_rate * s.fee_discount), s.fee_min);
  }

  function setMsg(node, text, ok = false) {
    node.textContent = text;
    node.classList.toggle('ok', ok);
    node.classList.toggle('err', !ok && !!text);
  }

  function schedule(name, fn, ms) {
    clearTimeout(state.timers[name]);
    state.timers[name] = setTimeout(fn, ms);
  }

  // ------------------------------------------------------------------ 自選股

  const wlList = $('#wl-list');

  async function loadWatchlist(data) {
    try {
      renderWatchlist(data || (await api('watchlist.php')));
    } catch (e) {
      console.warn(e);
    }
  }

  function renderWatchlist(rows) {
    wlList.replaceChildren(...rows.map((r) => el('li', {
      class: r.symbol === state.symbol ? 'active' : '',
      draggable: 'true',
      dataset: { symbol: r.symbol },
      onclick: () => selectSymbol(r.symbol),
    },
      el('div', { class: 'wl-name' }, el('b', {}, r.symbol), ' ', el('span', { class: 'muted' }, r.name || '')),
      el('div', { class: 'wl-price ' + tone(r.change) }, price(r.last), ' ', el('small', {}, r.change_pct === null ? '' : signed(r.change_pct, 2) + '%')),
      el('button', {
        class: 'wl-remove', title: '移除', 'aria-label': `移除 ${r.symbol}`,
        onclick: async (ev) => {
          ev.stopPropagation();
          renderWatchlist(await api('watchlist.php', { action: 'remove', symbol: r.symbol }));
        },
      }, '×'),
    )));
    if (!state.symbol && rows.length) selectSymbol(rows[0].symbol);
  }

  // 拖曳排序
  let dragging = null;
  wlList.addEventListener('dragstart', (e) => {
    dragging = e.target.closest('li');
    dragging?.classList.add('dragging');
  });
  wlList.addEventListener('dragover', (e) => {
    e.preventDefault();
    const over = e.target.closest('li');
    if (!dragging || !over || over === dragging) return;
    const r = over.getBoundingClientRect();
    wlList.insertBefore(dragging, e.clientY > r.top + r.height / 2 ? over.nextSibling : over);
  });
  wlList.addEventListener('dragend', async () => {
    dragging?.classList.remove('dragging');
    dragging = null;
    const symbols = $$('li', wlList).map((li) => li.dataset.symbol);
    renderWatchlist(await api('watchlist.php', { action: 'reorder', symbols }));
  });

  $('#wl-add').addEventListener('submit', async (e) => {
    e.preventDefault();
    const input = $('#wl-symbol');
    const symbol = input.value.trim().toUpperCase();
    try {
      renderWatchlist(await api('watchlist.php', { action: 'add', symbol }));
      input.value = '';
      selectSymbol(symbol);
    } catch (err) {
      alert(err.message);
    }
  });

  // ------------------------------------------------------------------ 圖表與報價

  const chart = new window.StockChart($('#chart-main'), $('#chart-subs'), $('#legend'));

  function currentIndicators() {
    return $$('#overlay-toggles input:checked').map((i) => i.dataset.ind);
  }
  $$('#overlay-toggles input').forEach((i) => {
    const saved = localStorage.getItem('stockt.ind.' + i.dataset.ind);
    if (saved !== null) i.checked = saved === '1';
    i.addEventListener('change', () => {
      localStorage.setItem('stockt.ind.' + i.dataset.ind, i.checked ? '1' : '0');
      chart.setIndicators(currentIndicators());
    });
  });
  chart.setIndicators(currentIndicators());

  $$('#tf-buttons button').forEach((b) => {
    b.classList.toggle('active', b.dataset.tf === state.tf);
    b.addEventListener('click', () => {
      state.tf = b.dataset.tf;
      localStorage.setItem('stockt.tf', state.tf);
      $$('#tf-buttons button').forEach((x) => x.classList.toggle('active', x === b));
      loadCandles();
    });
  });

  async function selectSymbol(symbol) {
    const changed = symbol !== state.symbol;
    state.symbol = symbol;
    localStorage.setItem('stockt.symbol', symbol);
    $$('#wl-list li').forEach((li) => li.classList.toggle('active', li.dataset.symbol === symbol));
    $('#q-symbol').textContent = symbol;
    $('#order-symbol').textContent = symbol;
    if (changed) {
      state.quote = null;
      $('#o-price').value = '';
      $('#q-name').textContent = '';
    }
    await pollQuote();
    loadCandles();
  }

  async function loadCandles() {
    if (!state.symbol) return;
    const symbol = state.symbol;
    const tf = state.tf;
    try {
      const data = isDailyTf(tf)
        ? await api(`daily.php?symbol=${encodeURIComponent(symbol)}&period=${tf}`)
        : await api(`candles.php?symbol=${encodeURIComponent(symbol)}&timeframe=${tf}`);
      if (symbol !== state.symbol || tf !== state.tf) return; // 使用者已切換
      chart.setData(data.candles, { intraday: !isDailyTf(tf), weekly: tf === 'W' });
      $('#legend').classList.toggle('empty', data.candles.length === 0);
      if (!data.candles.length) $('#legend').textContent = isDailyTf(tf) ? '沒有日 K 資料' : '還沒有分 K 資料（盤中才會有）';
    } catch (e) {
      $('#legend').textContent = '圖表載入失敗：' + e.message;
    }
    // 分 K、4H 每 60 秒重抓；日 K、週 K 只在開頁或切換時讀
    if (!isDailyTf(tf) && state.marketOpen) schedule('candles', loadCandles, 60000);
    else clearTimeout(state.timers.candles);
  }

  async function pollQuote() {
    if (!state.symbol) return;
    const symbol = state.symbol;
    try {
      const q = await api('quote.php?symbol=' + encodeURIComponent(symbol));
      if (symbol !== state.symbol) return;
      const firstQuote = !state.quote;
      state.quote = q;
      const wasOpen = state.marketOpen;
      state.marketOpen = !!q.market_open;
      renderQuote(q);
      if (!firstQuote) chart.updateLast(q.last, q);
      if (!$('#o-price').value && q.last) $('#o-price').value = q.last;
      updateEstimate();
      if (!wasOpen && state.marketOpen && !isDailyTf(state.tf)) loadCandles();
    } catch (e) {
      $('#q-time').textContent = '報價錯誤：' + e.message;
    }
    // 交易時段每 2 秒；休市每 60 秒確認一次（是否開盤）
    schedule('quote', tick, state.marketOpen ? 2000 : 60000);
  }

  function tick() {
    if (document.hidden) return; // 頁籤隱藏時暫停，回來時 visibilitychange 會再啟動
    pollQuote();
  }

  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      pollQuote();
      refreshTrading();
    }
  });

  function renderQuote(q) {
    $('#q-name').textContent = q.name || '';
    const last = $('#q-last');
    last.textContent = price(q.last);
    last.className = tone(q.change);
    const chg = $('#q-change');
    chg.textContent = q.change === null ? '' : `${signed(q.change, 2)} (${signed(q.change_pct, 2)}%)`;
    chg.className = tone(q.change);
    $('#q-open').textContent = price(q.open);
    $('#q-high').textContent = price(q.high);
    $('#q-low').textContent = price(q.low);
    $('#q-volume').textContent = money(q.volume);
    $('#q-time').textContent = (q.time || '') + (q.stale ? '（快取，富果呼叫已達上限）' : '');

    const status = $('#market-status');
    status.textContent = q.market_open ? '交易中' : '休市';
    status.classList.toggle('live', !!q.market_open);
    const src = $('#source-badge');
    src.hidden = q.source !== 'mock';
    src.textContent = '模擬行情';
    src.title = '沒有設定富果金鑰，價格是程式產生的模擬資料';

    const rows = [];
    for (let i = 0; i < 5; i++) {
      const b = q.bids?.[i];
      const a = q.asks?.[i];
      const cell = (lvl, cls) => el('td', {
        class: 'p ' + cls + (lvl ? ' clickable' : ''),
        onclick: lvl ? () => { $('#o-price').value = lvl.price; updateEstimate(); } : null,
      }, lvl ? price(lvl.price) : '');
      rows.push(el('tr', {},
        el('td', { class: 'v' }, b ? b.size.toLocaleString() : ''),
        cell(b, tone(b ? b.price - q.ref : 0)),
        cell(a, tone(a ? a.price - q.ref : 0)),
        el('td', { class: 'v' }, a ? a.size.toLocaleString() : ''),
      ));
    }
    $('#book tbody').replaceChildren(...rows);
  }

  // ------------------------------------------------------------------ 下單

  const priceInput = $('#o-price');
  const lotsInput = $('#o-lots');

  function setSide(side) {
    state.side = side;
    $$('.order-form [data-side]').forEach((b) => b.classList.toggle('active', b.dataset.side === side));
    const btn = $('#o-submit');
    btn.textContent = side === 'buy' ? '買進' : '賣出';
    btn.classList.toggle('buy', side === 'buy');
    btn.classList.toggle('sell', side === 'sell');
    updateEstimate();
  }

  function setType(type) {
    state.type = type;
    $$('.order-form [data-type]').forEach((b) => b.classList.toggle('active', b.dataset.type === type));
    priceInput.disabled = type === 'market';
    $$('.order-form [data-step]').forEach((b) => (b.disabled = type === 'market'));
    updateEstimate();
  }

  $$('.order-form [data-side]').forEach((b) => b.addEventListener('click', () => setSide(b.dataset.side)));
  $$('.order-form [data-type]').forEach((b) => b.addEventListener('click', () => setType(b.dataset.type)));
  $$('.order-form [data-step]').forEach((b) => b.addEventListener('click', () => {
    const p = parseFloat(priceInput.value) || state.quote?.last || 0;
    const dir = Number(b.dataset.step);
    // 往下跳時用「下一檔」的升降單位，跨級距才不會跳錯
    const t = dir > 0 ? tickSize(p) : tickSize(p - 1e-9);
    priceInput.value = roundTick(Math.max(0.01, p + dir * t));
    updateEstimate();
  }));
  $$('.order-form [data-lots]').forEach((b) => b.addEventListener('click', () => {
    lotsInput.value = Math.min(499, Math.max(1, (parseInt(lotsInput.value, 10) || 1) + Number(b.dataset.lots)));
    updateEstimate();
  }));
  priceInput.addEventListener('input', updateEstimate);
  lotsInput.addEventListener('input', updateEstimate);

  function updateEstimate() {
    const lots = parseInt(lotsInput.value, 10) || 0;
    const q = state.quote;
    const p = state.type === 'market'
      ? (state.side === 'buy' ? q?.asks?.[0]?.price : q?.bids?.[0]?.price)
      : parseFloat(priceInput.value);
    const out = $('#o-estimate');
    if (!lots || !p) {
      out.textContent = '';
      return;
    }
    const amount = Math.round(p * lots * 1000);
    const fee = calcFee(amount);
    const tax = state.side === 'sell' ? Math.floor(amount * 0.003) : 0;
    const total = state.side === 'buy' ? amount + fee : amount - fee - tax;
    const pos = state.positions.find((x) => x.symbol === state.symbol);
    out.textContent = `${state.type === 'market' ? '約 ' : ''}${money(amount)} 元，手續費 ${money(fee)}`
      + (tax ? `，證交稅 ${money(tax)}` : '')
      + `；${state.side === 'buy' ? '需' : '入帳'} ${money(total)} 元`
      + (state.side === 'sell' ? `（持有 ${pos ? pos.shares / 1000 : 0} 張）` : '');
  }

  $('#order-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const msg = $('#o-msg');
    const lots = parseInt(lotsInput.value, 10);
    if (!state.symbol) return setMsg(msg, '請先選擇股票');
    if (!(lots >= 1 && lots <= 499)) return setMsg(msg, '張數要介於 1 到 499');
    const body = {
      action: 'place',
      symbol: state.symbol,
      side: state.side,
      type: state.type,
      qty: lots * 1000,
      note: $('#o-note').value,
    };
    if (state.type === 'limit') {
      body.price = parseFloat(priceInput.value);
      if (!(body.price > 0)) return setMsg(msg, '請輸入限價');
    }
    const btn = $('#o-submit');
    btn.disabled = true;
    try {
      const o = await api('orders.php', body);
      const label = o.status === 'filled' ? '已成交' : '已委託，等待成交';
      setMsg(msg, `${label}：${o.side === 'buy' ? '買' : '賣'} ${o.symbol} ${o.qty / 1000} 張`, true);
      $('#o-note').value = '';
    } catch (err) {
      setMsg(msg, err.message);
    } finally {
      btn.disabled = false;
      refreshTrading();
    }
  });

  // ------------------------------------------------------------------ 委託、持倉、成交

  const STATUS = { open: '未成交', filled: '已成交', cancelled: '已撤單', rejected: '拒絕' };

  async function loadOrders() {
    const rows = await api('orders.php?status=' + state.orderFilter);
    $('#orders-table tbody').replaceChildren(...(rows.length ? rows.map((o) => el('tr', { class: 'st-' + o.status },
      el('td', {}, o.created_at.slice(5, 16)),
      el('td', {}, el('a', { href: '#', onclick: (e) => { e.preventDefault(); selectSymbol(o.symbol); } }, o.symbol)),
      el('td', { class: o.side === 'buy' ? 'up' : 'down' }, o.side === 'buy' ? '買' : '賣'),
      el('td', {}, o.type === 'market' ? '市價' : '限價'),
      el('td', {}, o.price === null ? '市價' : price(o.price)),
      el('td', {}, o.qty / 1000),
      el('td', {}, STATUS[o.status]),
      el('td', {}, o.fill_price === null ? '' : price(o.fill_price)),
      el('td', { class: 'note' }, o.note || ''),
      el('td', {}, o.status === 'open' ? el('button', {
        class: 'btn small',
        onclick: async () => {
          try {
            await api('orders.php', { action: 'cancel', order_id: o.id });
          } catch (err) {
            alert(err.message);
          }
          refreshTrading();
        },
      }, '撤單') : ''),
    )) : [el('tr', {}, el('td', { colspan: 10, class: 'muted center' }, '沒有委託'))]));
    return rows;
  }

  $$('#order-filter button').forEach((b) => b.addEventListener('click', () => {
    state.orderFilter = b.dataset.status;
    $$('#order-filter button').forEach((x) => x.classList.toggle('active', x === b));
    loadOrders();
  }));

  async function loadPositions() {
    const d = await api('positions.php');
    const a = d.account;
    state.positions = d.positions;
    state.settings = d.settings;
    $('#acc-equity').textContent = money(a.equity);
    $('#acc-equity').className = tone(a.total_pnl);
    $('#acc-equity').title = `初始資金 ${money(a.initial_cash)}，總損益 ${signed(a.total_pnl)}`;
    $('#acc-available').textContent = money(a.available);
    $('#acc-reserved').textContent = money(a.reserved);
    $('#acc-unrealized').textContent = signed(a.unrealized);
    $('#acc-unrealized').className = tone(a.unrealized);
    $('#acc-realized').textContent = signed(a.realized);
    $('#acc-realized').className = tone(a.realized);

    $('#positions-table tbody').replaceChildren(...(d.positions.length ? d.positions.map((p) => el('tr', {},
      el('td', {}, el('a', { href: '#', onclick: (e) => { e.preventDefault(); selectSymbol(p.symbol); } }, p.symbol)),
      el('td', {}, p.name),
      el('td', {}, (p.shares / 1000).toLocaleString()),
      el('td', {}, p.shares.toLocaleString()),
      el('td', {}, Number(p.avg_cost).toFixed(2)),
      el('td', {}, price(p.last)),
      el('td', {}, money(p.market_value)),
      el('td', { class: tone(p.unrealized) }, signed(p.unrealized)),
      el('td', { class: tone(p.unrealized_pct) }, p.unrealized_pct === null ? '—' : signed(p.unrealized_pct, 2) + '%'),
      el('td', { class: tone(p.realized_pnl) }, signed(p.realized_pnl)),
    )) : [el('tr', {}, el('td', { colspan: 10, class: 'muted center' }, '目前沒有持股'))]));

    $('#fills-table tbody').replaceChildren(...(d.fills.length ? d.fills.map((f) => el('tr', {},
      el('td', {}, f.filled_at.slice(0, 16)),
      el('td', {}, f.symbol),
      el('td', { class: f.side === 'buy' ? 'up' : 'down' }, f.side === 'buy' ? '買' : '賣'),
      el('td', {}, price(f.price)),
      el('td', {}, f.qty / 1000),
      el('td', {}, money(f.price * f.qty)),
      el('td', {}, money(f.fee)),
      el('td', {}, money(f.tax)),
    )) : [el('tr', {}, el('td', { colspan: 8, class: 'muted center' }, '還沒有成交紀錄'))]));
    updateEstimate();
  }

  async function refreshTrading() {
    try {
      await Promise.all([loadPositions(), loadOrders(), loadWatchlist()]);
    } catch (e) {
      console.warn(e);
    }
    schedule('trading', () => { if (!document.hidden) refreshTrading(); }, state.marketOpen ? 10000 : 30000);
  }

  // ------------------------------------------------------------------ 分頁

  $$('#tabs button').forEach((b) => b.addEventListener('click', () => {
    $$('#tabs button').forEach((x) => x.classList.toggle('active', x === b));
    $$('.tab').forEach((t) => (t.hidden = t.id !== 'tab-' + b.dataset.tab));
    if (b.dataset.tab === 'memos') loadMemos();
    if (b.dataset.tab === 'settings') loadSettings();
  }));

  // ------------------------------------------------------------------ 交易筆記

  async function loadMemos() {
    const rows = await api('memos.php');
    $('#memo-list').replaceChildren(...(rows.length ? rows.map((m) => el('article', { class: 'memo' },
      el('header', {},
        el('b', {}, m.date), ' ',
        m.symbol ? el('span', { class: 'tag' }, m.symbol) : null, ' ',
        m.mood ? el('span', { class: 'tag mood' }, m.mood) : null,
        el('span', { class: 'actions' },
          el('button', { class: 'btn small', onclick: () => editMemo(m) }, '編輯'),
          el('button', {
            class: 'btn small danger',
            onclick: async () => {
              if (!confirm('刪除這篇筆記？')) return;
              await api('memos.php', { action: 'delete', id: m.id });
              loadMemos();
            },
          }, '刪除'),
        ),
      ),
      m.plan ? el('p', { class: 'plan' }, el('span', { class: 'muted' }, '計畫：'), m.plan) : null,
      m.body ? el('p', {}, m.body) : null,
    )) : [el('p', { class: 'muted' }, '還沒有筆記')]));
  }

  function editMemo(m) {
    $('#m-id').value = m ? m.id : '';
    $('#m-date').value = m ? m.date : new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Taipei' });
    $('#m-symbol').value = m ? m.symbol || '' : state.symbol || '';
    $('#m-mood').value = m ? m.mood || '' : '';
    $('#m-plan').value = m ? m.plan || '' : '';
    $('#m-body').value = m ? m.body || '' : '';
    $('#m-submit').textContent = m ? '儲存修改' : '新增筆記';
    $('#m-cancel').hidden = !m;
    if (m) $('#memo-form').scrollIntoView({ behavior: 'smooth' });
  }

  $('#m-cancel').addEventListener('click', () => editMemo(null));

  $('#memo-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = $('#m-id').value;
    const body = {
      action: id ? 'update' : 'create',
      id: id ? Number(id) : undefined,
      date: $('#m-date').value,
      symbol: $('#m-symbol').value.trim().toUpperCase(),
      mood: $('#m-mood').value,
      plan: $('#m-plan').value,
      body: $('#m-body').value,
    };
    try {
      await api('memos.php', body);
      setMsg($('#m-msg'), id ? '已儲存' : '已新增', true);
      editMemo(null);
      loadMemos();
    } catch (err) {
      setMsg($('#m-msg'), err.message);
    }
  });

  // ------------------------------------------------------------------ 設定

  async function loadSettings() {
    const s = await api('settings.php');
    state.settings = s;
    $('#s-rate').value = (s.fee_rate * 100).toFixed(4) + '%';
    $('#s-discount').value = s.fee_discount;
    $('#s-min').value = s.fee_min;
  }

  $('#settings-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      state.settings = await api('settings.php', {
        action: 'save',
        fee_discount: parseFloat($('#s-discount').value),
        fee_min: parseInt($('#s-min').value, 10),
      });
      setMsg($('#s-msg'), '已儲存', true);
      updateEstimate();
    } catch (err) {
      setMsg($('#s-msg'), err.message);
    }
  });

  $('#reset-account').addEventListener('click', async () => {
    if (!confirm('確定要重設模擬帳戶？所有委託、成交與持倉都會清除。')) return;
    try {
      await api('settings.php', { action: 'reset_account' });
      refreshTrading();
    } catch (err) {
      alert(err.message);
    }
  });

  // ------------------------------------------------------------------ 啟動

  setSide('buy');
  setType('limit');
  editMemo(null);
  (async () => {
    const saved = state.symbol;
    const wl = await api('watchlist.php').catch(() => []);
    renderWatchlist(wl); // 沒有記住的股票時，會自動選第一檔
    if (saved) selectSymbol(saved);
    refreshTrading();
  })();
})();
