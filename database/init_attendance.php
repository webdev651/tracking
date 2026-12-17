<?php
/**
 * Database schema addition for attendance and geofencing configuration.
 * Ensures tables for attendance and geofencing exist.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getDbConnection();

    // Create geofence_locations table
    $pdo->exec("CREATE TABLE IF NOT EXISTS `geofence_locations` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(150) NOT NULL,
      `latitude` decimal(10,8) NOT NULL,
      `longitude` decimal(11,8) NOT NULL,
      `radius_meters` int(11) NOT NULL DEFAULT 100,
      `is_active` tinyint(1) DEFAULT 1,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // Insert default campus location if empty
    $stmt = $pdo->query("SELECT COUNT(*) FROM geofence_locations");
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("INSERT INTO `geofence_locations` (`name`, `latitude`, `longitude`, `radius_meters`, `is_active`) 
                    VALUES ('Main Campus - Building A', 14.59951200, 120.98422200, 150, 1)");
    }

    // Create attendance_records table
    $pdo->exec("CREATE TABLE IF NOT EXISTS `attendance_records` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `teacher_id` int(11) NOT NULL,
      `geofence_id` int(11) DEFAULT NULL,
      `scan_timestamp` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `latitude` decimal(10,8) NOT NULL,
      `longitude` decimal(11,8) NOT NULL,
      `distance_meters` decimal(8,2) NOT NULL,
      `status` enum('Present','Outside Geofence','Duplicate','Failed') NOT NULL DEFAULT 'Present',
      `qr_code_hash` varchar(255) DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `fk_attendance_teacher` (`teacher_id`),
      CONSTRAINT `fk_attendance_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

} catch (PDOException $e) {
    error_log("Database initialization error: " . $e->getMessage());
}
