<?php
/**
 * Admin Assignments API
 *
 * Manages teacher_subjects, teacher_assignments (subject+section+room per
 * teacher) and their teaching_schedules.
 *
 * GET  ?action=list           -> all active assignments with schedules
 * GET  ?action=teacher&id=    -> one teacher's assignments + schedules
 * POST action=create_assignment {teacher_id, subject_id, section_id, room_id, semester, school_year}
 * POST action=update_assignment {id, ...same fields, is_active}
 * POST action=delete_assignment {id}
 * POST action=add_schedule    {assignment_id, day_of_week, start_time, end_time}
 * POST action=update_schedule {id, day_of_week, start_time, end_time, is_active}
 * POST action=delete_schedule {id}
 * POST action=assign_subject  {teacher_id, subject_id}   (teacher_subjects load)
 * POST action=remove_subject  {teacher_id, subject_id}
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
require_role('admin');
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'GET' ? ($_GET['action'] ?? 'list') : ($in['action'] ?? '');

const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function valid_time(?string $t): bool {
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $t);
}

try {
    /* ------------------------------------------------------------- list (GET) */
    if ($action === 'list') {
        $stmt = $pdo->query(
            "SELECT a.id, a.teacher_id, a.subject_id, a.section_id, a.room_id, a.semester, a.school_year, a.is_active,
                    CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name, t.employee_id,
                    sub.name AS subject_name, sub.code AS subject_code,
                    sec.name AS section_name, r.name AS room_name,
                    (SELECT GROUP_CONCAT(CONCAT(s.day_of_week,' ',TIME_FORMAT(s.start_time,'%H:%i'),'-',TIME_FORMAT(s.end_time,'%H:%i')) SEPARATOR '; ')
                     FROM teaching_schedules s WHERE s.assignment_id = a.id AND s.is_active = 1) AS schedule_text
             FROM teacher_assignments a
             JOIN teachers t ON t.id = a.teacher_id
             LEFT JOIN subjects sub ON sub.id = a.subject_id
             LEFT JOIN sections sec ON sec.id = a.section_id
             LEFT JOIN rooms r ON r.id = a.room_id
             ORDER BY a.is_active DESC, teacher_name, sub.name"
        );
        json_response(['success' => true, 'data' => ['assignments' => $stmt->fetchAll()]]);
    }

    if ($action === 'teacher') {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT a.*, sub.name AS subject_name, sec.name AS section_name, r.name AS room_name
             FROM teacher_assignments a
             LEFT JOIN subjects sub ON sub.id = a.subject_id
             LEFT JOIN sections sec ON sec.id = a.section_id
             LEFT JOIN rooms r ON r.id = a.room_id
             WHERE a.teacher_id = ? ORDER BY a.is_active DESC, a.id DESC"
        );
        $stmt->execute([$id]);
        $assignments = $stmt->fetchAll();

        foreach ($assignments as &$a) {
            $stmt = $pdo->prepare("SELECT * FROM teaching_schedules WHERE assignment_id = ? ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), start_time");
            $stmt->execute([$a['id']]);
            $a['schedules'] = $stmt->fetchAll();
        }
        unset($a);

        json_response(['success' => true, 'data' => ['assignments' => $assignments]]);
    }

    /* ------------------------------------------------------------- assignment create/update/delete */
    if ($action === 'create_assignment') {
        $teacherId = (int) ($in['teacher_id'] ?? 0);
        $subjectId = (int) ($in['subject_id'] ?? 0);
        $sectionId = (int) ($in['section_id'] ?? 0);
        $roomId = !empty($in['room_id']) ? (int) $in['room_id'] : null;

        foreach ([['teacher_id', $teacherId], ['subject_id', $subjectId], ['section_id', $sectionId]] as [$f, $v]) {
            if ($v <= 0) {
                json_response(['success' => false, 'message' => "Field $f is required."], 400);
            }
        }

        // referential sanity
        foreach (['teachers' => $teacherId, 'subjects' => $subjectId, 'sections' => $sectionId] as $t => $v) {
            $stmt = $pdo->prepare("SELECT id FROM $t WHERE id = ?");
            $stmt->execute([$v]);
            if (!$stmt->fetch()) {
                json_response(['success' => false, 'message' => "Referenced $t record not found."], 400);
            }
        }
        if ($roomId !== null) {
            $stmt = $pdo->prepare("SELECT id FROM rooms WHERE id = ?");
            $stmt->execute([$roomId]);
            if (!$stmt->fetch()) {
                json_response(['success' => false, 'message' => 'Referenced room not found.'], 400);
            }
        }

        $stmt = $pdo->prepare(
            "INSERT INTO teacher_assignments (teacher_id, subject_id, section_id, room_id, semester, school_year, assigned_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $teacherId, $subjectId, $sectionId, $roomId,
            trim((string) ($in['semester'] ?? '')) ?: null,
            trim((string) ($in['school_year'] ?? '')) ?: null,
            $adminId,
        ]);
        $id = (int) $pdo->lastInsertId();

        // keep teacher_subjects in sync
        $stmt = $pdo->prepare("INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, assigned_by) VALUES (?, ?, ?)");
        $stmt->execute([$teacherId, $subjectId, $adminId]);

        audit_log($pdo, 'admin', $adminId, 'assignment.create', 'teacher_assignment', $id, "Assigned teacher #$teacherId to subject #$subjectId, section #$sectionId");

        json_response(['success' => true, 'message' => 'Class assignment created. Add schedules next.', 'data' => ['id' => $id]], 201);
    }

    if ($action === 'update_assignment') {
        $id = (int) ($in['id'] ?? 0);
        $fields = [];
        $params = [];
        foreach (['teacher_id', 'subject_id', 'section_id', 'room_id'] as $f) {
            if (array_key_exists($f, $in)) {
                $fields[] = "$f = ?";
                $params[] = $in[$f] !== null && $in[$f] !== '' ? (int) $in[$f] : null;
            }
        }
        foreach (['semester', 'school_year'] as $f) {
            if (array_key_exists($f, $in)) {
                $fields[] = "$f = ?";
                $params[] = trim((string) $in[$f]) ?: null;
            }
        }
        if (isset($in['is_active'])) {
            $fields[] = "is_active = ?";
            $params[] = (int) !empty($in['is_active']);
        }
        if (!$fields) {
            json_response(['success' => false, 'message' => 'Nothing to update.'], 400);
        }
        $params[] = $id;
        $stmt = $pdo->prepare("UPDATE teacher_assignments SET " . implode(', ', $fields) . " WHERE id = ?");
        $stmt->execute($params);

        audit_log($pdo, 'admin', $adminId, 'assignment.update', 'teacher_assignment', $id, 'Updated class assignment');

        json_response(['success' => true, 'message' => 'Assignment updated.']);
    }

    if ($action === 'delete_assignment') {
        $id = (int) ($in['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM teacher_assignments WHERE id = ?");
        $stmt->execute([$id]);
        audit_log($pdo, 'admin', $adminId, 'assignment.delete', 'teacher_assignment', $id, 'Deleted class assignment (schedules cascade)');
        json_response(['success' => true, 'message' => 'Assignment and its schedules deleted.']);
    }

    /* ------------------------------------------------------------- schedules */
    if ($action === 'add_schedule') {
        $assignmentId = (int) ($in['assignment_id'] ?? 0);
        $day = (string) ($in['day_of_week'] ?? '');
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');

        if (!in_array($day, DAYS, true)) {
            json_response(['success' => false, 'message' => 'Invalid day of week.'], 400);
        }
        if (!valid_time($start) || !valid_time($end)) {
            json_response(['success' => false, 'message' => 'Start and end times are required (HH:MM).'], 400);
        }
        if (strtotime($end) <= strtotime($start)) {
            json_response(['success' => false, 'message' => 'End time must be after start time.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id FROM teacher_assignments WHERE id = ?");
        $stmt->execute([$assignmentId]);
        if (!$stmt->fetch()) {
            json_response(['success' => false, 'message' => 'Assignment not found.'], 404);
        }

        $stmt = $pdo->prepare("INSERT INTO teaching_schedules (assignment_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)");
        $stmt->execute([$assignmentId, $day, strlen($start) === 5 ? $start . ':00' : $start, strlen($end) === 5 ? $end . ':00' : $end]);
        $id = (int) $pdo->lastInsertId();

        audit_log($pdo, 'admin', $adminId, 'schedule.create', 'teaching_schedule', $id, "Schedule $day $start-$end for assignment #$assignmentId");

        json_response(['success' => true, 'message' => 'Schedule added.', 'data' => ['id' => $id]], 201);
    }

    if ($action === 'update_schedule') {
        $id = (int) ($in['id'] ?? 0);
        $day = (string) ($in['day_of_week'] ?? '');
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');

        if (!in_array($day, DAYS, true) || !valid_time($start) || !valid_time($end)) {
            json_response(['success' => false, 'message' => 'Invalid schedule values.'], 400);
        }
        if (strtotime($end) <= strtotime($start)) {
            json_response(['success' => false, 'message' => 'End time must be after start time.'], 400);
        }

        $stmt = $pdo->prepare("UPDATE teaching_schedules SET day_of_week = ?, start_time = ?, end_time = ?, is_active = ? WHERE id = ?");
        $stmt->execute([$day, strlen($start) === 5 ? $start . ':00' : $start, strlen($end) === 5 ? $end . ':00' : $end, (int) !empty($in['is_active']), $id]);

        audit_log($pdo, 'admin', $adminId, 'schedule.update', 'teaching_schedule', $id, "Updated schedule to $day $start-$end");

        json_response(['success' => true, 'message' => 'Schedule updated.']);
    }

    if ($action === 'delete_schedule') {
        $id = (int) ($in['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM teaching_schedules WHERE id = ?");
        $stmt->execute([$id]);
        audit_log($pdo, 'admin', $adminId, 'schedule.delete', 'teaching_schedule', $id, 'Deleted teaching schedule');
        json_response(['success' => true, 'message' => 'Schedule deleted.']);
    }

    /* ------------------------------------------------------------- subject load (teacher_subjects) */
    if ($action === 'assign_subject') {
        $teacherId = (int) ($in['teacher_id'] ?? 0);
        $subjectId = (int) ($in['subject_id'] ?? 0);
        $stmt = $pdo->prepare("INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, assigned_by) VALUES (?, ?, ?)");
        $stmt->execute([$teacherId, $subjectId, $adminId]);
        audit_log($pdo, 'admin', $adminId, 'teacher_subject.assign', 'teacher', $teacherId, "Assigned subject #$subjectId to teacher #$teacherId");
        json_response(['success' => true, 'message' => 'Subject assigned to teacher.']);
    }

    if ($action === 'remove_subject') {
        $teacherId = (int) ($in['teacher_id'] ?? 0);
        $subjectId = (int) ($in['subject_id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?");
        $stmt->execute([$teacherId, $subjectId]);
        audit_log($pdo, 'admin', $adminId, 'teacher_subject.remove', 'teacher', $teacherId, "Removed subject #$subjectId from teacher #$teacherId");
        json_response(['success' => true, 'message' => 'Subject removed from teacher.']);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (PDOException $e) {
    error_log('admin assignments error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'A database error occurred.'], 500);
}
