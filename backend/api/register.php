<?php
/**
 * Teacher Registration Backend
 *
 * Handles teacher registration with validation, email checking,
 * department selection, and secure password hashing.
 */

require_once __DIR__ . '/_bootstrap.php';

// Initialize response
$response = ['success' => false, 'message' => '', 'errors' => []];

// CSRF protection for state-changing request
// require_csrf();

try {
    $pdo = getDbConnection();

    // Check if request method is POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $response['message'] = 'Invalid request method.';
        echo json_encode($response);
        exit;
    }

    // Registration can be disabled by the administrator
    if (get_setting($pdo, 'registration_enabled', '1') !== '1') {
        $response['message'] = 'Teacher registration is currently disabled. Please contact the administration office.';
        echo json_encode($response);
        exit;
    }

    $input = get_input();

    // Get and sanitize input data
    $email = strtolower(trim($input['email'] ?? ''));
    $departmentId = isset($input['department_id']) ? (int)$input['department_id'] : null;
    $password = $input['password'] ?? '';
    $confirmPassword = $input['confirm_password'] ?? '';

    // Initialize error array
    $errors = [];

    // Validate email
    if (empty($email)) {
        $errors['email'] = 'Email address is required.';
    } elseif (!is_valid_email($email)) {
        $errors['email'] = 'Please enter a valid email address.';
    } elseif (email_exists($pdo, $email)) {
        $errors['email'] = 'This email is already registered.';
    }

    // Validate department
    if ($departmentId === null || $departmentId <= 0) {
        $errors['department'] = 'Please select a department.';
    } else {
        // Verify department exists and is active
        $stmt = $pdo->prepare("SELECT is_active FROM departments WHERE id = ?");
        $stmt->execute([$departmentId]);
        $dept = $stmt->fetch();
        if (!$dept || $dept['is_active'] !== 1) {
            $errors['department'] = 'Selected department is not available.';
            $departmentId = null;
        }
    }

    // Validate password
    if (empty($password)) {
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters long.';
    }

    // Validate password confirmation
    if (empty($confirmPassword)) {
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    // Validate password strength
    if (!empty($password) && strlen($password) >= 8) {
        $strength = get_password_strength($password);
        if ($strength === 'weak') {
            $errors['password'] = 'Password is too weak. Please use at least 6 of: uppercase, lowercase, numbers, special characters, and minimum 8 characters.';
        }
    }

    // If there are errors, return them
    if (!empty($errors)) {
        $response['success'] = false;
        $response['errors'] = $errors;
        $response['message'] = 'Please fix the errors below.';
        echo json_encode($response);
        exit;
    }

    // Hash the password securely
    $hashedPassword = hash_password($password);

    // Create the teacher account with PENDING status until an administrator approves it
    $stmt = $pdo->prepare(
        "INSERT INTO teachers (email, password, department_id, status, email_verified)
         VALUES (?, ?, ?, 'pending', 0)"
    );
    $stmt->execute([$email, $hashedPassword, $departmentId]);

    $teacherId = (int) $pdo->lastInsertId();

    audit_log($pdo, 'teacher', $teacherId, 'teacher.register', 'teacher', $teacherId,
        'New teacher registration submitted: ' . $email);

    $response['success'] = true;
    $response['message'] = 'Registration submitted! Your account is pending administrator approval. You will be able to log in once an administrator approves your account.';
    $response['teacher_id'] = $teacherId;
    echo json_encode($response);

} catch (PDOException $e) {
    error_log("Registration error: " . $e->getMessage());
    $response['success'] = false;
    $response['message'] = 'A database error occurred. Please try again later.';
    echo json_encode($response);
}
