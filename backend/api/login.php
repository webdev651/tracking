<?php
/**
 * Teacher Login Backend
 *
 * Handles teacher authentication with credential validation,
 * account status checking, and secure session creation.
 */

require_once __DIR__ . '/_bootstrap.php';

$response = ['success' => false, 'message' => '', 'redirect' => ''];

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Invalid request method.';
    echo json_encode($response);
    exit;
}

// CSRF protection for state-changing request
require_csrf();

$input = get_input();

// Get and sanitize input data
$email = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';
$remember = isset($input['remember']) ? (bool)$input['remember'] : false;

// Validate input
if (empty($email)) {
    $response['message'] = 'Email address is required.';
    echo json_encode($response);
    exit;
}

if (empty($password)) {
    $response['message'] = 'Password is required.';
    echo json_encode($response);
    exit;
}

// Connect to database
try {
    $pdo = getDbConnection();

    // Brute-force protection: lockout after repeated failures from the same email + IP
    $maxAttempts = (int) get_setting($pdo, 'login_max_attempts', '5');
    $lockoutMinutes = (int) get_setting($pdo, 'login_lockout_minutes', '15');
    if (is_login_locked_out($pdo, $email, $maxAttempts, $lockoutMinutes)) {
        $response['message'] = "Too many failed login attempts. Please try again in {$lockoutMinutes} minutes.";
        echo json_encode($response);
        exit;
    }

    // Prepare statement to prevent SQL injection
    $stmt = $pdo->prepare("SELECT id, email, password, department_id, status, email_verified FROM teachers WHERE email = ?");
    $stmt->execute([$email]);
    $teacher = $stmt->fetch();

    if ($teacher && verify_password($password, $teacher['password'])) {
        // Password verified

        // Check account status
        if ($teacher['status'] === 'pending') {
            auth_log($pdo, 'teacher', (int)$teacher['id'], false, $email, 'login_blocked_pending');
            $response['message'] = 'Your account is pending administrator approval. Please wait for approval to log in.';
            echo json_encode($response);
            exit;
        }

        if ($teacher['status'] === 'inactive') {
            auth_log($pdo, 'teacher', (int)$teacher['id'], false, $email, 'login_blocked_inactive');
            $response['message'] = 'Your account is inactive. Please contact administration.';
            echo json_encode($response);
            exit;
        }

        if ($teacher['status'] === 'suspended') {
            auth_log($pdo, 'teacher', (int)$teacher['id'], false, $email, 'login_blocked_suspended');
            $response['message'] = 'Your account has been suspended. Please contact administration.';
            echo json_encode($response);
            exit;
        }

        if ($teacher['status'] === 'active') {
            // Update last login timestamp
            $stmt = $pdo->prepare("UPDATE teachers SET last_login = NOW() WHERE id = ?");
            $stmt->execute([$teacher['id']]);

            // Log in the teacher
            login_teacher(
                (int)$teacher['id'],
                $teacher['email'],
                $teacher['status'],
                $teacher['department_id'] !== null ? (int)$teacher['department_id'] : null
            );

            auth_log($pdo, 'teacher', (int)$teacher['id'], true, $email, 'login_success');
            audit_log($pdo, 'teacher', (int)$teacher['id'], 'teacher.login', 'teacher', (int)$teacher['id'], 'Teacher logged in');

            $response['success'] = true;
            $response['message'] = 'Login successful!';
            $response['redirect'] = 'dashboard.php';
            $response['csrf_token'] = get_csrf_token();
            echo json_encode($response);
            exit;
        }
    } else {
        // Invalid credentials - generic message to prevent email enumeration
        auth_log($pdo, 'teacher', $teacher['id'] ?? null, false, $email, 'login_failed');
        $response['message'] = 'Invalid email or password.';
    }

    echo json_encode($response);

} catch (PDOException $e) {
    error_log("Login error: " . $e->getMessage());
    $response['message'] = 'A database error occurred. Please try again later.';
    echo json_encode($response);
}
