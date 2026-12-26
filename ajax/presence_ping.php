<?php
// ============================================================
// Presence heartbeat.
//
// POST { status: online|away, page?, client? } + csrf_token.
// Called by assets/js/presence.js every ~45s while a signed-in
// page is visible, and with status=away when the tab is hidden.
//
// The response also carries the refreshed "Active Users" list
// (HTML fragment) for admins so the dashboard widget updates
// without a page reload. Other roles get only success/status.
// ============================================================

require_once __DIR__ . '/../classes/init.php';

if (!Auth::check() && !Auth::checkTenant()) {
    jsonResponse(['success' => false, 'message' => 'Not signed in'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'POST required'], 405);
}

csrf_require();

$status = (($_POST['status'] ?? 'online') === 'away') ? 'away' : 'online';
$page = isset($_POST['page']) ? (string)$_POST['page'] : null;
$client = isset($_POST['client']) ? (string)$_POST['client'] : null;
$client = in_array($client, ['app', 'web'], true) ? $client : null;

Presence::touch($page, $status, true, false, $client);

$payload = [
    'success' => true,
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
