<?php
/** Public read-only Field Day scoreboard JSON. /fieldday-score.php?event=<id>
 *  No auth: returns aggregate score only (no individual contact records). */
declare(strict_types=1);
define('WKC_API_INCLUDE_ONLY', true);
require __DIR__ . '/api.php';
require __DIR__ . '/lib/elections.php';
require __DIR__ . '/lib/fieldday.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

try {
    $id = (string)($_GET['event'] ?? '');
    $e  = $id !== '' ? fd_load_event($id) : null;
    if (!$e) {
        foreach (fd_list_events() as $ev) {
            if (in_array($ev['state'] ?? '', ['open', 'frozen', 'submitted'], true)) { $e = $ev; break; }
        }
    }
    if (!$e || !in_array($e['state'] ?? '', ['open', 'frozen', 'submitted'], true)) {
        echo json_encode(['ok' => false, 'error' => 'No public event right now.']);
        exit;
    }
    echo json_encode(['ok' => true, 'event_id' => (string)$e['id'], 'score' => fd_scoreboard((string)$e['id'])]);
} catch (Throwable $t) {
    echo json_encode(['ok' => false, 'error' => 'Scoreboard temporarily unavailable.']);
}
