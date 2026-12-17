<?php
/**
 * Session Management File
 *
 * Handles PHP session initialization and authenticated user data.
 * Must be included at the top of every protected page.
 *
 * Security settings are configured before session_start().
 * Set these in php.ini for production: session.cookie_secure, session.cookie_httponly, session.cookie_samesite
 */

date_default_timezone_set('Asia/Manila');

// Configure session cookie security before session starts
// For local development: use non-secure cookies
// For production: ensure HTTPS is used and configure appropriately
if (ini_get('session.use_cookies')) {
    ini_set('session.cookie_secure', '0');  // 0 = false, 1 = true
    ini_set('session.cookie_httponly', '1'); // 1 = true
    ini_set('session.cookie_samesite', 'Lax');
}

/**
 * Initialize session if not already started.
 * Must be called before any output is sent to the browser.
 */
function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Regenerate session ID to prevent session fixation.
 */
function regenerate_session_id(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Check if the user is authenticated.
 * 
 * @return bool True if the user is authenticated, false otherwise.
 */
function is_authenticated(): bool {
    return session_status() === PHP_SESSION_ACTIVE 
        && isset($_SESSION['teacher_id']) 
        && isset($_SESSION['teacher_email']) 
        && isset($_SESSION['teacher_status']);
}

/**
 * Get the authenticated teacher's ID.
 * 
 * @return int|null The teacher ID or null if not authenticated.
 */
function get_teacher_id(): ?int {
    return $_SESSION['teacher_id'] ?? null;
}

/**
 * Get the authenticated teacher's email.
 * 
 * @return string|null The teacher email or null if not authenticated.
 */
function get_teacher_email(): ?string {
    return $_SESSION['teacher_email'] ?? null;
}

/**
 * Get the authenticated teacher's status.
 * 
 * @return string|null The teacher status or null if not authenticated.
 */
function get_teacher_status(): ?string {
    return $_SESSION['teacher_status'] ?? null;
}

/**
 * Get the authenticated teacher's department ID.
 * 
 * @return int|null The department ID or null if not authenticated.
 */
function get_teacher_department_id(): ?int {
    return $_SESSION['teacher_department_id'] ?? null;
}

/**
 * Log in a teacher.
 * 
 * @param int $teacherId The teacher's ID.
 * @param string $teacherEmail The teacher's email.
 * @param string $teacherStatus The teacher's account status.
 * @param int $teacherDepartmentId The teacher's department ID.
 */
function login_teacher(int $teacherId, string $teacherEmail, string $teacherStatus, int $teacherDepartmentId = null): void {
    regenerate_session_id();
    
    $_SESSION['teacher_id'] = $teacherId;
    $_SESSION['teacher_email'] = $teacherEmail;
    $_SESSION['teacher_status'] = $teacherStatus;
    $_SESSION['teacher_department_id'] = $teacherDepartmentId;
    $_SESSION['login_time'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Log out the current teacher.
 */
function logout_teacher(): void {
    // Clear all session variables
    $_SESSION = [];
    
    // Destroy the session cookie if using cookies
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 86400,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    
    // Destroy the session.
    session_destroy();
    unset($_SESSION);
}

/**
 * Validate CSRF token.
 * 
 * @param string $token The CSRF token to validate.
 * @return bool True if the token is valid, false otherwise.
 */
function validate_csrf_token(string $token): bool {
    if (!isset($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Get the current CSRF token.
 *
 * @return string|null The CSRF token.
 */
function get_csrf_token(): ?string {
    return $_SESSION['csrf_token'] ?? null;
}

/**
 * Ensure a CSRF token exists in the session (for anonymous pages like login).
 *
 * @return string The CSRF token.
 */
function ensure_csrf_token(): string {
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/* ============================================================
 * ADMIN SESSION FUNCTIONS
 * Admin and teacher sessions live in the same PHP session under
 * different key prefixes so both roles cannot collide.
 * ============================================================ */

/**
 * Check if an administrator is authenticated.
 */
function is_admin_authenticated(): bool {
    return session_status() === PHP_SESSION_ACTIVE
        && !empty($_SESSION['admin_id'])
        && !empty($_SESSION['admin_role']);
}

/**
 * Get the authenticated admin's ID.
 */
function get_admin_id(): ?int {
    return isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null;
}

/**
 * Get the authenticated admin's role.
 */
function get_admin_role(): ?string {
    return $_SESSION['admin_role'] ?? null;
}

/**
 * Log in an administrator.
 */
function login_admin(int $adminId, string $username, string $role): void {
    regenerate_session_id();

    $_SESSION['admin_id'] = $adminId;
    $_SESSION['admin_username'] = $username;
    $_SESSION['admin_role'] = $role;
    $_SESSION['admin_login_time'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Log out the current administrator.
 */
function logout_admin(): void {
    unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_role'], $_SESSION['admin_login_time']);

    if (empty($_SESSION)) {
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 86400, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}