/* h-toolbar 工具列（art 2-1、tech 2.7）：時段｜板塊晶片（和 h-search 同一個篩選）｜面積｜盤後每板塊與日期｜檢視。桌機以控制為單位換行。 */
Modules.register('h-toolbar', {
  title: '工具列',
  header: false,
  mount(body) {
    const { el } = U;
    let tracked = []; // [{code, name}]
    const box = el('div', { class: 'htb' });
    body.appendChild(box);
    const seg = (label, opts, cur, onPick, disabled = {}) => el('span', { class: 'seg', role: 'group', 'aria-label': label },
      ...opts.map(([k, t]) => el('button', { type: 'button', 'aria-pressed': String(k === cur), disabled: !!disabled[k], title: disabled[k] || null, onclick: () => onPick(k) }, t)));

    function render() {
      const s = HM.state;
      // 第一次載入失敗也照常畫控制（art 0.1、2-2）
      const d = s.data || { mode: s.mode || 'live', mode_reason: null, session: null, sectors: [], tracked_summary: null, dates: [], top: null };
      if (!s.filter && !s.all) tracked = d.sectors.map((x) => ({ code: x.code, name: x.name }));
      else if (d.tracked_summary) tracked = d.tracked_summary.map((x) => ({ code: x.code, name: x.name }));
      const untracked = d.mode_reason === 'untracked';
      const shownMode = s.mode || (untracked ? 'live' : d.mode);
      const off = d.session === 'pre' ? '今天還沒開盤' : d.session === 'holiday' ? '今天休市' : null;
      const items = [seg('時段', [['live', '盤中'], ['eod', '盤後']], shownMode, (k) => { if (k !== shownMode) HM.set('mode', k); }, off ? { live: off } : {})];
      const f = s.filter;
      const chipBtn = (code, name, pressed, onclick) => el('button', { type: 'button', 'aria-pressed': String(pressed), onclick }, name);
      const chips = el('span', { class: 'chips', role: 'group', 'aria-label': '板塊' },
        chipBtn('', '全部', !f && !s.all, () => { if (HM.clearFilter()) HM.announce?.('已清除板塊篩選，顯示全部追蹤板塊'); }),
        ...tracked.map((t) => chipBtn(t.code, t.name, !!f && f.code === t.code && f.tracked !== false, () => {
          if (f && f.code === t.code) { HM.clearFilter(); HM.announce?.('已清除板塊篩選，顯示全部追蹤板塊'); }
          else { HM.setFilter({ code: t.code, name: t.name, tracked: true }); HM.announce?.(`已篩選：${t.name}，熱力圖只顯示這個板塊`); }
        })));
      const eodControls = d.mode === 'eod' && !untracked;
      if (eodControls) {
        chips.appendChild(chipBtn('all', '全部上市產業', s.all, () => {
          if (s.all) { HM.clearFilter(); return; }
          // 「全部上市產業」＝清除篩選（發 filter 事件、宣讀）再看全部產業
          if (s.filter) { HM.clearFilter(); HM.announce?.('已清除板塊篩選，顯示全部追蹤板塊'); }
          HM.set('all', true);
        }));
      }
      items.push(chips, el('a', { class: 'set-link', href: 'settings.php#sectors' }, '改追蹤板塊 ›'));
      const size = el('select', { 'aria-label': '面積', onchange: (e) => HM.set('size', e.target.value) },
        el('option', { value: 'prev_value', selected: s.size === 'prev_value' }, '成交值（平方根）'),
        el('option', { value: 'equal', selected: s.size === 'equal' }, '等面積'),
        el('option', { value: 'cap', disabled: true }, '市值（第二階段）'));
      items.push(el('label', {}, '面積', size));
      if (eodControls) {
        const top = d.top ?? 30;
        items.push(el('label', {}, '每板塊', el('select', { onchange: (e) => HM.set('top', Number(e.target.value)) },
          ...[[9, '前 9 檔'], [30, '前 30 檔'], [0, '全部']].map(([v, t]) => el('option', { value: v, selected: top === v }, t)))));
        if (d.dates && d.dates.length) {
          items.push(el('label', {}, '日期', el('select', { onchange: (e) => HM.set('date', e.target.value) },
            ...d.dates.map((x) => el('option', { value: x, selected: x === d.trade_date }, x)))));
        }
      }
      items.push(seg('檢視', [['map', '方塊'], ['list', '列表']], s.view, (k) => HM.set('view', k)));
      box.replaceChildren(...items);
    }
    const offs = [HM.on('data', render), HM.on('filter', render), HM.on('view', render)];
    render();
    return { destroy() { offs.forEach((f) => f()); } };
  },
});
