<?php
/** TARA Field Day operator logger (any approved Net Control member). Offline-first PWA. */
declare(strict_types=1);
session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/net-control/', 'httponly' => true, 'samesite' => 'Lax']);
if (session_status() === PHP_SESSION_NONE) session_start();
$call  = $_SESSION['call'] ?? '';
$users = is_file(__DIR__ . '/data/users.json') ? (json_decode((string)@file_get_contents(__DIR__ . '/data/users.json'), true) ?: []) : [];
$me    = $users[$call] ?? null;
if (!$me || (empty($me['approved']) && empty($me['is_global_admin']))) { header('Location: /net-control/net-control.php'); exit; }
$meJson = json_encode(['call' => strtoupper((string)$call), 'name' => (string)($me['name'] ?? '')]);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TARA Field Day Logger</title>
<link rel="icon" href="images/net-control-logo.png">
<link rel="manifest" href="fieldday-manifest.json">
<meta name="theme-color" content="#0d0f14">
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Share+Tech+Mono&family=Source+Sans+3:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--bg:#0d0f14;--bg2:#13161e;--bg3:#1a1e28;--border:#2a2f3d;--gold:#f0c040;--pine:#2f6b3a;--muted:#8892a4;--text:#dde2ec;--white:#f0f4ff;--red:#ff8a80;--green:#57c463}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:'Source Sans 3',sans-serif;font-size:15px;line-height:1.5}
.bar{background:#0a0c11;border-bottom:1px solid var(--border);padding:.5rem .9rem;display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;position:sticky;top:0;z-index:10}
.bar .t{font-family:'Rajdhani',sans-serif;color:var(--white);font-weight:700}
.bar .sp{flex:1}.bar a{color:var(--muted);text-decoration:none;font-size:.85rem}
.dot{width:9px;height:9px;border-radius:50%;background:var(--green);display:inline-block}.dot.off{background:var(--red)}
.counts{font-family:'Share Tech Mono',monospace;font-size:.85rem;color:var(--gold)}
.wrap{max-width:720px;margin:0 auto;padding:.8rem}
.card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;padding:.9rem 1rem;margin-bottom:.8rem}
label{display:block;font-size:.7rem;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin:.35rem 0 .15rem}
input,select{background:var(--bg3);border:1px solid var(--border);border-radius:7px;color:var(--text);padding:.55rem .6rem;font:inherit;width:100%}
input.call,input.freq{font-family:'Share Tech Mono',monospace;font-size:1.3rem;text-transform:uppercase;letter-spacing:1px}
.btn{background:var(--bg3);color:var(--text);border:1px solid var(--border);border-radius:7px;padding:.5rem .8rem;font-family:'Rajdhani',sans-serif;font-weight:700;cursor:pointer}
.btn:hover{border-color:var(--gold)}.btn.pri{background:var(--gold);color:#000;border-color:var(--gold)}
.btn.lg{font-size:1.1rem;padding:.7rem 1.2rem;width:100%}
.seg{display:flex;gap:.3rem}.seg button{flex:1;background:var(--bg3);border:1px solid var(--border);color:var(--muted);border-radius:7px;padding:.5rem;font-family:'Rajdhani',sans-serif;font-weight:700;cursor:pointer}
.seg button.on{background:var(--pine);border-color:var(--green);color:#fff}
.row{display:grid;gap:.5rem}.row.c2{grid-template-columns:1fr 1fr}.row.c3{grid-template-columns:1.4fr 1fr 1fr}
.bandtag{font-family:'Share Tech Mono',monospace;color:var(--gold);font-size:1.1rem;align-self:center;text-align:center;border:1px solid var(--border);border-radius:7px;padding:.5rem;background:var(--bg3)}
.sw{display:flex;align-items:center;gap:.5rem;cursor:pointer;user-select:none}
.sw input{width:auto}
.status{min-height:1.3rem;font-size:.9rem;margin-top:.4rem}
.status .dup{color:var(--gold);font-weight:700}.status .ok{color:var(--green)}.status .look{color:var(--muted)}
.logline{display:flex;align-items:center;gap:.5rem;padding:.35rem 0;border-bottom:1px solid var(--border);font-size:.9rem;flex-wrap:wrap}
.logline:last-child{border-bottom:0}
.logline .c{font-family:'Share Tech Mono',monospace;color:var(--white);min-width:85px}
.logline .mb{color:var(--muted);font-size:.8rem}
.sdot{width:8px;height:8px;border-radius:50%;background:var(--muted);display:inline-block}.sdot.synced{background:var(--green)}.sdot.q{background:var(--gold)}.sdot.rej{background:var(--red)}
.pill{display:inline-block;padding:0 .45rem;border-radius:10px;font-size:.68rem;border:1px solid var(--border);text-transform:uppercase}
.pill.dupe{color:var(--gold);border-color:var(--gold)}
.muted{color:var(--muted)}.small{font-size:.82rem}.err{color:var(--red)}
.hide{display:none}
.evpick{display:flex;flex-direction:column;gap:.5rem}
.evpick button{text-align:left}
</style></head>
<body>
<div class="bar">
  <img src="../images/talon-logo.png" alt="TALON" style="height:32px;border-radius:5px">
  <span class="dot" id="netdot"></span>
  <span class="t" id="evname">Field Day Logger</span>
  <span class="sp"></span>
  <span class="counts" id="counts"></span>
  <a href="net-control.php">Exit</a>
</div>
<div class="wrap">
  <div id="pick" class="card hide"><h3 style="font-family:Rajdhani;color:var(--gold);margin-bottom:.5rem">Choose an event</h3><div id="evlist" class="evpick"></div></div>

  <div id="logger" class="hide">
    <div id="myhist" class="small muted" style="margin:0 0 .6rem;padding:0 .2rem"></div>
    <div class="card">
      <div class="row c3">
        <div><label>Frequency (MHz)</label><input class="freq" id="freq" inputmode="decimal" placeholder="14.250" autocomplete="off"></div>
        <div><label>Band</label><div class="bandtag" id="band">--</div></div>
        <div><label>Mode</label><div class="seg" id="modeseg">
          <button data-m="CW">CW</button><button data-m="PH">PH</button><button data-m="DI">DI</button></div></div>
      </div>
      <label class="sw" style="margin-top:.6rem"><input type="checkbox" id="personal"><span id="personalLbl">Also log to my personal call</span></label>
    </div>

    <div class="card">
      <label>Their callsign</label>
      <input class="call" id="wcall" autocomplete="off" autocapitalize="characters" placeholder="W1AW">
      <div class="row c2" style="margin-top:.5rem">
        <div><label>Their class</label><input id="rxclass" autocomplete="off" placeholder="3A" style="text-transform:uppercase"></div>
        <div><label>Their section</label><input id="rxsection" autocomplete="off" placeholder="SJV" style="text-transform:uppercase"></div>
      </div>
      <div class="status" id="status"></div>
      <button class="btn pri lg" id="logbtn" style="margin-top:.5rem">Log contact &nbsp;&#9166;</button>
    </div>

    <div class="card">
      <div style="display:flex;align-items:center"><h3 style="font-family:Rajdhani;color:var(--gold)">Recent</h3><span class="sp" style="flex:1"></span><button class="btn small" id="syncbtn">Sync now</button></div>
      <div id="recent" class="small"></div>
    </div>

    <div class="card">
      <h3 style="font-family:Rajdhani;color:var(--gold)">My contacts (all devices)</h3>
      <p class="muted small">Logged on a shared computer, or forgot the personal switch? Load your contacts and tick the ones you want in your own logbooks.</p>
      <button class="btn small" id="minebtn">Load my contacts</button>
      <div id="minelist" class="small" style="margin-top:.5rem"></div>
    </div>

    <div class="card">
      <h3 style="font-family:Rajdhani;color:var(--gold)">Export &amp; upload</h3>
      <p class="muted small">Your personal-credit contacts (<span id="pcount">0</span>). Download the ADIF and upload to QRZ, eQSL, ClubLog, or LoTW (sign with TQSL at home). Syncs first, so go online to include everything.</p>
      <button class="btn small" id="adifbtn">Download ADIF</button>
      <button class="btn small hide" id="potabtn" style="margin-left:.4rem">Download POTA file</button>
    </div>

    <div class="card">
      <h3 style="font-family:Rajdhani;color:var(--gold)">My logbooks (auto-upload)</h3>
      <div id="lbstatus" class="small muted"></div>
      <label class="sw small" style="margin-top:.5rem"><input type="checkbox" id="fanauto"><span>Auto-send my personal contacts to my connected logbooks</span></label>
      <p style="margin-top:.4rem"><button class="btn small" id="fanbtn">Send to my logbooks now</button></p>
      <p class="muted small" style="margin-top:.3rem">Connect QRZ or World Radio League once below. Your key stays on this device and is reused by the TARA app too. For eQSL, ClubLog, or LoTW, use Download ADIF above (LoTW: sign with TQSL at home).</p>
    </div>
  </div>

  <div id="noevent" class="card hide muted">No open Field Day event right now. When an admin opens one, it will appear here.</div>
</div>

<script>
const ME = <?= $meJson ?>;
const API = 'fieldday_api.php';
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const $=id=>document.getElementById(id);
const LS={get:(k,d)=>{try{const v=localStorage.getItem(k);return v==null?d:JSON.parse(v);}catch(_){return d;}},set:(k,v)=>{try{localStorage.setItem(k,JSON.stringify(v));return true;}catch(e){storageWarn();return false;}}};
function storageWarn(){
  if(document.getElementById('quotawarn')) return;
  const b=document.createElement('div'); b.id='quotawarn';
  b.style.cssText='background:#5a1f1f;border:1px solid var(--red);color:#fff;padding:.6rem .9rem;border-radius:8px;margin:.5rem 0;font-weight:600';
  b.textContent='⚠ Device storage is full. Go online and tap Sync now, then reload — new contacts may not be saved until you do.';
  const w=document.querySelector('.wrap'); if(w) w.insertBefore(b, w.firstChild);
}
let EV=null, STICKY=null, LOG=[], SYNCING=false, FANNING=false;

async function api(action, body){
  const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.assign({action},body||{}))});
  const t=await r.text(); let j; try{j=JSON.parse(t);}catch(_){j={ok:false,error:'HTTP '+r.status};} if(!j.ok) throw new Error(j.error||'Request failed'); return j;
}
function setNet(){ $('netdot').className='dot'+(navigator.onLine?'':' off'); }
window.addEventListener('online',()=>{setNet();syncLog(false);});
window.addEventListener('offline',setNet);
document.addEventListener('visibilitychange',()=>{ if(document.visibilityState==='visible'&&navigator.onLine) syncLog(false); });

/* ---- band plan (mirror of server) ---- */
function bandFor(f){
  let m=parseFloat(f); if(!m) return ''; if(m>1000) m=m/1000;
  const p=[[1.8,2,'160m'],[3.5,4,'80m'],[5.3,5.45,'60m'],[7,7.3,'40m'],[10.1,10.15,'30m'],[14,14.35,'20m'],[18.068,18.168,'17m'],[21,21.45,'15m'],[24.89,24.99,'12m'],[28,29.7,'10m'],[50,54,'6m'],[144,148,'2m'],[222,225,'1.25m'],[420,450,'70cm'],[902,928,'33cm'],[1240,1300,'23cm'],[2300,2450,'13cm']];
  for(const b of p){ if(m>=b[0]&&m<=b[1]) return b[2]; } return '';
}
const uuid=()=>(crypto.randomUUID?crypto.randomUUID():'xxxxxxxxyxxx'.replace(/[xy]/g,c=>{const r=Math.random()*16|0;return(c==='x'?r:(r&0x3|0x8)).toString(16);}));

/* ---- event selection ---- */
async function start(){
  setNet();
  let events=[];
  try{ events=(await api('events')).events||[]; LS.set('fd_events_cache',events); }
  catch(_){ events=LS.get('fd_events_cache',[]); }
  const open=events.filter(e=>e.state==='open');
  const last=LS.get('fd_last_event',null);
  if(open.length===1){ chooseEvent(open[0].id); }
  else if(open.length>1){ renderPick(open); }
  else if(last && events.find(e=>e.id===last)){ chooseEvent(last); }
  else if(last && LS.get('fd_event_'+last,null)){ chooseEvent(last); }   // offline, cached
  else { $('noevent').classList.remove('hide'); }
}
function renderPick(open){
  $('pick').classList.remove('hide');
  $('evlist').innerHTML=open.map(e=>'<button class="btn" onclick="chooseEvent(\''+esc(e.id)+'\')">'+esc(e.name)+(e.is_pota?' · POTA':'')+'</button>').join('');
}
async function chooseEvent(id){
  LS.set('fd_last_event',id);
  try{ const j=await api('event',{id}); EV=j.event; LS.set('fd_event_'+id,EV); }
  catch(_){ EV=LS.get('fd_event_'+id,null); }
  if(!EV){ $('noevent').classList.remove('hide'); return; }
  $('pick').classList.add('hide');
  LOG=LS.get('fd_log_'+id,[]);
  STICKY=LS.get('fd_sticky_'+id,{freq:'',mode:'PH',rxclass:'',rxsection:EV.section||'',personal:false});
  mountLogger();
}

function mountLogger(){
  $('logger').classList.remove('hide');
  $('evname').textContent=EV.name+(EV.is_pota?' · POTA':'');
  $('personalLbl').textContent='Also log to my personal call ('+ME.call+')';
  $('freq').value=STICKY.freq||''; $('rxclass').value=STICKY.rxclass||''; $('rxsection').value=STICKY.rxsection||EV.section||'';
  $('personal').checked=!!STICKY.personal;
  setMode(STICKY.mode||'PH'); updBand();
  // wire
  $('freq').addEventListener('input',()=>{updBand();saveSticky();});
  $('personal').addEventListener('change',saveSticky);
  $('rxclass').addEventListener('input',saveSticky);
  $('rxsection').addEventListener('input',saveSticky);
  $$('#modeseg button').forEach(b=>b.addEventListener('click',()=>{setMode(b.dataset.m);saveSticky();$('wcall').focus();}));
  $('logbtn').addEventListener('click',logContact);
  $('syncbtn').addEventListener('click',()=>syncLog(true));
  $('adifbtn').addEventListener('click',()=>exportADIF('my_adif','fieldday'));
  if(EV.is_pota){ $('potabtn').classList.remove('hide'); $('potabtn').addEventListener('click',()=>exportADIF('my_pota_adif','pota')); }
  $('fanauto').checked=fanAuto();
  $('fanauto').addEventListener('change',e=>{ LS.set('fd_fanauto',e.target.checked); if(e.target.checked) fanoutAll(true); });
  $('fanbtn').addEventListener('click',()=>fanoutAll(true));
  $('minebtn').addEventListener('click',loadMine);
  $('wcall').addEventListener('input',()=>{liveLookup();instantDupe();});
  $('wcall').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();$('rxclass').focus();}});
  $('rxsection').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();logContact();}});
  $('wcall').focus();
  drawRecent(); updCounts(); renderLb(); loadHistory(); syncLog(false);
}
async function loadHistory(){
  try{ const j=await api('my_history'); const hh=j.history, el=$('myhist');
    if(el&&hh&&hh.events) el.textContent='Your Field Day history: '+hh.qsos+' QSOs across '+hh.events+' event'+(hh.events===1?'':'s')+'.';
  }catch(_){ }
}
function $$(sel){return Array.from(document.querySelectorAll(sel));}
function setMode(m){ STICKY.mode=m; $$('#modeseg button').forEach(b=>b.classList.toggle('on',b.dataset.m===m)); }
function updBand(){ $('band').textContent=bandFor($('freq').value)||'--'; }
function saveSticky(){ STICKY={freq:$('freq').value.trim(),mode:STICKY.mode,rxclass:$('rxclass').value.trim().toUpperCase(),rxsection:$('rxsection').value.trim().toUpperCase(),personal:$('personal').checked}; LS.set('fd_sticky_'+EV.id,STICKY); }

/* ---- live callsign lookup (US, callook.info; silent if offline) ---- */
let lookTimer=null;
function liveLookup(){
  const c=$('wcall').value.trim().toUpperCase(); const st=$('status');
  if(c.length<3){ return; }
  clearTimeout(lookTimer);
  lookTimer=setTimeout(async()=>{
    if(!navigator.onLine) return;
    try{ const r=await fetch('https://callook.info/'+encodeURIComponent(c)+'/json',{cache:'no-store'});
      if(!r.ok) return; const j=await r.json();
      if(j.status==='VALID'){ const nm=j.name||''; const loc=(j.address&&j.address.line2)||'';
        if($('wcall').value.trim().toUpperCase()===c) st.innerHTML='<span class="look">'+esc(nm)+(loc?' · '+esc(loc):'')+'</span>'; }
    }catch(_){ }
  },350);
}
function instantDupe(){
  const c=$('wcall').value.trim().toUpperCase(); if(!c) { return; }
  const band=bandFor($('freq').value), mode=STICKY.mode;
  const dup=LOG.some(q=>q.worked_call===c && q.band===band && q.mode===mode && !q.voided);
  if(dup) $('status').innerHTML='<span class="dup">DUPE — already worked '+esc(c)+' on '+esc(band)+' '+esc(mode)+'</span>';
}

/* ---- log a contact ---- */
function logContact(){
  const c=$('wcall').value.trim().toUpperCase();
  if(!c){ $('wcall').focus(); return; }
  const band=bandFor($('freq').value);
  const q={ id:uuid(), event_id:EV.id, worked_call:c, freq:$('freq').value.trim(), band:band, mode:STICKY.mode,
    rx_class:$('rxclass').value.trim().toUpperCase(), rx_section:$('rxsection').value.trim().toUpperCase(),
    qso_at:new Date().toISOString(), personal_credit:$('personal').checked, personal_call:$('personal').checked?ME.call:'',
    source:'app', synced:false, server_dupe:false };
  const localDupe=LOG.some(x=>x.worked_call===c&&x.band===band&&x.mode===STICKY.mode&&!x.voided);
  LOG.unshift(q); LS.set('fd_log_'+EV.id,LOG);
  $('status').innerHTML=localDupe?'<span class="dup">Logged (DUPE) '+esc(c)+'</span>':'<span class="ok">Logged '+esc(c)+' · '+esc(band||'?')+' '+esc(STICKY.mode)+'</span>';
  $('wcall').value=''; $('wcall').focus();
  drawRecent(); updCounts(); syncLog(false);
}

function drawRecent(){
  $('recent').innerHTML=LOG.slice(0,25).map(q=>{
    const sd=q.rejected?'rej':(q.synced?'synced':'q');
    const title=q.rejected?(q.reject_reason||'not accepted'):(q.synced?'synced':'queued');
    return '<div class="logline"><span class="sdot '+sd+'" title="'+esc(title)+'"></span>'+
      '<span class="c">'+esc(q.worked_call)+'</span>'+
      '<span class="mb">'+esc(q.band||'?')+' '+esc(q.mode)+' · '+esc(q.rx_class||'')+' '+esc(q.rx_section||'')+'</span>'+
      (q.rejected?' <span class="pill" style="color:var(--red);border-color:var(--red)" title="'+esc(q.reject_reason||'')+'">not logged</span>':'')+
      '<span class="sp" style="flex:1"></span>'+
      '<label class="sw small" title="personal credit"><input type="checkbox" '+(q.personal_credit?'checked':'')+' onchange="togglePersonal(\''+q.id+'\',this.checked)"> me</label>'+
      '</div>';
  }).join('')||'<span class="muted">No contacts yet.</span>';
}
function updCounts(){ const synced=LOG.filter(q=>q.synced).length; $('counts').textContent='Mine '+LOG.length+(CLUB!=null?(' · Club '+CLUB):'' )+(synced<LOG.length?(' · '+(LOG.length-synced)+' queued'):''); const pcel=$('pcount'); if(pcel) pcel.textContent=LOG.filter(q=>q.personal_credit).length; }
let CLUB=null;
async function dlBlob(text,suffix,count){
  const blob=new Blob([text||''],{type:'text/plain'});
  const a=document.createElement('a'); a.href=URL.createObjectURL(blob);
  a.download=((EV.club_call||'TARA')+'-'+ME.call+'-'+suffix+'.adi').replace(/\s+/g,'');
  document.body.appendChild(a); a.click(); a.remove(); setTimeout(()=>URL.revokeObjectURL(a.href),5000);
  flashStatus('Downloaded '+(count||0)+' contact'+(count===1?'':'s')+'.');
}
async function exportADIF(action,suffix){
  // Prefer the server build (all of this operator's contacts across every
  // device); fall back to a local build when offline (this device's log).
  if(navigator.onLine){
    try{ await syncLog(false); const j=await api(action,{event_id:EV.id});
      if(j && j.adif!=null){ dlBlob(j.adif, suffix, j.count); return; }
    }catch(_){ /* fall through to the local build */ }
  }
  const pc=LOG.filter(q=>q.personal_credit);
  if(!pc.length){ flashStatus('No personal-credit contacts to export yet.',true); return; }
  const adif='TARA Field Day Commander export\r\n'+adifField('ADIF_VER','3.1.4')+adifField('PROGRAMID','TARA-FDC')+'<EOH>\r\n'+pc.map(q=>adifOne(q)+'\r\n').join('');
  dlBlob(adif, suffix, pc.length);
}
async function loadMine(){
  try{ const j=await api('mine',{event_id:EV.id}); const cs=j.contacts||[]; const el=$('minelist');
    el.innerHTML = cs.length ? cs.map(c=>'<div class="logline"><span class="c">'+esc(c.worked_call)+'</span><span class="mb">'+esc(c.band||'?')+' '+esc(c.mode||'')+'</span><span class="sp" style="flex:1"></span><label class="sw small" title="personal credit"><input type="checkbox" '+(c.personal_credit?'checked':'')+' onchange="setPersonalServer(\''+esc(c.id)+'\',this.checked)"> me</label></div>').join('') : '<span class="muted">No contacts found under '+esc(ME.call)+' for this event.</span>';
  }catch(e){ flashStatus(e.message,true); }
}
async function setPersonalServer(id,on){
  try{ await api('set_personal',{event_id:EV.id,ids:[id],on:on,personal_call:ME.call}); flashStatus(on?'Added to your logbooks list.':'Removed.'); }
  catch(e){ flashStatus(e.message,true); loadMine(); }
}

function togglePersonal(id,on){
  const q=LOG.find(x=>x.id===id); if(!q) return;
  q.personal_credit=on; q.personal_call=on?ME.call:''; q.synced=false; LS.set('fd_log_'+EV.id,LOG);
  updCounts(); syncLog(false);
}

/* ---- sync queue to the shared club log ---- */
async function syncLog(manual){
  if(SYNCING||!EV) return;
  const pending=LOG.filter(q=>!q.synced && !q.rejected);
  if(!pending.length){ if(manual) flashStatus('Up to date.'); return; }
  if(!navigator.onLine){ if(manual) flashStatus('Offline — will sync when connected.'); return; }
  SYNCING=true;
  try{
    const payload=pending.map(q=>({id:q.id,worked_call:q.worked_call,freq:q.freq,band:q.band,mode:q.mode,rx_class:q.rx_class,rx_section:q.rx_section,qso_at:q.qso_at,personal_credit:q.personal_credit,personal_call:q.personal_call,source:q.source}));
    const j=await api('submit',{event_id:EV.id,contacts:payload});
    const byId={}; (j.results||[]).forEach(r=>byId[r.id]=r);
    LOG.forEach(q=>{ const r=byId[q.id]; if(!r) return;
      if(r.status==='logged'||r.status==='merged'){ q.synced=true; q.rejected=false; }
      else if(r.status==='rejected'){ q.rejected=true; q.reject_reason=r.error||'Not accepted'; }
      // status 'error' (transient server exception) -> leave unsynced to retry
    });
    LS.set('fd_log_'+EV.id,LOG);
    if(j.score){ CLUB=j.score.valid; }
    drawRecent(); updCounts();
    if(fanAuto()) fanoutAll(false);
    if(manual) flashStatus('Synced.');
  }catch(e){ if(manual) flashStatus('Sync failed: '+e.message,true); }
  finally{ SYNCING=false; }
}
function flashStatus(m,err){ $('status').innerHTML='<span class="'+(err?'err':'ok')+'">'+esc(m)+'</span>'; }

/* ---- device-side fan-out to the operator's own logbooks ----
   Reuses the TARA app's proxies (/app/wrl.php, /app/qrz.php) and the SAME
   localStorage keys ('wrl','qrz') the app stores, since both live on
   ac6ee.org. Only personal-credit, already-club-synced contacts go out. */
const FAN_SVCS=['wrl','qrz'];
function fanCfg(k){ return LS.get(k,null); }
function fanOn(k){ const c=fanCfg(k); return !!(c&&c.key); }
function fanAuto(){ return LS.get('fd_fanauto',false); }
function potaRef(){ return (EV.pota_parks&&EV.pota_parks[0]&&EV.pota_parks[0].ref)||''; }
function adifField(n,v){ v=(v==null?'':''+v); return v===''?'':'<'+n+':'+v.length+'>'+v+' '; }
function adifModeJS(group,raw){ raw=(raw||'').toUpperCase(); if(['USB','LSB','PHONE','VOICE','PH'].indexOf(raw)>=0)return 'SSB'; const known=['CW','SSB','AM','FM','FT8','FT4','RTTY','PSK31','JS8','MFSK']; if(known.indexOf(raw)>=0)return raw; return group==='CW'?'CW':(group==='DI'?'FT8':'SSB'); }
function utcParts(iso){ const d=new Date(iso),p=n=>String(n).padStart(2,'0'); return {date:d.getUTCFullYear()+'-'+p(d.getUTCMonth()+1)+'-'+p(d.getUTCDate()),ymd:''+d.getUTCFullYear()+p(d.getUTCMonth()+1)+p(d.getUTCDate()),hm:p(d.getUTCHours())+':'+p(d.getUTCMinutes()),his:p(d.getUTCHours())+p(d.getUTCMinutes())+p(d.getUTCSeconds())}; }
function adifOne(q){
  const t=utcParts(q.qso_at),stn=ME.call,park=EV.is_pota?potaRef():'';
  return adifField('CALL',(q.worked_call||'').toUpperCase())+adifField('QSO_DATE',t.ymd)+adifField('TIME_ON',t.his)+
    adifField('BAND',(q.band||'').toLowerCase())+adifField('MODE',adifModeJS(q.mode,q.mode_raw))+(q.freq?adifField('FREQ',q.freq):'')+
    adifField('STATION_CALLSIGN',stn)+adifField('OPERATOR',stn)+(EV.type==='arrl_fd'?adifField('CONTEST_ID','ARRL-FD'):'')+
    (EV.class?adifField('STX_STRING',(EV.class+' '+(EV.section||'')).trim()):'')+
    ((q.rx_class||q.rx_section)?adifField('SRX_STRING',((q.rx_class||'')+' '+(q.rx_section||'')).trim()):'')+
    (q.rx_section?adifField('ARRL_SECT',q.rx_section):'')+(park?adifField('MY_SIG','POTA')+adifField('MY_SIG_INFO',park):'')+'<EOR>';
}
function wrlBodyFD(q){
  const t=utcParts(q.qso_at),cfg=fanCfg('wrl'),park=EV.is_pota?potaRef():'';
  const b={call:(q.worked_call||'').toUpperCase(),timestamp:t.date+'T'+t.hm+':00Z',band:(q.band||'').toLowerCase(),mode:adifModeJS(q.mode,q.mode_raw),programId:'TARA FDC',stationCallsign:ME.call,operator:ME.call};
  if(+q.freq) b.freq=+q.freq;
  if(cfg&&cfg.book) b.logbookId=cfg.book;
  if(park) b.myActivities=[{type:'POTA',ref:park,isPrimary:true}];
  return b;
}
async function pushWRL(q){
  const cfg=fanCfg('wrl'); if(!cfg||!cfg.key) throw new Error('WRL not connected');
  const r=await fetch('/app/wrl.php?p=contacts',{method:'POST',cache:'no-store',headers:{'X-WRL-Key':cfg.key,'Content-Type':'application/json'},body:JSON.stringify(wrlBodyFD(q))});
  if(r.status===200||r.status===201) return true;
  const j=await r.json().catch(()=>({})); const e=new Error((j.error&&j.error.message)||('WRL error '+r.status));
  e.permanent=(r.status>=400&&r.status<500&&r.status!==429); throw e;   // 4xx (not 429) = bad record, don't retry
}
async function pushQRZ(q){
  const cfg=fanCfg('qrz'); if(!cfg||!cfg.key) throw new Error('QRZ not connected');
  const r=await fetch('/app/qrz.php',{method:'POST',cache:'no-store',headers:{'Content-Type':'application/json'},body:JSON.stringify({key:cfg.key,action:'INSERT',adif:adifOne(q)})});
  const j=await r.json().catch(()=>({}));
  if(j.RESULT==='OK'||j.RESULT==='REPLACE') return true;
  if(/duplicate/i.test(j.REASON||'')) return true;                      // already in the logbook = success
  const reason=(j.REASON||('QRZ error '+r.status)), e=new Error(reason);
  // auth/key problems are fixable (don't give up); other QRZ rejections are the record's fault
  e.permanent=(r.status<500 && j.RESULT!=='AUTH' && !/auth|api key|access key/i.test(reason));
  throw e;
}
async function fanoutAll(manual){
  if(!EV||FANNING){ if(manual&&FANNING) flashStatus('Already sending…'); return; }
  if(!navigator.onLine){ if(manual) flashStatus('Offline — logbooks update when connected.'); return; }
  const svcs=FAN_SVCS.filter(fanOn);
  if(!svcs.length){ if(manual) flashStatus('No logbooks connected. Connect QRZ/WRL in the TARA app, or Download ADIF.'); renderLb(); return; }
  FANNING=true;
  try{
    // All personal-credit contacts (independent of club-sync state — they're
    // the operator's own QSOs). Skip already-sent, permanently-failed, or
    // retry-exhausted records so nothing loops forever.
    const targets=LOG.filter(q=>q.personal_credit);
    let sent=0,errs=0;
    for(const q of targets){
      q.fan=q.fan||{};
      for(const k of svcs){
        const st=q.fan[k]||{};
        if(st.ok||st.done||(st.tries||0)>=4) continue;
        try{ if(k==='wrl') await pushWRL(q); else await pushQRZ(q); q.fan[k]={ok:true}; sent++; }
        catch(e){ const tries=(st.tries||0)+1; q.fan[k]={err:e.message,tries:tries,done:!!e.permanent||tries>=4}; errs++; }
      }
    }
    LS.set('fd_log_'+EV.id,LOG); renderLb();
    if(manual) flashStatus('Logbooks: '+sent+' sent'+(errs?(', '+errs+' failed'):'')+'.');
  } finally { FANNING=false; }
}
function renderLb(){
  const el=$('lbstatus'); if(!el) return;
  el.innerHTML=FAN_SVCS.map(k=>{
    const on=fanOn(k), label=(k==='wrl')?'World Radio League':'QRZ';
    const pend=LOG.filter(q=>q.personal_credit&&q.synced&&!(q.fan&&q.fan[k]&&q.fan[k].ok)).length;
    const help=(k==='wrl')?'https://www.worldradioleague.com/':'https://logbook.qrz.com/';
    const ph=(k==='wrl')?'wrl_live_...':'XXXX-XXXX-XXXX-XXXX';
    const status = on
      ? '<span style="color:var(--green)">connected</span>'+(pend?(' · '+pend+' to send'):' · up to date')+' <a href="#" onclick="disconnectSvc(\''+k+'\');return false" style="color:var(--muted)">disconnect</a>'
      : '<span class="muted">not connected</span> <a href="#" onclick="toggleConnect(\''+k+'\');return false" style="color:var(--gold)">connect</a>';
    const form='<div id="conn-'+k+'" class="hide" style="margin:.35rem 0 .2rem;padding:.45rem;border:1px solid var(--border);border-radius:6px">'+
      '<input id="key-'+k+'" type="password" autocomplete="off" spellcheck="false" placeholder="'+ph+'" style="width:100%">'+
      '<div style="margin-top:.35rem"><button class="btn small" onclick="connectSvc(\''+k+'\')">Connect</button> '+
      '<a href="'+help+'" target="_blank" class="muted small" style="margin-left:.4rem">where is my API key?</a></div>'+
      '<div id="connerr-'+k+'" class="err small" style="margin-top:.2rem"></div></div>';
    return '<div style="margin-bottom:.4rem"><b>'+label+':</b> '+status+form+'</div>';
  }).join('');
}
function toggleConnect(k){ const f=$('conn-'+k); if(f) f.classList.toggle('hide'); const i=$('key-'+k); if(i&&!f.classList.contains('hide')) i.focus(); }
function disconnectSvc(k){ const c=fanCfg(k)||{}; delete c.key; LS.set(k,c); renderLb(); flashStatus((k==='wrl'?'World Radio League':'QRZ')+' disconnected.'); }
async function connectSvc(k){
  const key=($('key-'+k).value||'').trim(), err=$('connerr-'+k); if(err)err.textContent='';
  if(!key){ if(err)err.textContent='Paste your API key first.'; return; }
  if(!navigator.onLine){ if(err)err.textContent='Go online to connect.'; return; }
  try{
    if(k==='wrl'){
      if(!/^wrl_(live|test)_/.test(key)) throw new Error('WRL keys start with wrl_live_');
      const r=await fetch('/app/wrl.php?p=logbooks',{cache:'no-store',headers:{'X-WRL-Key':key}});
      const j=await r.json().catch(()=>({}));
      if(r.status!==200) throw new Error((j.error&&j.error.message)||'World Radio League did not accept that key.');
      const books=(j.data||j.logbooks||[]), book=(books[0]&&books[0].id)||'';
      LS.set('wrl',{key:key,book:book,books:books.map(b=>({id:b.id,name:b.name||b.defaultCallSign||'Logbook'})),auto:true});
    } else {
      if(!/^[0-9A-Fa-f]{4}(-[0-9A-Fa-f]{4}){3}$/.test(key)) throw new Error('QRZ key looks like XXXX-XXXX-XXXX-XXXX.');
      const r=await fetch('/app/qrz.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({key:key,action:'STATUS'})});
      const j=await r.json().catch(()=>({}));
      if(j.RESULT==='AUTH'||/invalid|not authorized|access key/i.test(j.REASON||'')) throw new Error('QRZ did not accept that key. Copy the API key from your QRZ logbook settings.');
      LS.set('qrz',{key:key,auto:true});
    }
    LS.set('fd_fanauto',true); if($('fanauto')) $('fanauto').checked=true;
    flashStatus((k==='wrl'?'World Radio League':'QRZ')+' connected.');
    renderLb(); fanoutAll(false);
  }catch(e){ if(err)err.textContent=e.message; }
}

/* ---- service worker (offline shell) ---- */
if('serviceWorker' in navigator){ navigator.serviceWorker.register('fieldday-sw.js',{scope:'./'}).catch(()=>{}); }

start();
</script>
</body></html>
