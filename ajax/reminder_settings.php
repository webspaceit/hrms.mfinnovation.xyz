<?php
// ============================================================
// Reminder settings (admin only).
//
//   GET                        -> current settings + key state
//   POST save                   -> reminder_enabled, days, repeat, max,
//                                  channels, cron token
//   POST action=generate_keys  -> create the VAPID key pair (once)
//   POST action=test_push      -> send a test notification to every
//                                  subscribed device and report counts
// ============================================================

require_once __DIR__ . '/../classes/init.php';
Auth::requireLogin();

if (Auth::role() !== 'admin') {
    jsonResponse(['success' => false, 'message' => 'Access denied'], 403);
}

$keys = [
    'reminder_enabled', 'reminder_days_before', 'reminder_repeat_days',
    'reminder_max', 'reminder_channels', 'reminder_cron_token', 'push_subject',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string)post('action', 'save');

    if ($action === 'generate_keys') {
        $pair = WebPush::generateKeys();
        setSetting('push_vapid_public', $pair['public']);
        setSetting('push_vapid_private', $pair['private']);
        if (trim((string)post('push_subject', '')) !== '') {
            setSetting('push_subject', post('push_subject'));
        }
        jsonResponse([
            'success' => true,
            'message' => t('keys_generated'),
            'data'    => ['has_keys' => true],
        ]);
    }

    if ($action === 'test_push') {
        $hasWebPush = trim((string)getSetting('push_vapid_private', '')) !== '';
        $hasFcm = Fcm::isConfigured();
        if (!$hasWebPush && !$hasFcm) {
            jsonResponse(['success' => false, 'message' => t('push_not_configured')]);
        }
        $payload = json_encode([
            'title' => t('reminder_test_title'),
            'body'  => t('reminder_test_body'),
            'url'   => BASE_URL . 'dashboard',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $result = $hasWebPush
            ? (new WebPush())->sendToAllSubscriptions($payload)
            : ['sent' => 0, 'failed' => 0, 'pruned' => 0, 'total' => 0];

        // Android app (FCM) devices: every registered phone gets the same test.
        $fcmTotal = $fcmSent = $fcmFailed = $fcmRemoved = 0;
        $fcmError = null;
        if ($hasFcm) {
            $devices = Database::getInstance()->fetchAll("SELECT * FROM push_devices ORDER BY id DESC");
            $fcmTotal = count($devices);
            $fcm = new Fcm();
            $model = new PushDevice();
            $data = ['url' => BASE_URL . 'tenant-dashboard', 'tag' => 'rms-test'];
            foreach ($devices as $device) {
                $r = $fcm->send($device, [
                    'title' => t('reminder_test_title'),
                    'body'  => t('reminder_test_body'),
                ], $data);
                if ($r['success']) {
                    $fcmSent++;
                    $model->markResult((int)$device['id'], 'sent');
                } else {
                    $fcmFailed++;
                    $fcmError = $r['error'];
                    if ($r['gone']) {
                        $fcmRemoved++;
                        $model->removeByToken((string)$device['token']);
                    } else {
                        $model->markResult((int)$device['id'], (string)$fcmError);
                    }
                }
            }
        }

        $sent = $result['sent'] + $fcmSent;
        $failed = $result['failed'] + $fcmFailed;
        $removed = $result['pruned'] + $fcmRemoved;
        $total = $result['total'] + $fcmTotal;

        jsonResponse([
            'success' => true,
            'message' => sprintf(t('push_test_result'), $sent, $failed, $removed, $total),
            'data' => [
                'sent' => $sent, 'failed' => $failed, 'pruned' => $removed, 'total' => $total,
                'fcm' => ['sent' => $fcmSent, 'failed' => $fcmFailed, 'removed' => $fcmRemoved, 'total' => $fcmTotal, 'error' => $fcmError],
            ],
        ]);
    }

    if ($action === 'save_fcm') {
        $json = trim((string)($_POST['fcm_service_account'] ?? ''));
        if ($json === '') {
            setSetting('fcm_service_account', '');
            jsonResponse(['success' => true, 'message' => t('fcm_saved'), 'data' => reminderSettingsPayload()]);
        }
        [$ok, $err] = Fcm::saveServiceAccount($json);
        if (!$ok) {
            jsonResponse(['success' => false, 'message' => $err]);
        }
        jsonResponse(['success' => true, 'message' => t('fcm_saved'), 'data' => reminderSettingsPayload()]);
    }

    // ---- save ----
    foreach ($keys as $k) {
        if (array_key_exists($k, $_POST)) {
            setSetting($k, trim((string)$_POST[$k]));
        }
    }
    // Normalise the numbers so a blank field cannot disable the schedule.
    if ((int)getSetting('reminder_days_before', 3) < 0) {
        setSetting('reminder_days_before', '3');
    }
    if ((int)getSetting('reminder_max', 3) < 1) {
        setSetting('reminder_max', '3');
    }

    jsonResponse([
        'success' => true,
        'message' => t('reminders_saved'),
        'data'    => reminderSettingsPayload(),
    ]);
}

jsonResponse(['success' => true, 'data' => reminderSettingsPayload()]);

/**
 * Read straight from $_POST-independent state after a save, so the caller
 * always gets what is really stored (getSetting caches per request).
 */
function reminderSettingsPayload(): array {
    $stored = function (string $key, string $default = ''): string {
        $v = Database::getInstance()->fetchColumn(
            "SELECT setting_value FROM settings WHERE setting_key = :k",
            ['k' => $key]
        );
        return $v === null ? $default : (string)$v;
    };

    $reminder = new Reminder();
    $settings = $reminder->settings();
    $labels = [];
    foreach ($reminder->slots($settings) as $offset => $stage) {
        $labels[] = $reminder->stageLabel($stage, (int)$offset, $settings);
    }

    return [
        'reminder_enabled'      => $stored('reminder_enabled', '0'),
        'reminder_days_before'  => $stored('reminder_days_before', '3'),
        'reminder_repeat_days'  => $stored('reminder_repeat_days', '7'),
        'reminder_max'          => $stored('reminder_max', '3'),
        'reminder_channels'     => $stored('reminder_channels', 'push,whatsapp,email'),
        'reminder_cron_token'   => $stored('reminder_cron_token', ''),
        'push_subject'          => $stored('push_subject', ''),
        'has_keys'              => $stored('push_vapid_private', '') !== '',
        'has_fcm'               => Fcm::isConfigured(),
        'fcm_devices'           => (int)Database::getInstance()->fetchColumn("SELECT COUNT(*) FROM push_devices"),
        'schedule'              => implode(' · ', $labels),
        'last_run'              => $stored('reminder_last_run', ''),
    ];
}
