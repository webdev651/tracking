<?php
/**
 * Geofence Configuration API Endpoint
 *
 * Returns the active campus geofence center coordinates and radius
 * so the client can display inside/outside status visually.
 */

require_once __DIR__ . '/_bootstrap.php';

require_auth();

try {
    $pdo = getDbConnection();
    $stmt = $pdo->prepare("SELECT name, latitude, longitude, radius_meters FROM geofence_locations WHERE is_active = 1 LIMIT 1");
    $stmt->execute();
    $geofence = $stmt->fetch();

    if (!$geofence) {
        json_response([
            'success' => false,
            'message' => 'No active campus geofence configured.'
        ], 404);
    }

    json_response([
        'success' => true,
        'data' => [
            'name' => $geofence['name'],
            'latitude' => (float)$geofence['latitude'],
            'longitude' => (float)$geofence['longitude'],
            'radius_meters' => (int)$geofence['radius_meters']
        ]
    ]);

} catch (PDOException $e) {
    error_log("Get geofence error: " . $e->getMessage());
    json_response([
        'success' => false,
        'message' => 'Failed to load geofence configuration.'
    ], 500);
}
