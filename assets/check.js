/* Selbsttest Cybersicherheit – Ablauf im Browser. Die Texte kommen aus WordPress (Selbsttest > Fragen und Texte). */
(function(){
const HOST=[...document.querySelectorAll('.sc-host')].find(h=>{const r=h.shadowRoot&&h.shadowRoot.getElementById('sc');return r&&!r.dataset.ready});
const ROOT=HOST?HOST.shadowRoot.getElementById('sc'):document.getElementById('sc');if(!ROOT||ROOT.dataset.ready)return;ROOT.dataset.ready='1';
const CFG=window.SC_CFG||{},D=CFG.daten||{},K=CFG.kontakt||{};
const TEXT=D.text||{},BEREICHE=D.bereiche||[];
const isObj=v=>v&&typeof v==='object'&&!Array.isArray(v);
const KEINE='keine';
/* Bedingungen: gleich = Antwort-ID, auswahl = mindestens eine Antwort, zeile/nicht = Matrix-Zeile nicht gleich Spalte */
const pass=(w,a)=>{const v=a[w.frage];if(v==null||v==='skip')return w.gleich==null&&!w.auswahl;
 if(w.gleich!=null)return v===w.gleich;
 if(w.auswahl)return Array.isArray(v)&&v.length>0&&!v.includes(KEINE);
 if(w.zeile!=null){const x=isObj(v)?v[w.zeile]:null;return x==null||x!==w.nicht}
 return true};
const Q=(D.fragen||[]).filter(q=>!q.archiviert).map(q=>q.wenn?Object.assign({},q,{wenn:a=>pass(q.wenn,a)}):q);
const SPEICHER={
 async ergebnis(d){try{const r=await fetch(CFG.rest+'teilnahme',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(d)});return r.ok}catch(e){return false}},
 async statistik(){try{const c=new AbortController();const t=setTimeout(()=>c.abort(),10000);const r=await fetch(CFG.rest+'statistik',{signal:c.signal});clearTimeout(t);return r.ok?await r.json():null}catch(e){return null}},
 async kontakt(d){try{const r=await fetch(CFG.rest+'bericht',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(d)});if(!r.ok)return false;const j=await r.json().catch(()=>({}));return j&&j.ok?j:false}catch(e){return false}}
};
const ICON={
 firma:'<svg viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="1"/><path d="M8 7h2M14 7h2M8 11h2M14 11h2M8 15h2M14 15h2"/></svg>',
 verein:'<svg viewBox="0 0 24 24"><circle cx="8" cy="8" r="3"/><circle cx="16" cy="8" r="3"/><path d="M2 20c0-3.5 2.7-6 6-6s6 2.5 6 6M12 20c0-3.5 1.7-6 4-6s6 2.5 6 6"/></svg>',
 institution:'<svg viewBox="0 0 24 24"><path d="M3 9l9-5 9 5M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18"/></svg>',
 privat:'<svg viewBox="0 0 24 24"><path d="M4 11l8-7 8 7v9H4z"/><path d="M10 20v-6h4v6"/></svg>',
 web:'<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>',
 none:'<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M6 6l12 12"/></svg>'
};
const SC=ROOT,$=id=>ROOT.querySelector('#'+id);
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fill=(s,o)=>String(s||'').replace(/\{(\w+)\}/g,(_,k)=>o[k]);
let S={a:{},i:0,done:false};
const grp=()=>S.a.gruppe;
const tx=v=>isObj(v)?(v[grp()]??(grp()==='privat'?v.privat:v.alle)??v.alle??''):(v??'');
const opts=q=>(tx(q.antworten)||[]).filter(a=>!a.archiviert);
const rowsOf=q=>(tx(q.zeilen)||[]).filter(a=>!a.archiviert),colsOf=q=>(tx(q.spalten)||[]).filter(a=>!a.archiviert);
const byId=(list,id)=>list.find(a=>a.id===id);
const active=()=>Q.filter(q=>(!q.nur||!grp()||q.nur.includes(grp()))&&(!q.wenn||q.wenn(S.a)));
const area=id=>BEREICHE.find(x=>x.id===id);
['kicker','titel','untertitel','intro','anonym'].forEach(k=>{const el=$('t-'+k);if(el)el.textContent=TEXT[k]||''});

function qscore(q,v){
 if(v==null||v==='skip'||q.ohnePunkte)return null;
 const o=opts(q);
 if(q.typ==='skala')return (v-1)/4;
 if(q.typ==='matrix'){const C=colsOf(q);const sc=Object.values(v).map(c=>byId(C,c)?.punkte).filter(x=>typeof x==='number');return sc.length?sc.reduce((s,x)=>s+x,0)/sc.length:null}
 if(q.typ==='mehrfach'){if(v.includes(KEINE)||!v.length)return 0;const hasP=o.some(a=>typeof a.punkte==='number');
  if(!hasP||!q.wertung)return v.filter(id=>byId(o,id)).length/o.length;
  const sc=v.map(id=>byId(o,id)?.punkte).filter(x=>typeof x==='number');if(!sc.length)return 0;
  if(q.wertung==='max')return Math.min(1,Math.max(...sc)+(v.length>1?.1:0));
  return (Math.min(...sc)+Math.max(...sc))/2}
 const a=byId(o,v);return a&&typeof a.punkte==='number'?a.punkte:null;
}
function calc(){
 const res={};
 for(const b of BEREICHE){let s=0,w=0;for(const q of active().filter(q=>q.bereich===b.id)){const x=qscore(q,S.a[q.id]);if(x==null)continue;const g=q.gewicht||1;s+=x*g;w+=g}res[b.id]=w?Math.round(s/w*100):null}
 let t=0,tw=0;for(const b of BEREICHE){if(res[b.id]==null)continue;t+=res[b.id]*(b.gewicht||1);tw+=(b.gewicht||1)}
 return{areas:res,total:tw?Math.round(t/tw):0};
}
const lamp=p=>p>=75?'g':p>=45?'y':'r';
const answered=(q,v)=>v!=null&&v!=='skip'&&!(Array.isArray(v)&&!v.length)&&!(q.typ==='matrix'&&(!isObj(v)||rowsOf(q).some(r=>v[r.id]==null)));

/* ---------- Fragen anzeigen ---------- */
let open=false;
function render(){
 const qs=active();if(S.i>=qs.length)S.i=qs.length-1;
 const q=qs[S.i],v=S.a[q.id],o=opts(q),e=tx(q.erklaerung);
 const tag=q.bereich&&area(q.bereich)?area(q.bereich).name:(tx(q.etikett)||TEXT.start||'');
 let h=`<div class="prog"><span class="small">${esc(TEXT.frage)} ${S.i+1} ${esc(TEXT.von)} ${qs.length}</span><div class="bar"><b style="width:${S.i/qs.length*100}%"></b></div></div>${tag?`<span class="tag">${esc(tag)}</span>`:''}
 <div class="qh"><p class="q" id="qt">${esc(tx(q.frage))}</p>${e?`<button class="qm" id="qm" aria-expanded="${open}" aria-controls="qe" aria-label="${esc(TEXT.erklaerung)}" title="${esc(TEXT.erklaerung)}">?</button>`:''}</div>
 ${e?`<div class="expl" id="qe" ${open?'':'hidden'}>${esc(e)}</div>`:''}
 ${tx(q.hilfe)?`<p class="help">${esc(tx(q.hilfe))}</p>`:'<div style="height:12px"></div>'}`;
 if(q.typ==='knoepfe'||q.typ==='wahl')h+=`<div class="opts ${q.typ==='knoepfe'?'yn':''}" role="group" aria-labelledby="qt">${o.map(a=>`<button class="opt" data-k="${esc(a.id)}" aria-pressed="${v===a.id}">${esc(tx(a.text))}</button>`).join('')}</div>`;
 if(q.typ==='karten')h+=`<div class="opts cards" role="group" aria-labelledby="qt">${o.map(a=>`<button class="opt" data-k="${esc(a.id)}" aria-pressed="${v===a.id}">${ICON[a.icon]||''}<span>${esc(tx(a.text))}</span></button>`).join('')}</div>`;
 if(q.typ==='skala'){const en=q.enden||['',''];h+=`<div class="scale" role="group" aria-labelledby="qt">${[1,2,3,4,5].map(k=>`<button class="opt" data-s="${k}" aria-pressed="${v===k}">${k}</button>`).join('')}</div><div class="ends"><span>1 = ${esc(tx(en[0]))}</span><span>5 = ${esc(tx(en[1]))}</span></div>`}
 if(q.typ==='regler'&&o.length){const n=o.length-1;let k=o.findIndex(a=>a.id===v);if(k<0)k=Math.floor(n/2);h+=`<div class="slider"><div class="slabel" id="sl">${esc(tx(o[k].text))}</div><input type="range" id="rg" min="0" max="${n}" step="1" value="${n-k}" aria-labelledby="qt" aria-valuetext="${esc(tx(o[k].text))}"><div class="ends"><span>${esc(tx(o[n].text))}</span><span>${esc(tx(o[0].text))}</span></div></div>`;if(v==null||v==='skip')S.a[q.id]=o[k].id}
 if(q.typ==='mehrfach'){const arr=Array.isArray(v)?v:[];h+=`<div class="opts" role="group" aria-labelledby="qt">${o.map(a=>`<button class="opt" role="checkbox" data-m="${esc(a.id)}" aria-checked="${arr.includes(a.id)}"><span class="box">${arr.includes(a.id)?'✓':''}</span>${esc(tx(a.text))}</button>`).join('')}${q.keine?`<button class="opt" role="checkbox" data-m="${KEINE}" aria-checked="${arr.includes(KEINE)}"><span class="box">${arr.includes(KEINE)?'✓':''}</span>${esc(tx(q.keine))}</button>`:''}</div>`}
 if(q.typ==='matrix'){const R=rowsOf(q),C=colsOf(q),m=isObj(v)?v:{};
  h+=`<div class="mx" style="--n:${C.length}"><div class="mxr mxh" aria-hidden="true"><span></span>${C.map(c=>`<span>${esc(tx(c.text))}</span>`).join('')}</div>${R.map(r=>`<div class="mxr" role="radiogroup" aria-label="${esc(tx(r.text))}"><span class="mxl">${esc(tx(r.text))}</span>${C.map(c=>`<button class="mc" role="radio" data-r="${esc(r.id)}" data-c="${esc(c.id)}" aria-checked="${m[r.id]===c.id}"><span class="rd"></span><span class="ml">${esc(tx(c.text))}</span></button>`).join('')}</div>`).join('')}</div>`}
 const last=S.i===qs.length-1,ok=answered(q,S.a[q.id]);
 h+=`<div class="nav"><button class="btn ghost" id="back" ${S.i===0?'disabled':''}>${esc(TEXT.zurueck)}</button><div class="r">${q.id!=='gruppe'?`<button class="link" id="skip">${esc(TEXT.ueberspringen)}</button>`:''}<button class="btn ${last?'acc':''}" id="next" ${ok?'':'disabled'}>${esc(last?TEXT.auswertung:TEXT.weiter)}</button></div></div>`;
 $('qcard').innerHTML=h;
 const p=S.i/qs.length;SC.querySelectorAll('.light i').forEach((l,k)=>l.classList.toggle('on',k===(p<.34?0:p<.67?1:2)));
}
const reduce=!!window.matchMedia?.('(prefers-reduced-motion:reduce)').matches;
let busy=false;
function go(d){
 if(busy)return;
 const qs=active(),ni=S.i+d;
 if(ni>=qs.length){finish();return}
 if(ni<0)return;
 const cur=qs[S.i],target=qs[ni];
 busy=true;const c=$('qcard');c.classList.add('out');
 setTimeout(()=>{busy=false;const now=active();let i=now.indexOf(target);if(i<0)i=Math.min(now.indexOf(cur)+(d>0?1:0),now.length-1);S.i=Math.max(0,i);open=false;render();c.classList.remove('out');c.querySelector('.opt,.mc,input')?.focus({preventScroll:true})},reduce?0:280);
}
let tmr=null;
const sel=(a,b)=>`[${a}="${(window.CSS&&CSS.escape)?CSS.escape(b):b}"]`;
$('qcard').addEventListener('click',e=>{
 const b=e.target.closest('button');if(!b||busy)return;
 const q=active()[S.i];
 if(b.id==='qm'){open=!open;b.setAttribute('aria-expanded',open);$('qe').hidden=!open;return}
 if(b.id==='back'){go(-1);return}
 if(b.id==='next'){go(1);return}
 if(b.id==='skip'){S.a[q.id]='skip';go(1);return}
 if(b.dataset.k!=null||b.dataset.s!=null){S.a[q.id]=b.dataset.k!=null?b.dataset.k:+b.dataset.s;render();clearTimeout(tmr);tmr=setTimeout(()=>go(1),350);return}
 if(b.dataset.r!=null){const m=isObj(S.a[q.id])?{...S.a[q.id]}:{};m[b.dataset.r]=b.dataset.c;S.a[q.id]=m;render();$('qcard').querySelector(sel('data-r',b.dataset.r)+sel('data-c',b.dataset.c))?.focus();return}
 if(b.dataset.m!=null){const k=b.dataset.m;let arr=Array.isArray(S.a[q.id])?S.a[q.id].slice():[];if(k===KEINE)arr=arr.includes(KEINE)?[]:[KEINE];else{arr=arr.filter(x=>x!==KEINE);arr=arr.includes(k)?arr.filter(x=>x!==k):[...arr,k]}S.a[q.id]=arr;render();$('qcard').querySelector(sel('data-m',k))?.focus()}
});
$('qcard').addEventListener('input',e=>{if(e.target.id!=='rg')return;const q=active()[S.i],o=opts(q);const k=o.length-1-+e.target.value;S.a[q.id]=o[k].id;$('sl').textContent=tx(o[k].text);e.target.setAttribute('aria-valuetext',tx(o[k].text))});

/* ---------- Auswertung: Antworten in Worten ---------- */
function linksFuer(b){return (b.links||[]).filter(l=>!l.gruppen||!l.gruppen.length||!grp()||l.gruppen.includes(grp()))}
function hilfeBlock(b){
 const st=(b.checkliste||[]).slice(0,2),lk=linksFuer(b);
 return `<div class="next">${st.length?`<p class="nt">${esc(TEXT.schritteTitel||'Deine nächsten zwei Schritte')}</p><ol>${st.map(x=>`<li>${esc(x)}</li>`).join('')}</ol>`:''}${lk.length?`<p class="lk"><span>${esc(TEXT.linksTitel||'Mehr dazu')}:</span> ${lk.map(l=>`<a href="${esc(l.url)}" target="_blank" rel="noopener">${esc(l.titel)} ↗</a>`).join('')}</p>`:''}</div>`;
}

/* ---------- Ergebnis ---------- */
async function finish(){
 S.done=true;S.r=calc();
 if(!S.saved){S.saved=true;const ant={};active().forEach(q=>{const v=S.a[q.id];if(v!=null)ant[q.id]=v});
  await SPEICHER.ergebnis({gruppe:grp(),geraete:isObj(S.a.geraete)?S.a.geraete:null,total:S.r.total,areas:S.r.areas,antworten:ant})}
 showResult();
}
function ring(p){const c=2*Math.PI*52,col={g:'var(--sc-gruen)',y:'var(--sc-gelb)',r:'var(--sc-rot)'}[lamp(p)];return `<div class="ring"><svg viewBox="0 0 120 120" role="img" aria-label="${p} ${esc(TEXT.punkteVon)}"><circle cx="60" cy="60" r="52" fill="none" stroke="var(--sc-linie)" stroke-width="12"/><circle cx="60" cy="60" r="52" fill="none" stroke="${col}" stroke-width="12" stroke-linecap="round" stroke-dasharray="${c*p/100} ${c}" transform="rotate(-90 60 60)"/></svg><div class="num"><div><b>${p}</b><br><span>${esc(TEXT.punkteVon)}</span></div></div></div>`}
async function showResult(){
 $('quiz').style.display='none';$('stats').style.display='none';const R=$('result');R.style.display='block';
 const r=S.r,ar=BEREICHE.filter(b=>r.areas[b.id]!=null);
 if(!ar.length){R.innerHTML=`<h2>${esc(TEXT.urteil.r)}</h2><button class="btn ghost" id="again">${esc(TEXT.neu)}</button>`;return}
 const sorted=[...ar].sort((a,b)=>r.areas[a.id]-r.areas[b.id]),worst=sorted[0];
 const offen=ar.filter(b=>r.areas[b.id]<75),easy=(offen.length?offen:ar).slice().sort((a,b)=>a.leicht-b.leicht)[0];
 S.worst=worst.id;S.easy=easy.id;
 S.choices=sorted.map(b=>b.id);
 if(!S.picks)S.picks=[S.choices[0]];
 const desc=[...sorted].reverse(),gruen=desc.filter(b=>lamp(r.areas[b.id])==='g'),M=TEXT.mail||{};
 const positiv=gruen.length?fill(M.gruenAnteil||'',{g:gruen.length,n:ar.length}):(M.gruenKeiner||'');
 const groups=['g','y','r'].map(l=>[l,desc.filter(b=>lamp(r.areas[b.id])===l)]).filter(g=>g[1].length);
 const km=K.mail?`<a href="mailto:${esc(K.mail)}">${esc(K.mail)}</a>`:'';
 R.innerHTML=`<div class="top">${ring(r.total)}<div><span class="tag">${esc(TEXT.ergebnisTag)}</span><h2 class="h1">${esc(TEXT.urteil[lamp(r.total)])}</h2>${positiv?`<p><strong>${esc(positiv)}</strong></p>`:''}<p>${esc(fill(TEXT.schwachUndLeicht,{schwach:worst.name,leicht:easy.name}))}</p><p class="small" id="cmpTxt"></p><p class="stl"><a class="btn ghost" href="#statistik">${esc(TEXT.statistikLink)} →</a></p></div></div>
 <h2>${esc(TEXT.ampelTitel)}</h2><p class="hint">${esc(TEXT.ampelHinweis)}</p><div class="legend" id="lg" hidden><span><i></i>${esc(TEXT.legendeDu)}</span><span><i class="a"></i>${esc(TEXT.legendeAlle)}</span></div>
 ${groups.map(([l,list])=>`<h3 class="grp"><span class="dot ${l}"></span>${esc(TEXT.ampel[l])}</h3><div class="rows">${list.map(b=>{const p=r.areas[b.id];return `<div class="row"><div class="dot ${l}"></div><div><h3>${esc(b.name)}</h3>${l==='g'?`<p>${esc(b.lob)}</p>`:hilfeBlock(b)}<div class="cmp"><b style="width:${p}%"></b><u data-a="${b.id}" hidden></u></div></div><div class="pts">${p}</div></div>`}).join('')}</div>`).join('')}
 <div class="two"><div class="card" id="offer"></div>
  </div><div style="margin-top:24px">${CFG.hilfe||''}</div>
 <div class="nav"><button class="btn ghost" id="again">${esc(TEXT.neu)}</button></div>`;
 renderOffer();
 SC.scrollIntoView?.({block:'start'});
 const g=await SPEICHER.statistik();const ct=$('cmpTxt');if(!ct)return;
 if(!g){ct.textContent=TEXT.vergleichFehlt;return}
 if(g.n<5){ct.textContent=fill(TEXT.vergleichWenige,{n:g.n});return}
 const below=(g.hist||[]).slice(0,r.total).reduce((s,x)=>s+x,0);
 ct.textContent=fill(TEXT.vergleich,{n:g.n,d:g.total,p:Math.round(below/g.n*100)});
 $('lg').hidden=false;
 R.querySelectorAll('.cmp u').forEach(u=>{const v=g.areas[u.dataset.a];if(v!=null){u.style.left=`calc(${v}% - 1px)`;u.hidden=false}});
}
function choiceLabel(id){if(id===S.worst)return TEXT.wahlSchwach;if(id===S.easy)return TEXT.wahlLeicht;return TEXT.ampel[lamp(S.r.areas[id])]}
function renderOffer(){
 const O=$('offer');if(!O)return;
 if(S.unlocked){O.innerHTML=`<span class="tag">${esc(TEXT.angebotTag)}</span><h2>${esc(TEXT.angebotTitel)}</h2><p>${esc(fill(TEXT.gesendet,{mail:S.mailTo||''}))}</p>${S.link?`<p><a class="btn acc" href="${esc(S.link)}">${esc(TEXT.berichtLink||'Bericht öffnen')}</a></p>`:''}`;return}
 O.innerHTML=`<span class="tag">${esc(TEXT.angebotTag)}</span><h2>${esc(TEXT.angebotTitel)}</h2><p>${esc(TEXT.angebotText)}</p>
 <p class="pickall"><button class="lnk" type="button" id="pall">${esc(S.picks.length===S.choices.length?(TEXT.keineWaehlen||'Keine auswählen'):(TEXT.alleWaehlen||'Alle auswählen'))}</button></p>
 <div class="pick" role="group">${S.choices.map(id=>{const a=area(id),on=S.picks.includes(id),l=lamp(S.r.areas[id]);return `<button class="opt" type="button" data-p="${id}" role="checkbox" aria-checked="${on}"><span class="box">${on?'✓':''}</span><span class="dot ${l}" style="width:14px;height:14px;flex:none;margin:0"></span><span><b>${esc(a.name)}</b><br><span class="small">${esc(choiceLabel(id))}</span></span></button>`}).join('')}</div>
 <form id="cf" novalidate><label class="f" for="cn">${esc(TEXT.feldName)}</label><input class="t" id="cn" autocomplete="name"><label class="f" for="ce">${esc(TEXT.feldMail)}</label><input class="t" id="ce" type="email" autocomplete="email"><label class="f" for="co">${esc(TEXT.feldOrg)}</label><input class="t" id="co" autocomplete="organization">
 <label class="consent"><input type="checkbox" id="cc"><span>${esc(TEXT.einverstanden)} ${K.datenschutz?`<a href="${esc(K.datenschutz)}" target="_blank" rel="noopener">${esc(TEXT.datenschutzText)}</a>`:''}</span></label>
 <div class="hp" aria-hidden="true"><label>Website<input id="cw" tabindex="-1" autocomplete="off"></label></div><div class="err" id="cerr" role="alert"></div><button class="btn acc" type="submit">${esc(TEXT.senden)}</button></form>`;
}
$('result').addEventListener('click',e=>{
 const b=e.target.closest('button');if(!b)return;
 if(b.id==='pall'){const alle=S.picks.length!==S.choices.length;S.picks=alle?S.choices.slice():[];$('result').querySelectorAll('[data-p]').forEach(x=>{x.setAttribute('aria-checked',alle);x.querySelector('.box').textContent=alle?'✓':''});b.textContent=alle?(TEXT.keineWaehlen||'Keine auswählen'):(TEXT.alleWaehlen||'Alle auswählen');return}
 if(b.dataset.p){const id=b.dataset.p;S.picks=S.picks.includes(id)?S.picks.filter(x=>x!==id):[...S.picks,id];const on=S.picks.includes(id);b.setAttribute('aria-checked',on);b.querySelector('.box').textContent=on?'✓':'';const pa=$('pall');if(pa)pa.textContent=S.picks.length===S.choices.length?(TEXT.keineWaehlen||'Keine auswählen'):(TEXT.alleWaehlen||'Alle auswählen');return}
 if(b.id==='again'){S={a:{},i:0,done:false};open=false;$('result').style.display='none';$('quiz').style.display='';render();SC.scrollIntoView?.({block:'start'});return}
 if(b.id==='copy'){const txt=S.unlocked.map(id=>{const a=area(id);return a.name+'\n'+a.checkliste.map((x,k)=>(k+1)+'. '+x).join('\n')}).join('\n\n');navigator.clipboard?.writeText(txt).then(()=>$('cpd').textContent=TEXT.kopiert,()=>{})}
});
$('result').addEventListener('submit',async e=>{
 e.preventDefault();const n=$('cn').value.trim(),m=$('ce').value.trim(),o=$('co').value.trim();
 if(!S.picks.length){$('cerr').textContent=TEXT.fehlerWahl;return}
 if(!n||!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(m)){$('cerr').textContent=TEXT.fehlerFelder;return}
 if(!$('cc').checked){$('cerr').textContent=TEXT.fehlerOk;return}
 const btn=e.target.querySelector('button[type=submit]');btn.disabled=true;$('cerr').textContent='';
 const ok=await SPEICHER.kontakt({name:n,email:m,organisation:o,gruppe:grp(),geraete:isObj(S.a.geraete)?S.a.geraete:null,total:S.r.total,areas:S.r.areas,checklisten:S.picks,website:$('cw').value,seite:location.origin+location.pathname});
 btn.disabled=false;
 if(!ok){$('cerr').textContent=TEXT.fehlerSenden;return}
 S.unlocked=S.picks.slice();S.mailTo=m;S.link=(ok.link&&/^https?:\/\//.test(ok.link))?ok.link:'';renderOffer();
});

/* ---------- Gesamtstatistik ---------- */
async function showStats(){
 $('quiz').style.display='none';$('result').style.display='none';const T=$('stats');T.style.display='block';
 const head=`<span class="tag">${esc(TEXT.statTag)}</span>`,back=`<div class="nav"><a class="btn ghost" href="#">${esc(TEXT.zurueckZumTest)}</a></div>`;
 T.innerHTML=head+`<h2 class="h1">${esc(TEXT.statTitel)}</h2>`;
 const g=await SPEICHER.statistik();
 if(!g){T.innerHTML=head+`<h2 class="h1">${esc(TEXT.statTitel)}</h2><p>${esc(TEXT.statFehlt)}</p>`+back;return}
 if(!g.n){T.innerHTML=head+`<h2 class="h1">${esc(TEXT.statTitel)}</h2><p>${esc(TEXT.statLeer)}</p>`+back;return}
 const G=['firma','verein','institution','privat'];
 const col=p=>({g:'var(--sc-gruen)',y:'var(--sc-gelb)',r:'var(--sc-rot)'}[lamp(p)]);
 const ord=BEREICHE.filter(b=>g.areas[b.id]!=null).sort((a,b)=>g.areas[a.id]-g.areas[b.id]);
 T.innerHTML=head+`<h2 class="h1">${esc(ord.length?fill(TEXT.statSchwach,{bereich:ord[0].name}):TEXT.statTitel)}</h2><p>${esc(TEXT.statText)}</p>
 <div class="kpis"><div class="kpi"><b>${g.n}</b>${esc(TEXT.statTeilnahmen)}</div><div class="kpi"><b>${g.total}</b>${esc(TEXT.statSchnitt)}</div>${G.map(k=>{const x=g.gruppen?.[k];return x&&x.n?`<div class="kpi"><b>${x.n}</b>${esc(TEXT.gruppen[k])}</div>`:''}).join('')}</div>
 <h2>${esc(TEXT.statBereiche)}</h2>${ord.map(b=>`<div class="hb"><span>${esc(b.name)}</span><div class="track"><b style="width:${g.areas[b.id]}%;background:${col(g.areas[b.id])}"></b></div><b>${g.areas[b.id]}</b></div>`).join('')}
 <h2 style="margin-top:32px">${esc(TEXT.statGruppen)}</h2>${G.map(k=>{const x=g.gruppen?.[k];if(!x||!x.n)return'';const a=x.total;return `<div class="hb"><span>${esc(TEXT.gruppen[k])} (${x.n})</span><div class="track"><b style="width:${a}%;background:${col(a)}"></b></div><b>${a}</b></div>`}).join('')}`+back;
}


function route(){if(location.hash==='#statistik'){showStats();return}$('stats').style.display='none';if(S.done)showResult();else{$('result').style.display='none';$('quiz').style.display='';render()}}
addEventListener('hashchange',route);
/* Drucken: Test kurz aus dem Theme herauslösen, damit dessen Druckregeln ihn nicht ausblenden */
if(HOST){const platz=document.createComment('sc');
 addEventListener('beforeprint',()=>{if(HOST.parentNode!==document.body){HOST.parentNode.insertBefore(platz,HOST);document.body.insertBefore(HOST,document.body.firstChild)}HOST.classList.add('sc-druckt');document.documentElement.classList.add('sc-druck')});
 addEventListener('afterprint',()=>{document.documentElement.classList.remove('sc-druck');HOST.classList.remove('sc-druckt');if(platz.parentNode){platz.parentNode.insertBefore(HOST,platz);platz.remove()}});}
route();
})();
