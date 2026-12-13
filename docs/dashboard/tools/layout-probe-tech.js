/* 技術總監：互動版面頁 P-1、P-2 重現腳本（只讀 index.html、art-spec.md）。用法：node dashboard/tools/layout-probe-tech.js
   修好後應該：前 5 行都是 ok=false（不是 THROW）；moveN／partial／notes page flip 三組不是 ok=false，就是套用後 reload 不掉版面、re-paste ok=true。 */
const fs=require('fs'),vm=require('vm');
const html=fs.readFileSync(require('path').join(__dirname,'..','layout','index.html'),'utf8');
const core=html.match(/<script id="core">([\s\S]*?)<\/script>/)[1];
const sb={};vm.createContext(sb);vm.runInContext(core,sb);const C=sb.StockTCore;
const J=x=>JSON.parse(JSON.stringify(x));
function tryV(name,doc,notes){try{const r=C.validateDoc(doc,notes);console.log(name,'ok=',r.ok,r.ok?'':J(r.errors).slice(0,3));return r;}catch(e){console.log(name,'THROW',e.message);}}
// 1 proto ids
for(const id of ['constructor','__proto__','toString','hasOwnProperty'])tryV('id='+id,{version:1,dashboard:{desktop:[{id,x:0,y:0,w:4,h:4}]}},{});
// 2 restoreState with proto id
try{const s=C.restoreState({layouts:{dashboard:{desktop:[{id:'constructor',x:0,y:0,w:4,h:4}]}}});console.log('restore ok')}catch(e){console.log('restore THROW',e.message)}
// 3 N moved to heatmap without notes, full paste
let S=C.defaultState();
S.notes.N1={page:'dashboard',text:'hi'};S.nextN=2;
S.layouts.dashboard.desktop.push({id:'N1',x:0,y:25,w:4,h:3});S.layouts.dashboard.mobile.push({id:'N1',x:0,y:52,w:4,h:3});
const ex=J(C.exportDoc(S));
const d2={version:1,dashboard:{desktop:ex.dashboard.desktop.filter(o=>o.id!=='N1'),mobile:ex.dashboard.mobile.filter(o=>o.id!=='N1')},heatmap:{desktop:[...ex.heatmap.desktop,{id:'N1',x:0,y:21,w:4,h:3}],mobile:ex.heatmap.mobile}};
let r=tryV('moveN no notes',d2,S.notes);
if(r&&r.ok){const a=C.applyDoc(S,r);const st=a.state;console.log(' notes.N1.page =',st.notes.N1.page,' heatmap.desktop has N1:',st.layouts.heatmap.desktop.some(o=>o.id==='N1'));
 const back=C.restoreState(J(st));console.log(' after reload heatmap.desktop has N1:',back.layouts.heatmap.desktop.some(o=>o.id==='N1'),' equals default:',JSON.stringify(J(back.layouts.heatmap.desktop))===JSON.stringify(J(C.defaultLayout('heatmap','desktop'))));
 tryV(' re-paste own export',J(C.exportDoc(st)),st.notes);}
// 4 partial paste: only dashboard.desktop + heatmap.desktop
const d3={version:1,dashboard:{desktop:d2.dashboard.desktop},heatmap:{desktop:d2.heatmap.desktop}};
r=tryV('partial',d3,S.notes);
if(r&&r.ok){const st=C.applyDoc(S,r).state;console.log(' dash.mobile has N1',st.layouts.dashboard.mobile.some(o=>o.id==='N1'),'heat.desktop has N1',st.layouts.heatmap.desktop.some(o=>o.id==='N1'),'page',st.notes.N1.page);
 tryV(' re-paste own export',J(C.exportDoc(st)),st.notes);
 const back=C.restoreState(J(st));console.log(' reload heat.desktop has N1',back.layouts.heatmap.desktop.some(o=>o.id==='N1'));}
// 5 notes-only change of page
const d4={version:1,heatmap:{desktop:ex.heatmap.desktop},notes:[{id:'N1',page:'heatmap',text:'x'}]};
r=tryV('notes page flip',d4,S.notes);
if(r&&r.ok){const st=C.applyDoc(S,r).state;console.log(' page',st.notes.N1.page,'dash.desktop has N1',st.layouts.dashboard.desktop.some(o=>o.id==='N1'));const back=C.restoreState(J(st));console.log(' reload dash.desktop==default',JSON.stringify(J(back.layouts.dashboard.desktop))===JSON.stringify(J(C.defaultLayout('dashboard','desktop'))));}
// 6 art-spec default paste
const art=fs.readFileSync(require('path').join(__dirname,'..','art-spec.md'),'utf8');const sec9=art.slice(art.search(/^## 9\. /m));const f=[...sec9.matchAll(/```\n([\s\S]*?)```/g)].map(m=>JSON.parse(m[1]));
tryV('art-spec default as is',f[1],{});tryV('art-spec default +version',{version:1,...f[1]},{});
// 7 export roundtrip default
tryV('default export roundtrip',J(C.exportDoc(C.defaultState())),{});
// 8 nextN overflow
console.log('isN N1000',C.isN('N1000'));
// 9 notes element null / array
tryV('notes [null]',{version:1,dashboard:{desktop:[]},notes:[null,[]]},{});
tryV('float', {version:1,dashboard:{desktop:[{id:'d-summary',x:0.5,y:0,w:4,h:7}]}},{});
tryV('string num', {version:1,dashboard:{desktop:[{id:'d-summary',x:"0",y:0,w:4,h:7}]}},{});
tryV('overlap', {version:1,dashboard:{desktop:[{id:'d-summary',x:0,y:0,w:8,h:7},{id:'d-equity',x:0,y:0,w:8,h:7}]}},{});
