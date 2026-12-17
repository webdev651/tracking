<?php
/**
 * Admin System User Management API (Feature #56)
 *
 * SUPER ADMINISTRATOR ONLY. Manages administrator accounts in the `admins`
 * table with roles: super_admin (Super Administrator), admin (Administrator),
 * operator (Attendance Operator).
 *
 * GET  ?action=list [&q=&role=&status=&page=&per_page=]
 * GET  ?action=get&id=
 * GET  ?action=activity&id=      -> audit entries for one admin
 * POST action=create             {username, email, password, role}
 * POST action=update             {id, email?, role?, is_active?}
 * POST action=reset_password     {id}  -> generates a one-time temp password
 *
 * Security guarantees enforced here:
 *   - super_admin role required for every action (403 otherwise)
 *   - password hashes are NEVER returned in any response
 *   - roles validated against a fixed whitelist
 *   - the last active super administrator cannot be deactivated or demoted
 *   - an admin cannot change their own role or deactivate themselves
 *   - username/email uniqueness enforced
 *   - every modification is audit-logged
 */

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../../includes/lib/mailer.php';

$adminId = admin_guard();
require_super_admin(); // Feature #56: user management is super-admin-only
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'GET' ? ($_GET['action'] ?? 'list') : ($in['action'] ?? '');

const USER_ROLES = ['super_admin', 'admin', 'operator'];
const ROLE_LABELS = [
    'super_admin' => 'Super Administrator',
    'admin' => 'Administrator',
    'operator' => 'Attendance Operator',
];

/** Count active super administrators (for the last-admin protection). */
function count_active_super_admins(PDO $pdo): int {
    return (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'super_admin' AND is_active = 1")->fetchColumn();
}

/** Strip secrets before responding. */
function admin_public(array $row): array {
    unset($row['password']);
    $row['role_label'] = ROLE_LABELS[$row['role']] ?? $row['role'];
    return $row;
}

try {
    /* ------------------------------------------------------------- list */
    if ($action === 'list') {
        $conditions = ['1=1'];
        $params = [];
        if (!empty($_GET['q'])) {
            $like = '%' . $_GET['q'] . '%';
            $conditions[] = '(username LIKE ? OR email LIKE ?)';
            array_push($params, $like, $like);
        }
        if (!empty($_GET['role']) && in_array($_GET['role'], USER_ROLES, true)) {
            $conditions[] = 'role = ?';
            $params[] = $_GET['role'];
        }
        if (isset($_GET['status']) && $_GET['status'] !== '' && in_array($_GET['status'], ['1', '0'], true)) {
            $conditions[] = 'is_active = ?';
            $params[] = (int) $_GET['status'];
        }
        $where = implode(' AND ', $conditions);

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE $where");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(100, max(5, (int) ($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare(
            "SELECT id, username, email, role, is_active, last_login, created_at
             FROM admins WHERE $where ORDER BY role, username LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);

        json_response([
            'success' => true,
            'data' => [
                'admins' => array_map('admin_public', $stmt->fetchAll()),
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
                'active_super_admins' => count_active_super_admins($pdo),
                'roles' => ROLE_LABELS,
            ],
        ]);
    }

    /* ------------------------------------------------------------- get */
    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id, username, email, role, is_active, last_login, created_at FROM admins WHERE id = ?");
        $stmt->execute([$id]);
        $admin = $stmt->fetch();
        if (!$admin) {
            json_response(['success' => false, 'message' => 'Administrator account not found.'], 404);
        }
        json_response(['success' => true, 'data' => ['admin' => admin_public($admin)]]);
    }

    /* ------------------------------------------------------------- activity */
    if ($action === 'activity') {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT id, action, target_type, target_id, details, ip_address, created_at
             FROM audit_logs WHERE actor_type = 'admin' AND actor_id = ?
             ORDER BY created_at DESC LIMIT 100"
        );
        $stmt->execute([$id]);
        json_response(['success' => true, 'data' => ['activity' => $stmt->fetchAll()]]);
    }

    /* ------------------------------------------------------------- create */
    if ($action === 'create') {
        $username = strtolower(trim((string) ($in['username'] ?? '')));
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');
        $role = (string) ($in['role'] ?? '');

        if (!preg_match('/^[a-z0-9_.-]{3,50}$/', $username)) {
            json_response(['success' => false, 'message' => 'Username must be 3-50 characters (letters, digits, dots, dashes, underscores).'], 400);
        }
        if (!is_valid_email($email)) {
            json_response(['success' => false, 'message' => 'A valid email address is required.'], 400);
        }
        if (strlen($password) < 8) {
            json_response(['success' => false, 'message' => 'Password must be at least 8 characters.'], 400);
        }
        if (!in_array($role, USER_ROLES, true)) {
            json_response(['success' => false, 'message' => 'Invalid role assignment.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id FROM admins WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            json_response(['success' => false, 'message' => 'An administrator with this username or email already exists.'], 409);
        }

        $stmt = $pdo->prepare("INSERT INTO admins (username, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)");
        $stmt->execute([$username, $email, hash_password($password), $role]);
        $id = (int) $pdo->lastInsertId();

        audit_log($pdo, 'admin', $adminId, 'admin_user.create', 'admin', $id,
            "Created administrator '$username' with role $role (email $email)");

        json_response(['success' => true, 'message' => 'Administrator account created.', 'data' => ['id' => $id]], 201);
    }

    /* ------------------------------------------------------------- update */
    if ($action === 'update') {
        $id = (int) ($in['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id, username, email, role, is_active FROM admins WHERE id = ?");
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            json_response(['success' => false, 'message' => 'Administrator account not found.'], 404);
        }

        $fields = [];
        $params = [];
        $changes = [];

        // Role change
        if (isset($in['role']) && $in['role'] !== '') {
            $newRole = (string) $in['role'];
            if (!in_array($newRole, USER_ROLES, true)) {
                json_response(['success' => false, 'message' => 'Invalid role assignment.'], 400);
            }
            if ($newRole !== $target['role']) {
                // Self role change is not allowed (prevents accidental lockout)
                if ($id === $adminId) {
                    json_response(['success' => false, 'message' => 'You cannot change your own role. Ask another super administrator.'], 403);
                }
                // Demoting/deactivating the last active super admin is blocked
                if ($target['role'] === 'super_admin' && $target['is_active'] == 1 && $newRole !== 'super_admin' && count_active_super_admins($pdo) <= 1) {
                    json_response(['success' => false, 'message' => 'Cannot demote the last active super administrator.'], 409);
                }
                $fields[] = 'role = ?';
                $params[] = $newRole;
                $changes[] = "role {$target['role']} -> $newRole";
            }
        }

        // Active toggle
        if (isset($in['is_active']) && in_array((string) $in['is_active'], ['0', '1'], true)) {
            $newActive = (int) $in['is_active'];
            if ((int) $target['is_active'] !== $newActive) {
                // Last-active-super protection takes priority over the self-guard
                if ($target['role'] === 'super_admin' && $newActive === 0 && count_active_super_admins($pdo) <= 1) {
                    json_response(['success' => false, 'message' => 'Cannot deactivate the last active super administrator.'], 409);
                }
                if ($id === $adminId && $newActive === 0) {
                    json_response(['success' => false, 'message' => 'You cannot deactivate your own account while signed in. Ask another super administrator.'], 403);
                }
                $fields[] = 'is_active = ?';
                $params[] = $newActive;
                $changes[] = 'is_active -> ' . ($newActive ? 'active' : 'inactive');
            }
        }

        // Email change
        if (isset($in['email']) && $in['email'] !== '') {
            $email = strtolower(trim((string) $in['email']));
            if (!is_valid_email($email)) {
                json_response(['success' => false, 'message' => 'Invalid email address.'], 400);
            }
            if ($email !== $target['email']) {
                $stmt = $pdo->prepare("SELECT id FROM admins WHERE email = ? AND id <> ?");
                $stmt->execute([$email, $id]);
                if ($stmt->fetch()) {
                    json_response(['success' => false, 'message' => 'Another administrator already uses this email.'], 409);
                }
                $fields[] = 'email = ?';
                $params[] = $email;
                $changes[] = "email -> $email";
            }
        }

        if (!$fields) {
            json_response(['success' => false, 'message' => 'Nothing to update.'], 400);
        }

        $params[] = $id;
        $stmt = $pdo->prepare("UPDATE admins SET " . implode(', ', $fields) . " WHERE id = ?");
        $stmt->execute($params);

        audit_log($pdo, 'admin', $adminId, 'admin_user.update', 'admin', $id,
            "Updated administrator '{$target['username']}': " . implode('; ', $changes));

        json_response(['success' => true, 'message' => 'Administrator account updated.']);
    }

    /* ------------------------------------------------------------- reset_password */
    if ($action === 'reset_password') {
        $id = (int) ($in['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id, username, email, role, is_active FROM admins WHERE id = ?");
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            json_response(['success' => false, 'message' => 'Administrator account not found.'], 404);
        }
        if (!(int) $target['is_active']) {
            json_response(['success' => false, 'message' => 'Cannot reset the password of an inactive account.'], 400);
        }

        // Generate a strong one-time temporary password
        $tempPassword = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10)) . '!aA1';
        $stmt = $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?");
        $stmt->execute([hash_password($tempPassword), $id]);

        audit_log($pdo, 'admin', $adminId, 'admin_user.reset_password', 'admin', $id,
            "Password of '{$target['username']}' reset by super administrator (temporary password issued)");

        // Email the temporary password when SMTP is configured (best effort)
        $mail = new MailService();
        $tpl = MailService::adminPasswordResetTemplate($target['username'], $tempPassword,
            (env('APP_URL', 'http://localhost/tracking') ?? '') . '/admin/login.php');
        $mailResult = $mail->send($target['email'], 'Your administrator password was reset', $tpl['html'], $tpl['text']);

        json_response([
            'success' => true,
            'message' => 'Password reset. Share the temporary password securely and require a change at first login.',
            'data' => [
                'temp_password' => $tempPassword, // shown once; emailed only when SMTP is configured
                'emailed' => $mailResult['sent'],
                'transport' => $mailResult['transport'],
            ],
        ]);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (PDOException $e) {
    error_log('admin users error: ' . $e->getMessage());
    $msg = (str_contains($e->getMessage(), '1062') || str_contains($e->getMessage(), 'Duplicate'))
        ? 'A duplicate username or email already exists.'
        : 'A database error occurred.';
    json_response(['success' => false, 'message' => $msg], 500);
}
