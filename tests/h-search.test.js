// h-search 純函式（art 2-7、tech 2.8、2.9；v5.1／v5.2 測試清單）＋ h-status 的 per_sector_reduced：node tests/h-search.test.js
const assert = require('assert');
const path = require('path');
const js = (f) => path.join(__dirname, '..', 'htdocs', 'stock', 'assets', 'js', 'modules', f);
const H = require(js('h-search.js'));
const S = require(js('h-status.js'));
let n = 0;
const t = (name, fn) => { fn(); n++; console.log('  ok  ' + name); };

const base = { tooLong: false, notFound: null, urlError: null, filter: null, data: null };
const data = (o) => ({ mode: 'live', mode_reason: null, session: 'open', trade_date: '2026-12-11', top: 30, per_sector: 7, sector_count: 7, sector_max: 7,
  filter: { code: '24', name: '半導體業', tracked: true, live: true }, sectors: [{ count: 7, others: null }], ...o });
const f24 = { code: '24', name: '半導體業', tracked: true };

t('第 2 列：預設', () => assert.strictEqual(H.row2(base).text, '例：半導、24。按確認或 Enter 只看這個板塊'));
t('第 2 列：沒結果', () => assert.strictEqual(H.row2({ ...base, notFound: 'zzz' }).text, '找不到「zzz」，篩選沒有改變；可打代碼（例：24）或名稱（例：半導）'));
t('第 2 列：太長（v5.2）', () => assert.strictEqual(H.row2({ ...base, tooLong: true }).text, '搜尋字太長（最多 20 字），篩選沒有改變'));
t('第 2 列：網址不合法', () => assert.strictEqual(H.row2({ ...base, urlError: '找不到這個產業代碼' }).text, '找不到這個產業代碼'));
t('第 2 列：篩選中・盤中', () => assert.strictEqual(H.row2({ ...base, filter: f24, data: data({}) }).text, '只顯示 半導體業 的 7 檔代表股；按「清除」回到全部追蹤板塊'));
t('第 2 列：篩選中・盤後前 30 檔＋其他', () => assert.strictEqual(H.row2({ ...base, filter: f24, data: data({ mode: 'eod', sectors: [{ count: 72, others: { count: 42 } }] }) }).text,
  '只顯示 半導體業 依成交值前 30 檔＋其他；按「清除」回到全部追蹤板塊'));
t('第 2 列：盤後 others = null（總檔數 ≤ top）→ 全部 n 檔＋後半句', () => assert.strictEqual(H.row2({ ...base, filter: { code: '34', name: '電子商務' }, data: data({ mode: 'eod', filter: { code: '34', name: '電子商務', tracked: false }, sectors: [{ count: 4, others: null }] }) }).text,
  '只顯示 電子商務 全部 4 檔；按「清除」回到全部追蹤板塊'));
t('第 2 列：盤後 top = 0 → 全部 n 檔', () => assert.strictEqual(H.row2({ ...base, filter: f24, data: data({ mode: 'eod', top: 0, sectors: [{ count: 72, others: null }] }) }).text,
  '只顯示 半導體業 全部 72 檔；按「清除」回到全部追蹤板塊'));

const un = (o) => data({ mode: 'eod', mode_reason: 'untracked', filter: { code: '22', name: '生技醫療業', tracked: false, live: false }, ...o });
const TAIL = '盤中不幫未追蹤的板塊另外輪詢：富果免費方案每分鐘只有 55 次可用，已經全部分給追蹤的板塊。';
t('未追蹤・盤中・未滿 7 個：句子、連結、title', () => {
  const r = H.row2({ ...base, filter: { code: '22' }, data: un({ sector_count: 5 }) });
  assert.strictEqual(r.text, '盤中只有前一交易日（12/11）收盤資料；未追蹤的板塊不會盤中更新');
  assert.deepStrictEqual(r.link, ['加入追蹤 ›', 'settings.php#sectors']);
  assert.strictEqual(r.title, `${r.text}。加入追蹤後約 10 分鐘內開始盤中更新（追蹤 6～7 個板塊時每板塊代表股減為 8／7 檔）。${TAIL}`);
});
t('未追蹤・盤中・已滿 7 個', () => {
  const r = H.row2({ ...base, filter: { code: '22' }, data: un({ sector_count: 7 }) });
  assert.strictEqual(r.text, '盤中只有前一交易日（12/11）收盤資料；已追蹤 7 個板塊（上限）');
  assert.strictEqual(r.link[0], '改追蹤板塊 ›');
  assert.strictEqual(r.title, `${r.text}。先在設定頁換掉一個追蹤板塊，約 10 分鐘內開始盤中更新。${TAIL}`);
});
t('未追蹤・收盤後・未滿 7 個', () => {
  const r = H.row2({ ...base, filter: { code: '22' }, data: un({ session: 'closed', sector_count: 3 }) });
  assert.strictEqual(r.text, '收盤後還沒匯入今天的資料，目前是前一交易日（12/11）收盤');
  assert.strictEqual(r.link[0], '加入追蹤 ›');
  assert.strictEqual(r.title, `${r.text}。加入追蹤後，下個交易日起盤中更新（追蹤 6～7 個板塊時每板塊代表股減為 8／7 檔）。${TAIL}`);
});
t('未追蹤・收盤後・已滿 7 個', () => {
  const r = H.row2({ ...base, filter: { code: '22' }, data: un({ session: 'closed', sector_count: 7 }) });
  assert.strictEqual(r.link[0], '改追蹤板塊 ›');
  assert.strictEqual(r.title, `${r.text}。先在設定頁換掉一個追蹤板塊，下個交易日起盤中更新。${TAIL}`);
});
t('三句最長 ≤ 36 字（日期 5 個半形算 2.5）', () => {
  ['盤中只有前一交易日（12/11）收盤資料；未追蹤的板塊不會盤中更新', '盤中只有前一交易日（12/11）收盤資料；已追蹤 7 個板塊（上限）', '收盤後還沒匯入今天的資料，目前是前一交易日（12/11）收盤']
    .forEach((s) => assert([...s].reduce((a, c) => a + (/[ -~]/.test(c) ? 0.5 : 1), 0) <= 36));
});

t('下拉 aria-label：追蹤中', () => assert.strictEqual(H.optionLabel({ code: '24', name: '半導體業', tracked: true, eod_count: 96 }, 'open', null), '24 半導體業，追蹤中'));
t('下拉 aria-label：未追蹤＋盤中', () => assert.strictEqual(H.optionLabel({ code: '22', name: '生技醫療業', tracked: false, eod_count: 62 }, 'open', null), '22 生技醫療業，未追蹤，盤中只有前一交易日資料'));
t('下拉 aria-label：未追蹤＋盤後不加「盤中」', () => assert.strictEqual(H.optionLabel({ code: '22', name: '生技醫療業', tracked: false, eod_count: 62 }, 'closed', null), '22 生技醫療業，未追蹤'));
t('下拉 aria-label：沒有上市資料', () => assert.strictEqual(H.optionLabel({ code: '33', name: '農業科技業', tracked: false, eod_count: 0 }, 'pre', null), '33 農業科技業，未追蹤，沒有上市資料'));
t('下拉 aria-label：篩選中', () => assert.strictEqual(H.optionLabel({ code: '24', name: '半導體業', tracked: true, eod_count: 96 }, 'open', '24'), '24 半導體業，追蹤中，篩選中'));

t('?sector=：/^\\d{2}$/ 才算', () => {
  assert(H.validSectorParam('24'));
  ['2', '240', 'ab', '2a', '', null].forEach((v) => assert(!H.validSectorParam(v)));
});
t('?sector= 壞編碼：URLSearchParams 不丟例外，decodeURIComponent 會（頁面用 try/catch）', () => {
  assert.throws(() => decodeURIComponent('%E0'));
  assert(!H.validSectorParam(new URLSearchParams('sector=%E0').get('sector')));
});
t('Enter：「24 半導」只用兩位代碼、全名相同優先、否則第一列', () => {
  const items = [{ code: '24', name: '半導體業' }, { code: '26', name: '光電業' }];
  assert.strictEqual(H.pickForEnter('24 半導', items).code, '24');
  assert.strictEqual(H.pickForEnter('99 x', items), null);
  assert.strictEqual(H.pickForEnter('光電業', items).code, '26');
  assert.strictEqual(H.pickForEnter('電', items).code, '24');
  assert.strictEqual(H.pickForEnter('zzz', []), null);
});

t('其他錯誤（v5.2）：下拉只有 1 列可選的 option「⚠ 讀取失敗，按 Enter 重試」，↓ 選得到', () => {
  const rows = H.resultRows({ err: true });
  assert.deepStrictEqual(rows, [{ kind: 'err', text: '⚠ 讀取失敗，按 Enter 重試' }]);
  assert.strictEqual(H.moveSel(rows, -1, true), 0);
  assert.strictEqual(H.moveSel(rows, 0, true), 0);
});
t('400 錯誤列不能選：↓ 跳過', () => {
  const rows = H.resultRows({ bad: '搜尋字太長（最多 20 字）' });
  assert.deepStrictEqual(rows, [{ kind: 'bad', text: '⚠ 搜尋字太長（最多 20 字）' }]);
  assert.strictEqual(H.moveSel(rows, -1, true), -1);
});
t('結果列：沒結果、還有 n 個產業都不能選；↓↑ 頭尾循環', () => {
  const rows = H.resultRows({ ok: { q: '業', more: 9, items: [{ code: '01' }, { code: '02' }] } });
  assert.deepStrictEqual(rows.map((r) => r.kind), ['item', 'item', 'more']);
  assert.strictEqual(H.moveSel(rows, 1, true), 0);
  assert.strictEqual(H.moveSel(rows, 0, false), 1);
  assert.deepStrictEqual(H.resultRows({ ok: { q: 'zzz', more: 0, items: [] } }), [{ kind: 'none', text: '找不到「zzz」的產業' }]);
});
t('前端快取鍵和伺服器同樣正規化', () => assert.strictEqual(H.normQ('  ２４　半導 '), '24 半導'));
t('h-status ⓘ：untracked、universe all、per_sector 7 → 有 per_sector_reduced', () => assert(S.perSectorReduced({ universe: 'all', mode_reason: 'untracked', per_sector: 7 })));
t('h-status ⓘ：reps、per_sector 10 → 沒有', () => assert(!S.perSectorReduced({ universe: 'reps', mode_reason: null, per_sector: 10 })));
t('h-status ⓘ：盤後 all（per_sector null）→ 沒有', () => assert(!S.perSectorReduced({ universe: 'all', mode_reason: null, per_sector: null })));
console.log(`\n全部通過（${n} 項）`);
