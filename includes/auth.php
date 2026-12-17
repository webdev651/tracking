<?php
/**
 * Authentication & Authorization Guards
 *
 * Shared helpers for API endpoints and pages:
 *  - Role-based access control (teacher vs admin)
 *  - CSRF token validation for state-changing requests
 *  - Consistent JSON error responses
 *
 * Requires: includes/session.php and config/database.php to be loaded first.
 */

/**
 * Validate the CSRF token for state-changing requests (POST/PUT/PATCH/DELETE).
 *
 * Token may arrive via the 'X-CSRF-Token' header or a '_csrf' field.
 * Terminates with 403 JSON when invalid.
 */
function require_csrf(): void {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? get_input()['_csrf'] ?? '';

    if (!is_string($token) || $token === '' || !validate_csrf_token($token)) {
        json_response([
            'success' => false,
            'message' => 'Invalid or missing CSRF token. Please refresh the page and try again.',
        ], 403);
    }
}

/**
 * Require an authenticated, active teacher session.
 * Pending/inactive/suspended accounts are rejected.
 *
 * @return int The authenticated teacher ID.
 */
function require_active_teacher(): int {
    $teacherId = require_auth();

    if (get_teacher_status() !== 'active') {
        json_response([
            'success' => false,
            'message' => 'Your account is not active. Please contact administration.',
        ], 403);
    }

    return $teacherId;
}

/**
 * Require an authenticated administrator session (JSON context).
 *
 * @return int The authenticated admin ID.
 */
function require_admin_api(): int {
    if (!is_admin_authenticated()) {
        json_response([
            'success' => false,
            'message' => 'Administrator authentication required.',
        ], 401);
    }

    require_csrf();

    return get_admin_id();
}

/**
 * Require an authenticated administrator for page requests.
 * Redirects to the admin login page when not authenticated.
 *
 * @return int The authenticated admin ID.
 */
function require_admin_page(): int {
    if (!is_admin_authenticated()) {
        header('Location: login.php');
        exit;
    }
    return get_admin_id();
}

/**
 * Require an authenticated teacher for page requests.
 * Redirects to the teacher login page when not authenticated.
 *
 * @return int The authenticated teacher ID.
 */
function require_teacher_page(): int {
    if (!is_authenticated()) {
        header('Location: login.php');
        exit;
    }
    return (int) get_teacher_id();
}

/**
 * Fetch and decode the request input (JSON body or form data).
 * Defined in _bootstrap.php for API context; this safe wrapper
 * works in both API and page contexts.
 */
if (!function_exists('get_input')) {
    function get_input(): array {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true);
            return is_array($data) ? $data : [];
        }
        return $_POST ?: [];
    }
}
