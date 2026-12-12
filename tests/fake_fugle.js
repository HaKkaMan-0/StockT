// 假的富果伺服器（測試用）：REST 在 :9002、WebSocket 在 :9001，照富果文件的格式回資料。需要 npm 套件 ws（tests/package.json）。
const http = require('http');
const { WebSocketServer } = require('ws');
const KEY = 'GOODKEY0123456789';
const calls = [];
let price = 1000;

http.createServer((req, res) => {
  const u = new URL(req.url, 'http://x');
  calls.push({ t: Date.now(), path: u.pathname });
  const json = (code, body) => { res.writeHead(code, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(body)); };
  if (u.pathname === '/__calls') return json(200, calls);
  if (req.headers['x-api-key'] !== KEY) return json(401, { message: 'Unauthorized' });
  let m;
  if ((m = u.pathname.match(/^\/intraday\/quote\/(\w+)$/))) {
    // 除權息日：參考價 985 ≠ 昨收 990（審查 S7）
    const today = new Date(Date.now() + 8 * 3600e3).toISOString().slice(0, 10);
    return json(200, { date: today, symbol: m[1], name: '台積電', referencePrice: 985, previousClose: 990, openPrice: 995, highPrice: 1010, lowPrice: 985,
      lastPrice: price, total: { tradeVolume: 12345 }, bids: [{ price: price, size: 10 }, { price: price - 5, size: 20 }], asks: [{ price: price + 5, size: 30 }, { price: price + 10, size: 40 }],
      lastUpdated: Date.now() * 1000 });
  }
  if ((m = u.pathname.match(/^\/intraday\/candles\/(\w+)$/))) {
    const now = new Date(); const base = Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate(), 1, 0) ; // 09:00 台北
    const data = []; for (let i = 0; i < 20; i++) { const t = new Date(base + i * 60000); data.push({ date: t.toISOString().replace('Z', '+00:00'), open: 1000 + i, high: 1002 + i, low: 999 + i, close: 1001 + i, volume: 10 + i, average: 1000 }); }
    return json(200, { symbol: m[1], timeframe: u.searchParams.get('timeframe'), data });
  }
  if ((m = u.pathname.match(/^\/historical\/candles\/(\w+)$/))) {
    const data = []; const d0 = Date.now() - 3 * 86400000;
    for (let d = 0; d < 3; d++) for (const h of [1, 2, 3, 4, 5]) { const t = new Date(Math.floor((d0 + d * 86400000) / 86400000) * 86400000 + h * 3600000); data.push({ date: t.toISOString(), open: 990, high: 995, low: 985, close: 992, volume: 100 }); }
    return json(200, { symbol: m[1], timeframe: '60', data });
  }
  if (u.pathname === '/intraday/tickers') return json(200, { data: [{ symbol: '2330', name: '台積電' }] });
  json(404, { message: 'Not Found' });
}).listen(9002);

const wss = new WebSocketServer({ port: 9001 });
wss.on('connection', (ws) => {
  let authed = false; const subs = new Map(); let n = 0;
  ws.on('message', (raw) => {
    const m = JSON.parse(raw.toString());
    if (m.event === 'auth') {
      if (m.data.apikey === KEY) { authed = true; ws.send(JSON.stringify({ event: 'authenticated', data: { message: 'Authenticated successfully' } })); }
      else ws.send(JSON.stringify({ event: 'error', data: { message: 'Invalid authentication credentials' } }));
    } else if (!authed) ws.send(JSON.stringify({ event: 'error', data: { message: 'Unauthenticated' } }));
    else if (m.event === 'subscribe') { const id = 'sub' + (++n); subs.set(id, m.data); ws.send(JSON.stringify({ event: 'subscribed', data: { id, ...m.data } })); console.log('subscribe', m.data.channel, m.data.symbol); }
    else if (m.event === 'unsubscribe') { subs.delete(m.data.id); ws.send(JSON.stringify({ event: 'unsubscribed', data: { id: m.data.id } })); console.log('unsubscribe', m.data.id); }
    else if (m.event === 'ping') ws.send(JSON.stringify({ event: 'pong', data: m.data }));
  });
  const timer = setInterval(() => {
    price += 5;
    for (const [id, s] of subs) {
      const data = s.channel === 'books'
        ? { symbol: s.symbol, bids: [{ price, size: 11 }, { price: price - 5, size: 22 }], asks: [{ price: price + 5, size: 33 }], time: Date.now() * 1000 }
        : { symbol: s.symbol, price, size: 2, volume: 20000 + price, time: Date.now() * 1000, serial: price };
      ws.send(JSON.stringify({ event: 'data', data, id, channel: s.channel }));
    }
    ws.ping(); // 測 pong
    ws.send(JSON.stringify({ event: 'heartbeat', data: { time: Date.now() * 1000 }, pad: 'x'.repeat(70000) })); // 測 64KB 以上的 frame
  }, 500);
  ws.on('close', () => clearInterval(timer));
});
console.log('fake fugle ready');
