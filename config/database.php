<?php
/**
 * Database Configuration File
 *
 * Credentials resolution order (first non-empty wins):
 *   1. Real environment variables (DB_HOST, DB_NAME, DB_USER, DB_PASS)
 *   2. The project-root `.env` file (see .env.example)
 *   3. The local defaults below (working XAMPP/Laragon setup)
 *
 * For production, set the values via environment or `.env` — never commit
 * real credentials. The local defaults exist solely so a fresh XAMPP
 * checkout connects without extra setup.
 */

require_once __DIR__ . '/../includes/env.php';

$dbHost = env('DB_HOST', '127.0.0.1');
$dbPort = env('DB_PORT', '3307');
$dbName = env('DB_NAME', 'teacher_attendance');
$dbUser = env('DB_USER', 'root');
$dbPass = env('DB_PASS', ''); // local XAMPP default; override via .env

/**
 * Get a shared PDO database connection.
 *
 * @return PDO The PDO connection instance.
 */
function getDbConnection(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        global $dbHost, $dbPort, $dbName, $dbUser, $dbPass;

        try {
            $pdo = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Database connection failed. Please check your configuration.'
            ]);
            exit;
        }
    }

    return $pdo;
}
