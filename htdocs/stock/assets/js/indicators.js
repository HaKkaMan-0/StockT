/*
 * 技術指標（純函式，不碰畫面）。
 * 輸入：數字陣列（通常是收盤價）；輸出：等長陣列，暖機期間為 null。
 *
 * 期末版重新實作 HANDOFF 第 8 節列出的指標；Obsidian 插件原始碼搬過來後，
 * 可以拿 tests/indicators.test.js 比對兩邊結果是否一致再替換。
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

  /** 指數移動平均；第一個值用前 n 筆的 SMA 當種子。可吃含 null 的陣列（跳過開頭的 null）。 */
  function ema(values, n) {
    const out = new Array(values.length).fill(null);
    const k = 2 / (n + 1);
    let start = values.findIndex((v) => v !== null && v !== undefined);
    if (start < 0 || values.length - start < n) return out;
    let seed = 0;
    for (let i = start; i < start + n; i++) seed += values[i];
    let prev = seed / n;
    out[start + n - 1] = prev;
    for (let i = start + n; i < values.length; i++) {
      prev = values[i] * k + prev * (1 - k);
      out[i] = prev;
    }
    return out;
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

  /** MACD：DIF = EMA(fast) − EMA(slow)，DEA（訊號線）= EMA(DIF, signal)，柱狀 = DIF − DEA */
  function macd(values, fast = 12, slow = 26, signal = 9) {
    const ef = ema(values, fast);
    const es = ema(values, slow);
    const dif = values.map((_, i) => (ef[i] === null || es[i] === null ? null : ef[i] - es[i]));
    const dea = ema(dif, signal);
    const hist = dif.map((d, i) => (d === null || dea[i] === null ? null : d - dea[i]));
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

  /** ER 效率比（Kaufman）：|價格淨變動| / 逐筆變動絕對值總和，0～1，越接近 1 趨勢越明確 */
  function er(values, n = 10) {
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

  const api = { sma, ema, bollinger, macd, rsi, er, kd };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.Indicators = api;
})(typeof window !== 'undefined' ? window : globalThis);
