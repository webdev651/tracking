<?php
/**
 * Password Reset Backend
 *
 * Secure token flow:
 *   1. POST {email}                     -> generates a single-use token,
 *      stores ONLY its SHA-256 hash, and emails the reset link through
 *      the MailService (SMTP when configured, local outbox fallback).
 *   2. GET  ?token=...                  -> validates a token (hash lookup).
 *   3. POST {token,newPassword,...}     -> sets the new password, marks
 *      the token used (hash lookup, single use, expiry), sends a
 *      confirmation email and writes audit entries.
 *
 * Enumeration protection: the response for a reset request is identical
 * whether or not the email exists.
 */

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../includes/lib/mailer.php';

const RESET_TOKEN_MINUTES = 120;

$response = ['success' => false, 'message' => ''];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['POST', 'GET'], true)) {
    $response['message'] = 'Invalid request method.';
    echo json_encode($response);
    exit;
}

/* ---------------------------------------------------------------- POST */
if ($method === 'POST') {
    $input = get_input();
    $email = strtolower(trim($input['email'] ?? ''));

    // --- Confirm reset: set a new password using a token ---
    if (!empty($input['newPassword']) && !empty($input['token'])) {
        $newPassword = (string) $input['newPassword'];
        $confirmNewPassword = (string) ($input['confirmNewPassword'] ?? '');
        $token = (string) $input['token'];
        $tokenHash = hash('sha256', $token);

        if (strlen($newPassword) < 8) {
            $response['message'] = 'Password must be at least 8 characters long.';
            echo json_encode($response);
            exit;
        }
        if ($newPassword !== $confirmNewPassword) {
            $response['message'] = 'Passwords do not match.';
            echo json_encode($response);
            exit;
        }

        try {
            $pdo = getDbConnection();
            $stmt = $pdo->prepare(
                "SELECT trt.teacher_id, trt.expires_at, trt.used, t.status, t.email
                 FROM password_reset_tokens trt
                 JOIN teachers t ON trt.teacher_id = t.id
                 WHERE trt.token = ? AND trt.used = 0"
            );
            $stmt->execute([$tokenHash]);
            $resetToken = $stmt->fetch();

            if (!$resetToken) {
                $response['message'] = 'Invalid or already used reset token.';
                echo json_encode($response);
                exit;
            }
            if (strtotime($resetToken['expires_at']) < time()) {
                $response['message'] = 'This reset link has expired. Please request a new one.';
                echo json_encode($response);
                exit;
            }

            $stmt = $pdo->prepare("UPDATE teachers SET password = ? WHERE id = ?");
            $stmt->execute([hash_password($newPassword), $resetToken['teacher_id']]);

            $stmt = $pdo->prepare("UPDATE password_reset_tokens SET used = 1 WHERE token = ?");
            $stmt->execute([$tokenHash]);

            audit_log($pdo, 'teacher', (int) $resetToken['teacher_id'], 'teacher.password_reset', 'teacher', (int) $resetToken['teacher_id'], 'Password reset via token');
            auth_log($pdo, 'teacher', (int) $resetToken['teacher_id'], true, $resetToken['email'], 'password_reset');

            // Best-effort confirmation email (never blocks the reset)
            $mail = new MailService();
            $tpl = MailService::passwordChangedTemplate('Teacher', date('M j, Y g:i A'));
            $mail->send($resetToken['email'], 'Your password was changed — QR Attendance System', $tpl['html'], $tpl['text']);

            $response['success'] = true;
            $response['message'] = 'Password has been reset successfully! You can now log in.';
            echo json_encode($response);
            exit;
        } catch (PDOException $e) {
            error_log("Reset confirm error: " . $e->getMessage());
            $response['message'] = 'A database error occurred. Please try again later.';
            echo json_encode($response);
            exit;
        }
    }

    // --- Forgot password: request a token ---
    if ($email === '') {
        $response['message'] = 'Email address is required.';
        echo json_encode($response);
        exit;
    }
    if (!is_valid_email($email)) {
        $response['message'] = 'Please enter a valid email address.';
        echo json_encode($response);
        exit;
    }

    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("SELECT id, email FROM teachers WHERE email = ?");
        $stmt->execute([$email]);
        $teacher = $stmt->fetch();

        if ($teacher) {
            $token = generate_token(32);
            $tokenHash = hash('sha256', $token);
            $expiresAt = date('Y-m-d H:i:s', strtotime('+' . RESET_TOKEN_MINUTES . ' minutes'));

            // invalidate previous unused tokens for this account
            $pdo->prepare("UPDATE password_reset_tokens SET used = 1 WHERE teacher_id = ? AND used = 0")->execute([$teacher['id']]);

            $stmt = $pdo->prepare("INSERT INTO password_reset_tokens (teacher_id, token, expires_at, used) VALUES (?, ?, ?, 0)");
            $stmt->execute([$teacher['id'], $tokenHash, $expiresAt]);

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $link = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/tracking/frontend/reset-password.html?token=' . $token;

            $mail = new MailService();
            $tpl = MailService::passwordResetTemplate('Teacher', $link, RESET_TOKEN_MINUTES);
            $result = $mail->send($email, 'Password reset — QR Attendance System', $tpl['html'], $tpl['text']);

            audit_log($pdo, 'teacher', (int) $teacher['id'], 'teacher.password_reset_requested', 'teacher', (int) $teacher['id'],
                'Password reset requested for ' . $email . '; delivery transport=' . $result['transport'] . ($result['sent'] ? ' (sent)' : ' (fallback)'));
        }

        // Same message either way — prevents email enumeration. The outbox
        // fallback (and its limitation) is documented in KNOWN_LIMITATIONS.md.
        $response['success'] = true;
        $response['message'] = 'If that email is registered, a password reset link has been sent. If you cannot access email, contact the administration office.';
        echo json_encode($response);
    } catch (PDOException $e) {
        error_log("Forgot password error: " . $e->getMessage());
        $response['message'] = 'A database error occurred. Please try again later.';
        echo json_encode($response);
    }
    exit;
}

/* ---------------------------------------------------------------- GET */
$token = $_GET['token'] ?? '';
if ($token === '') {
    $response['message'] = 'Invalid reset token.';
    echo json_encode($response);
    exit;
}

try {
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        "SELECT trt.teacher_id, trt.expires_at, trt.used, t.status, t.email
         FROM password_reset_tokens trt
         JOIN teachers t ON trt.teacher_id = t.id
         WHERE trt.token = ? AND trt.used = 0"
    );
    $stmt->execute([hash('sha256', $token)]);
    $resetToken = $stmt->fetch();

    if (!$resetToken) {
        $response['message'] = 'Invalid or already used reset token.';
        echo json_encode($response);
        exit;
    }
    if (strtotime($resetToken['expires_at']) < time()) {
        $response['message'] = 'This reset link has expired. Please request a new one.';
        echo json_encode($response);
        exit;
    }

    $response['success'] = true;
    $response['teacher_id'] = $resetToken['teacher_id'];
    $response['email'] = $resetToken['email'];
    $response['status'] = $resetToken['status'];
    echo json_encode($response);
} catch (PDOException $e) {
    error_log("Reset password form error: " . $e->getMessage());
    $response['message'] = 'A database error occurred. Please try again later.';
    echo json_encode($response);
}
exit;
