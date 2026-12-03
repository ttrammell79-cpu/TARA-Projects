<?php
/** Public Field Day live scoreboard (no login). Embeddable via iframe.
 *  /fieldday-board.php?event=<id>  (defaults to the current open/frozen event) */
declare(strict_types=1);
$eid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['event'] ?? ''));
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TARA Field Day Scoreboard</title>
<link rel="icon" href="images/net-control-logo.png">
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Share+Tech+Mono&family=Source+Sans+3:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--bg:#0d0f14;--bg2:#13161e;--bg3:#1a1e28;--border:#2a2f3d;--gold:#f0c040;--pine:#2f6b3a;--muted:#8892a4;--text:#dde2ec;--white:#f0f4ff;--green:#57c463;--blue:#5a8fe0}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:'Source Sans 3',sans-serif}
.wrap{max-width:1100px;margin:0 auto;padding:1rem}
.head{display:flex;align-items:baseline;gap:.8rem;flex-wrap:wrap;margin-bottom:.8rem}
.head h1{font-family:'Rajdhani',sans-serif;color:var(--white);font-size:1.6rem}
.head .meta{color:var(--muted);font-family:'Share Tech Mono',monospace;font-size:.9rem}
.live{display:inline-flex;align-items:center;gap:.4rem;color:var(--green);font-size:.8rem}
.live .d{width:9px;height:9px;border-radius:50%;background:var(--green);animation:pulse 2s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.8rem;margin-bottom:.9rem}
.stat{background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:1rem;text-align:center}
.stat .n{font-family:'Share Tech Mono',monospace;font-size:2.1rem;color:var(--gold);line-height:1}
.stat.big .n{font-size:2.8rem}.stat .l{color:var(--muted);text-transform:uppercase;font-size:.72rem;letter-spacing:.6px;margin-top:.3rem}
.cols{display:grid;grid-template-columns:1fr 1fr;gap:.9rem}@media(max-width:720px){.cols{grid-template-columns:1fr}}
.panel{background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:1rem}
.panel h2{font-family:'Rajdhani',sans-serif;color:var(--gold);font-size:1.1rem;margin-bottom:.6rem}
.bar{display:flex;align-items:center;gap:.5rem;margin:.25rem 0;font-family:'Share Tech Mono',monospace;font-size:.85rem}
.bar .lab{width:48px;color:var(--text)}.bar .track{flex:1;background:var(--bg3);border-radius:5px;overflow:hidden;height:16px}
.bar .fill{height:100%;background:linear-gradient(90deg,var(--pine),var(--green))}.bar .v{width:42px;text-align:right;color:var(--muted)}
.hours{display:flex;align-items:flex-end;gap:2px;height:70px}
.hours .h{flex:1;background:var(--blue);border-radius:2px 2px 0 0;min-height:2px}
table{width:100%;border-collapse:collapse;font-size:.88rem}td,th{text-align:left;padding:.3rem .4rem;border-bottom:1px solid var(--border)}th{color:var(--muted);font-size:.72rem;text-transform:uppercase}
td.n,th.n{text-align:right;font-family:'Share Tech Mono',monospace}
.bonus{display:flex;flex-wrap:wrap;gap:.3rem}.bchip{font-size:.75rem;padding:.15rem .5rem;border-radius:10px;border:1px solid var(--border);color:var(--muted)}
.bchip.on{color:#000;background:var(--gold);border-color:var(--gold)}
.foot{color:var(--muted);font-size:.78rem;text-align:center;margin-top:1rem}
.err{color:#ff8a80;text-align:center;padding:3rem 1rem;font-size:1.1rem}
</style></head>
<body>
<div class="wrap">
  <img src="../images/talon-logo.png" alt="TALON - Tehachapi Amateur Logging &amp; Online Network" style="display:block;width:70%;max-width:340px;margin:0 auto 1.1rem;border-radius:8px">
  <div id="root"><div class="err" id="err">Loading scoreboard&hellip;</div></div>
  <div class="foot">TARA Field Day &middot; updates every 10 seconds &middot; <span id="stamp"></span></div>
</div>
<script>
const EID = <?= json_encode($eid) ?>;
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function fmtRemain(end){
  if(!end) return '';
  const ms=new Date(end).getTime()-Date.now();
  if(ms<=0) return 'ended';
  const h=Math.floor(ms/3600000), m=Math.floor(ms%3600000/60000);
  return h+'h '+String(m).padStart(2,'0')+'m';
}
function bars(obj,order){
  const keys=order?order.filter(k=>obj[k]):Object.keys(obj).sort((a,b)=>obj[b]-obj[a]);
  const max=Math.max(1,...keys.map(k=>obj[k]||0));
  return keys.map(k=>'<div class="bar"><span class="lab">'+esc(k)+'</span><span class="track"><span class="fill" style="width:'+Math.round((obj[k]/max)*100)+'%"></span></span><span class="v">'+obj[k]+'</span></div>').join('')||'<span style="color:var(--muted)">None yet</span>';
}
async function tick(){
  let j;
  try{ const r=await fetch('fieldday-score.php'+(EID?('?event='+encodeURIComponent(EID)):''),{cache:'no-store'}); j=await r.json(); }
  catch(_){ return; }
  const root=document.getElementById('root');
  if(!j.ok){ root.innerHTML='<div class="err">'+esc(j.error||'No event')+'</div>'; return; }
  const s=j.score, ev=s.event||{};
  const wfd = s.scoring_type==='wfd';
  const bandOrder=['160m','80m','60m','40m','30m','20m','17m','15m','12m','10m','6m','2m','1.25m','70cm','33cm','23cm'];
  const hoursKeys=Object.keys(s.by_hour||{}).sort();
  const hmax=Math.max(1,...hoursKeys.map(k=>s.by_hour[k]));
  const ops=Object.entries(s.operators||{}).sort((a,b)=>b[1]-a[1]).slice(0,12);
  const modeName={CW:'CW',PH:'Phone',DI:'Digital'};
  root.innerHTML =
    '<div class="head"><h1>'+esc(ev.club_call||'')+' &middot; '+esc(ev.name||'Field Day')+'</h1>'+
      '<span class="meta">'+esc(ev.class||'')+' '+esc(ev.section||'')+(ev.is_pota?' &middot; POTA':'')+'</span>'+
      '<span class="live"><span class="d"></span>'+(ev.state==='open'?'LIVE':esc((ev.state||'').toUpperCase()))+'</span></div>'+
    '<div class="grid">'+
      '<div class="stat big"><div class="n">'+s.total_score+'</div><div class="l">Total score</div></div>'+
      '<div class="stat"><div class="n">'+s.valid+'</div><div class="l">QSOs</div></div>'+
      (wfd
        ? '<div class="stat"><div class="n">'+s.qso_points+'</div><div class="l">QSO points</div></div>'+
          '<div class="stat"><div class="n">&times;'+s.om+'</div><div class="l">Objective mult</div></div>'
        : '<div class="stat"><div class="n">&times;'+s.power_mult+'</div><div class="l">Power mult</div></div>'+
          '<div class="stat"><div class="n">'+s.bonus_total+'</div><div class="l">Bonus pts</div></div>')+
      '<div class="stat"><div class="n">'+s.section_count+'</div><div class="l">Sections</div></div>'+
      '<div class="stat"><div class="n">'+fmtRemain(ev.end)+'</div><div class="l">Time left</div></div>'+
      (s.visitors?'<div class="stat"><div class="n">'+s.visitors+'</div><div class="l">Visitors</div></div>':'')+
    '</div>'+
    '<div class="cols">'+
      '<div class="panel"><h2>QSOs per band</h2>'+bars(s.by_band||{},bandOrder)+
        '<h2 style="margin-top:.9rem">By mode</h2>'+bars(Object.fromEntries(Object.entries(s.by_mode||{}).map(([k,v])=>[modeName[k]||k,v])))+
        '<h2 style="margin-top:.9rem">QSOs per hour</h2><div class="hours">'+
          hoursKeys.map(k=>'<div class="h" style="height:'+Math.round((s.by_hour[k]/hmax)*100)+'%" title="'+esc(k)+': '+s.by_hour[k]+'"></div>').join('')+
          (hoursKeys.length?'':'<span style="color:var(--muted)">No data yet</span>')+'</div>'+
      '</div>'+
      '<div class="panel"><h2>Top operators</h2><table><thead><tr><th>Call</th><th class="n">QSOs</th></tr></thead><tbody>'+
        (ops.map(o=>'<tr><td>'+esc(o[0])+'</td><td class="n">'+o[1]+'</td></tr>').join('')||'<tr><td colspan="2" style="color:var(--muted)">None yet</td></tr>')+
        '</tbody></table>'+
        (wfd
          ? '<h2 style="margin-top:.9rem">Objectives ('+(s.obj_met||0)+'/'+(s.obj_total||0)+')</h2><div class="bonus">'+
              (s.objectives||[]).map(o=>'<span class="bchip'+(o.claimed?' on':'')+'" title="'+esc('OM x'+o.om+(o.auto?' (auto from log)':''))+'">'+esc(o.label)+' &times;'+o.om+'</span>').join('')+
            '</div>'
          : '<h2 style="margin-top:.9rem">Bonuses claimed</h2><div class="bonus">'+
              (s.bonuses||[]).map(b=>'<span class="bchip'+(b.claimed?' on':'')+'" title="'+esc((b.points)+' pts'+(b.note?' — '+b.note:''))+'">'+esc(b.label)+'</span>').join('')+
            '</div>')+'</div>'+
    '</div>';
  document.getElementById('stamp').textContent='as of '+new Date().toLocaleTimeString();
}
tick(); setInterval(tick, 10000);
</script>
</body></html>
