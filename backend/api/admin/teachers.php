<?php
/**
 * Admin Teacher Management API
 *
 * Actions (POST JSON unless noted):
 *   list    (GET)  -> teachers with filters (status, department, search, page)
 *   get     (GET ?id=) -> single teacher with full profile + assignments
 *   create       -> add official teacher profile (optionally linking a user account by email)
 *   update       -> edit official profile fields (name, employee id, department, phone)
 *   approve      -> approve pending account (and optionally link profile data)
 *   reject       -> reject pending account (with note -> status inactive)
 *   deactivate   -> set status inactive
 *   activate     -> set status active
 *   suspend      -> set status suspended
 *   link_account -> attach an existing user account (by email) to profile data
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
require_role('admin');
$pdo = getDbConnection();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'GET' ? ($_GET['action'] ?? 'list') : (get_input()['action'] ?? '');

try {
    switch ($action) {
        /* ------------------------------------------------------------- list (GET) */
        case 'list': {
            $conditions = ['1=1'];
            $params = [];

            if (!empty($_GET['status']) && in_array($_GET['status'], ['pending', 'active', 'inactive', 'suspended'], true)) {
                $conditions[] = 't.status = ?';
                $params[] = $_GET['status'];
            }
            if (!empty($_GET['department_id'])) {
                $conditions[] = 't.department_id = ?';
                $params[] = (int) $_GET['department_id'];
            }
            if (!empty($_GET['q'])) {
                $conditions[] = "(t.email LIKE ? OR t.first_name LIKE ? OR t.last_name LIKE ? OR t.employee_id LIKE ?)";
                $like = '%' . $_GET['q'] . '%';
                array_push($params, $like, $like, $like, $like);
            }

            $where = implode(' AND ', $conditions);

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM teachers t WHERE $where");
            $stmt->execute($params);
            $total = (int) $stmt->fetchColumn();

            $page = max(1, (int) ($_GET['page'] ?? 1));
            $perPage = min(100, max(5, (int) ($_GET['per_page'] ?? 15)));
            $offset = ($page - 1) * $perPage;

            $stmt = $pdo->prepare(
                "SELECT t.id, t.email, t.status, t.employee_id, t.first_name, t.middle_name, t.last_name,
                        t.phone, t.department_id, d.name AS department_name, t.created_at, t.last_login,
                        t.approved_at, a.username AS approved_by_name
                 FROM teachers t
                 LEFT JOIN departments d ON d.id = t.department_id
                 LEFT JOIN admins a ON a.id = t.approved_by
                 WHERE $where
                 ORDER BY t.created_at DESC
                 LIMIT $perPage OFFSET $offset"
            );
            $stmt->execute($params);

            json_response([
                'success' => true,
                'data' => [
                    'teachers' => $stmt->fetchAll(),
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => (int) ceil($total / $perPage),
                ],
            ]);
        }

        /* ------------------------------------------------------------- get (GET) */
        case 'get': {
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare(
                "SELECT t.id, t.email, t.status, t.employee_id, t.first_name, t.middle_name, t.last_name,
                        t.phone, t.department_id, d.name AS department_name, t.created_at, t.last_login,
                        t.approved_at, t.email_verified
                 FROM teachers t LEFT JOIN departments d ON d.id = t.department_id
                 WHERE t.id = ?"
            );
            $stmt->execute([$id]);
            $teacher = $stmt->fetch();
            if (!$teacher) {
                json_response(['success' => false, 'message' => 'Teacher not found.'], 404);
            }

            // assignments with schedules
            $stmt = $pdo->prepare(
                "SELECT a.id, a.subject_id, a.section_id, a.room_id, a.semester, a.school_year, a.is_active,
                        sub.name AS subject_name, sec.name AS section_name, r.name AS room_name
                 FROM teacher_assignments a
                 LEFT JOIN subjects sub ON sub.id = a.subject_id
                 LEFT JOIN sections sec ON sec.id = a.section_id
                 LEFT JOIN rooms r ON r.id = a.room_id
                 WHERE a.teacher_id = ?
                 ORDER BY a.is_active DESC, a.id DESC"
            );
            $stmt->execute([$id]);

            json_response(['success' => true, 'data' => ['teacher' => $teacher, 'assignments' => $stmt->fetchAll()]]);
        }

        /* ------------------------------------------------------------- create */
        case 'create': {
            $in = get_input();
            $firstName = trim((string) ($in['first_name'] ?? ''));
            $lastName = trim((string) ($in['last_name'] ?? ''));
            $employeeId = trim((string) ($in['employee_id'] ?? ''));
            $email = strtolower(trim((string) ($in['email'] ?? '')));
            $departmentId = $in['department_id'] !== null && $in['department_id'] !== '' ? (int) $in['department_id'] : null;
            $phone = trim((string) ($in['phone'] ?? ''));
            $password = (string) ($in['password'] ?? '');
            $status = in_array($in['status'] ?? 'active', ['active', 'pending', 'inactive'], true) ? $in['status'] : 'active';

            if ($firstName === '' || $lastName === '') {
                json_response(['success' => false, 'message' => 'First and last name are required.'], 400);
            }
            if ($employeeId === '') {
                json_response(['success' => false, 'message' => 'Employee ID is required.'], 400);
            }
            if (!is_valid_email($email)) {
                json_response(['success' => false, 'message' => 'A valid email address is required.'], 400);
            }
            if (strlen($password) < 8) {
                json_response(['success' => false, 'message' => 'Password must be at least 8 characters.'], 400);
            }

            $stmt = $pdo->prepare("SELECT id FROM teachers WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                json_response(['success' => false, 'message' => 'A teacher account with this email already exists.'], 409);
            }
            $stmt = $pdo->prepare("SELECT id FROM teachers WHERE employee_id = ? AND employee_id IS NOT NULL AND employee_id <> ''");
            $stmt->execute([$employeeId]);
            if ($stmt->fetch()) {
                json_response(['success' => false, 'message' => 'This Employee ID is already assigned to another teacher.'], 409);
            }

            $stmt = $pdo->prepare(
                "INSERT INTO teachers (email, password, department_id, status, first_name, middle_name, last_name, employee_id, phone, profile_completed, approved_by, approved_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, CASE WHEN ? = 'active' THEN NOW() ELSE NULL END)"
            );
            $stmt->execute([
                $email, hash_password($password), $departmentId, $status,
                $firstName, trim((string) ($in['middle_name'] ?? '')) ?: null, $lastName,
                $employeeId, $phone ?: null, $adminId, $status,
            ]);
            $id = (int) $pdo->lastInsertId();

            audit_log($pdo, 'admin', $adminId, 'teacher.create', 'teacher', $id, "Created teacher profile $firstName $lastName ($employeeId)");

            json_response(['success' => true, 'message' => 'Teacher profile created.', 'data' => ['id' => $id]], 201);
        }

        /* ------------------------------------------------------------- update */
        case 'update': {
            $in = get_input();
            $id = (int) ($in['id'] ?? 0);

            $stmt = $pdo->prepare("SELECT id, status FROM teachers WHERE id = ?");
            $stmt->execute([$id]);
            $teacher = $stmt->fetch();
            if (!$teacher) {
                json_response(['success' => false, 'message' => 'Teacher not found.'], 404);
            }

            $fields = [];
            $params = [];

            foreach (['first_name', 'middle_name', 'last_name', 'phone'] as $field) {
                if (array_key_exists($field, $in)) {
                    $fields[] = "$field = ?";
                    $params[] = trim((string) $in[$field]) ?: null;
                }
            }
            if (array_key_exists('employee_id', $in)) {
                $employeeId = trim((string) $in['employee_id']);
                if ($employeeId !== '') {
                    $stmt = $pdo->prepare("SELECT id FROM teachers WHERE employee_id = ? AND id <> ?");
                    $stmt->execute([$employeeId, $id]);
                    if ($stmt->fetch()) {
                        json_response(['success' => false, 'message' => 'This Employee ID is already assigned to another teacher.'], 409);
                    }
                }
                $fields[] = "employee_id = ?";
                $params[] = $employeeId ?: null;
            }
            if (array_key_exists('department_id', $in)) {
                $fields[] = "department_id = ?";
                $params[] = $in['department_id'] !== null && $in['department_id'] !== '' ? (int) $in['department_id'] : null;
            }
            if (array_key_exists('email', $in)) {
                $email = strtolower(trim((string) $in['email']));
                if (!is_valid_email($email)) {
                    json_response(['success' => false, 'message' => 'Invalid email address.'], 400);
                }
                $stmt = $pdo->prepare("SELECT id FROM teachers WHERE email = ? AND id <> ?");
                $stmt->execute([$email, $id]);
                if ($stmt->fetch()) {
                    json_response(['success' => false, 'message' => 'Another account already uses this email.'], 409);
                }
                $fields[] = "email = ?";
                $params[] = $email;
            }
            if (!empty($in['password'])) {
                if (strlen((string) $in['password']) < 8) {
                    json_response(['success' => false, 'message' => 'Password must be at least 8 characters.'], 400);
                }
                $fields[] = "password = ?";
                $params[] = hash_password((string) $in['password']);
            }

            if (!$fields) {
                json_response(['success' => false, 'message' => 'Nothing to update.'], 400);
            }

            // If the profile becomes complete, mark it and set approved when still pending
            $fields[] = "profile_completed = 1";

            $params[] = $id;
            $stmt = $pdo->prepare("UPDATE teachers SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($params);

            audit_log($pdo, 'admin', $adminId, 'teacher.update', 'teacher', $id, 'Updated teacher profile: ' . implode(', ', array_map(fn($f) => explode(' =', $f)[0], $fields)));

            json_response(['success' => true, 'message' => 'Teacher profile updated.']);
        }

        /* ------------------------------------------------------------- approve */
        case 'approve': {
            $in = get_input();
            $id = (int) ($in['id'] ?? 0);

            $stmt = $pdo->prepare("SELECT id, email, status, first_name, last_name, employee_id FROM teachers WHERE id = ?");
            $stmt->execute([$id]);
            $teacher = $stmt->fetch();
            if (!$teacher) {
                json_response(['success' => false, 'message' => 'Teacher not found.'], 404);
            }
            if ($teacher['status'] !== 'pending') {
                json_response(['success' => false, 'message' => 'Only pending accounts can be approved.'], 400);
            }

            $fields = ["status = 'active'", "approved_by = ?", "approved_at = NOW()"];
            $params = [$adminId];

            // Optional profile data provided at approval time
            foreach (['first_name', 'middle_name', 'last_name'] as $f) {
                if (!empty($in[$f])) {
                    $fields[] = "$f = ?";
                    $params[] = trim((string) $in[$f]);
                }
            }
            if (!empty($in['employee_id'])) {
                $employeeId = trim((string) $in['employee_id']);
                $stmt = $pdo->prepare("SELECT id FROM teachers WHERE employee_id = ? AND id <> ?");
                $stmt->execute([$employeeId, $id]);
                if ($stmt->fetch()) {
                    json_response(['success' => false, 'message' => 'This Employee ID is already assigned to another teacher.'], 409);
                }
                $fields[] = "employee_id = ?";
                $params[] = $employeeId;
            }

            $params[] = $id;
            $stmt = $pdo->prepare("UPDATE teachers SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($params);

            audit_log($pdo, 'admin', $adminId, 'teacher.approve', 'teacher', $id, "Approved teacher account {$teacher['email']}");
            auth_log($pdo, 'teacher', $id, true, $teacher['email'], 'account_approved');

            json_response(['success' => true, 'message' => 'Teacher account approved and activated.']);
        }

        /* ------------------------------------------------------------- reject */
        case 'reject': {
            $in = get_input();
            $id = (int) ($in['id'] ?? 0);
            $note = trim((string) ($in['note'] ?? ''));

            $stmt = $pdo->prepare("SELECT id, email, status FROM teachers WHERE id = ?");
            $stmt->execute([$id]);
            $teacher = $stmt->fetch();
            if (!$teacher) {
                json_response(['success' => false, 'message' => 'Teacher not found.'], 404);
            }
            if ($teacher['status'] !== 'pending') {
                json_response(['success' => false, 'message' => 'Only pending accounts can be rejected.'], 400);
            }

            $stmt = $pdo->prepare("UPDATE teachers SET status = 'inactive', deactivated_by = ?, deactivated_at = NOW() WHERE id = ?");
            $stmt->execute([$adminId, $id]);

            audit_log($pdo, 'admin', $adminId, 'teacher.reject', 'teacher', $id, "Rejected pending account {$teacher['email']}" . ($note !== '' ? " — $note" : ''));

            json_response(['success' => true, 'message' => 'Registration rejected. The account has been deactivated.']);
        }

        /* ------------------------------------------------------------- status changes */
        case 'deactivate':
        case 'activate':
        case 'suspend': {
            $in = get_input();
            $id = (int) ($in['id'] ?? 0);
            $status = $action === 'activate' ? 'active' : ($action === 'deactivate' ? 'inactive' : 'suspended');

            $stmt = $pdo->prepare("SELECT id, email FROM teachers WHERE id = ?");
            $stmt->execute([$id]);
            if (!$stmt->fetch()) {
                json_response(['success' => false, 'message' => 'Teacher not found.'], 404);
            }

            $stmt = $pdo->prepare("UPDATE teachers SET status = ?, deactivated_by = ?, deactivated_at = ? WHERE id = ?");
            $stmt->execute([$status, $status === 'active' ? null : $adminId, $status === 'active' ? null : date('Y-m-d H:i:s'), $id]);

            audit_log($pdo, 'admin', $adminId, "teacher.$action", 'teacher', $id, "Teacher account set to $status");

            json_response(['success' => true, 'message' => "Teacher account $status."]);
        }

        default:
            json_response(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (PDOException $e) {
    error_log('admin teachers error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'A database error occurred.'], 500);
}
