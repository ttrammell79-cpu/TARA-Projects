<?php
/** TARA Net Control - Field Day / Contest admin (Global Admins only). Data -> fieldday_api.php */
declare(strict_types=1);
session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/net-control/', 'httponly' => true, 'samesite' => 'Lax']);
if (session_status() === PHP_SESSION_NONE) session_start();
$call  = $_SESSION['call'] ?? '';
$users = is_file(__DIR__ . '/data/users.json') ? (json_decode((string)@file_get_contents(__DIR__ . '/data/users.json'), true) ?: []) : [];
$me    = $users[$call] ?? null;
if (!$me || empty($me['is_global_admin'])) { header('Location: /net-control/net-control.php'); exit; }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TARA Net Control - Field Day</title>
<link rel="icon" href="images/net-control-logo.png">
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Source+Sans+3:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--bg:#0d0f14;--bg2:#13161e;--bg3:#1a1e28;--border:#2a2f3d;--gold:#f0c040;--pine:#2f6b3a;--muted:#8892a4;--text:#dde2ec;--white:#f0f4ff;--red:#ff8a80;--green:#57c463}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:'Source Sans 3',sans-serif;font-size:15px;line-height:1.55}
nav{background:#0a0c11;border-bottom:1px solid var(--border);padding:.7rem 1.5rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap}
nav img{height:64px;width:64px;border-radius:50%;box-shadow:0 0 0 2px var(--gold)}
nav h1{font-family:'Rajdhani',sans-serif;font-size:1.2rem;color:var(--white)}nav h1 b{color:var(--gold)}
nav .sp{flex:1}nav a{color:var(--muted);text-decoration:none;font-family:'Rajdhani',sans-serif}nav a:hover{color:var(--gold)}
.wrap{max-width:1050px;margin:0 auto;padding:1.4rem 1.2rem 4rem}
h2{font-family:'Rajdhani',sans-serif;color:var(--white);font-size:1.5rem;margin-bottom:.5rem}
h3{font-family:'Rajdhani',sans-serif;color:var(--gold);font-size:1.1rem;margin:0 0 .5rem}
.card{background:var(--bg2);border:1px solid var(--border);border-radius:8px;padding:1.1rem 1.2rem;margin-bottom:1rem}
.btn{background:var(--bg3);color:var(--text);border:1px solid var(--border);border-radius:6px;padding:.45rem .85rem;font-family:'Rajdhani',sans-serif;font-weight:700;letter-spacing:.3px;cursor:pointer;text-decoration:none;display:inline-block}
.btn:hover{border-color:var(--gold)}.btn.pri{background:var(--gold);color:#000;border-color:var(--gold)}
.btn.ok{background:#1f5a2a;border-color:var(--green);color:#fff}.btn.bad{background:#5a1f1f;border-color:var(--red);color:#fff}
.btn.sm{padding:.2rem .55rem;font-size:.8rem}
input,select,textarea{background:var(--bg3);border:1px solid var(--border);border-radius:6px;color:var(--text);padding:.5rem .6rem;font:inherit;width:100%}
label{display:block;font-size:.78rem;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin:.6rem 0 .2rem}
.row{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.7rem}
.pill{display:inline-block;padding:.1rem .55rem;border-radius:12px;font-size:.75rem;font-family:'Rajdhani',sans-serif;letter-spacing:.4px;text-transform:uppercase;border:1px solid var(--border)}
.s-draft{color:#aab}.s-open{color:var(--green);border-color:var(--green)}.s-frozen{color:var(--gold);border-color:var(--gold)}.s-submitted{color:#9ad}
.muted{color:var(--muted)}.err{color:var(--red)}.small{font-size:.85rem}
.flash{position:fixed;top:12px;right:12px;background:#1f3a28;border:1px solid var(--green);color:#cdeccd;padding:.6rem .9rem;border-radius:8px;display:none;z-index:60}
.flash.err{background:#3a1f1f;border-color:var(--red);color:#f0cccc}
.evrow{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;border-bottom:1px solid var(--border);padding:.6rem 0}
.evrow:last-child{border-bottom:0}.evrow .nm{font-weight:600;color:var(--white)}
.parkrow,.statrow{display:grid;grid-template-columns:140px 1fr auto;gap:.4rem;margin:.35rem 0}
.statrow{grid-template-columns:1fr auto}
.chk{display:flex;align-items:center;gap:.4rem;margin:.3rem .8rem .3rem 0}.chk input{width:auto}
.bonusgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.1rem .6rem}
@media(max-width:620px){.parkrow{grid-template-columns:1fr}}
</style></head>
<body>
<nav>
  <img src="images/net-control-logo.png" alt="TARA">
  <img src="../images/talon-logo.png" alt="TALON - Tehachapi Amateur Logging &amp; Online Network" style="height:44px;border-radius:6px">
  <h1 class="sr-only" style="position:absolute;left:-9999px">TALON Field Day admin</h1>
  <span class="sp"></span>
  <a href="net-control.php">&larr; Net Control</a>
  <a href="logout.php">Logout</a>
</nav>
<div class="wrap">
  <div id="main" class="muted">Loading&hellip;</div>
</div>
<div id="flash" class="flash"></div>
<script>
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function flash(m,e){const f=document.getElementById('flash');f.textContent=m;f.className='flash show'+(e?' err':'');f.style.display='block';setTimeout(()=>f.style.display='none',3500);}
async function api(action, body){
  const r = await fetch('fieldday_api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.assign({action},body||{}))});
  const t = await r.text(); let j; try{ j=JSON.parse(t); }catch(_){ j={ok:false,error:'HTTP '+r.status}; }
  if(!j.ok) throw new Error(j.error||'Request failed'); return j;
}
const v=id=>{const el=document.getElementById(id);return el?el.value.trim():'';};
const ck=id=>{const el=document.getElementById(id);return el?el.checked:false;};

const BONUSES=[['emer_power','100% emergency power'],['media','Media publicity'],['public_loc','Public location'],['info_table','Public info table'],['sm_msg','Message to SM/SEC'],['w1aw','W1AW bulletin copy'],['nts','Formal NTS messages'],['sat','Satellite QSO'],['alt_power','Alternate power ≥5 QSOs'],['edu','Educational activity'],['social','Social media'],['web','Web submission'],['elected','Elected official visit'],['agency','Agency rep visit'],['gota','GOTA station'],['youth','Youth participation'],['safety','Safety officer']];
// Winter Field Day objectives: [key,label,OM,autoDetected]. Auto ones are proven from the log.
const WFDOBJ=[['alt_power','100% alternative power',1,false],['away_home','Operate away from home (>½ mile)',3,false],['multi_ant','Multiple antennas deployed',1,false],['sat_fm','FM satellite contact',2,false],['sat_cw_ssb','SSB or CW satellite contact',3,false],['winlink','Winlink email sent & received',1,false],['bulletin','Copied the WFD Special Bulletin',1,false],['six_bands','3 QSOs on 6+ bands',6,true],['twelve_bands','3 QSOs on 12+ bands',6,true],['multi_mode','Multiple modes used',2,true],['qrp','QRP all event (≤10W PH / ≤5W CW·DI)',4,false],['six_hours','6 continuous hours operating',2,false]];
const TYPES=[['arrl_fd','ARRL Field Day'],['wfd','Winter Field Day'],['contest','Other contest'],['general','General / net']];

let EV = null;           // event being edited (null = none)
let PARKS = [];
let POTA_SEED = [];

async function loadPota(){
  try{ const j=await api('pota_list'); POTA_SEED=j.parks||[]; buildPotaDatalist(); }catch(_){ /* non-fatal */ }
}
function buildPotaDatalist(){
  let dl=document.getElementById('potaopts');
  if(!dl){ dl=document.createElement('datalist'); dl.id='potaopts'; document.body.appendChild(dl); }
  dl.innerHTML = POTA_SEED.map(p=>'<option value="'+esc(p.ref+' — '+p.name)+'">'+(p.county?esc(p.county)+' County':'')+'</option>').join('');
}
async function init(){ await loadPota(); load(); }

async function load(){
  try{
    const j = await api('admin_list');
    renderList(j.events||[]);
  }catch(e){ document.getElementById('main').innerHTML='<div class="card err">'+esc(e.message)+'</div>'; }
}

function stPill(s){ return '<span class="pill s-'+esc(s)+'">'+esc(s)+'</span>'; }

function renderList(events){
  let h='<div class="card"><div style="display:flex;align-items:center;gap:1rem"><h2 style="margin:0">Field Day &amp; Contest Events</h2><span class="sp" style="flex:1"></span><button class="btn pri" onclick="editEvent(null)">+ New event</button></div>'+
    '<p class="muted small" style="margin-top:.5rem">Set an event up once; every operator selects it and logs into the same shared tables. Universal fields (call, class, section, power, park) are locked for operators.</p></div>';
  h+='<div class="card">';
  if(!events.length){ h+='<p class="muted">No events yet.</p>'; }
  else events.forEach(e=>{
    h+='<div class="evrow"><span class="nm">'+esc(e.name||'(untitled)')+'</span> '+stPill(e.state||'draft')+
      (e.is_pota?' <span class="pill" style="color:#9ad">POTA</span>':'')+
      '<span class="muted small">'+esc((e.start||'').replace('T',' ').slice(0,16))+' &rarr; '+esc((e.end||'').replace('T',' ').slice(0,16))+'</span>'+
      '<span class="sp" style="flex:1"></span>'+
      '<a class="btn sm" href="fieldday-board.php?event='+encodeURIComponent(e.id)+'" target="_blank">Board</a> '+
      '<button class="btn sm" onclick="dlText(\'cabrillo\',\''+esc(e.id)+'\',\''+esc(e.club_call||'TARA')+'-fieldday.cbr\')">Cabrillo</button> '+
      '<button class="btn sm" onclick="dlText(\'club_adif\',\''+esc(e.id)+'\',\''+esc(e.club_call||'TARA')+'-club.adi\')">Club ADIF</button> '+
      '<button class="btn sm" onclick="showRecap(\''+esc(e.id)+'\')">Recap</button> '+
      '<button class="btn sm" onclick="showVisitors(\''+esc(e.id)+'\')">Visitors</button> '+
      '<button class="btn sm" onclick="editEvent(\''+esc(e.id)+'\')">Edit</button> '+
      (e.state==='draft'?'<button class="btn sm ok" onclick="openEvent(\''+esc(e.id)+'\')">Open logging</button>':'')+
      (e.state==='open'?'<button class="btn sm bad" onclick="closeEvent(\''+esc(e.id)+'\')">Force close</button>':'')+
      (e.state==='frozen'?'<button class="btn sm ok" onclick="markSubmitted(\''+esc(e.id)+'\')">Mark submitted</button>':'')+
      (e.state==='submitted'?'<span class="pill s-submitted">submitted</span> ':'')+
      '</div>';
  });
  h+='</div>';
  document.getElementById('main').innerHTML=h;
}

async function editEvent(id){
  try{
    EV = id ? (await api('admin_get',{id})).event : {id:'',name:'',type:'arrl_fd',start:'',end:'',is_club_event:true,club_call:'AC6EE',class:'',section:'',power_mult:2,power_label:'',is_pota:false,pota_parks:[],stations:[],bonus_plan:[],grace_hours:48,state:'draft'};
    PARKS = (EV.pota_parks||[]).map(p=>({ref:p.ref||'',name:p.name||''}));
    renderForm();
  }catch(e){ flash(e.message,true); }
}

function renderForm(){
  const e=EV;
  const wfd = e.type==='wfd';
  let h='<div class="card"><div style="display:flex;align-items:center"><h2 style="margin:0">'+(e.id?'Edit event':'New event')+'</h2><span class="sp" style="flex:1"></span><button class="btn sm" onclick="load()">&larr; Back to list</button></div></div>';
  h+='<div class="card"><h3>Basics</h3><div class="row">'+
    '<div style="grid-column:1/-1"><label>Event name</label><input id="f_name" value="'+esc(e.name)+'"></div>'+
    '<div><label>Type</label><select id="f_type" onchange="onTypeChange()">'+TYPES.map(t=>'<option value="'+t[0]+'"'+(e.type===t[0]?' selected':'')+'>'+t[1]+'</option>').join('')+'</select></div>'+
    '<div><label>Start</label><input id="f_start" type="datetime-local" value="'+esc((e.start||'').slice(0,16))+'"></div>'+
    '<div><label>End (multi-day OK)</label><input id="f_end" type="datetime-local" value="'+esc((e.end||'').slice(0,16))+'"></div>'+
    '<div><label>Accept window after end (hrs)</label><input id="f_grace" type="number" value="'+(e.grace_hours!=null?e.grace_hours:48)+'"></div></div></div>';

  h+='<div class="card"><h3>Club entry (locked for operators)</h3>'+
    '<div class="chk"><input type="checkbox" id="f_club"'+(e.is_club_event?' checked':'')+'><label style="margin:0;text-transform:none">This is a club event &mdash; always log under the club call</label></div>'+
    '<div class="row"><div><label>Club callsign</label><input id="f_call" value="'+esc(e.club_call)+'" style="text-transform:uppercase"></div>'+
    '<div><label>Class ('+(wfd?'e.g. 2O':'e.g. 3A')+')</label><input id="f_class" value="'+esc(e.class)+'" style="text-transform:uppercase"></div>'+
    '<div><label>ARRL/RAC section (e.g. SJV)</label><input id="f_section" value="'+esc(e.section)+'" style="text-transform:uppercase"></div>'+
    (wfd
      ? '<div style="grid-column:1/-1"><p class="muted small" style="margin:.3rem 0 0">Winter Field Day classes: <b>H</b> Home · <b>I</b> Indoor · <b>O</b> Outdoor · <b>M</b> Mobile (e.g. <b>2O</b> = 2 transmitters, Outdoor). WFD has <b>no power multiplier</b> — running QRP is an objective (×4) in the list below.</p>'+
        '<input type="hidden" id="f_power" value="1"><input type="hidden" id="f_powerlabel" value="'+esc(e.power_label||'')+'"></div>'
      : '<div><label>Power</label><select id="f_power">'+
          '<option value="2"'+(e.power_mult==2?' selected':'')+'>×2 standard (≤100 W)</option>'+
          '<option value="5"'+(e.power_mult==5?' selected':'')+'>×5 QRP (≤5 W, off-grid)</option>'+
          '<option value="1"'+(e.power_mult==1?' selected':'')+'>×1 (commercial power / none)</option></select></div>'+
        '<div><label>Power note (optional)</label><input id="f_powerlabel" value="'+esc(e.power_label)+'"></div>')+
    '</div></div>';

  h+='<div class="card"><h3>POTA</h3>'+
    '<div class="chk"><input type="checkbox" id="f_pota"'+(e.is_pota?' checked':'')+' onchange="document.getElementById(\'potawrap\').style.display=this.checked?\'\':\'none\'"><label style="margin:0;text-transform:none">This is also a POTA activation</label></div>'+
    '<div id="potawrap" style="display:'+(e.is_pota?'':'none')+'"><p class="muted small">Type the park reference (e.g. US-1183) and the name auto-fills from POTA. Parks are locked for operators and flow into their personal POTA files.</p>'+
    '<div id="parks"></div><button class="btn sm" onclick="addPark()">+ Add park</button></div></div>';

  if(wfd){
    const claim=WFDOBJ.filter(o=>!o[3]), auto=WFDOBJ.filter(o=>o[3]);
    h+='<div class="card"><h3>Winter Field Day objectives to claim</h3>'+
      '<p class="muted small" style="margin:0 0 .5rem">Score = QSO points × (1 + the multipliers of every objective completed). Check the ones the club will claim.</p>'+
      '<div class="bonusgrid">'+
      claim.map(o=>'<div class="chk"><input type="checkbox" id="w_'+o[0]+'"'+((e.bonus_plan||[]).includes(o[0])?' checked':'')+'><label style="margin:0;text-transform:none">'+o[1]+' <b>×'+o[2]+'</b></label></div>').join('')+
      '</div>'+
      '<p class="muted small" style="margin-top:.6rem">Detected automatically from the log (no need to check): '+auto.map(o=>o[1]+' ×'+o[2]).join(' · ')+'.</p></div>';
  } else {
    h+='<div class="card"><h3>Bonus categories the club plans to claim</h3><div class="bonusgrid">'+
      BONUSES.map(b=>'<div class="chk"><input type="checkbox" id="b_'+b[0]+'"'+((e.bonus_plan||[]).includes(b[0])?' checked':'')+'><label style="margin:0;text-transform:none">'+b[1]+'</label></div>').join('')+'</div></div>';
  }

  h+='<div class="card"><button class="btn pri" onclick="saveEvent()">Save event</button> '+
     (e.id&&e.state==='draft'?'<button class="btn ok" onclick="saveEvent(true)">Save &amp; open logging</button>':'')+
     ' <button class="btn" onclick="load()">Cancel</button></div>';
  document.getElementById('main').innerHTML=h;
  renderParks();
}

function renderParks(){
  const box=document.getElementById('parks'); if(!box) return;
  box.innerHTML = PARKS.map((p,i)=>'<div class="parkrow">'+
    '<input value="'+esc(p.ref)+'" list="potaopts" placeholder="US-1189 or park name" oninput="PARKS['+i+'].ref=this.value" onchange="parkPick('+i+',this)">'+
    '<input value="'+esc(p.name)+'" placeholder="Park name" oninput="PARKS['+i+'].name=this.value">'+
    '<button class="btn sm bad" onclick="PARKS.splice('+i+',1);renderParks()">&times;</button></div>').join('');
}
function addPark(){ PARKS.push({ref:'',name:''}); renderParks(); }
async function parkPick(i, el){
  let val=(el.value||'').trim(), ref=val, name=PARKS[i].name||'';
  const sep=val.indexOf(' — ');                 // "US-1189 — Red Rock Canyon State Park"
  if(sep>=0){ ref=val.slice(0,sep).trim(); name=val.slice(sep+3).trim(); }
  ref=ref.toUpperCase();
  const hit=POTA_SEED.find(p=>p.ref===ref);
  if(hit) name=hit.name;
  PARKS[i]={ref, name};
  if(!name && /^US-\d+/.test(ref)){
    try{ const r=await fetch('https://api.pota.app/park/'+encodeURIComponent(ref),{cache:'no-store'}); if(r.ok){ const j=await r.json(); if(j&&j.name) PARKS[i].name=j.name; } }catch(_){ }
  }
  renderParks();
}

// Pull the current form values into EV (so switching Type keeps what was typed).
function captureForm(){
  EV.name=v('f_name'); EV.type=v('f_type'); EV.start=v('f_start'); EV.end=v('f_end');
  EV.grace_hours=parseInt(v('f_grace')||'48',10);
  EV.is_club_event=ck('f_club'); EV.club_call=v('f_call').toUpperCase();
  EV.class=v('f_class').toUpperCase(); EV.section=v('f_section').toUpperCase();
  EV.power_mult=parseInt(v('f_power')||'2',10); EV.power_label=v('f_powerlabel');
  EV.is_pota=ck('f_pota');
  EV.bonus_plan=(v('f_type')==='wfd'
    ? WFDOBJ.filter(o=>!o[3]&&ck('w_'+o[0])).map(o=>o[0])
    : BONUSES.filter(b=>ck('b_'+b[0])).map(b=>b[0]));
}
function onTypeChange(){ captureForm(); renderForm(); }

async function saveEvent(openAfter){
  captureForm();
  const ev={
    name:EV.name, type:EV.type, start:EV.start, end:EV.end,
    grace_hours:EV.grace_hours,
    is_club_event:EV.is_club_event, club_call:EV.club_call,
    class:EV.class, section:EV.section,
    power_mult:EV.power_mult, power_label:EV.power_label,
    is_pota:EV.is_pota,
    pota_parks:PARKS.filter(p=>(p.ref||'').trim()!=='').map(p=>({ref:p.ref.toUpperCase().trim(),name:(p.name||'').trim()})),
    bonus_plan:EV.bonus_plan
  };
  try{
    const body={event:ev}; if(EV.id) body.id=EV.id;
    const j=await api('save_event',body);
    flash('Saved.');
    if(openAfter && j.event && j.event.id){ await api('open_event',{id:j.event.id}); flash('Saved and open for logging.'); }
    load();
  }catch(e){ flash(e.message,true); }
}
async function openEvent(id){ try{ await api('open_event',{id}); flash('Event open for logging.'); load(); }catch(e){ flash(e.message,true);} }
async function closeEvent(id){ if(!confirm('Force-close this event? The club log freezes and the confirm/upload step runs.'))return; try{ await api('close_event',{id}); flash('Event closed.'); load(); }catch(e){ flash(e.message,true);} }
async function dlText(action,id,filename){
  try{
    const j=await api(action,{id});
    const text=j.cabrillo||j.adif||'';
    const blob=new Blob([text],{type:'text/plain'});
    const a=document.createElement('a'); a.href=URL.createObjectURL(blob); a.download=filename.replace(/\s+/g,'');
    document.body.appendChild(a); a.click(); a.remove(); setTimeout(()=>URL.revokeObjectURL(a.href),5000);
    flash('Downloaded '+filename);
  }catch(e){ flash(e.message,true); }
}
async function markSubmitted(id){ if(!confirm('Mark this event as submitted to ARRL? The log is already frozen; this is just a record.'))return; try{ await api('mark_submitted',{id}); flash('Marked submitted.'); load(); }catch(e){ flash(e.message,true);} }
async function showRecap(id){
  try{ const j=await api('recap',{id}); const r=j.recap;
    const link=location.origin+'/net-control/fieldday-visit.php?event='+encodeURIComponent(id);
    const html='<div class="card"><div style="display:flex;align-items:center"><h2 style="margin:0">Event recap</h2><span class="sp" style="flex:1"></span><button class="btn sm" onclick="load()">Close</button></div>'+
      '<textarea id="recaptext" rows="3" style="width:100%;margin-top:.5rem" readonly>'+esc(r.text)+'</textarea>'+
      '<p style="margin-top:.5rem"><button class="btn sm pri" id="recapcopy">Copy recap</button></p>'+
      '<p class="muted small">Visitor sign-in link (print a QR for the sign-in table): <a href="'+esc(link)+'" target="_blank">'+esc(link)+'</a></p></div>';
    document.getElementById('main').insertAdjacentHTML('afterbegin',html);
    const btn=document.getElementById('recapcopy');
    if(btn) btn.addEventListener('click',()=>{ const ta=document.getElementById('recaptext'); ta.select(); const txt=ta.value; (navigator.clipboard?navigator.clipboard.writeText(txt):Promise.reject()).then(()=>flash('Copied.'),()=>flash('Text selected — press Ctrl/Cmd+C.',true)); });
  }catch(e){ flash(e.message,true); }
}
async function showVisitors(id){
  try{ const j=await api('admin_visitors',{id}); const vs=j.visitors||[];
    const rows=vs.map(v=>'<tr><td>'+esc(v.name)+'</td><td>'+esc(v.callsign||'')+'</td><td>'+esc(v.city||'')+'</td><td>'+(v.interested?('<b style="color:var(--gold)">yes</b> '+esc(v.email||'')):'')+'</td></tr>').join('');
    const html='<div class="card"><div style="display:flex;align-items:center"><h2 style="margin:0">Visitors ('+vs.length+')</h2><span class="sp" style="flex:1"></span><button class="btn sm" onclick="load()">Close</button></div>'+
      (vs.length?'<table style="margin-top:.5rem"><thead><tr><th>Name</th><th>Call</th><th>City</th><th>Wants info</th></tr></thead><tbody>'+rows+'</tbody></table>':'<p class="muted" style="margin-top:.5rem">No visitors signed in yet.</p>')+'</div>';
    document.getElementById('main').insertAdjacentHTML('afterbegin',html);
  }catch(e){ flash(e.message,true); }
}

init();
</script>
</body></html>
