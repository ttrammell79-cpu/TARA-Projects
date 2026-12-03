<?php
/**
 * TARA Net Control - Field Day / Contest event platform (library).
 *
 * Data layout (all under $DATA_DIR/fieldday/, web-denied):
 *   fieldday/<event_id>/event.json              the locked event definition
 *   fieldday/<event_id>/contacts/<uuid>.json    one file per QSO (race-free)
 *   fieldday/<event_id>/_score.json             cached scoreboard (derived)
 *
 * One file per contact keyed by the client-generated UUID makes the shared
 * log idempotent (a QSO entered on the web and later synced from the app land
 * on the same filename and collapse to one) and avoids read-modify-write
 * contention when many operators log at once.
 *
 * Depends on api.php helpers: $DATA_DIR, read_json(), write_json(),
 * ensure_dir(), get_user().
 */
declare(strict_types=1);

if (!defined('WKC_API_INCLUDE_ONLY')) { http_response_code(403); exit('Forbidden'); }

/* --------------------------------------------------------------- paths --- */

function fd_dir(): string { global $DATA_DIR; return $DATA_DIR . '/fieldday'; }
function fd_safe_id(string $id): string { return preg_replace('/[^A-Za-z0-9_-]/', '', $id) ?: ''; }
function fd_event_dir(string $id): string { return fd_dir() . '/' . fd_safe_id($id); }
function fd_contacts_dir(string $id): string { return fd_event_dir($id) . '/contacts'; }

/* ---------------------------------------------------------- band plan --- */

/** US amateur band for a frequency given in MHz (accepts kHz too). */
function fd_band_for_freq($freq): string {
    $f = is_string($freq) ? trim($freq) : (string)$freq;
    if ($f === '') return '';
    $mhz = (float)$f;
    if ($mhz > 1000) $mhz = $mhz / 1000.0;   // caller passed kHz
    $plan = [
        [1.8, 2.0, '160m'], [3.5, 4.0, '80m'], [5.3, 5.45, '60m'], [7.0, 7.3, '40m'],
        [10.1, 10.15, '30m'], [14.0, 14.35, '20m'], [18.068, 18.168, '17m'],
        [21.0, 21.45, '15m'], [24.89, 24.99, '12m'], [28.0, 29.7, '10m'],
        [50.0, 54.0, '6m'], [144.0, 148.0, '2m'], [222.0, 225.0, '1.25m'],
        [420.0, 450.0, '70cm'], [902.0, 928.0, '33cm'], [1240.0, 1300.0, '23cm'],
        [2300.0, 2450.0, '13cm'],
    ];
    foreach ($plan as $b) { if ($mhz >= $b[0] && $mhz <= $b[1]) return $b[2]; }
    return '';
}

/* --------------------------------------------------------------- POTA --- */

function fd_pota_seed_path(): string { return fd_dir() . '/pota_parks.json'; }
function fd_pota_parks(): array {
    $p = fd_pota_seed_path();
    if (!is_file($p)) return [];
    $j = json_decode((string)@file_get_contents($p), true);
    return is_array($j) ? $j : [];
}
/** Search the seeded park list by reference or name (local parks sorted first). */
function fd_pota_search(string $q, int $limit = 25): array {
    $q = strtoupper(trim($q));
    $all = fd_pota_parks();
    if ($q === '') return array_slice($all, 0, $limit);
    $out = [];
    foreach ($all as $p) {
        if (strpos(strtoupper((string)($p['ref'] ?? '')), $q) !== false
         || strpos(strtoupper((string)($p['name'] ?? '')), $q) !== false) {
            $out[] = $p;
            if (count($out) >= $limit) break;
        }
    }
    return $out;
}

function fd_modes(): array { return ['CW', 'PH', 'DI']; }   // ARRL FD mode groups
/** Map a loose mode string to the FD group CW / PH (phone) / DI (digital). */
function fd_mode_group(string $m): string {
    $m = strtoupper(trim($m));
    if ($m === '') return '';
    if ($m === 'CW') return 'CW';
    if (in_array($m, ['SSB', 'USB', 'LSB', 'AM', 'FM', 'PH', 'PHONE', 'VOICE', 'DV'], true)) return 'PH';
    return 'DI';   // FT8, FT4, RTTY, PSK, DIGITAL, JS8, etc.
}

/* ------------------------------------------------------------- events --- */

function fd_new_event_id(): string {
    return 'fd_' . date('Ymd') . '_' . substr(bin2hex(random_bytes(4)), 0, 6);
}

function fd_load_event(string $id): ?array {
    $p = fd_event_dir($id) . '/event.json';
    if (!is_file($p)) return null;
    $e = read_json($p);
    return $e ?: null;
}

function fd_save_event(array $e): void {
    $e['updated_at'] = date('c');
    write_json(fd_event_dir((string)$e['id']) . '/event.json', $e);
    @unlink(fd_event_dir((string)$e['id']) . '/_score.json');   // invalidate score cache on any event change
}

function fd_list_events(): array {
    $out = [];
    $base = fd_dir();
    if (!is_dir($base)) return $out;
    foreach (scandir($base) ?: [] as $d) {
        if ($d === '.' || $d === '..') continue;
        $p = $base . '/' . $d . '/event.json';
        if (is_file($p)) { $e = read_json($p); if ($e) $out[] = $e; }
    }
    usort($out, fn($a, $b) => strcmp((string)($b['start'] ?? ''), (string)($a['start'] ?? '')));
    return $out;
}

/** Normalise + default an event record coming from the admin form. */
function fd_normalize_event(array $in, array $existing = []): array {
    $e = $existing;
    $e['id']            = (string)($existing['id'] ?? fd_new_event_id());
    $e['name']          = trim((string)($in['name'] ?? $existing['name'] ?? ''));
    $e['type']          = (string)($in['type'] ?? $existing['type'] ?? 'arrl_fd');
    $e['start']         = (string)($in['start'] ?? $existing['start'] ?? '');
    $e['end']           = (string)($in['end'] ?? $existing['end'] ?? '');
    $e['is_club_event'] = (bool)($in['is_club_event'] ?? $existing['is_club_event'] ?? true);
    $e['club_call']     = strtoupper(trim((string)($in['club_call'] ?? $existing['club_call'] ?? '')));
    $e['class']         = strtoupper(trim((string)($in['class'] ?? $existing['class'] ?? '')));
    $e['section']       = strtoupper(trim((string)($in['section'] ?? $existing['section'] ?? '')));
    $e['power_mult']    = (int)($in['power_mult'] ?? $existing['power_mult'] ?? 2);
    if (!in_array($e['power_mult'], [1, 2, 5], true)) $e['power_mult'] = 2;
    $e['power_label']   = (string)($in['power_label'] ?? $existing['power_label'] ?? '');
    $e['is_pota']       = (bool)($in['is_pota'] ?? $existing['is_pota'] ?? false);
    // POTA parks: array of {ref,name}
    $parks = $in['pota_parks'] ?? $existing['pota_parks'] ?? [];
    $e['pota_parks'] = [];
    if (is_array($parks)) {
        foreach ($parks as $pk) {
            if (is_array($pk) && trim((string)($pk['ref'] ?? '')) !== '') {
                $e['pota_parks'][] = ['ref' => strtoupper(trim((string)$pk['ref'])), 'name' => trim((string)($pk['name'] ?? ''))];
            }
        }
    }
    $stations = $in['stations'] ?? $existing['stations'] ?? [];
    $e['stations'] = is_array($stations) ? array_values(array_filter(array_map(fn($x) => trim((string)$x), $stations), fn($x) => $x !== '')) : [];
    $bonus = $in['bonus_plan'] ?? $existing['bonus_plan'] ?? [];
    $e['bonus_plan'] = is_array($bonus) ? array_values($bonus) : [];
    $e['grace_hours']  = (int)($in['grace_hours'] ?? $existing['grace_hours'] ?? 48);
    $e['state']        = (string)($existing['state'] ?? 'draft');
    $e['created_by']   = (string)($existing['created_by'] ?? '');
    $e['created_at']   = (string)($existing['created_at'] ?? date('c'));
    $e['frozen_at']    = (string)($existing['frozen_at'] ?? '');
    return $e;
}

function fd_event_errors(array $e): array {
    $err = [];
    if ($e['name'] === '') $err[] = 'Event name is required.';
    if ($e['start'] === '' || $e['end'] === '') $err[] = 'Start and end date-time are required.';
    if ($e['start'] !== '' && $e['end'] !== '' && strtotime($e['end']) < strtotime($e['start'])) $err[] = 'End must be after start.';
    if (!empty($e['is_club_event']) && $e['club_call'] === '') $err[] = 'Club callsign is required for a club event.';
    if (!empty($e['is_pota']) && count($e['pota_parks']) === 0) $err[] = 'A POTA event needs at least one park reference.';
    return $err;
}

/** Is the event currently accepting new club-log contributions? */
function fd_accepting(array $e): bool {
    if (($e['state'] ?? '') !== 'open') return false;
    $end = strtotime((string)($e['end'] ?? ''));
    if ($end === false) return true;
    $cut = $end + max(0, (int)($e['grace_hours'] ?? 48)) * 3600;
    return time() <= $cut;
}

/** Freeze the club log (end+grace reached, or an admin force-closed). */
function fd_freeze(string $id, string $by = ''): ?array {
    $e = fd_load_event($id);
    if (!$e) return null;
    $e['state'] = 'frozen';
    $e['frozen_at'] = date('c');
    if ($by !== '') $e['frozen_by'] = $by;
    fd_save_event($e);
    return $e;
}

/** The read-only bundle an operator device caches for offline logging. */
function fd_event_bundle(array $e): array {
    return [
        'id' => $e['id'], 'name' => $e['name'], 'type' => $e['type'],
        'start' => $e['start'], 'end' => $e['end'], 'grace_hours' => $e['grace_hours'],
        'is_club_event' => (bool)$e['is_club_event'], 'club_call' => $e['club_call'],
        'class' => $e['class'], 'section' => $e['section'],
        'power_mult' => $e['power_mult'], 'power_label' => $e['power_label'],
        'is_pota' => (bool)$e['is_pota'], 'pota_parks' => $e['pota_parks'],
        'stations' => $e['stations'], 'state' => $e['state'],
        'accepting' => fd_accepting($e),
    ];
}

/* ----------------------------------------------------------- contacts --- */

/** Load every contact record for an event (array keyed by uuid). */
function fd_contacts(string $id): array {
    $dir = fd_contacts_dir($id);
    $out = [];
    if (!is_dir($dir)) return $out;
    foreach (scandir($dir) ?: [] as $f) {
        if (substr($f, -5) !== '.json') continue;
        $c = read_json($dir . '/' . $f);
        if ($c && !empty($c['id'])) $out[(string)$c['id']] = $c;
    }
    return $out;
}

/** Contacts logged by one operator (for their review / personal credit). */
function fd_my_contacts(string $id, string $opId): array {
    $op = strtoupper($opId);
    return array_values(array_filter(fd_contacts($id), fn($c) => strtoupper((string)($c['op_id'] ?? '')) === $op));
}

/**
 * Submit (or merge) one contact. Idempotent on uuid.
 * $rec is the raw client record; $user is the resolved operator account.
 * Returns ['id'=>, 'status'=>'logged|merged|dupe|rejected', 'dupe'=>bool, 'band'=>, 'error'=>].
 */
function fd_submit_contact(array $e, array $rec, array $user): array {
    $id   = (string)($e['id']);
    $uuid = fd_safe_id((string)($rec['id'] ?? ''));
    if ($uuid === '') return ['status' => 'rejected', 'error' => 'Missing contact id.'];

    $opCall = strtoupper((string)($user['call'] ?? $user['username'] ?? ''));
    $path   = fd_contacts_dir($id) . '/' . $uuid . '.json';

    // Already stored? Only the owner (or admin) may merge, and only the
    // mutable personal-credit fields - never overwrite the on-air data.
    if (is_file($path)) {
        $cur = read_json($path);
        $owner = strtoupper((string)($cur['op_id'] ?? ''));
        $isAdmin = !empty($user['is_global_admin']);
        if ($owner !== '' && $owner !== $opCall && !$isAdmin) {
            return ['id' => $uuid, 'status' => 'rejected', 'error' => 'Not your contact.'];
        }
        if (array_key_exists('personal_credit', $rec)) {
            $cur['personal_credit'] = (bool)$rec['personal_credit'];
            $cur['personal_call']   = $cur['personal_credit']
                ? strtoupper((string)($rec['personal_call'] ?? $cur['personal_call'] ?? $opCall)) : '';
            $cur['updated_at'] = date('c');
            write_json($path, $cur);
        }
        return ['id' => $uuid, 'status' => 'merged', 'dupe' => !empty($cur['dupe']), 'band' => (string)($cur['band'] ?? '')];
    }

    if (!fd_accepting($e)) return ['id' => $uuid, 'status' => 'rejected', 'error' => 'The club log is closed for this event.'];

    $worked = strtoupper(trim((string)($rec['worked_call'] ?? '')));
    if ($worked === '') return ['id' => $uuid, 'status' => 'rejected', 'error' => 'Worked callsign is required.'];

    $freq = trim((string)($rec['freq'] ?? ''));
    $band = trim((string)($rec['band'] ?? '')) ?: fd_band_for_freq($freq);
    $mode = fd_mode_group((string)($rec['mode'] ?? ''));
    $stationCall = !empty($e['is_club_event']) ? strtoupper((string)$e['club_call'])
                 : strtoupper((string)($rec['station_call'] ?? $opCall));

    $personal = (bool)($rec['personal_credit'] ?? false);
    $rawQso = (string)($rec['qso_at'] ?? '');
    $qsoAt = $rawQso !== '' && strtotime($rawQso) !== false ? gmdate('c', strtotime($rawQso)) : gmdate('c');

    $c = [
        'id'              => $uuid,
        'event_id'        => $id,
        'op_id'           => $opCall,
        'op_call'         => $opCall,
        'station_call'    => $stationCall,
        'worked_call'     => $worked,
        'freq'            => $freq,
        'band'            => $band,
        'mode'            => $mode,
        'mode_raw'        => strtoupper(trim((string)($rec['mode'] ?? ''))),
        'rx_class'        => strtoupper(trim((string)($rec['rx_class'] ?? ''))),
        'rx_section'      => strtoupper(trim((string)($rec['rx_section'] ?? ''))),
        'qso_at'          => $qsoAt,
        'personal_credit' => $personal,
        'personal_call'   => $personal ? strtoupper((string)($rec['personal_call'] ?? $opCall)) : '',
        'source'          => in_array(($rec['source'] ?? ''), ['web', 'app', 'import'], true) ? (string)$rec['source'] : 'app',
        'submitted_at'    => date('c'),
    ];

    // No per-submit dupe scan (that was O(n) per contact = O(n^2) over an
    // event). The client shows an instant local dupe hint while logging, and
    // fd_scoreboard() recomputes authoritative dupes for the board.
    $c['dupe'] = false;

    write_json($path, $c);
    return ['id' => $uuid, 'status' => 'logged', 'band' => $band];
}

/** Does an earlier club contact already cover this station+call+band+mode? */
function fd_is_dupe(string $id, string $stationCall, string $worked, string $band, string $mode, string $exceptUuid = ''): bool {
    foreach (fd_contacts($id) as $c) {
        if ((string)$c['id'] === $exceptUuid) continue;
        if (strtoupper((string)($c['station_call'] ?? '')) !== strtoupper($stationCall)) continue;
        if (strtoupper((string)($c['worked_call'] ?? '')) !== strtoupper($worked)) continue;
        if ((string)($c['band'] ?? '') !== $band) continue;
        if ((string)($c['mode'] ?? '') !== $mode) continue;
        return true;
    }
    return false;
}

/** Set / clear personal credit on a contact (owner or admin only). */
function fd_set_personal(string $id, string $uuid, array $user, bool $on, string $personalCall = ''): array {
    $path = fd_contacts_dir($id) . '/' . fd_safe_id($uuid) . '.json';
    if (!is_file($path)) return ['status' => 'rejected', 'error' => 'No such contact.'];
    $c = read_json($path);
    $opCall = strtoupper((string)($user['call'] ?? $user['username'] ?? ''));
    if (strtoupper((string)($c['op_id'] ?? '')) !== $opCall && empty($user['is_global_admin'])) {
        return ['status' => 'rejected', 'error' => 'Not your contact.'];
    }
    $c['personal_credit'] = $on;
    $c['personal_call']   = $on ? ($personalCall !== '' ? strtoupper($personalCall) : strtoupper((string)($c['personal_call'] ?: $opCall))) : '';
    $c['updated_at'] = date('c');
    write_json($path, $c);
    return ['status' => 'ok', 'id' => $uuid, 'personal_credit' => $on, 'personal_call' => $c['personal_call']];
}

/* ------------------------------------------------- ADIF / exports ------ */

/** Contacts an operator claimed for personal credit (for their own logbooks). */
function fd_personal_contacts(string $id, string $opId): array {
    $op = strtoupper($opId);
    $out = [];
    foreach (fd_contacts($id) as $c) {
        if (empty($c['personal_credit'])) continue;
        if (strtoupper((string)($c['op_id'] ?? '')) !== $op) continue;
        $out[] = $c;
    }
    usort($out, fn($a, $b) => strcmp((string)($a['qso_at'] ?? ''), (string)($b['qso_at'] ?? '')));
    return $out;
}

function fd_adif_field(string $name, string $val): string {
    if ($val === '') return '';
    return '<' . strtoupper($name) . ':' . strlen($val) . '>' . $val . ' ';
}
/** Map our mode group + raw mode to a valid ADIF MODE. */
function fd_adif_mode(string $group, string $raw): string {
    $raw = strtoupper(trim($raw));
    $known = ['CW','SSB','USB','LSB','AM','FM','FT8','FT4','RTTY','PSK','PSK31','JS8','MFSK','OLIVIA','JT65','JT9','FSK441'];
    if ($raw === 'USB' || $raw === 'LSB' || $raw === 'PHONE' || $raw === 'VOICE' || $raw === 'PH') return 'SSB';
    if (in_array($raw, $known, true)) return $raw === 'PSK' ? 'PSK31' : $raw;
    return $group === 'CW' ? 'CW' : ($group === 'DI' ? 'FT8' : 'SSB');
}
/**
 * Build an ADIF document from contacts.
 * $opts: station_callsign, operator, contest_id, my_class, my_section, pota_ref.
 */
function fd_adif(array $contacts, array $opts = []): string {
    $out = "TARA Field Day Commander export\r\n"
         . fd_adif_field('ADIF_VER', '3.1.4') . fd_adif_field('PROGRAMID', 'TARA-FDC') . "<EOH>\r\n";
    foreach ($contacts as $c) {
        $ts = strtotime((string)($c['qso_at'] ?? '')) ?: time();
        $stn = (string)($opts['station_callsign'] ?? ($c['personal_call'] ?: ($c['station_call'] ?? '')));
        $rec  = fd_adif_field('CALL', strtoupper((string)($c['worked_call'] ?? '')));
        $rec .= fd_adif_field('QSO_DATE', gmdate('Ymd', $ts));
        $rec .= fd_adif_field('TIME_ON', gmdate('His', $ts));
        $rec .= fd_adif_field('BAND', strtolower((string)($c['band'] ?? '')));
        $adMode = fd_adif_mode((string)($c['mode'] ?? ''), (string)($c['mode_raw'] ?? ''));
        // WFD bans WSJT modes; for a digital QSO with no explicit sub-mode don't export FT8.
        if (($c['mode'] ?? '') === 'DI' && trim((string)($c['mode_raw'] ?? '')) === '' && !empty($opts['digital_default'])) {
            $adMode = (string)$opts['digital_default'];
        }
        $rec .= fd_adif_field('MODE', $adMode);
        if (!empty($c['freq'])) $rec .= fd_adif_field('FREQ', (string)$c['freq']);
        $rec .= fd_adif_field('STATION_CALLSIGN', strtoupper($stn));
        if (!empty($opts['operator']))   $rec .= fd_adif_field('OPERATOR', strtoupper((string)$opts['operator']));
        if (!empty($opts['contest_id'])) $rec .= fd_adif_field('CONTEST_ID', (string)$opts['contest_id']);
        if (!empty($opts['my_class']))   $rec .= fd_adif_field('STX_STRING', trim((string)$opts['my_class'] . ' ' . (string)($opts['my_section'] ?? '')));
        // Received exchange: CLASS + ARRL_SECT are the standard Field Day / WFD fields.
        if (!empty($c['rx_class']))      $rec .= fd_adif_field('CLASS', strtoupper((string)$c['rx_class']));
        if (!empty($c['rx_section']))    $rec .= fd_adif_field('ARRL_SECT', strtoupper((string)$c['rx_section']));
        $rx = trim((string)($c['rx_class'] ?? '') . ' ' . (string)($c['rx_section'] ?? ''));
        if ($rx !== '')                  $rec .= fd_adif_field('SRX_STRING', $rx);
        if (!empty($opts['pota_ref'])) {
            $rec .= fd_adif_field('MY_SIG', 'POTA');
            $rec .= fd_adif_field('MY_SIG_INFO', strtoupper((string)$opts['pota_ref']));
        }
        $out .= $rec . "<EOR>\r\n";
    }
    return $out;
}

/* ----------------------------------------------------- scoring --------- */
/* ARRL Field Day scoring. Bonus point VALUES should be re-checked against the
   current ARRL rules each season - they live in one table for that reason. */

function fd_bonus_catalog(): array {
    return [
        'emer_power' => ['label' => '100% emergency power', 'points' => 100, 'per_tx' => true, 'note' => '100 per transmitter, max 20'],
        'media'      => ['label' => 'Media publicity', 'points' => 100],
        'public_loc' => ['label' => 'Public location', 'points' => 100],
        'info_table' => ['label' => 'Public info table', 'points' => 100],
        'sm_msg'     => ['label' => 'Message to SM/SEC', 'points' => 100],
        'nts'        => ['label' => 'Formal NTS messages', 'points' => 100, 'note' => '10 each, max 100'],
        'w1aw'       => ['label' => 'W1AW bulletin copy', 'points' => 100],
        'sat'        => ['label' => 'Satellite QSO', 'points' => 100],
        'alt_power'  => ['label' => 'Alternate power (>=5 QSOs)', 'points' => 100],
        'edu'        => ['label' => 'Educational activity', 'points' => 100],
        'social'     => ['label' => 'Social media', 'points' => 100],
        'web'        => ['label' => 'Web submission', 'points' => 50],
        'elected'    => ['label' => 'Elected official visit', 'points' => 100],
        'agency'     => ['label' => 'Agency rep visit', 'points' => 100],
        'gota'       => ['label' => 'GOTA bonus', 'points' => 100],
        'youth'      => ['label' => 'Youth participation', 'points' => 100, 'note' => '20 each, max 100'],
        'safety'     => ['label' => 'Safety officer', 'points' => 100],
    ];
}
/** Number of transmitters from a Field Day class like "3A" (for per-tx bonuses). */
function fd_tx_from_class(string $class): int {
    if (preg_match('/^(\d+)/', strtoupper(trim($class)), $m)) return max(1, min(20, (int)$m[1]));
    return 1;
}

/**
 * Winter Field Day objective multipliers (WFDA 2026 rules, v3).
 * Score is QSO points x (OM#), where OM# = 1 (automatic for participating)
 * plus the multiplier of every completed objective. There is NO power
 * multiplier in WFD - operating QRP is itself an objective (x4).
 * 'auto' objectives are proven from the log; the rest are claimed by the admin.
 */
function fd_wfd_objectives(): array {
    return [
        'alt_power'    => ['label' => '100% alternative power',               'om' => 1, 'auto' => false],
        'away_home'    => ['label' => 'Operate away from home (>1/2 mile)',   'om' => 3, 'auto' => false],
        'multi_ant'    => ['label' => 'Multiple antennas deployed',           'om' => 1, 'auto' => false],
        'sat_fm'       => ['label' => 'FM satellite contact',                 'om' => 2, 'auto' => false],
        'sat_cw_ssb'   => ['label' => 'SSB or CW satellite contact',          'om' => 3, 'auto' => false],
        'winlink'      => ['label' => 'Winlink email sent & received',        'om' => 1, 'auto' => false],
        'bulletin'     => ['label' => 'Copied the WFD Special Bulletin',      'om' => 1, 'auto' => false],
        'six_bands'    => ['label' => '3 QSOs on 6+ bands',                   'om' => 6, 'auto' => true],
        'twelve_bands' => ['label' => '3 QSOs on 12+ bands',                  'om' => 6, 'auto' => true],
        'multi_mode'   => ['label' => 'Multiple modes used',                  'om' => 2, 'auto' => true],
        'qrp'          => ['label' => 'QRP all event (<=10W PH / <=5W CW-DI)','om' => 4, 'auto' => false],
        'six_hours'    => ['label' => '6 continuous hours operating',         'om' => 2, 'auto' => false],
    ];
}

function fd_scoreboard(string $id): array {
    $event = fd_load_event($id) ?: [];
    // Short-TTL cache so the public board (polled every 15s by every viewer)
    // doesn't rescan every contact file each time. Invalidated on event change
    // via fd_save_event(); otherwise time-based. Frozen events change rarely.
    $cachePath = fd_event_dir($id) . '/_score.json';
    $ttl = (($event['state'] ?? '') === 'open') ? 6 : 86400;
    if (is_file($cachePath) && (time() - (int)@filemtime($cachePath)) < $ttl) {
        $cached = read_json($cachePath);
        if ($cached) return $cached;
    }
    $contacts = fd_contacts($id);
    // sort by qso_at then submitted_at so the earliest of a dupe set is the counter
    uasort($contacts, function ($a, $b) {
        return [$a['qso_at'] ?? '', $a['submitted_at'] ?? ''] <=> [$b['qso_at'] ?? '', $b['submitted_at'] ?? ''];
    });
    $seen = []; $byBand = []; $byMode = []; $sections = []; $ops = []; $byHour = [];
    $valid = 0; $dupes = 0; $personal = 0;
    foreach ($contacts as $c) {
        $key = strtoupper((string)($c['station_call'] ?? '')) . '|' . strtoupper((string)($c['worked_call'] ?? '')) . '|' . ($c['band'] ?? '') . '|' . ($c['mode'] ?? '');
        if (isset($seen[$key])) { $dupes++; continue; }
        $seen[$key] = true;
        $valid++;
        $b = (string)($c['band'] ?? '?'); $m = (string)($c['mode'] ?? '?');
        $byBand[$b] = ($byBand[$b] ?? 0) + 1;
        $byMode[$m] = ($byMode[$m] ?? 0) + 1;
        $sec = strtoupper((string)($c['rx_section'] ?? '')); if ($sec !== '') $sections[$sec] = true;
        $op = strtoupper((string)($c['op_id'] ?? '')); if ($op !== '') $ops[$op] = ($ops[$op] ?? 0) + 1;
        $hr = substr((string)($c['qso_at'] ?? ''), 0, 13); if ($hr !== '') $byHour[$hr] = ($byHour[$hr] ?? 0) + 1;
        if (!empty($c['personal_credit'])) $personal++;
    }
    $type = (string)($event['type'] ?? 'arrl_fd');
    $qsoPoints = ($byMode['CW'] ?? 0) * 2 + ($byMode['DI'] ?? 0) * 2 + ($byMode['PH'] ?? 0) * 1;
    ksort($byHour);
    $plan = is_array($event['bonus_plan'] ?? null) ? $event['bonus_plan'] : [];

    $base = [
        'total' => count($contacts), 'valid' => $valid, 'dupes' => $dupes, 'personal' => $personal,
        'qso_points' => $qsoPoints,
        'by_band' => $byBand, 'by_mode' => $byMode, 'by_hour' => $byHour,
        'sections' => array_keys($sections), 'section_count' => count($sections),
        'operators' => $ops, 'visitors' => fd_visitor_count($id),
        'event' => [
            'name' => (string)($event['name'] ?? ''), 'club_call' => (string)($event['club_call'] ?? ''),
            'class' => (string)($event['class'] ?? ''), 'section' => (string)($event['section'] ?? ''),
            'start' => (string)($event['start'] ?? ''), 'end' => (string)($event['end'] ?? ''),
            'state' => (string)($event['state'] ?? ''), 'is_pota' => !empty($event['is_pota']),
            'type' => $type,
        ],
        'computed_at' => date('c'),
    ];

    if ($type === 'wfd') {
        // Winter Field Day (WFDA v3): score = total QSO points x OM#, where
        // OM# = 1 (automatic) + the multiplier of every completed objective.
        // No power multiplier. Satellite QSOs score no QSO points (they are an
        // objective instead), so they must be logged under the sat objective.
        $bands3 = 0; foreach ($byBand as $n) { if ($n >= 3) $bands3++; }
        $auto = [
            'six_bands'    => $bands3 >= 6,
            'twelve_bands' => $bands3 >= 12,
            'multi_mode'   => count($byMode) >= 2,
        ];
        $om = 1; $objs = [];
        foreach (fd_wfd_objectives() as $k => $d) {
            $met = in_array($k, $plan, true) || !empty($auto[$k]);
            if ($met) $om += (int)$d['om'];
            $objs[] = ['key' => $k, 'label' => $d['label'], 'om' => (int)$d['om'],
                       'claimed' => $met, 'auto' => !empty($d['auto'])];
        }
        $metCount = 0; foreach ($objs as $o) { if ($o['claimed']) $metCount++; }
        $result = $base + [
            'scoring_type' => 'wfd',
            'om' => $om, 'objectives' => $objs,
            'obj_met' => $metCount, 'obj_total' => count($objs), 'bands_3plus' => $bands3,
            'total_score' => $qsoPoints * $om,
            // compatibility fields for shared consumers (end email, old board):
            'power_mult' => 1, 'qso_score' => $qsoPoints, 'bonuses' => [], 'bonus_total' => 0,
        ];
    } else {
        // ARRL Field Day (and other): QSO points x power multiplier, plus fixed bonus points.
        $mult = (int)($event['power_mult'] ?? 1); if ($mult < 1) $mult = 1;
        $qsoScore = $qsoPoints * $mult;
        $cat = fd_bonus_catalog();
        $tx  = fd_tx_from_class((string)($event['class'] ?? ''));
        $bonuses = []; $bonusTotal = 0;
        foreach ($cat as $k => $def) {
            $claimed = in_array($k, $plan, true);
            $pts = (int)$def['points'];
            if ($claimed && !empty($def['per_tx'])) $pts = $pts * $tx;
            if ($claimed) $bonusTotal += $pts;
            $bonuses[] = ['key' => $k, 'label' => $def['label'], 'points' => $pts, 'claimed' => $claimed, 'note' => $def['note'] ?? ''];
        }
        $result = $base + [
            'scoring_type' => 'arrl_fd',
            'power_mult' => $mult, 'qso_score' => $qsoScore,
            'bonuses' => $bonuses, 'bonus_total' => $bonusTotal,
            'total_score' => $qsoScore + $bonusTotal,
        ];
    }
    if ($event) { try { write_json($cachePath, $result); } catch (Throwable $t) { /* cache is best-effort */ } }
    return $result;
}

/* ------------------------------------------- Cabrillo / submission ----- */

function fd_cab_mode(string $g): string { return $g === 'CW' ? 'CW' : ($g === 'DI' ? 'DG' : 'PH'); }
/** Cabrillo frequency in kHz from a MHz freq, or a band default. */
function fd_cab_freq(string $freq, string $band): string {
    if ($band === '') $band = fd_band_for_freq($freq);
    // Cabrillo uses band designators for VHF/UHF, not kHz.
    $vhf = ['6m'=>'50','2m'=>'144','1.25m'=>'222','70cm'=>'432','33cm'=>'902','23cm'=>'1.2G'];
    if (isset($vhf[$band])) return $vhf[$band];
    $m = (float)$freq;
    if ($m > 0) { if ($m > 1000) $m = $m / 1000; return (string)(int)round($m * 1000); }
    $map = ['160m'=>'1800','80m'=>'3500','60m'=>'5330','40m'=>'7000','30m'=>'10100','20m'=>'14000','17m'=>'18068','15m'=>'21000','12m'=>'24890','10m'=>'28000'];
    return $map[$band] ?? '0';
}

/** ARRL Field Day Cabrillo (v3) from the club log. */
function fd_cabrillo(string $id): string {
    $e  = fd_load_event($id) ?: [];
    $sb = fd_scoreboard($id);
    $club  = strtoupper((string)($e['club_call'] ?? ''));
    $myCls = strtoupper((string)($e['class'] ?? ''));
    $mySec = strtoupper((string)($e['section'] ?? ''));
    $ops   = implode(' ', array_keys($sb['operators'] ?? []));
    $wfd   = (($e['type'] ?? '') === 'wfd');
    $tx    = fd_tx_from_class($myCls);
    $txCat = $tx <= 1 ? 'ONE' : ($tx === 2 ? 'TWO' : 'UNLIMITED');
    $L = [];
    $L[] = 'START-OF-LOG: 3.0';
    $L[] = 'CREATED-BY: TALON Field Day Logger (TARA)';
    $L[] = 'CONTEST: ' . ($wfd ? 'WFD' : 'ARRL-FD');
    $L[] = 'CALLSIGN: ' . $club;
    $L[] = 'CLUB: ' . $club;
    $L[] = 'LOCATION: ' . $mySec;
    $L[] = 'ARRL-SECTION: ' . $mySec;
    $L[] = 'CATEGORY-OPERATOR: MULTI-OP';
    $L[] = 'CATEGORY-STATION: FIXED';
    $L[] = 'CATEGORY-TRANSMITTER: ' . $txCat;
    $L[] = 'CATEGORY-POWER: LOW';
    $L[] = 'CLAIMED-SCORE: ' . (int)($sb['total_score'] ?? 0);
    if ($ops !== '') $L[] = 'OPERATORS: ' . $ops;
    $L[] = 'X-EXCHANGE: ' . trim($myCls . ' ' . $mySec);
    $L[] = 'NAME: ' . (string)($e['name'] ?? '');
    $contacts = fd_contacts($id);
    usort($contacts, fn($a, $b) => strcmp((string)($a['qso_at'] ?? ''), (string)($b['qso_at'] ?? '')));
    foreach ($contacts as $c) {
        $ts = strtotime((string)($c['qso_at'] ?? '')) ?: time();
        $L[] = sprintf('QSO: %5s %2s %s %s %s %s %s %s %s %s',
            fd_cab_freq((string)($c['freq'] ?? ''), (string)($c['band'] ?? '')),
            fd_cab_mode((string)($c['mode'] ?? '')),
            gmdate('Y-m-d', $ts), gmdate('Hi', $ts),
            $club, $myCls, $mySec,
            strtoupper((string)($c['worked_call'] ?? '')), strtoupper((string)($c['rx_class'] ?? '')), strtoupper((string)($c['rx_section'] ?? '')));
    }
    $L[] = 'END-OF-LOG:';
    return implode("\r\n", $L) . "\r\n";
}

/** Full club-log ADIF (station = club call). */
function fd_club_adif(string $id): string {
    $e = fd_load_event($id) ?: [];
    $contacts = fd_contacts($id);
    usort($contacts, fn($a, $b) => strcmp((string)($a['qso_at'] ?? ''), (string)($b['qso_at'] ?? '')));
    return fd_adif($contacts, [
        'station_callsign' => (string)($e['club_call'] ?? ''),
        'contest_id' => (($e['type'] ?? '') === 'arrl_fd' ? 'ARRL-FD' : (($e['type'] ?? '') === 'wfd' ? 'WFD' : '')),
        'my_class' => (string)($e['class'] ?? ''), 'my_section' => (string)($e['section'] ?? ''),
        'digital_default' => (($e['type'] ?? '') === 'wfd' ? 'RTTY' : ''),
    ]);
}

/* ------------------------------------------- end-of-event email -------- */

/** Email the creating admin once the log closes, to confirm & submit. */
function fd_send_end_email(array $e, string $why = ''): bool {
    $fresh = fd_load_event((string)($e['id'] ?? ''));   // reload to narrow the double-send window
    if ($fresh) $e = $fresh;
    if (!empty($e['end_email_sent'])) return false;
    $admin = (string)($e['created_by'] ?? '');
    $u = ($admin !== '' && function_exists('get_user')) ? get_user($admin) : null;
    $to = is_array($u) ? trim((string)($u['email'] ?? '')) : '';
    if ($to === '' || !function_exists('el_mail') || !function_exists('nl_mail_cfg')) return false;
    $sb = fd_scoreboard((string)$e['id']);
    $board  = 'https://ac6ee.org/net-control/fieldday-board.php?event=' . rawurlencode((string)$e['id']);
    $admurl = 'https://ac6ee.org/net-control/fieldday-admin.php';
    $nm = (string)($e['name'] ?? 'Field Day');
    $closed = ($why === 'force') ? ' (closed early by an admin)' : ' (the 48-hour window ended)';
    $subj = 'Field Day log closed: ' . $nm . ' - confirm & submit';
    $isWfd = (($sb['scoring_type'] ?? '') === 'wfd');
    $line2 = $isWfd
        ? "QSOs: {$sb['valid']} (dupes {$sb['dupes']})   QSO points: {$sb['qso_points']} x OM# {$sb['om']}   Objectives: {$sb['obj_met']}/{$sb['obj_total']}"
        : "QSOs: {$sb['valid']} (dupes {$sb['dupes']})   Sections: {$sb['section_count']}   Bonus: {$sb['bonus_total']}";
    $html2 = $isWfd
        ? 'QSOs: ' . (int)$sb['valid'] . ' (dupes ' . (int)$sb['dupes'] . ') &middot; QSO points: ' . (int)$sb['qso_points'] . ' &times; OM# ' . (int)$sb['om'] . ' &middot; Objectives: ' . (int)$sb['obj_met'] . '/' . (int)$sb['obj_total']
        : 'QSOs: ' . (int)$sb['valid'] . ' (dupes ' . (int)$sb['dupes'] . ') &middot; Sections: ' . (int)$sb['section_count'] . ' &middot; Bonus: ' . (int)$sb['bonus_total'];
    $text = "The club log for \"$nm\" is now closed$closed.\r\n\r\n"
          . "Claimed score: {$sb['total_score']}\r\n"
          . $line2 . "\r\n\r\n"
          . "Review the scoreboard: $board\r\n"
          . "Download Cabrillo / ADIF and mark submitted: $admurl\r\n";
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $html = '<p>The club log for <b>' . $h($nm) . '</b> is now closed' . $h($closed) . '.</p>'
          . '<p style="font-size:18px"><b>Claimed score: ' . (int)$sb['total_score'] . '</b><br>'
          . $html2 . '</p>'
          . '<p><a href="' . $h($board) . '">Review the scoreboard</a><br>'
          . '<a href="' . $h($admurl) . '">Download Cabrillo / ADIF and mark it submitted</a></p>';
    try { el_mail($to, $subj, $text, $html, nl_mail_cfg()); } catch (Throwable $t) { return false; }
    $e['end_email_sent'] = date('c');
    fd_save_event($e);
    return true;
}

/* ------------------------------------------- value-adds ---------------- */

/* Visitor guestbook (ARRL visitor bonus + club recruitment funnel). */
function fd_visitors_dir(string $id): string { return fd_event_dir($id) . '/visitors'; }
function fd_visitor_add(string $id, array $d): array {
    $ev = fd_load_event($id);
    if (!$ev) return ['ok' => false, 'error' => 'No such event.'];
    if (($ev['state'] ?? '') !== 'open') return ['ok' => false, 'error' => 'Sign-in is closed for this event.'];
    $name = trim((string)($d['name'] ?? ''));
    if ($name === '') return ['ok' => false, 'error' => 'Please enter your name.'];
    if (mb_strlen($name) > 120) $name = mb_substr($name, 0, 120);
    // flood protection: hard per-event cap + a simple per-IP rate limit. This is
    // the only unauthenticated file-writing path, so it must be bounded.
    if (fd_visitor_count($id) >= 3000) return ['ok' => false, 'error' => 'Visitor sign-in is full for this event.'];
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip !== '') {
        $rdir = fd_visitors_dir($id) . '/_rate';   // subdir, never counted/listed as a visitor
        ensure_dir($rdir);
        $rf = $rdir . '/' . sha1($ip) . '.json';
        $last = is_file($rf) ? (int)(read_json($rf)['t'] ?? 0) : 0;
        if (time() - $last < 15) return ['ok' => false, 'error' => 'Please wait a few seconds and try again.'];
        write_json($rf, ['t' => time()]);
    }
    $uuid = bin2hex(random_bytes(6));
    $rec = [
        'id' => $uuid, 'event_id' => $id, 'name' => $name,
        'callsign'   => strtoupper(substr(trim((string)($d['callsign'] ?? '')), 0, 12)),
        'city'       => substr(trim((string)($d['city'] ?? '')), 0, 80),
        'interested' => !empty($d['interested']),
        'email'      => substr(trim((string)($d['email'] ?? '')), 0, 160),
        'at'         => date('c'),
    ];
    write_json(fd_visitors_dir($id) . '/' . $uuid . '.json', $rec);
    @unlink(fd_event_dir($id) . '/_score.json');   // refresh the board's visitor count
    return ['ok' => true];
}
function fd_visitors(string $id): array {
    $dir = fd_visitors_dir($id); $out = [];
    if (!is_dir($dir)) return $out;
    foreach (scandir($dir) ?: [] as $f) {
        if (substr($f, -5) !== '.json') continue;
        $v = read_json($dir . '/' . $f); if ($v) $out[] = $v;
    }
    usort($out, fn($a, $b) => strcmp((string)($b['at'] ?? ''), (string)($a['at'] ?? '')));
    return $out;
}
function fd_visitor_count(string $id): int {
    $dir = fd_visitors_dir($id);
    if (!is_dir($dir)) return 0;
    return count(array_filter(scandir($dir) ?: [], fn($f) => substr($f, -5) === '.json'));
}

/** A ready-to-paste recap for the newsletter / website / social. */
function fd_recap(string $id): array {
    $e = fd_load_event($id) ?: [];
    $sb = fd_scoreboard($id);
    $nm = (string)($e['name'] ?? 'Field Day');
    $byBand = $sb['by_band'] ?? [];
    arsort($byBand);
    $topBand = $byBand ? array_key_first($byBand) : '';
    $ops = count($sb['operators'] ?? []);
    $vis = fd_visitor_count($id);
    $pl = fn($n) => (int)$n === 1 ? '' : 's';
    $text = sprintf('%s: %s made %d QSO%s across %d ARRL/RAC section%s with %d operator%s%s, for a claimed score of %d.%s',
        $nm, (string)($e['club_call'] ?? 'the club'),
        (int)$sb['valid'], $pl($sb['valid']),
        (int)$sb['section_count'], $pl($sb['section_count']),
        $ops, $pl($ops), $topBand ? " (busiest band $topBand)" : '',
        (int)$sb['total_score'], $vis ? " $vis visitor" . $pl($vis) . " stopped by." : '');
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $html = '<h3>' . $h($nm) . '</h3><p>' . $h($text) . '</p>';
    return ['title' => $nm, 'text' => $text, 'html' => $html, 'score' => $sb, 'visitors' => $vis];
}

/** An operator's cumulative Field Day history across all club events. */
function fd_my_history(string $opId): array {
    // Built from the TTL-cached scoreboards (operators map), not a raw rescan
    // of every contact file of every event.
    $op = strtoupper($opId); $events = 0; $qsos = 0;
    foreach (fd_list_events() as $e) {
        $sb = fd_scoreboard((string)$e['id']);
        $ops = $sb['operators'] ?? [];
        if (isset($ops[$op])) { $events++; $qsos += (int)$ops[$op]; }
    }
    return ['events' => $events, 'qsos' => $qsos];
}

/** Cron: auto-freeze events past end+grace and email the creating admin. */
function fd_tick(): void {
    foreach (fd_list_events() as $e) {
        try {
            if (($e['state'] ?? '') !== 'open') continue;
            $end = strtotime((string)($e['end'] ?? ''));
            if ($end === false) continue;
            $cut = $end + max(0, (int)($e['grace_hours'] ?? 48)) * 3600;
            if (time() > $cut) {
                $frozen = fd_freeze((string)$e['id']);
                if ($frozen) fd_send_end_email($frozen, 'auto');
            }
        } catch (Throwable $t) { /* one bad event must not block the rest of the cron */ }
    }
}
