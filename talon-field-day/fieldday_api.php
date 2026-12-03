<?php
/**
 * TARA Net Control - Field Day / Contest API.
 * Admin actions build and manage events; operator actions log contacts and
 * manage their own personal credit. Auth is per-action (not blanket-admin).
 */
declare(strict_types=1);
session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30, 'path' => '/net-control/', 'httponly' => true, 'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) session_start();

define('WKC_API_INCLUDE_ONLY', true);
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/lib/elections.php';
require_once __DIR__ . '/lib/newsletter.php';   // for nl_mail_cfg() used by the end-of-event email
require_once __DIR__ . '/lib/fieldday.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

$raw  = file_get_contents('php://input') ?: '';
$body = json_decode($raw, true);
if (!is_array($body)) $body = $_POST;
$action = (string)($body['action'] ?? $_GET['action'] ?? '');

$me   = strtoupper((string)($_SESSION['call'] ?? ''));
$user = $me !== '' ? get_user($me) : null;
session_write_close();
if (is_array($user)) { $user['call'] = (string)($user['call'] ?? $me); }
$isAdmin  = is_array($user) && !empty($user['is_global_admin']);
$approved = (is_array($user) && !empty($user['approved'])) || $isAdmin;   // admins always count as approved

function fd_need_user(): void { global $approved; if (!$approved) fail('Sign in with your Net Control account.', 401); }
function fd_need_admin(): void { global $isAdmin; if (!$isAdmin) fail('Admins only.', 403); }

function fd_event_brief(array $e): array {
    return [
        'id' => $e['id'], 'name' => $e['name'], 'type' => $e['type'],
        'start' => $e['start'], 'end' => $e['end'], 'state' => $e['state'],
        'club_call' => $e['club_call'], 'is_pota' => (bool)$e['is_pota'],
        'accepting' => fd_accepting($e),
    ];
}

try {
    switch ($action) {

    /* -------- operator: pick an event, cache its bundle -------- */
    case 'events': {
        fd_need_user();
        $list = [];
        foreach (fd_list_events() as $e) {
            if (in_array($e['state'] ?? '', ['open', 'frozen', 'submitted'], true)) $list[] = fd_event_brief($e);
        }
        ok(['events' => $list]);
    }

    case 'event': {
        fd_need_user();
        $e = fd_load_event((string)($body['id'] ?? $_GET['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        ok([
            'event' => fd_event_bundle($e),
            'me' => [
                'call' => $me,
                'name' => (string)($user['name'] ?? ''),
            ],
        ]);
    }

    /* -------- operator: submit a batch of contacts (idempotent) -------- */
    case 'submit': {
        fd_need_user();
        $e = fd_load_event((string)($body['event_id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        $recs = $body['contacts'] ?? [];
        if (!is_array($recs)) fail('contacts must be an array.');
        $results = [];
        foreach ($recs as $rec) {
            if (!is_array($rec)) continue;
            try { $results[] = fd_submit_contact($e, $rec, $user); }
            catch (Throwable $t) { $results[] = ['id' => (string)($rec['id'] ?? ''), 'status' => 'error', 'error' => $t->getMessage()]; }
        }
        $sb = fd_scoreboard((string)$e['id']);   // TTL-cached - cheap
        ok(['results' => $results, 'score' => ['valid' => $sb['valid'], 'dupes' => $sb['dupes'], 'total_score' => $sb['total_score']]]);
    }

    /* -------- operator: my own contacts / personal credit -------- */
    case 'mine': {
        fd_need_user();
        $id = (string)($body['event_id'] ?? $_GET['event_id'] ?? '');
        if (!fd_load_event($id)) fail('No such event.', 404);
        ok(['contacts' => fd_my_contacts($id, $me)]);
    }

    case 'set_personal': {
        fd_need_user();
        $id = (string)($body['event_id'] ?? '');
        if (!fd_load_event($id)) fail('No such event.', 404);
        $on  = (bool)($body['on'] ?? false);
        $pc  = (string)($body['personal_call'] ?? '');
        $ids = $body['ids'] ?? ($body['id'] ?? null);
        if (!is_array($ids)) $ids = $ids !== null ? [$ids] : [];
        $res = [];
        foreach ($ids as $cid) { $res[] = fd_set_personal($id, (string)$cid, $user, $on, $pc); }
        ok(['results' => $res]);
    }

    /* -------- operator: export their personal contacts (fan-out fallback) -------- */
    case 'my_adif': {
        fd_need_user();
        $e = fd_load_event((string)($body['event_id'] ?? $_GET['event_id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        $cs = fd_personal_contacts((string)$e['id'], $me);
        $adif = fd_adif($cs, [
            'operator' => $me, 'station_callsign' => $me,
            'contest_id' => ($e['type'] === 'arrl_fd' ? 'ARRL-FD' : ($e['type'] === 'wfd' ? 'WFD' : '')),
            'my_class' => (string)$e['class'], 'my_section' => (string)$e['section'],
        ]);
        ok(['adif' => $adif, 'count' => count($cs)]);
    }

    case 'my_pota_adif': {
        fd_need_user();
        $e = fd_load_event((string)($body['event_id'] ?? $_GET['event_id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        if (empty($e['is_pota']) || !count($e['pota_parks'])) fail('This event is not a POTA activation.');
        $park = strtoupper((string)($body['park'] ?? ($e['pota_parks'][0]['ref'] ?? '')));
        $cs = fd_personal_contacts((string)$e['id'], $me);
        $adif = fd_adif($cs, ['operator' => $me, 'station_callsign' => $me, 'pota_ref' => $park]);
        ok(['adif' => $adif, 'count' => count($cs), 'park' => $park]);
    }

    /* -------- scoreboard (operator) -------- */
    case 'score': {
        fd_need_user();
        $id = (string)($body['event_id'] ?? $_GET['event_id'] ?? '');
        if (!fd_load_event($id)) fail('No such event.', 404);
        ok(['score' => fd_scoreboard($id)]);
    }

    /* -------- POTA park lookup (any approved user) -------- */
    case 'pota_list': {
        fd_need_user();
        ok(['parks' => fd_pota_parks()]);
    }

    case 'pota_search': {
        fd_need_user();
        ok(['parks' => fd_pota_search((string)($body['q'] ?? $_GET['q'] ?? ''))]);
    }

    /* ======================= admin ======================= */
    case 'admin_list': {
        fd_need_admin();
        ok(['events' => array_map('fd_event_brief', fd_list_events())]);
    }

    case 'admin_get': {
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? $_GET['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        ok(['event' => $e]);
    }

    case 'save_event': {
        fd_need_admin();
        $existing = [];
        $eid = (string)($body['id'] ?? '');
        if ($eid !== '') { $existing = fd_load_event($eid) ?: []; if (!$existing) fail('No such event.', 404); }
        $e = fd_normalize_event(is_array($body['event'] ?? null) ? $body['event'] : $body, $existing);
        if ($existing === []) $e['created_by'] = $me;
        $errs = fd_event_errors($e);
        if ($errs) fail(implode(' ', $errs), 422, ['errors' => $errs]);
        fd_save_event($e);
        ok(['event' => $e]);
    }

    case 'open_event': {
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        $errs = fd_event_errors($e);
        if ($errs) fail('Finish setup first: ' . implode(' ', $errs), 422, ['errors' => $errs]);
        $e['state'] = 'open';
        fd_save_event($e);
        ok(['event' => fd_event_brief($e)]);
    }

    case 'close_event': {   // force-close: any admin
        fd_need_admin();
        $e = fd_freeze((string)($body['id'] ?? ''), $me);
        if (!$e) fail('No such event.', 404);
        try { fd_send_end_email($e, 'force'); } catch (Throwable $t) { /* email is best-effort */ }
        ok(['event' => fd_event_brief($e)]);
    }

    case 'cabrillo': {
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? $_GET['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        ok(['cabrillo' => fd_cabrillo((string)$e['id'])]);
    }

    case 'club_adif': {
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? $_GET['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        ok(['adif' => fd_club_adif((string)$e['id'])]);
    }

    case 'summary': {
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? $_GET['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        ok(['score' => fd_scoreboard((string)$e['id'])]);
    }

    case 'mark_submitted': {
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        $e['state'] = 'submitted';
        fd_save_event($e);
        ok(['event' => fd_event_brief($e)]);
    }

    /* -------- value-adds -------- */
    case 'my_history': {   // operator: cumulative Field Day history
        fd_need_user();
        ok(['history' => fd_my_history($me)]);
    }

    case 'recap': {        // admin: ready-to-paste event recap
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? $_GET['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        ok(['recap' => fd_recap((string)$e['id'])]);
    }

    case 'admin_visitors': {   // admin: visitor guestbook / recruitment list
        fd_need_admin();
        $e = fd_load_event((string)($body['id'] ?? $_GET['id'] ?? ''));
        if (!$e) fail('No such event.', 404);
        ok(['visitors' => fd_visitors((string)$e['id'])]);
    }

    default:
        fail('Unknown action: ' . $action, 404);
    }
} catch (Throwable $t) {
    fail('Server error: ' . $t->getMessage(), 500);
}
