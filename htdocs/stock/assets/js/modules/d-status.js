/* d-status 市場與資料狀態（art 1-8、tech 1.8）：status.php 每 15 秒；三項，第 2 項最多 2 行。 */
Modules.register('d-status', {
  title: '市場與資料狀態',
  mount(body, ctx) {
    const { el } = U;
    let s = null;
    const info = D.info(() => ['富果免費方案每分鐘 60 次，本站保留餘裕只用 55 次；自選與持倉最多占 20 次，其餘輪流更新代表股'], '額度說明');
    D.headRight(ctx).append(info);
    body.append(D.skeleton(3));
    const SESSION = { pre: '盤前', open: '盤中', closed: '收盤', holiday: '休市' };

    function render() {
      if (!s) return;
      let line1;
      if (s.session === 'holiday') {
        const t = `休市${s.holiday_name ? `（${s.holiday_name}）` : ''}，下個交易日 ${D.mmdd(s.next_trading_day)}`;
        line1 = el('div', { class: 'ln', title: t }, el('span', { class: 'st neu' }, '休市'), ' ', t.replace(/^休市/, ''));
      } else {
        const t = `最新報價 ${D.quoteTime(s.last_quote_at)}`;
        line1 = el('div', { class: 'ln', title: `${SESSION[s.session]} ${t}` }, el('span', { class: 'st ' + (s.session === 'open' ? 'pt' : 'neu') }, SESSION[s.session]), ' ', el('span', { class: 'tx2 num' }, t));
      }
      const src = s.source === 'fugle' ? el('span', {}, '富果') : el('span', { class: 'ds mock' }, '模擬行情');
      const eng = s.engine === 'worker' ? el('span', { class: 'tx2' }, ' · 行情程式 正常')
        : s.engine === 'inline' ? el('span', { class: 'tx2' }, ' · 未開啟行情程式：分頁在背景時不會更新')
          : el('span', { class: 'danger' }, ' · ⚠ 行情程式停止');
      const hol = s.holidays_updated_at ? null : el('span', { class: 'tx3', style: 'font-size:12px' }, ' 休市日資料未匯入');
      const line2Text = `${s.source === 'fugle' ? '富果' : '模擬行情'}${eng.textContent}${hol ? hol.textContent : ''}`;
      const line2 = el('div', { class: 'ln2', title: line2Text }, src, eng, hol);
      const wide = body.clientWidth >= 300;
      const pct = Math.min(1, s.rate_used / Math.max(1, s.rate_limit));
      const line3 = el('div', { class: 'ln3' }, el('span', { class: 'num' }, `本分鐘 ${s.rate_used}／${s.rate_limit} 次`),
        wide ? el('span', { class: 'qbar' + (s.rate_used >= 50 ? ' hi' : ''), role: 'img', 'aria-label': `額度 ${s.rate_used}／${s.rate_limit}` }, el('i', { style: `width:${pct * 100}%` })) : null,
        el('span', { class: 'tx2' }, s.round_seconds ? `實測約 ${s.round_seconds} 秒一輪` : '實測一輪：—'));
      body.replaceChildren(el('div', { class: 'dst' }, line1, line2, line3));
    }
    Poller.every('d-status', 15000, async () => {
      try {
        s = await API.get('status.php');
        Store.set('status', s);
        render();
      } catch (e) {
        body.replaceChildren(D.error(() => Poller.now('d-status'), '⚠ 讀不到狀態'));
      }
    });
    return { destroy() { Poller.stop('d-status'); }, resize: render };
  },
});
