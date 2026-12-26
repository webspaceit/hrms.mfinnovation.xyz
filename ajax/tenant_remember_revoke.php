<?php
// ============================================================
// Revoke a remembered tenant login token.
//
// POST { remember_token } (or header X-RMS-Remember, or the cookie).
// Called by the Android app right after the tenant taps Logout, so the
// token kept in localStorage is killed on the server even if the WebView
// had already lost the session/cookie. Returns success=true either way
// (an unknown token is simply already gone).
// ============================================================

require_once __DIR__ . '/../classes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'POST required'], 405);
}

$token = (string)($_POST['remember_token'] ?? ($_SERVER['HTTP_X_RMS_REMEMBER'] ?? ''));
if ($token === '') {
    $token = TenantRemember::fromCookie();
}

$tenantId = (int)Session::get('tenant_id', 0);
if (TenantRemember::isWellFormed($token)) {
    $row = TenantRemember::verify($token);
    if ($row) $tenantId = (int)$row['id'];
    TenantRemember::revoke($token);
} elseif ($tenantId > 0) {
    // No token sent, but the session belongs to a tenant: drop them all.
    TenantRemember::revokeAllForTenant($tenantId);
}
TenantRemember::clearCookie();

jsonResponse(['success' => true]);
