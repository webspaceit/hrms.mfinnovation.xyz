<?php
// ============================================================
// Tenant session restore from the app's remembered token.
//
// POST { remember_token }  -> 200 { success, redirect }
//
// Used by assets/js/native_push.js when the Android app opens and the
// WebView has no valid PHP session cookie (cookie jar was cleared by an
// update / data clear). The token lives only in the app's localStorage
// and the database stores only its SHA-256 hash. The raw token itself is
// the credential, so no CSRF token is required — a request that does not
// carry a valid token is simply refused.
// ============================================================

require_once __DIR__ . '/../classes/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'POST required'], 405);
}

$token = (string)($_POST['remember_token'] ?? '');
if (!TenantRemember::isWellFormed($token)) {
    jsonResponse(['success' => false, 'message' => 'Invalid token'], 400);
}

$tenant = TenantRemember::verify($token);
if (!$tenant) {
    jsonResponse(['success' => false, 'message' => 'Token expired'], 401);
}

Session::start();
session_regenerate_id(true);
Session::set('tenant_id', (int)$tenant['id']);
Session::set('tenant_name', $tenant['name']);
Session::set('tenant_logged_in', true);
Session::set('tenant_remember_token', $token);

// Refresh the cookie too; harmless if the WebView accepts it.
TenantRemember::setCookie($token, time() + TenantRemember::lifetime());

jsonResponse([
    'success'  => true,
    'redirect' => url('tenant-dashboard'),
]);
