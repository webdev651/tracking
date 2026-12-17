<?php
/**
 * Teacher Account Update Backend
 *
 * Handles permitted teacher account updates: email change.
 * Requires the current password, stores a hashed verification token,
 * and audits the change. Administrators own all other profile fields.
 */

require_once __DIR__ . '/_bootstrap.php';

$teacherId = require_auth();
require_csrf();

$input = get_input();
$response = ['success' => false, 'message' => ''];

$newEmail = strtolower(trim($input['email'] ?? ''));
$currentPassword = (string) ($input['current_password'] ?? '');

if (!empty($newEmail) && !is_valid_email($newEmail)) {
    $response['message'] = 'Please enter a valid email address.';
    echo json_encode($response);
    exit;
}

if ($newEmail === '' || $currentPassword === '') {
    $response['message'] = 'New email and current password are required.';
    echo json_encode($response);
    exit;
}

try {
    $pdo = getDbConnection();

    // Confirm identity with the current password
    $stmt = $pdo->prepare("SELECT id, email, password FROM teachers WHERE id = ?");
    $stmt->execute([$teacherId]);
    $teacher = $stmt->fetch();

    if (!$teacher || !verify_password($currentPassword, $teacher['password'])) {
        $response['message'] = 'Current password is incorrect.';
        echo json_encode($response);
        exit;
    }

    if ($newEmail === $teacher['email']) {
        $response['message'] = 'This is already your current email address.';
        echo json_encode($response);
        exit;
    }

    // Uniqueness check
    $stmt = $pdo->prepare("SELECT id FROM teachers WHERE email = ? AND id != ?");
    $stmt->execute([$newEmail, $teacherId]);
    if ($stmt->fetch()) {
        $response['message'] = 'This email is already registered by another teacher.';
        echo json_encode($response);
        exit;
    }

    $pdo->beginTransaction();

    // Update the email and flag it unverified until confirmed
    $stmt = $pdo->prepare("UPDATE teachers SET email = ?, email_verified = 0 WHERE id = ?");
    $stmt->execute([$newEmail, $teacherId]);
    $_SESSION['teacher_email'] = $newEmail;

    // Invalidate previous verification tokens and store a HASHED token
    $pdo->prepare("UPDATE email_verification_tokens SET used = 1 WHERE teacher_id = ? AND used = 0")->execute([$teacherId]);

    $token = generate_token(32);
    $tokenHash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));

    $stmt = $pdo->prepare(
        "INSERT INTO email_verification_tokens (teacher_id, token, expires_at) VALUES (?, ?, ?)"
    );
    $stmt->execute([$teacherId, $tokenHash, $expiresAt]);

    $pdo->commit();

    audit_log($pdo, 'teacher', $teacherId, 'teacher.email_change', 'teacher', $teacherId, 'Email changed from ' . $teacher['email'] . ' to ' . $newEmail);
    auth_log($pdo, 'teacher', $teacherId, true, $newEmail, 'email_changed');

    $response['success'] = true;
    $response['message'] = 'Email updated successfully. Verification is pending — use the "Verify" link if provided by the administration, or simply log in with the new email.';
    echo json_encode($response);
    exit;

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Update account error: " . $e->getMessage());
    $response['message'] = 'A database error occurred. Please try again later.';
    echo json_encode($response);
}
