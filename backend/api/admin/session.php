<?php
/**
 * Admin Session API
 *
 * GET  ?action=check   -> session status + profile
 * POST (JSON)          -> login {username, password}
 * DELETE               -> logout
 */

require_once __DIR__ . '/_bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ------------------------------------------------------------- check */
if ($method === 'GET') {
    if (is_admin_authenticated()) {
        json_response([
            'success' => true,
            'data' => [
                'authenticated' => true,
                'admin' => [
                    'id' => get_admin_id(),
                    'username' => $_SESSION['admin_username'] ?? '',
                    'role' => get_admin_role(),
                ],
                'csrf_token' => get_csrf_token(),
            ],
        ]);
    }
    json_response([
        'success' => true,
        'data' => [
            'authenticated' => false,
            'csrf_token' => ensure_csrf_token(),
        ],
    ]);
}

/* ------------------------------------------------------------- logout */
if ($method === 'DELETE') {
    require_csrf();
    if (is_admin_authenticated()) {
        try {
            $pdo = getDbConnection();
            audit_log($pdo, 'admin', get_admin_id(), 'admin.logout', 'admin', get_admin_id(), 'Admin logged out');
            auth_log($pdo, 'admin', get_admin_id(), true, $_SESSION['admin_username'] ?? null, 'logout');
        } catch (PDOException $e) {
            error_log('Admin logout log failed: ' . $e->getMessage());
        }
    }
    logout_admin();
    json_response(['success' => true, 'message' => 'Logged out.']);
}

/* ------------------------------------------------------------- login */
if ($method === 'POST') {
    require_csrf();
    $input = get_input();
    $username = strtolower(trim((string) ($input['username'] ?? '')));
    $password = (string) ($input['password'] ?? '');

    if ($username === '' || $password === '') {
        json_response(['success' => false, 'message' => 'Username and password are required.'], 400);
    }

    try {
        $pdo = getDbConnection();

        // Lockout applies per username+IP as well
        $maxAttempts = (int) get_setting($pdo, 'login_max_attempts', '5');
        $lockoutMinutes = (int) get_setting($pdo, 'login_lockout_minutes', '15');

        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM authentication_logs
                 WHERE user_type = 'admin' AND login_success = 0 AND email_attempted = ?
                   AND ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
            );
            $stmt->execute([$username, $_SERVER['REMOTE_ADDR'] ?? '', $lockoutMinutes]);
            if ((int) $stmt->fetchColumn() >= $maxAttempts) {
                json_response(['success' => false, 'message' => "Too many failed attempts. Try again in {$lockoutMinutes} minutes."], 429);
            }
        } catch (PDOException $e) {
            // user_type column may not exist on very old installs; fail open
        }

        // Authenticate against admins table
        $stmt = $pdo->prepare("SELECT id, username, email, password, role, is_active FROM admins WHERE username = ? OR email = ? LIMIT 1");
        $stmt->execute([$username, $username]);
        $admin = $stmt->fetch();

        // Fallback: system users table (role admin/operator) may also sign in
        if (!$admin) {
            try {
                $stmt = $pdo->prepare("SELECT id, username, email, password, role, is_active FROM users WHERE username = ? OR email = ? LIMIT 1");
                $stmt->execute([$username, $username]);
                $user = $stmt->fetch();
                if ($user) {
                    $admin = [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'email' => $user['email'],
                        'password' => $user['password'],
                        'role' => $user['role'] === 'admin' ? 'admin' : 'operator',
                        'is_active' => $user['is_active'],
                    ];
                }
            } catch (PDOException $e) {
                // users table does not exist on fresh SQL installs; skip fallback
            }
        }

        if (!$admin || !verify_password($password, $admin['password'])) {
            auth_log($pdo, 'admin', $admin['id'] ?? null, false, $username, 'login_failed');
            json_response(['success' => false, 'message' => 'Invalid username or password.'], 401);
        }

        if (!(int) $admin['is_active']) {
            auth_log($pdo, 'admin', (int) $admin['id'], false, $username, 'login_blocked_inactive');
            json_response(['success' => false, 'message' => 'This account is inactive. Contact a super administrator.'], 403);
        }

        login_admin((int) $admin['id'], $admin['username'], $admin['role']);

        try {
            $stmt = $pdo->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
            $stmt->execute([$admin['id']]);
        } catch (PDOException $e) { /* system users table has no last_login update path here */ }

        auth_log($pdo, 'admin', (int) $admin['id'], true, $username, 'login_success');
        audit_log($pdo, 'admin', (int) $admin['id'], 'admin.login', 'admin', (int) $admin['id'], 'Admin logged in');

        json_response([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'admin' => ['id' => (int) $admin['id'], 'username' => $admin['username'], 'role' => $admin['role']],
                'csrf_token' => get_csrf_token(),
            ],
        ]);
    } catch (PDOException $e) {
        error_log('Admin login error: ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'A server error occurred. Please try again.'], 500);
    }
}

json_response(['success' => false, 'message' => 'Unsupported method.'], 405);
