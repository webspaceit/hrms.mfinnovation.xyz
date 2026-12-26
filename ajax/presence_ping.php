<?php
// ============================================================
// Presence heartbeat.
//
// POST { action: ping|list, status: online|away, page?, client? } + csrf_token.
//
//   action=ping (default) - heartbeat: records the signed-in user's
//       presence. Called every ~45s while a page is visible and with
//       status=away when the tab goes to the background.
//   action=list - read-only refresh of the "Active Users" widget.
//       Called every few seconds by the admin dashboard so the list
//       is live without writing to the presence table each time.
//
// Both actions return the refreshed list (HTML fragment) + counts for
// admins. Other roles get only success/status.
// ============================================================

require_once __DIR__ . '/../classes/init.php';

if (!Auth::check() && !Auth::checkTenant()) {
    jsonResponse(['success' => false, 'message' => 'Not signed in'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'POST required'], 405);
}

csrf_require();

$action = (($_POST['action'] ?? 'ping') === 'list') ? 'list' : 'ping';
$status = (($_POST['status'] ?? 'online') === 'away') ? 'away' : 'online';

if ($action === 'ping') {
    $page = isset($_POST['page']) ? (string)$_POST['page'] : null;
    $client = isset($_POST['client']) ? (string)$_POST['client'] : null;
    $client = in_array($client, ['app', 'web'], true) ? $client : null;

    // "away" must be written at once (the tab may be closing); normal
    // heartbeats are throttled inside Presence::touch().
    Presence::touch($page, $status, $status === 'away', false, $client);
}

$payload = [
    'success' => true,
    'action'  => $action,
    'status'  => $status,
];

// Admin dashboard widget refresh.
if (Auth::check() && Auth::role() === 'admin') {
    $snap = Presence::snapshot();
    $payload['online'] = (int)$snap['online'];
    $payload['away'] = (int)$snap['away'];
    $payload['online_text'] = bnNumeral($snap['online']);
    $payload['away_text'] = bnNumeral($snap['away']);
    $payload['html'] = Presence::renderList($snap['rows']);
}

jsonResponse($payload);
