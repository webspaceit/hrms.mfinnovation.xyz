<?php
// ============================================================
// Remove the Android app's Firebase device token for the
// signed-in tenant (sign-out / notifications turned off).
//
// POST { token } + csrf_token. Scoped to the tenant.
// ============================================================

require_once __DIR__ . '/../classes/init.php';

if (!Auth::checkTenant()) {
    jsonResponse(['success' => false, 'message' => 'Not signed in'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'POST required'], 405);
}

csrf_require();

$token = trim((string)($_POST['token'] ?? ''));
if ($token === '') {
    jsonResponse(['success' => false, 'message' => 'Missing token'], 422);
}

$tenantId = (int)Auth::tenantId();
$model = new PushDevice();
$model->removeByToken($token, $tenantId);

jsonResponse([
    'success' => true,
    'message' => t('reminder_unsubscribed'),
    'devices' => $model->countForTenant($tenantId),
]);
