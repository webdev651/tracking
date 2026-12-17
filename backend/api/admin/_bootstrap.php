<?php
/**
 * Admin API Bootstrap
 *
 * All /backend/api/admin/*.php endpoints require an authenticated
 * administrator session (RBAC) and CSRF protection on writes.
 *
 * Role hierarchy (Feature #56):
 *   super_admin > admin > operator
 *   super_admin — full access, manages administrator accounts
 *   admin       — teachers, academics, attendance operations, settings
 *   operator    — attendance viewing + specifically authorized operations
 */

require_once __DIR__ . '/../_bootstrap.php';

/** Require an authenticated admin and enforce CSRF for writes. */
function admin_guard(): int {
    $adminId = require_admin_api(); // 401 JSON when not admin; CSRF enforced inside
    return $adminId;
}

/** True when the current admin is a super admin. */
function is_super_admin(): bool {
    return get_admin_role() === 'super_admin';
}

/** True when the current admin's role satisfies the minimum in the hierarchy. */
function admin_has_role(string $minimum): bool {
    $levels = ['operator' => 1, 'admin' => 2, 'super_admin' => 3];
    $role = get_admin_role() ?? 'operator';
    return ($levels[$role] ?? 0) >= ($levels[$minimum] ?? 99);
}

/** Require a minimum role for the current request (403 JSON otherwise). */
function require_role(string $minimum): void {
    if (!admin_has_role($minimum)) {
        json_response(['success' => false, 'message' => 'This action requires ' . $minimum . ' privileges or higher.'], 403);
    }
}

/** Require super admin role for privileged actions. */
function require_super_admin(): void {
    require_role('super_admin');
}
