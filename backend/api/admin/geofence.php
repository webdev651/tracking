<?php
/**
 * Admin Geofence Configuration API
 *
 * GET  -> active geofence + settings snapshot
 * POST {school_name, school_address, latitude, longitude, radius_meters, max_accuracy_meters, is_active}
 *         -> updates the active geofence row (creates one if none exists)
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
require_role('admin');
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    /* ------------------------------------------------------------- get */
    if ($method === 'GET') {
        $stmt = $pdo->query("SELECT * FROM geofence_locations ORDER BY is_active DESC, id DESC");
        $locations = $stmt->fetchAll();

        json_response([
            'success' => true,
            'data' => [
                'locations' => $locations,
                'settings' => [
                    'school_name' => get_setting($pdo, 'school_name', 'Talisay City College'),
                    'school_address' => get_setting($pdo, 'school_address', ''),
                    'max_gps_accuracy_meters' => get_setting($pdo, 'max_gps_accuracy_meters', '100'),
                ],
            ],
        ]);
    }

    /* ------------------------------------------------------------- save */
    $schoolName = trim((string) ($in['school_name'] ?? ''));
    $schoolAddress = trim((string) ($in['school_address'] ?? ''));
    $latitude = isset($in['latitude']) ? (float) $in['latitude'] : null;
    $longitude = isset($in['longitude']) ? (float) $in['longitude'] : null;
    $radius = isset($in['radius_meters']) ? (int) $in['radius_meters'] : null;
    $maxAccuracy = isset($in['max_accuracy_meters']) ? (int) $in['max_accuracy_meters'] : null;
    $isActive = !empty($in['is_active']) ? 1 : 0;

    if ($latitude === null || $longitude === null || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
        json_response(['success' => false, 'message' => 'Valid school latitude and longitude are required.'], 400);
    }
    if ($radius === null || $radius < 20 || $radius > 10000) {
        json_response(['success' => false, 'message' => 'Geofence radius must be between 20 and 10000 meters.'], 400);
    }
    if ($maxAccuracy === null || $maxAccuracy < 5 || $maxAccuracy > 1000) {
        json_response(['success' => false, 'message' => 'Maximum accepted GPS accuracy must be between 5 and 1000 meters.'], 400);
    }

    $pdo->beginTransaction();

    // Deactivate all, then upsert the configured row as active
    $pdo->exec("UPDATE geofence_locations SET is_active = 0");

    $stmt = $pdo->query("SELECT id FROM geofence_locations ORDER BY id LIMIT 1");
    $row = $stmt->fetch();

    $name = $schoolName !== '' ? $schoolName : 'Main Campus';
    if ($row) {
        $stmt = $pdo->prepare(
            "UPDATE geofence_locations
             SET name = ?, latitude = ?, longitude = ?, radius_meters = ?, max_accuracy_meters = ?, is_active = 1
             WHERE id = ?"
        );
        $stmt->execute([$name, $latitude, $longitude, $radius, $maxAccuracy, $row['id']]);
        $geofenceId = (int) $row['id'];
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO geofence_locations (name, latitude, longitude, radius_meters, max_accuracy_meters, is_active)
             VALUES (?, ?, ?, ?, ?, 1)"
        );
        $stmt->execute([$name, $latitude, $longitude, $radius, $maxAccuracy]);
        $geofenceId = (int) $pdo->lastInsertId();
    }

    save_setting($pdo, 'school_name', $schoolName !== '' ? $schoolName : 'Talisay City College', $adminId);
    save_setting($pdo, 'school_address', $schoolAddress, $adminId);
    save_setting($pdo, 'max_gps_accuracy_meters', (string) $maxAccuracy, $adminId);

    $pdo->commit();

    audit_log($pdo, 'admin', $adminId, 'geofence.update', 'geofence', $geofenceId,
        "Geofence updated: ($latitude, $longitude) radius {$radius}m, max accuracy {$maxAccuracy}m");

    json_response(['success' => true, 'message' => 'Geofence configuration saved.', 'data' => ['id' => $geofenceId]]);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('admin geofence error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to save geofence configuration.'], 500);
}
