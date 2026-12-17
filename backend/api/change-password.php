<?php
/**
 * Teacher Change Password Backend
 *
 * Handles password changes with current password verification.
 * Invalidate existing password reset tokens after successful change.
 */

require_once __DIR__ . '/_bootstrap.php';

$teacherId = require_auth();
require_csrf();

$input = get_input();
$teacherId = get_teacher_id();

$response = ['success' => false, 'message' => ''];

$currentPassword = $input['current_password'] ?? '';
$newPassword = $input['new_password'] ?? '';
$confirmNewPassword = $input['confirm_new_password'] ?? '';

// Validate input
if (empty($currentPassword)) {
    $response['message'] = 'Current password is required.';
    echo json_encode($response);
    exit;
}

if (empty($newPassword)) {
    $response['message'] = 'New password is required.';
    echo json_encode($response);
    exit;
}

if (strlen($newPassword) < 8) {
    $response['message'] = 'New password must be at least 8 characters long.';
    echo json_encode($response);
    exit;
}

if ($newPassword !== $confirmNewPassword) {
    $response['message'] = 'New passwords do not match.';
    echo json_encode($response);
    exit;
}

// Connect to database
try {
    $pdo = getDbConnection();

    // Get current teacher's password hash
    $stmt = $pdo->prepare("SELECT password FROM teachers WHERE id = ?");
    $stmt->execute([$teacherId]);
    $teacher = $stmt->fetch();

    if (!$teacher) {
        $response['message'] = 'Teacher not found.';
        echo json_encode($response);
        exit;
    }

    // Verify current password
    if (!verify_password($currentPassword, $teacher['password'])) {
        $response['message'] = 'Current password is incorrect.';
        echo json_encode($response);
        exit;
    }

    // Hash the new password securely
    $hashedNewPassword = hash_password($newPassword);

    // Update the password in the database
    $stmt = $pdo->prepare("UPDATE teachers SET password = ? WHERE id = ?");
    $stmt->execute([$hashedNewPassword, $teacherId]);

    // Invalidate all password reset tokens for this teacher
    $stmt = $pdo->prepare("UPDATE password_reset_tokens SET used = 1 WHERE teacher_id = ? AND used = 0");
    $stmt->execute([$teacherId]);

    audit_log($pdo, 'teacher', $teacherId, 'teacher.password_change', 'teacher', $teacherId, 'Teacher changed own password');
    auth_log($pdo, 'teacher', $teacherId, true, null, 'password_changed');

    $response['success'] = true;
    $response['message'] = 'Password changed successfully!';
    echo json_encode($response);

} catch (PDOException $e) {
    error_log("Change password error: " . $e->getMessage());
    $response['message'] = 'A database error occurred. Please try again later.';
    echo json_encode($response);
}
