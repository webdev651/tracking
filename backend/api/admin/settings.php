<?php
/**
 * Admin System Settings API
 *
 * GET  -> all settings + admin account list
 * POST {settings: {key: value, ...}}              -> save settings
 * POST action=change_admin_password {current_password, new_password}
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
// Viewing settings is open to all admin roles; changing them is admin-level.
// (System user management lives in users.php and is super-admin-only.)
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET') {
    require_role('admin');
}
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    /* ------------------------------------------------------------- get */
    if ($method === 'GET') {
        $settings = [];
        foreach ($pdo->query("SELECT setting_key, setting_value, description, updated_at FROM system_settings ORDER BY setting_key") as $row) {
            $settings[$row['setting_key']] = $row;
        }

        // Administrator account management lives in users.php (super admin only).
        $userStats = null;
        if (is_super_admin()) {
            $userStats = [
                'total' => (int) $pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn(),
                'active' => (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE is_active = 1")->fetchColumn(),
                'active_super_admins' => (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'super_admin' AND is_active = 1")->fetchColumn(),
            ];
        }

        json_response([
            'success' => true,
            'data' => [
                'settings' => $settings,
                'user_stats' => $userStats,
                'is_super_admin' => is_super_admin(),
                'csrf_token' => get_csrf_token(),
            ],
        ]);
    }

    /* ------------------------------------------------------------- change own password */
    if (($in['action'] ?? '') === 'change_admin_password') {
        $current = (string) ($in['current_password'] ?? '');
        $new = (string) ($in['new_password'] ?? '');

        if (strlen($new) < 8) {
            json_response(['success' => false, 'message' => 'New password must be at least 8 characters.'], 400);
        }

        $stmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
        $stmt->execute([$adminId]);
        $hash = $stmt->fetchColumn();

        if ($hash === false || !verify_password($current, $hash)) {
            json_response(['success' => false, 'message' => 'Current password is incorrect.'], 403);
        }

        $stmt = $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?");
        $stmt->execute([hash_password($new), $adminId]);

        audit_log($pdo, 'admin', $adminId, 'admin.password_change', 'admin', $adminId, 'Admin changed own password');
        auth_log($pdo, 'admin', $adminId, true, null, 'password_changed');

        json_response(['success' => true, 'message' => 'Password updated.']);
    }

    /* ------------------------------------------------------------- save settings */
    if (!empty($in['settings']) && is_array($in['settings'])) {
        // Whitelist of editable settings
        $allowed = [
            'attendance_arrival_time', 'attendance_grace_period_minutes', 'absence_cutoff_minutes',
            'attendance_scan_early_minutes', 'attendance_scan_until_minutes',
            'auto_timeout_enabled', 'auto_timeout_after_minutes', 'max_gps_accuracy_meters',
            'login_max_attempts', 'login_lockout_minutes', 'school_name', 'school_address',
            'qr_default_expiry_days', 'registration_enabled',
        ];

        $saved = 0;
        foreach ($in['settings'] as $key => $value) {
            if (!in_array($key, $allowed, true)) {
                continue;
            }
            $value = is_scalar($value) ? (string) $value : '';
            save_setting($pdo, $key, $value, $adminId);
            $saved++;
        }

        audit_log($pdo, 'admin', $adminId, 'settings.update', 'system_settings', null, "Updated $saved system settings");

        json_response(['success' => true, 'message' => "$saved settings saved."]);
    }

    json_response(['success' => false, 'message' => 'Nothing to do.'], 400);
} catch (PDOException $e) {
    error_log('admin settings error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to save settings.'], 500);
}
