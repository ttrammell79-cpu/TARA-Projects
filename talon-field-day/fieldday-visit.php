<?php
/** Public Field Day visitor sign-in (ARRL visitor bonus + club recruitment).
 *  /fieldday-visit.php?event=<id>  (defaults to the current open event). No login. */
declare(strict_types=1);
define('WKC_API_INCLUDE_ONLY', true);
require __DIR__ . '/api.php';
require __DIR__ . '/lib/elections.php';
require __DIR__ . '/lib/fieldday.php';

$eid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['event'] ?? ''));
$e = $eid !== '' ? fd_load_event($eid) : null;
if (!$e) { foreach (fd_list_events() as $ev) { if (($ev['state'] ?? '') === 'open') { $e = $ev; break; } } }

$done = false; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $e) {
    if (trim((string)($_POST['website'] ?? '')) !== '') { $done = true; }   // honeypot -> silent success
    else {
        try {
            $r = fd_visitor_add((string)$e['id'], [
                'name' => $_POST['name'] ?? '', 'callsign' => $_POST['callsign'] ?? '',
                'city' => $_POST['city'] ?? '', 'interested' => !empty($_POST['interested']),
                'email' => $_POST['email'] ?? '',
            ]);
            if (!empty($r['ok'])) $done = true; else $err = (string)($r['error'] ?? 'Could not save.');
        } catch (Throwable $t) { $err = 'Could not save right now.'; }
    }
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$nm = $e ? (string)($e['club_call'] ?? '') . ' ' . (string)($e['name'] ?? 'Field Day') : '';
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Field Day Visitor Sign-In</title>
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@600;700&family=Source+Sans+3:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--bg:#0d0f14;--bg2:#13161e;--bg3:#1a1e28;--border:#2a2f3d;--gold:#f0c040;--pine:#2f6b3a;--muted:#8892a4;--text:#dde2ec;--white:#f0f4ff;--green:#57c463;--red:#ff8a80}
*{box-sizing:border-box;margin:0;padding:0}body{background:var(--bg);color:var(--text);font-family:'Source Sans 3',sans-serif}
.wrap{max-width:460px;margin:0 auto;padding:1.5rem 1.1rem}
h1{font-family:'Rajdhani',sans-serif;color:var(--white);font-size:1.6rem;margin-bottom:.2rem}
.sub{color:var(--gold);font-family:'Rajdhani',sans-serif;margin-bottom:1rem}
.card{background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:1.2rem}
label{display:block;font-size:.75rem;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin:.8rem 0 .2rem}
input{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;color:var(--text);padding:.6rem .7rem;font:inherit}
.chk{display:flex;align-items:center;gap:.5rem;margin:.9rem 0 0}.chk input{width:auto}
.btn{margin-top:1.1rem;width:100%;background:var(--gold);color:#111;border:0;border-radius:8px;padding:.8rem;font-family:'Rajdhani',sans-serif;font-weight:700;font-size:1.1rem;cursor:pointer}
.hp{position:absolute;left:-9999px}
.ok{text-align:center;padding:2rem 1rem}.ok .big{font-size:3rem}.err{color:var(--red);margin-top:.6rem}
.muted{color:var(--muted);font-size:.85rem;margin-top:.8rem}
#emailwrap{display:none}
</style></head>
<body><div class="wrap">
<?php if (!$e): ?>
  <div class="card"><h1>No Field Day right now</h1><p class="muted">There's no active event to sign in to. Thanks for stopping by!</p></div>
<?php elseif ($done): ?>
  <div class="card ok"><div class="big">&#128225;</div><h1>Thanks for visiting!</h1>
    <p class="muted">You're signed in to <?= $h($nm) ?>. Enjoy the bands, and ask any operator about getting your license!</p>
    <p style="margin-top:1rem"><a href="fieldday-visit.php?event=<?= $h((string)$e['id']) ?>" style="color:var(--gold)">Sign in another visitor</a></p>
  </div>
<?php else: ?>
  <h1>Welcome to Field Day</h1>
  <div class="sub"><?= $h($nm) ?></div>
  <form method="POST" class="card" action="fieldday-visit.php?event=<?= $h((string)$e['id']) ?>">
    <div class="hp"><label>Website</label><input name="website" tabindex="-1" autocomplete="off"></div>
    <label>Your name</label><input name="name" required maxlength="120" autofocus>
    <label>Callsign (if licensed)</label><input name="callsign" maxlength="12" style="text-transform:uppercase">
    <label>Town / city</label><input name="city" maxlength="80">
    <label class="chk"><input type="checkbox" id="interested" name="interested" value="1"><span>I'd like to learn more about joining the club</span></label>
    <div id="emailwrap"><label>Email (so we can follow up)</label><input name="email" type="email" maxlength="160"></div>
    <button class="btn" type="submit">Sign in</button>
    <?php if ($err): ?><div class="err"><?= $h($err) ?></div><?php endif; ?>
    <p class="muted">Signing in helps our club earn a Field Day bonus. We only use your info to follow up if you ask us to.</p>
  </form>
  <script>
    document.getElementById('interested').addEventListener('change',function(){ document.getElementById('emailwrap').style.display=this.checked?'block':'none'; });
  </script>
<?php endif; ?>
</div></body></html>
