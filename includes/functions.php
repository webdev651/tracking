<?php
/**
 * Utility Functions File
 *
 * Contains helper functions used across the application.
 */

/**
 * Validate email format.
 *
 * @param string $email The email to validate.
 * @return bool True if the email is valid, false otherwise.
 */
function is_valid_email(string $email): bool {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/* ============================================================
 * GEOLOCATION / GEOFENCING
 * ============================================================ */

/**
 * Calculate the great-circle distance between two coordinates
 * using the Haversine formula.
 *
 * @param float $lat1 Latitude of point 1.
 * @param float $lng1 Longitude of point 1.
 * @param float $lat2 Latitude of point 2.
 * @param float $lng2 Longitude of point 2.
 * @return float Distance in meters.
 */
function haversine_distance(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $earthRadius = 6371000; // meters

    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);

    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
       * sin($dLng / 2) * sin($dLng / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

    return $earthRadius * $c;
}

/* ============================================================
 * SYSTEM SETTINGS
 * ============================================================ */

/**
 * Get a system setting value.
 *
 * @param PDO $pdo The database connection.
 * @param string $key The setting key.
 * @param string|null $default Default value if not found.
 * @return string|null The setting value.
 */
function get_setting(PDO $pdo, string $key, ?string $default = null): ?string {
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        $cache[$key] = $value === false ? $default : $value;
    } catch (PDOException $e) {
        $cache[$key] = $default;
    }
    return $cache[$key];
}

/**
 * Save (insert or update) a system setting.
 *
 * @param PDO $pdo The database connection.
 * @param string $key The setting key.
 * @param string $value The setting value.
 * @param int|null $updatedBy The admin ID who updated the setting.
 * @return bool True on success.
 */
function save_setting(PDO $pdo, string $key, string $value, ?int $updatedBy = null): bool {
    $stmt = $pdo->prepare(
        "INSERT INTO system_settings (setting_key, setting_value, updated_by)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)"
    );
    return $stmt->execute([$key, $value, $updatedBy]);
}

/* ============================================================
 * AUDIT LOGGING
 * ============================================================ */

/**
 * Write an audit log entry.
 *
 * @param PDO $pdo The database connection.
 * @param string $actorType One of 'admin', 'teacher', 'system'.
 * @param int|null $actorId The actor's ID.
 * @param string $action Short machine name of the action, e.g. 'teacher.approve'.
 * @param string|null $targetType Entity type, e.g. 'teacher'.
 * @param int|null $targetId Entity ID.
 * @param string|null $details Human-readable detail (may include JSON).
 */
function audit_log(PDO $pdo, string $actorType, ?int $actorId, string $action, ?string $targetType = null, ?int $targetId = null, ?string $details = null): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs (actor_type, actor_id, action, target_type, target_id, details, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $actorType,
            $actorId,
            $action,
            $targetType,
            $targetId,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null,
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500) ?: null,
        ]);
    } catch (PDOException $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

/**
 * Write an authentication log entry (login/logout attempts).
 *
 * @param PDO $pdo The database connection.
 * @param string $userType 'teacher' or 'admin'.
 * @param int|null $userId The user's ID (null on failed login).
 * @param bool $success Whether authentication succeeded.
 * @param string|null $emailAttempted The email used in the attempt.
 * @param string $action Specific action, e.g. 'login', 'login_failed', 'logout'.
 */
function auth_log(PDO $pdo, string $userType, ?int $userId, bool $success, ?string $emailAttempted = null, string $action = 'login'): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO authentication_logs (teacher_id, user_type, action, email_attempted, ip_address, user_agent, login_success)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $userId,
            $userType,
            $action,
            $emailAttempted,
            $_SERVER['REMOTE_ADDR'] ?? 'cli',
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500) ?: null,
            $success ? 1 : 0,
        ]);
    } catch (PDOException $e) {
        error_log('Auth log failed: ' . $e->getMessage());
    }
}

/**
 * Count recent failed login attempts for an email + IP within a window.
 *
 * @param PDO $pdo The database connection.
 * @param string $email The attempted email.
 * @param int $maxAttempts Max allowed failures.
 * @param int $windowMinutes The lockout window.
 * @return bool True if the identity is currently locked out.
 */
function is_login_locked_out(PDO $pdo, string $email, int $maxAttempts = 5, int $windowMinutes = 15): bool {
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM authentication_logs
             WHERE user_type = 'teacher' AND login_success = 0
               AND email_attempted = ?
               AND ip_address = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
        );
        $stmt->execute([$email, $_SERVER['REMOTE_ADDR'] ?? '', $windowMinutes]);
        return (int) $stmt->fetchColumn() >= $maxAttempts;
    } catch (PDOException $e) {
        return false; // fail open: never lock out everyone due to logging errors
    }
}

/* ============================================================
 * ATTENDANCE HELPERS
 * ============================================================ */

/**
 * Map a time-in classification to its substitute variant when the
 * record belongs to a substitute teacher.
 */
function classify_attendance(bool $isSubstitute, bool $isLate): string {
    if ($isSubstitute) {
        return $isLate ? 'Substitute Late' : 'Substitute Present';
    }
    return $isLate ? 'Late' : 'Present';
}

/**
 * Human-readable status badge class for the UI.
 */
function status_badge_class(string $status): string {
    switch ($status) {
        case 'Present':
        case 'Substitute Present':
            return 'success';
        case 'Late':
        case 'Substitute Late':
            return 'warning';
        case 'Absent':
            return 'danger';
        default:
            return 'secondary';
    }
}

/**
 * Sanitize input data.
 * 
 * @param mixed $data The data to sanitize.
 * @return mixed The sanitized data.
 */
function sanitize($data) {
    return htmlspecialchars(strip_tags($data));
}

/**
 * Generate a cryptographically secure token.
 * 
 * @param int $length The length of the token in bytes.
 * @return string The generated token.
 */
function generate_token(int $length = 32): string {
    return bin2hex(random_bytes($length));
}

/**
 * Check if an email already exists in the database.
 * 
 * @param PDO $pdo The database connection.
 * @param string $email The email to check.
 * @return bool True if the email exists, false otherwise.
 */
function email_exists(PDO $pdo, string $email): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM teachers WHERE email = ?");
    $stmt->execute([$email]);
    $result = $stmt->fetch();
    return $result['count'] > 0;
}

/**
 * Hash a password securely.
 * 
 * @param string $password The password to hash.
 * @return string The hashed password.
 */
function hash_password(string $password): string {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Verify a password against a hash.
 * 
 * @param string $password The password to verify.
 * @param string $hash The hash to verify against.
 * @return bool True if the password is correct, false otherwise.
 */
function verify_password(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

/**
 * Get the strength of a password.
 * 
 * @param string $password The password to check.
 * @return string The password strength level ('weak', 'medium', 'strong').
 */
function get_password_strength(string $password): string {
    $strength = 'weak';
    $length = strlen($password);
    $hasUpper = preg_match('/[A-Z]/', $password);
    $hasLower = preg_match('/[a-z]/', $password);
    $hasDigit = preg_match('/[0-9]/', $password);
    $hasSpecial = preg_match('/[\W]/', $password);
    
    $score = 0;
    if ($length >= 8) $score++;
    if ($length >= 12) $score++;
    if ($hasUpper) $score++;
    if ($hasLower) $score++;
    if ($hasDigit) $score++;
    if ($hasSpecial) $score++;
    
    if ($score >= 6) {
        $strength = 'strong';
    } elseif ($score >= 4) {
        $strength = 'medium';
    }
    
    return $strength;
}

/**
 * Format a date/time from timestamp.
 * 
 * @param string $timestamp The timestamp.
 * @return string The formatted date.
 */
function format_datetime(string $timestamp): string {
    return date('M j, Y, g:i A', strtotime($timestamp));
}

/**
 * Check if the teacher account is active.
 * 
 * @param string $status The account status.
 * @return bool True if the account is active or pending, false otherwise.
 */
function is_account_active(string $status): bool {
    return in_array($status, ['active', 'pending'], true);
}