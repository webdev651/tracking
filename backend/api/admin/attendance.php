<?php
/**
 * Admin Attendance API — monitoring, corrections, approvals, manual ops.
 *
 * GET  ?action=list      -> attendance records with filters + pagination
 *      filters: q, status(classification), department_id, teacher_id, subject_id,
 *               section_id, room_id, from, to, page, per_page, sort, dir
 * GET  ?action=logs      -> scan activity log (attendance_logs)
 * GET  ?action=pending_corrections
 * GET  ?action=run_absences   -> trigger absence processing (same as cron)
 * GET  ?action=run_timeouts   -> trigger auto time-out processing (same as cron)
 * POST action=correct    {attendance_id, status, time_in, time_out, reason}  -> creates pending correction
 * POST action=approve_correction   {correction_id} -> applies the correction (writes history)
 * POST action=reject_correction    {correction_id}
 * POST action=manual_record {teacher_id, schedule_id?, status, time_in, time_out?, reason}
 *                                 -> admin inserts a manual attendance row (audited)
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'GET' ? ($_GET['action'] ?? 'list') : ($in['action'] ?? '');

// Role-based access (Feature #56): viewing is open to all admin roles;
// mutations require admin; cron triggers require operator or higher.
const STATUSES = ['Present', 'Late', 'Absent', 'Substitute Present', 'Substitute Late'];

$readOnlyActions = ['list', 'logs', 'pending_corrections'];
if (in_array($action, $readOnlyActions, true)) {
    require_role('operator');
} elseif (in_array($action, ['run_absences', 'run_timeouts', 'correct'], true)) {
    require_role('operator'); // authorized attendance operations for operators
} else {
    require_role('admin'); // approve/reject/manual record are admin-level
}

try {
    /* ------------------------------------------------------------- list (GET) */
    if ($action === 'list') {
        $conditions = ["ar.record_type = 'attendance'"];
        $params = [];

        if (!empty($_GET['q'])) {
            $like = '%' . $_GET['q'] . '%';
            $conditions[] = "(CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) LIKE ? OR t.email LIKE ? OR t.employee_id LIKE ?)";
            array_push($params, $like, $like, $like);
        }
        if (!empty($_GET['status']) && in_array($_GET['status'], STATUSES, true)) {
            $conditions[] = 'ar.classification = ?';
            $params[] = $_GET['status'];
        }
        foreach (['department_id' => 't.department_id', 'teacher_id' => 'ar.teacher_id', 'subject_id' => 'ar.subject_id', 'section_id' => 'ar.section_id', 'room_id' => 'ar.room_id'] as $param => $col) {
            if (!empty($_GET[$param])) {
                $conditions[] = "$col = ?";
                $params[] = (int) $_GET[$param];
            }
        }
        if (!empty($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'])) {
            $conditions[] = 'ar.attendance_date >= ?';
            $params[] = $_GET['from'];
        }
        if (!empty($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'])) {
            $conditions[] = 'ar.attendance_date <= ?';
            $params[] = $_GET['to'];
        }

        $where = implode(' AND ', $conditions);

        $sortMap = [
            'date' => 'ar.attendance_date', 'teacher' => 'teacher_name', 'status' => 'ar.classification',
            'time_in' => 'ar.time_in', 'subject' => 'sub_name',
        ];
        $sort = $sortMap[$_GET['sort'] ?? 'date'] ?? 'ar.attendance_date';
        $dir = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_records ar JOIN teachers t ON t.id = ar.teacher_id WHERE $where");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(200, max(5, (int) ($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare(
            "SELECT ar.id, ar.attendance_date, ar.time_in, ar.time_out, ar.time_out_source,
                    ar.classification, ar.status, ar.distance_meters, ar.gps_accuracy, ar.is_substitute,
                    ar.auto_timeout,
                    t.id AS teacher_id, t.employee_id, CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name,
                    d.name AS department_name, sub.name AS subject_name, sec.name AS section_name, r.name AS room_name
             FROM attendance_records ar
             JOIN teachers t ON t.id = ar.teacher_id
             LEFT JOIN departments d ON d.id = t.department_id
             LEFT JOIN subjects sub ON sub.id = ar.subject_id
             LEFT JOIN sections sec ON sec.id = ar.section_id
             LEFT JOIN rooms r ON r.id = ar.room_id
             WHERE $where
             ORDER BY $sort $dir, ar.scan_timestamp DESC
             LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        json_response([
            'success' => true,
            'data' => [
                'records' => $rows, 'total' => $total, 'page' => $page,
                'per_page' => $perPage, 'total_pages' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    /* ------------------------------------------------------------- scan logs */
    if ($action === 'logs') {
        $conditions = ['1=1'];
        $params = [];
        if (!empty($_GET['result']) && $_GET['result'] !== 'all') {
            $conditions[] = 'al.validation_result = ?';
            $params[] = $_GET['result'];
        }
        if (!empty($_GET['q'])) {
            $like = '%' . $_GET['q'] . '%';
            $conditions[] = "(CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) LIKE ? OR t.email LIKE ?)";
            array_push($params, $like, $like);
        }
        $where = implode(' AND ', $conditions);
        $stmt = $pdo->prepare(
            "SELECT al.*, CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name, t.employee_id
             FROM attendance_logs al JOIN teachers t ON t.id = al.teacher_id
             WHERE $where ORDER BY al.scan_timestamp DESC LIMIT 150"
        );
        $stmt->execute($params);
        json_response(['success' => true, 'data' => ['logs' => $stmt->fetchAll()]]);
    }

    /* ------------------------------------------------------------- pending corrections */
    if ($action === 'pending_corrections') {
        $stmt = $pdo->query(
            "SELECT ac.*, ar.attendance_date, ar.time_in AS current_time_in, ar.time_out AS current_time_out,
                    ar.classification AS current_status,
                    CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name, t.employee_id,
                    sub.name AS subject_name, sec.name AS section_name,
                    ru.username AS requested_by_name
             FROM attendance_corrections ac
             JOIN attendance_records ar ON ar.id = ac.attendance_id
             JOIN teachers t ON t.id = ar.teacher_id
             LEFT JOIN subjects sub ON sub.id = ar.subject_id
             LEFT JOIN sections sec ON sec.id = ar.section_id
             LEFT JOIN admins ru ON ru.id = ac.requested_by
             WHERE ac.approved_by IS NULL
             ORDER BY ac.created_at DESC"
        );
        json_response(['success' => true, 'data' => ['corrections' => $stmt->fetchAll()]]);
    }

    /* ------------------------------------------------------------- correct (create correction) */
    if ($action === 'correct') {
        $attendanceId = (int) ($in['attendance_id'] ?? 0);
        $newStatus = (string) ($in['status'] ?? '');
        $timeIn = trim((string) ($in['time_in'] ?? ''));
        $timeOut = trim((string) ($in['time_out'] ?? ''));
        $reason = trim((string) ($in['reason'] ?? ''));

        if ($reason === '') {
            json_response(['success' => false, 'message' => 'A reason for the correction is required.'], 400);
        }
        if ($newStatus !== '' && !in_array($newStatus, STATUSES, true)) {
            json_response(['success' => false, 'message' => 'Invalid status value.'], 400);
        }
        foreach ([['time_in', $timeIn], ['time_out', $timeOut]] as [$f, $v]) {
            if ($v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $v)) {
                json_response(['success' => false, 'message' => "$f must be YYYY-MM-DD HH:MM."], 400);
            }
        }

        $stmt = $pdo->prepare("SELECT * FROM attendance_records WHERE id = ? AND record_type = 'attendance'");
        $stmt->execute([$attendanceId]);
        $record = $stmt->fetch();
        if (!$record) {
            json_response(['success' => false, 'message' => 'Attendance record not found.'], 404);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO attendance_corrections (attendance_id, original_status, corrected_status, original_time_in, original_time_out, requested_time_in, requested_time_out, reason, requested_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $attendanceId,
            $record['classification'] ?? $record['status'],
            $newStatus !== '' ? $newStatus : ($record['classification'] ?? $record['status']),
            $record['time_in'],
            $record['time_out'],
            $timeIn !== '' ? (strlen($timeIn) === 16 ? $timeIn . ':00' : $timeIn) : null,
            $timeOut !== '' ? $timeOut : null, // may be 'NULL' to clear, or a datetime
            $reason,
            $adminId,
        ]);
        $correctionId = (int) $pdo->lastInsertId();

        audit_log($pdo, 'admin', $adminId, 'attendance.correction_requested', 'attendance', $attendanceId,
            json_encode([
                'correction_id' => $correctionId,
                'requested_status' => $newStatus !== '' ? $newStatus : null,
                'requested_time_in' => $timeIn !== '' ? $timeIn : null,
                'requested_time_out' => $timeOut !== '' ? $timeOut : null,
                'reason' => $reason,
            ]));

        json_response(['success' => true, 'message' => 'Correction submitted and awaits approval.', 'data' => ['correction_id' => $correctionId]], 201);
    }

    /* ------------------------------------------------------------- approve correction */
    if ($action === 'approve_correction') {
        $correctionId = (int) ($in['correction_id'] ?? 0);
        $notes = trim((string) ($in['notes'] ?? ''));

        $stmt = $pdo->prepare("SELECT * FROM attendance_corrections WHERE id = ? AND approved_by IS NULL");
        $stmt->execute([$correctionId]);
        $correction = $stmt->fetch();
        if (!$correction) {
            json_response(['success' => false, 'message' => 'Pending correction not found.'], 404);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM attendance_records WHERE id = ?");
        $stmt->execute([$correction['attendance_id']]);
        $record = $stmt->fetch();

        $updates = [];
        $params = [];

        $newStatus = $correction['corrected_status'];
        if ($newStatus && $newStatus !== ($record['classification'] ?? $record['status'])) {
            $updates[] = "classification = ?";
            $updates[] = "status = ?";
            array_push($params, $newStatus, $newStatus);
        }

        // Apply requested times captured with the correction request
        $timeIn = trim((string) ($correction['requested_time_in'] ?? ''));
        $timeOut = trim((string) ($correction['requested_time_out'] ?? ''));
        if ($timeIn !== '' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $timeIn)) {
            $updates[] = "time_in = ?";
            $params[] = strlen($timeIn) === 16 ? $timeIn . ':00' : $timeIn;
        }
        if ($timeOut !== '') {
            if ($timeOut === 'NULL') {
                $updates[] = "time_out = NULL";
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $timeOut)) {
                $updates[] = "time_out = ?";
                $params[] = strlen($timeOut) === 16 ? $timeOut . ':00' : $timeOut;
                $updates[] = "time_out_source = 'admin'";
            }
        }
        $updates[] = "verified_by = ?";
        $params[] = $adminId;
        $updates[] = "verified_at = NOW()";
        $updates[] = "updated_at = NOW()";

        $params[] = $correction['attendance_id'];
        $stmt = $pdo->prepare("UPDATE attendance_records SET " . implode(', ', $updates) . " WHERE id = ?");
        $stmt->execute($params);

        $stmt = $pdo->prepare("UPDATE attendance_corrections SET approved_by = ?, approved_at = NOW() WHERE id = ?");
        $stmt->execute([$adminId, $correctionId]);

        $stmt = $pdo->prepare("INSERT INTO attendance_approvals (attendance_id, approved_by, notes) VALUES (?, ?, ?)");
        $stmt->execute([$correction['attendance_id'], $adminId, $notes ?: null]);

        $pdo->commit();

        audit_log($pdo, 'admin', $adminId, 'attendance.correction_approved', 'attendance', (int) $correction['attendance_id'],
            json_encode(['correction_id' => $correctionId, 'original' => $correction['original_status'], 'corrected' => $newStatus, 'reason' => $correction['reason']]));

        json_response(['success' => true, 'message' => 'Correction approved and applied. Original values preserved in audit history.']);
    }

    /* ------------------------------------------------------------- reject correction */
    if ($action === 'reject_correction') {
        $correctionId = (int) ($in['correction_id'] ?? 0);
        $notes = trim((string) ($in['notes'] ?? ''));

        $stmt = $pdo->prepare("SELECT id, attendance_id FROM attendance_corrections WHERE id = ? AND approved_by IS NULL");
        $stmt->execute([$correctionId]);
        $correction = $stmt->fetch();
        if (!$correction) {
            json_response(['success' => false, 'message' => 'Pending correction not found.'], 404);
        }

        $stmt = $pdo->prepare("DELETE FROM attendance_corrections WHERE id = ?");
        $stmt->execute([$correctionId]);

        audit_log($pdo, 'admin', $adminId, 'attendance.correction_rejected', 'attendance', (int) $correction['attendance_id'],
            json_encode(['correction_id' => $correctionId, 'notes' => $notes]));

        json_response(['success' => true, 'message' => 'Correction rejected. Record unchanged.']);
    }

    /* ------------------------------------------------------------- manual record */
    if ($action === 'manual_record') {
        $teacherId = (int) ($in['teacher_id'] ?? 0);
        $scheduleId = !empty($in['schedule_id']) ? (int) $in['schedule_id'] : null;
        $status = (string) ($in['status'] ?? '');
        $timeIn = trim((string) ($in['time_in'] ?? ''));
        $timeOut = trim((string) ($in['time_out'] ?? ''));
        $reason = trim((string) ($in['reason'] ?? ''));

        if ($reason === '') {
            json_response(['success' => false, 'message' => 'A reason is required for manual attendance entries.'], 400);
        }
        if (!in_array($status, STATUSES, true)) {
            json_response(['success' => false, 'message' => 'Invalid status.'], 400);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $timeIn)) {
            json_response(['success' => false, 'message' => 'Time-in (YYYY-MM-DD HH:MM) is required.'], 400);
        }
        $timeIn = strlen($timeIn) === 16 ? $timeIn . ':00' : $timeIn;

        $stmt = $pdo->prepare("SELECT id, status, employee_id, first_name, last_name FROM teachers WHERE id = ?");
        $stmt->execute([$teacherId]);
        $teacher = $stmt->fetch();
        if (!$teacher) {
            json_response(['success' => false, 'message' => 'Teacher not found.'], 404);
        }

        // Resolve class info from the schedule when provided
        $subjectId = $sectionId = $roomId = $assignmentId = null;
        $isSubstitute = 0;
        if ($scheduleId) {
            $stmt = $pdo->prepare(
                "SELECT a.id AS assignment_id, a.subject_id, a.section_id, a.room_id
                 FROM teaching_schedules ts JOIN teacher_assignments a ON a.id = ts.assignment_id WHERE ts.id = ?"
            );
            $stmt->execute([$scheduleId]);
            $sched = $stmt->fetch();
            if (!$sched) {
                json_response(['success' => false, 'message' => 'Schedule not found.'], 404);
            }
            $assignmentId = (int) $sched['assignment_id'];
            $subjectId = (int) $sched['subject_id'];
            $sectionId = (int) $sched['section_id'];
            $roomId = $sched['room_id'] !== null ? (int) $sched['room_id'] : null;
        }

        // duplicate guard
        $stmt = $pdo->prepare(
            "SELECT id FROM attendance_records WHERE teacher_id = ? AND attendance_date = DATE(?) AND schedule_id " . ($scheduleId ? '= ?' : 'IS NULL') . " AND record_type = 'attendance'"
        );
        $p = [$teacherId, $timeIn];
        if ($scheduleId) { $p[] = $scheduleId; }
        $stmt->execute($p);
        if ($stmt->fetch()) {
            json_response(['success' => false, 'message' => 'An attendance record already exists for this teacher, date and schedule.'], 409);
        }

        $geofenceId = $pdo->query("SELECT id FROM geofence_locations WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetchColumn();
        $geofenceId = $geofenceId ? (int) $geofenceId : null;

        $stmt = $pdo->prepare(
            "INSERT INTO attendance_records
                (teacher_id, geofence_id, scan_timestamp, latitude, longitude, distance_meters, status, record_type,
                 time_in, time_out, time_out_source, classification, schedule_id, assignment_id, subject_id, section_id, room_id,
                 is_substitute, gps_accuracy, verified_by, verified_at)
             VALUES (?, ?, ?, NULL, NULL, 0, ?, 'attendance', ?, ?, 'admin', ?, ?, ?, ?, ?, ?, 0, NULL, ?, NOW())"
        );
        $stmt->execute([
            $teacherId, $geofenceId, $timeIn, $status, $timeIn,
            $timeOut !== '' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $timeOut) ? (strlen($timeOut) === 16 ? $timeOut . ':00' : $timeOut) : null,
            $status, $scheduleId, $assignmentId, $subjectId, $sectionId, $roomId, $isSubstitute, $adminId,
        ]);
        $id = (int) $pdo->lastInsertId();

        audit_log($pdo, 'admin', $adminId, 'attendance.manual_record', 'attendance', $id,
            "Manual attendance ($status) for teacher #$teacherId" . ($scheduleId ? " schedule #$scheduleId" : '') . " — $reason");

        json_response(['success' => true, 'message' => 'Manual attendance recorded.', 'data' => ['id' => $id]], 201);
    }

    /* ------------------------------------------------------------- run absence processing */
    if ($action === 'run_absences') {
        require_once __DIR__ . '/../../../cron/absences.php';
        $result = process_absences($pdo, $adminId);
        json_response(['success' => true, 'message' => 'Absence processing finished.', 'data' => $result]);
    }

    /* ------------------------------------------------------------- run auto time-out */
    if ($action === 'run_timeouts') {
        require_once __DIR__ . '/../../../cron/auto-timeout.php';
        $result = process_auto_timeouts($pdo, $adminId);
        json_response(['success' => true, 'message' => 'Automatic time-out processing finished.', 'data' => $result]);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('admin attendance error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'A database error occurred.'], 500);
}
