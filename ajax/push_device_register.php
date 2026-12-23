<?php
// ============================================================
// Register the Android app's Firebase device token for the
// signed-in tenant.
//
// POST { token, platform?, device? } + csrf_token.
// One tenant may register several phones; the same token is
// rebound to whoever is signed in now.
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
$platform = trim((string)($_POST['platform'] ?? 'android'));
$device = trim((string)($_POST['device'] ?? ''));

// FCM registration tokens are long opaque strings (typically 150-200 chars).
if ($token === '' || strlen($token) < 20 || strlen($token) > 512 || !preg_match('/^[A-Za-z0-9_\-:.]+$/', $token)) {
    jsonResponse(['success' => false, 'message' => 'Invalid device token'], 422);
}
if (!in_array($platform, ['android', 'ios'], true)) {
    $platform = 'android';
}

$tenantId = (int)Auth::tenantId();
$model = new PushDevice();
$model->register($tenantId, $token, $platform, $device);

jsonResponse([
    'success' => true,
    'message' => t('reminder_subscribed'),
    'devices' => $model->countForTenant($tenantId),
]);
