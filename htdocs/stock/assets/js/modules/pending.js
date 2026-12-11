/* 第 5 步才會完成的模組：先佔位置，版面引擎可以排版 */
[['order', '下單區'], ['account', '帳戶資產'], ['positions', '持倉損益'], ['orders', '委託／成交']].forEach(([id, title]) => {
  Modules.register(id, { title, mount(body) { body.append(U.el('p', { class: 'muted tiny pad' }, `${title}：第 5 步（下單與撮合）完成後啟用`)); } });
});
