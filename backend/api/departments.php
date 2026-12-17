<?php
/**
 * Departments API Endpoint
 *
 * Returns list of active departments for registration and account management.
 */

require_once __DIR__ . '/_bootstrap.php';

try {
    $pdo = getDbConnection();
    $stmt = $pdo->prepare("SELECT id, name, code FROM departments WHERE is_active = 1 ORDER BY name ASC");
    $stmt->execute();
    $departments = $stmt->fetchAll();

    json_response([
        'success' => true,
        'data' => $departments
    ]);
} catch (PDOException $e) {
    error_log("Departments API error: " . $e->getMessage());
    json_response([
        'success' => false,
        'message' => 'Failed to load departments.'
    ], 500);
}
