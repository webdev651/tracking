<?php
/**
 * Check Authentication Status API Endpoint
 *
 * Returns the authentication status and user data for protected pages.
 * Used by teacher pages to check the session and populate account info.
 * Also surfaces the CSRF token for state-changing requests.
 */

require_once __DIR__ . '/_bootstrap.php';

$response = [
    'success' => false,
    'message' => '',
    'data' => [
        'authenticated' => false,
        'user' => null,
    ],
];

if (!is_authenticated()) {
    $response['data']['csrf_token'] = ensure_csrf_token();
    $response['message'] = 'No active session.';
    echo json_encode($response);
    exit;
}

$teacherId = get_teacher_id();

try {
    $pdo = getDbConnection();

    $stmt = $pdo->prepare(
        "SELECT t.id, t.email, t.status, t.created_at, t.last_login, t.department_id,
                t.first_name, t.middle_name, t.last_name, t.employee_id, t.phone,
                d.name as department_name
         FROM teachers t
         LEFT JOIN departments d ON t.department_id = d.id
         WHERE t.id = ?"
    );
    $stmt->execute([$teacherId]);
    $teacher = $stmt->fetch();

    if (!$teacher) {
        $response['message'] = 'Teacher record not found.';
        echo json_encode($response);
        exit;
    }

    $user = [
        'id' => $teacher['id'],
        'email' => $teacher['email'],
        'status' => $teacher['status'],
        'first_name' => $teacher['first_name'],
        'middle_name' => $teacher['middle_name'],
        'last_name' => $teacher['last_name'],
        'employee_id' => $teacher['employee_id'],
        'phone' => $teacher['phone'],
        'department_id' => $teacher['department_id'],
        'department_name' => $teacher['department_name'] ?? 'Not assigned',
        'created_at' => $teacher['created_at'],
        'last_login' => $teacher['last_login'],
        'profile_completed' => !empty($teacher['first_name']) && !empty($teacher['last_name']) && !empty($teacher['employee_id']),
    ];

    $response['success'] = true;
    $response['message'] = 'Authentication verified.';
    $response['data'] = [
        'authenticated' => true,
        'user' => $user,
        'csrf_token' => get_csrf_token(),
    ];

    echo json_encode($response);

} catch (PDOException $e) {
    error_log("Check auth error: " . $e->getMessage());
    $response['success'] = false;
    $response['message'] = 'A database error occurred. Please try again later.';
    echo json_encode($response);
}