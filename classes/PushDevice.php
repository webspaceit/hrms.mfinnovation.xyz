<?php
// ============================================================
// PushDevice - FCM device tokens registered by the Android app.
//
// The Android app (mobile/) registers its Firebase device token
// against the signed-in tenant. Unlike Web Push there is no
// endpoint URL, so the unique key is the token itself; a token
// rotates on reinstall / token refresh and is re-bound on register.
// Dead tokens are removed when FCM answers UNREGISTERED/INVALID.
// ============================================================

class PushDevice extends BaseModel {

    protected $table = 'push_devices';

    public function __construct($table = null) {
        parent::__construct($table);
        $this->db->ensurePushDevicesTable();
    }

    /** All devices of one tenant. */
    public function forTenant($tenantId) {
        return $this->db->fetchAll(
            "SELECT * FROM push_devices WHERE tenant_id = :tid ORDER BY id DESC",
            ['tid' => (int)$tenantId]
        );
    }

    public function countForTenant($tenantId) {
        return (int)$this->db->fetchColumn(
            "SELECT COUNT(*) FROM push_devices WHERE tenant_id = :tid",
            ['tid' => (int)$tenantId]
        );
    }

    public function byToken($token) {
        return $this->db->fetch(
            "SELECT * FROM push_devices WHERE token = :t",
            ['t' => (string)$token]
        );
    }

    /**
     * Insert or refresh a device token. Re-registering the same token
     * rebinds it to whoever is signed in now, so a shared phone never
     * delivers one tenant's reminder to another tenant.
     */
    public function register($tenantId, $token, $platform = 'android', $deviceName = null) {
        $existing = $this->byToken($token);
        $data = [
            'tenant_id'   => (int)$tenantId,
            'platform'    => mb_substr((string)$platform, 0, 20),
            'device_name' => mb_substr((string)$deviceName, 0, 120),
            'last_error'  => null,
        ];
        if ($existing) {
            $this->update((int)$existing['id'], $data);
            return (int)$existing['id'];
        }
        $data['token'] = (string)$token;
        return (int)$this->create($data);
    }

    /** Remove a device. Scoped to the tenant when given. */
    public function removeByToken($token, $tenantId = null) {
        $sql = "DELETE FROM push_devices WHERE token = :t";
        $params = ['t' => (string)$token];
        if ($tenantId !== null) {
            $sql .= " AND tenant_id = :tid";
            $params['tid'] = (int)$tenantId;
        }
        return $this->db->execute($sql, $params);
    }

    /** Record the outcome of the last delivery attempt. */
    public function markResult($id, $result) {
        if ($result === 'sent') {
            return $this->db->execute(
                "UPDATE push_devices SET last_success_at = NOW(), last_error = NULL WHERE id = :id",
                ['id' => (int)$id]
            );
        }
        return $this->db->execute(
            "UPDATE push_devices SET last_error = :err WHERE id = :id",
            ['id' => (int)$id, 'err' => mb_substr((string)$result, 0, 255)]
        );
    }
}
