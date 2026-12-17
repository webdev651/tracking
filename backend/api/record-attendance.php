<?php
/**
 * DEPRECATED — Record Attendance (legacy endpoint)
 *
 * Replaced by attendance-scan.php, which enforces the full validation
 * chain: secure QR token validation, GPS accuracy checks, geofence
 * verification, schedule verification and classification.
 *
 * This stub remains so old clients receive an explicit error instead of
 * a silent 404, and so the unvalidated legacy path cannot be used.
 */

require_once __DIR__ . '/_bootstrap.php';

json_response([
    'success' => false,
    'message' => 'This attendance endpoint has been retired. Please use the QR scanner page, which validates your QR code, GPS location and teaching schedule.',
], 410);
