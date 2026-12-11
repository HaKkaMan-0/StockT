/*
 * 帳戶、持倉、委託、成交的共用資料來源。只有用到的模組掛在版面上時才輪詢：
 *   Trading.use('account', {quotes:true})  帳戶與持倉（quotes：請 worker 更新持股報價）
 *   Trading.use('orders')                  今天的委託與成交
 *   回傳 release()。資料放在 Store：account、positions、orders、fills。
 */
(function () {
  'use strict';
  const users = { account: new Map(), orders: new Map() };
  let seq = 0;
  const fast = () => (Store.get('status')?.order_window ? 5000 : 30000);

  async function loadAccount() {
    const quotes = [...users.account.values()].some((o) => o.quotes);
    const d = await API.get('positions.php' + (quotes ? '?quotes=1' : ''));
    Store.set('account', d.account);
    Store.set('positions', d.positions);
  }
  async function loadOrders() {
    const d = await API.get('orders.php?scope=today');
    Store.set('orders', d.orders);
    Store.set('fills', d.fills);
  }
  const loaders = { account: loadAccount, orders: loadOrders };

  window.Trading = {
    use(kind, opts = {}) {
      const id = ++seq;
      users[kind].set(id, opts);
      if (users[kind].size === 1) Poller.every('trading-' + kind, fast, loaders[kind]);
      else Poller.now('trading-' + kind);
      return () => {
        users[kind].delete(id);
        if (!users[kind].size) Poller.stop('trading-' + kind);
      };
    },
    refresh() {
      Poller.now('trading-account');
      Poller.now('trading-orders');
    },
  };
})();
