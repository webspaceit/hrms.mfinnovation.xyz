<?php
// ============================================================
// Fcm - Firebase Cloud Messaging HTTP v1 sender (pure PHP + curl).
//
// Used for the Android app's push notifications (mobile/). The
// service-account JSON is stored in the `settings` table as the
// `fcm_service_account` value (or FCM_SERVICE_ACCOUNT_FILE points
// at a JSON file outside the web root). Tokens are sent with the
// per-message `token` field - no topic subscriptions needed.
//
// Everything is optional: when no service account is configured the
// app keeps using browser Web Push (classes/WebPush.php) as before.
// ============================================================

class Fcm {

    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** Cached OAuth access token for the current request. */
    private static $accessToken = null;
    private static $accessTokenExpiry = 0;

    /* ------------------------------------------------------------
     * Configuration
     * ------------------------------------------------------------ */

    /** Decoded service-account array, or null when not configured. */
    public static function serviceAccount(): ?array {
        $raw = trim((string)getSetting('fcm_service_account', ''));
        if ($raw === '' && defined('FCM_SERVICE_ACCOUNT_FILE') && FCM_SERVICE_ACCOUNT_FILE && is_file(FCM_SERVICE_ACCOUNT_FILE)) {
            $raw = (string)file_get_contents(FCM_SERVICE_ACCOUNT_FILE);
        }
        if ($raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }
        foreach (['project_id', 'client_email', 'private_key'] as $key) {
            if (empty($data[$key])) {
                return null;
            }
        }
        // Service-account JSON files store the PEM with literal "\n" escapes.
        $data['private_key'] = str_replace(['\\r\\n', '\\n'], ["\r\n", "\n"], (string)$data['private_key']);
        return $data;
    }

    public static function isConfigured(): bool {
        return self::serviceAccount() !== null;
    }

    /** Persist a service-account JSON after basic validation. */
    public static function saveServiceAccount(string $json): array {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [false, 'Service account JSON is not valid JSON'];
        }
        foreach (['project_id', 'client_email', 'private_key'] as $key) {
            if (empty($data[$key])) {
                return [false, 'Service account JSON is missing "' . $key . '"'];
            }
        }
        $data['private_key'] = str_replace(['\\r\\n', '\\n'], ["\r\n", "\n"], (string)$data['private_key']);
        if (strpos($data['private_key'], 'BEGIN PRIVATE KEY') === false) {
            return [false, 'The private_key field is not a PEM private key'];
        }
        setSetting('fcm_service_account', json_encode($data, JSON_UNESCAPED_SLASHES));
        self::$accessToken = null;
        self::$accessTokenExpiry = 0;
        return [true, ''];
    }

    /* ------------------------------------------------------------
     * OAuth2 access token (JWT bearer grant)
     * ------------------------------------------------------------ */

    public static function accessToken(): ?string {
        if (self::$accessToken !== null && time() < self::$accessTokenExpiry - 60) {
            return self::$accessToken;
        }
        $sa = self::serviceAccount();
        if (!$sa) {
            return null;
        }

        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss'   => $sa['client_email'],
            'scope' => self::SCOPE,
            'aud'   => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ];
        $segments = [
            WebPush::b64uEncode(json_encode($header, JSON_UNESCAPED_SLASHES)),
            WebPush::b64uEncode(json_encode($claims, JSON_UNESCAPED_SLASHES)),
        ];
        $signingInput = implode('.', $segments);

        $key = openssl_pkey_get_private((string)$sa['private_key']);
        if (!$key) {
            return null;
        }
        if (!openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $jwt = $signingInput . '.' . WebPush::b64uEncode($signature);

        $response = self::httpPost(
            $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]),
            ['Content-Type: application/x-www-form-urlencoded'],
            null
        );
        $body = json_decode((string)$response['body'], true);
        if (!is_array($body) || empty($body['access_token'])) {
            error_log('FCM token error: ' . substr((string)$response['body'], 0, 300));
            return null;
        }

        self::$accessToken = (string)$body['access_token'];
        self::$accessTokenExpiry = $now + (int)($body['expires_in'] ?? 3600);
        return self::$accessToken;
    }

    /* ------------------------------------------------------------
     * Sending
     * ------------------------------------------------------------ */

    /**
     * Send one notification to one FCM token.
     *
     * @param array $notification ['title' => ..., 'body' => ...]
     * @param array $data         extra key/value strings (url, tag, ...)
     * @return array{success:bool,error:?string,gone:bool}
     */
    public function send(array $token, array $notification, array $data = [], int $ttl = 86400): array {
        $sa = self::serviceAccount();
        if (!$sa) {
            return ['success' => false, 'error' => 'FCM not configured', 'gone' => false];
        }
        $access = self::accessToken();
        if (!$access) {
            return ['success' => false, 'error' => 'FCM auth failed', 'gone' => false];
        }

        $stringData = [];
        foreach ($data as $k => $v) {
            $stringData[(string)$k] = (string)$v;
        }

        $message = [
            'token' => (string)($token['token'] ?? ''),
            'notification' => [
                'title' => (string)($notification['title'] ?? ''),
                'body'  => (string)($notification['body'] ?? ''),
            ],
            'android' => [
                'priority' => 'HIGH',
                'ttl'      => '86400s',
                'notification' => [
                    'channel_id' => 'rent_reminders',
                    'sound'      => 'default',
                    'default_vibrate_timings' => true,
                ],
            ],
            'data' => $stringData,
        ];

        $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode((string)$sa['project_id']) . '/messages:send';
        $response = self::httpPost(
            $url,
            json_encode(['message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            [
                'Authorization: Bearer ' . $access,
                'Content-Type: application/json',
            ],
            null
        );

        $status = (int)$response['status'];
        $body = json_decode((string)$response['body'], true);
        if ($status >= 200 && $status < 300) {
            return ['success' => true, 'error' => null, 'gone' => false];
        }

        $errorStatus = $body['error']['status'] ?? '';
        $errorMessage = $body['error']['message'] ?? ('HTTP ' . $status);
        // UNREGISTERED / INVALID_ARGUMENT (bad token) mean the token is dead.
        $gone = in_array($errorStatus, ['UNREGISTERED', 'INVALID_ARGUMENT'], true);
        return ['success' => false, 'error' => $errorStatus ?: $errorMessage, 'gone' => $gone];
    }

    /**
     * Send to every registered device of a tenant.
     *
     * @return array{sent:int,failed:int,removed:int,total:int,error:?string}
     */
    public function sendToTenant($tenantId, array $notification, array $data = []): array {
        $devices = (new PushDevice())->forTenant($tenantId);
        $out = ['sent' => 0, 'failed' => 0, 'removed' => 0, 'total' => count($devices), 'error' => null];
        $model = new PushDevice();

        foreach ($devices as $device) {
            $r = $this->send($device, $notification, $data);
            if ($r['success']) {
                $out['sent']++;
                $model->markResult((int)$device['id'], 'sent');
                continue;
            }
            $out['failed']++;
            $out['error'] = $r['error'];
            if ($r['gone']) {
                $out['removed']++;
                $model->removeByToken((string)$device['token']);
            } else {
                $model->markResult((int)$device['id'], (string)$r['error']);
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------
     * HTTP
     * ------------------------------------------------------------ */

    private static function httpPost(string $url, string $body, array $headers, ?array $proxy): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        // Same CA fallback as translateText(): stock WAMP has an empty
        // curl.cainfo, so HTTPS calls fail without the bundled bundle.
        $caBundle = __DIR__ . '/../config/cacert.pem';
        $hasBundle = is_file($caBundle);
        if ($hasBundle && !ini_get('curl.cainfo')) {
            $opts[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $err = curl_error($ch);

        if ($response === false && $hasBundle && in_array($errno, [60, 77], true)) {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
            $response = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
        }
        curl_close($ch);
        if ($response === false) {
            return ['status' => 0, 'body' => $err ?: 'request failed'];
        }
        return ['status' => $status, 'body' => (string)$response];
    }
}
