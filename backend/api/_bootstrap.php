<?php
/**
 * Shared Bootstrap for API Endpoints
 *
 * Handles correct path resolution, database connection,
 * input normalization (JSON or form-encoded), and JSON responses.
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

start_session();

// Guarantee a CSRF token exists for every API visitor (login/register included).
ensure_csrf_token();

/**
 * Get request input from either JSON body or POST form data.
 *
 * @return array The normalized input array.
 */
function get_input(): array {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (strpos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    return $_POST;
}

/**
 * Send a JSON response and terminate execution.
 *
 * @param array $payload The response payload.
 * @param int $status The HTTP status code.
 */
function json_response(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

/**
 * Require an authenticated teacher session or respond with 401.
 *
 * @return int The authenticated teacher ID.
 */
function require_auth(): int {
    if (!is_authenticated()) {
        json_response([
            'success' => false,
            'message' => 'Unauthorized access. Please log in again.',
        ], 401);
    }
    return (int) get_teacher_id();
}
