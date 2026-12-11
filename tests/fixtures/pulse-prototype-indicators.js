// 原封不動取自 Pulse 插件 prototype-mobile.html 第 260–268 行（指標），只在最後加上 module.exports。
// 用途：tests/indicators.test.js 比對 htdocs/stock/assets/js/indicators.js 的結果是否一致。
'use strict';
function ema(v,n){const k=2/(n+1),o=[];let e=null;v.forEach((x,i)=>{e=e===null?x:x*k+e*(1-k);o.push(i>=n-1?e:null)});return o}
function bb(v,n,m){return v.map((_,i)=>{if(i<n-1)return null;let s=0;for(let j=i-n+1;j<=i;j++)s+=v[j];const mu=s/n;let q=0;for(let j=i-n+1;j<=i;j++)q+=(v[j]-mu)**2;const sd=Math.sqrt(q/n);return {m:mu,u:mu+m*sd,l:mu-m*sd}})}
function er(v,n){return v.map((_,i)=>{if(i<n)return null;let path=0;for(let j=i-n+1;j<=i;j++)path+=Math.abs(v[j]-v[j-1]);return path?Math.abs(v[i]-v[i-n])/path:0})}
function emaFull(v,n){const k=2/(n+1),o=[];let e=v[0];v.forEach((x,i)=>{e=i?x*k+e*(1-k):x;o.push(e)});return o}
function macd(v){const a=emaFull(v,12),b=emaFull(v,26),m=v.map((_,i)=>a[i]-b[i]),s=emaFull(m,9);return v.map((_,i)=>i<33?null:{m:m[i],s:s[i],h:m[i]-s[i]})}
function rsi(v,n){const o=[];let g=0,l=0;for(let i=0;i<v.length;i++){if(i===0){o.push(null);continue}const d=v[i]-v[i-1];
  if(i<=n){g+=Math.max(d,0);l+=Math.max(-d,0);if(i===n){g/=n;l/=n;o.push(100-100/(1+(l?g/l:1e9)))}else o.push(null)}
  else{g=(g*(n-1)+Math.max(d,0))/n;l=(l*(n-1)+Math.max(-d,0))/n;o.push(100-100/(1+(l?g/l:1e9)))}}return o}
module.exports = { ema, bb, er, emaFull, macd, rsi };
