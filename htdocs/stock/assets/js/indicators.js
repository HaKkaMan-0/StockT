/*
 * 技術指標（純函式，不碰畫面）。
 * 輸入：數字陣列（通常是收盤價）；輸出：等長陣列，暖機期間為 null。
 *
 * EMA、布林、MACD、RSI、ER 的算法搬自 Pulse 插件（prototype-mobile.html），
 * tests/indicators.test.js 會逐點比對兩邊結果。唯一刻意的差異：價格完全沒動時
 * （平均漲跌都是 0），RSI 回 50，插件版回 100。
 * MA、KD 是台股日 K 另外加的。
 */
(function (root) {
  'use strict';

  /** 簡單移動平均 */
  function sma(values, n) {
    const out = new Array(values.length).fill(null);
    let sum = 0;
    for (let i = 0; i < values.length; i++) {
      sum += values[i];
      if (i >= n) sum -= values[i - n];
      if (i >= n - 1) out[i] = sum / n;
    }
    return out;
  }

  /** 從第一筆開始的完整 EMA（第一個值 = 第一筆收盤），不留空。 */
  function emaFull(values, n) {
    const k = 2 / (n + 1);
    const out = new Array(values.length);
    let e = values[0];
    for (let i = 0; i < values.length; i++) {
      e = i ? values[i] * k + e * (1 - k) : values[i];
      out[i] = e;
    }
    return out;
  }

  /** 指數移動平均（插件算法）：從第一筆開始算，前 n − 1 筆不顯示。 */
  function ema(values, n) {
    return emaFull(values, n).map((v, i) => (i >= n - 1 ? v : null));
  }

  /** 布林通道：中軌 SMA(n)，上下軌 ± k 倍母體標準差 */
  function bollinger(values, n = 20, k = 2) {
    const mid = sma(values, n);
    const upper = new Array(values.length).fill(null);
    const lower = new Array(values.length).fill(null);
    for (let i = n - 1; i < values.length; i++) {
      let v = 0;
      for (let j = i - n + 1; j <= i; j++) v += (values[j] - mid[i]) ** 2;
      const sd = Math.sqrt(v / n);
      upper[i] = mid[i] + k * sd;
      lower[i] = mid[i] - k * sd;
    }
    return { mid, upper, lower };
  }

  /**
   * MACD（插件算法）：DIF = EMA(fast) − EMA(slow)，DEA = EMA(DIF, signal)，柱狀 = DIF − DEA。
   * 三條 EMA 都從第一筆開始算，前 slow + signal − 2 筆（預設 33 筆）不顯示。
   */
  function macd(values, fast = 12, slow = 26, signal = 9) {
    const ef = emaFull(values, fast);
    const es = emaFull(values, slow);
    const difAll = values.map((_, i) => ef[i] - es[i]);
    const deaAll = emaFull(difAll, signal);
    const warm = slow + signal - 2;
    const dif = difAll.map((v, i) => (i < warm ? null : v));
    const dea = deaAll.map((v, i) => (i < warm ? null : v));
    const hist = dif.map((v, i) => (v === null ? null : v - dea[i]));
    return { dif, dea, hist };
  }

  /** RSI，Wilder 平滑：第一筆用前 n 個變動的平均，之後 avg = (avg × (n−1) + 本期) / n */
  function rsi(values, n = 14) {
    const out = new Array(values.length).fill(null);
    if (values.length <= n) return out;
    let gain = 0, loss = 0;
    for (let i = 1; i <= n; i++) {
      const d = values[i] - values[i - 1];
      if (d > 0) gain += d; else loss -= d;
    }
    let ag = gain / n, al = loss / n;
    const calc = () => (al === 0 ? (ag === 0 ? 50 : 100) : 100 - 100 / (1 + ag / al));
    out[n] = calc();
    for (let i = n + 1; i < values.length; i++) {
      const d = values[i] - values[i - 1];
      ag = (ag * (n - 1) + Math.max(d, 0)) / n;
      al = (al * (n - 1) + Math.max(-d, 0)) / n;
      out[i] = calc();
    }
    return out;
  }

  /** ER 效率比（Kaufman）：|價格淨變動| / 逐筆變動絕對值總和，0～1，越接近 1 趨勢越明確。插件預設 20 根。 */
  function er(values, n = 20) {
    const out = new Array(values.length).fill(null);
    for (let i = n; i < values.length; i++) {
      const change = Math.abs(values[i] - values[i - n]);
      let vol = 0;
      for (let j = i - n + 1; j <= i; j++) vol += Math.abs(values[j] - values[j - 1]);
      out[i] = vol === 0 ? 0 : change / vol;
    }
    return out;
  }

  /**
   * KD（台股常用版本）：RSV = (C − 最低 L(n)) / (最高 H(n) − 最低 L(n)) × 100
   * K = 前K × (1 − 1/kSmooth) + RSV / kSmooth；D 同理用 K 平滑；K、D 起始值 50。
   */
  function kd(highs, lows, closes, n = 9, kSmooth = 3, dSmooth = 3) {
    const len = closes.length;
    const K = new Array(len).fill(null);
    const D = new Array(len).fill(null);
    let pk = 50, pd = 50;
    for (let i = n - 1; i < len; i++) {
      let hh = -Infinity, ll = Infinity;
      for (let j = i - n + 1; j <= i; j++) {
        if (highs[j] > hh) hh = highs[j];
        if (lows[j] < ll) ll = lows[j];
      }
      const rsv = hh === ll ? 50 : ((closes[i] - ll) / (hh - ll)) * 100;
      pk = pk * (1 - 1 / kSmooth) + rsv / kSmooth;
      pd = pd * (1 - 1 / dSmooth) + pk / dSmooth;
      K[i] = pk;
      D[i] = pd;
    }
    return { k: K, d: D };
  }

  /** ER 盤面判斷（插件預設門檻：< 0.25 盤整、> 0.45 趨勢，尚未驗證，可調）。 */
  const ER_RANGE = 0.25;
  const ER_TREND = 0.45;
  function regimeOf(e, range = ER_RANGE, trend = ER_TREND) {
    if (e === null || e === undefined) return 'neutral';
    return e < range ? 'range' : e > trend ? 'trend' : 'neutral';
  }

  const api = { sma, ema, emaFull, bollinger, macd, rsi, er, kd, regimeOf, ER_RANGE, ER_TREND };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.Indicators = api;
})(typeof window !== 'undefined' ? window : globalThis);
