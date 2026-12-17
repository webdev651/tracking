<?php
/**
 * Configuration Template
 *
 * Copy this file to config.local.php (or edit config/database.php directly)
 * and adjust values for your environment. config.local.php is intended to
 * hold environment-specific credentials and should never be committed to a
 * public repository.
 *
 * The application currently reads credentials from config/database.php.
 * If you prefer this template, replace the constants in database.php with:
 *
 *   require_once __DIR__ . '/config.local.php';
 */

return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => '3306',
        'name'    => 'teacher_attendance',
        'user'    => 'root',
        'pass'    => '',            // <-- set your MySQL password here
        'charset' => 'utf8mb4',
    ],

    'app' => [
        'name'      => 'QR Code-Based Teacher Attendance Monitoring System with Geofencing',
        'timezone'  => 'Asia/Manila',
        'base_url'  => 'http://localhost/tracking',
    ],

    // Set to true when the site is served over HTTPS so session cookies
    // are marked Secure.
    'secure_cookies' => false,
];
