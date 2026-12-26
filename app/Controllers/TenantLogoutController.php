<?php
// ============================================================
// Tenant Portal - Logout
// Leaves an open admin session untouched (portal keys only).
//
// Accepts GET (normal link click) and POST (the app sends the
// "remember me" token so it can be revoked even if the cookie
// was already lost). After revoking, the token is removed from
// the client stores too: the cookie is cleared server-side and
// the redirect carries ?remember=cleared so the app's script
// drops its localStorage copy and calls tenant_remember_revoke.
// ============================================================

namespace App\Controllers;

use App\Core\Controller;

class TenantLogoutController extends Controller {

    public function index(): void {
        // If the app posted the remember token, make sure it is found even
        // when neither the session nor the cookie carries it any more.
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['remember_token'])) {
            $_SERVER['HTTP_X_RMS_REMEMBER'] = (string)$_POST['remember_token'];
        }
        // Restoring from a token must NOT happen on the logout route (init.php
        // skips it) — the logout must always win.
        \Auth::logoutTenant();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            jsonResponse(['success' => true, 'message' => 'Logged out']);
        }

        // GET: back to the public landing page with the "cleared" marker.
        header('Location: ' . url('home') . '?remember=cleared');
        exit;
    }
}
