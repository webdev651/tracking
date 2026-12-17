<?php
/**
 * CSRF Token Endpoint
 *
 * Issues (or returns) the session CSRF token so state-changing
 * API calls can include it in the X-CSRF-Token header.
 */

require_once __DIR__ . '/_bootstrap.php';

json_response([
    'success' => true,
    'data' => [
        'csrf_token' => ensure_csrf_token(),
    ],
]);
