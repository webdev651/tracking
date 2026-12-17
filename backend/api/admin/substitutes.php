<?php
/**
 * Admin Substitute Assignment API
 *
 * GET  ?action=list  -> all substitute assignments (with names)
 * GET  ?action=eligible_teachers&date=&start=&end=
 *         -> teachers free (no overlapping own schedule or substitute duty) at that slot
 * POST action=create {original_teacher_id, substitute_teacher_id, schedule_id, substitute_date, reason}
 *      (subject/section/room are derived from the schedule's assignment)
 * POST action=delete {id}
 */

require_once __DIR__ . '/_bootstrap.php';
$adminId = admin_guard();
require_role('admin');
$pdo = getDbConnection();

$in = get_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'GET' ? ($_GET['action'] ?? 'list') : ($in['action'] ?? '');

try {
    /* ------------------------------------------------------------- list (GET) */
    if ($action === 'list') {
        $stmt = $pdo->query(
            "SELECT sa.*, sa.substitute_date,
                    CONCAT(COALESCE(o.first_name,''),' ',COALESCE(o.last_name,'')) AS original_teacher_name,
                    CONCAT(COALESCE(su.first_name,''),' ',COALESCE(su.last_name,'')) AS substitute_teacher_name,
                    sub.name AS subject_name, sec.name AS section_name, r.name AS room_name,
                    ts.day_of_week, TIME_FORMAT(ts.start_time,'%H:%i') AS start_time, TIME_FORMAT(ts.end_time,'%H:%i') AS end_time,
                    ad.username AS created_by_name
             FROM substitute_assignments sa
             JOIN teachers o ON o.id = sa.original_teacher_id
             JOIN teachers su ON su.id = sa.substitute_teacher_id
             LEFT JOIN subjects sub ON sub.id = sa.subject_id
             LEFT JOIN sections sec ON sec.id = sa.section_id
             LEFT JOIN rooms r ON r.id = sa.room_id
             LEFT JOIN teaching_schedules ts ON ts.id = sa.schedule_id
             LEFT JOIN admins ad ON ad.id = sa.created_by
             ORDER BY sa.substitute_date DESC, sa.created_at DESC"
        );
        json_response(['success' => true, 'data' => ['substitutes' => $stmt->fetchAll()]]);
    }

    /* ------------------------------------------------------------- eligible teachers */
    if ($action === 'eligible_teachers') {
        $scheduleId = (int) ($_GET['schedule_id'] ?? 0);
        $date = (string) ($_GET['date'] ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            json_response(['success' => false, 'message' => 'A valid date is required.'], 400);
        }

        $stmt = $pdo->prepare(
            "SELECT ts.start_time, ts.end_time, a.teacher_id AS original_teacher_id, a.subject_id, a.section_id, a.room_id
             FROM teaching_schedules ts JOIN teacher_assignments a ON a.id = ts.assignment_id
             WHERE ts.id = ?"
        );
        $stmt->execute([$scheduleId]);
        $slot = $stmt->fetch();
        if (!$slot) {
            json_response(['success' => false, 'message' => 'Schedule not found.'], 404);
        }

        $dayName = date('l', strtotime($date));

        // Teachers who already teach at the same time on that weekday, or substitute elsewhere then
        $stmt = $pdo->prepare(
            "SELECT t.id, t.employee_id, CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS name,
                    (SELECT COUNT(*) FROM teaching_schedules ts2
                     JOIN teacher_assignments a2 ON a2.id = ts2.assignment_id AND a2.is_active = 1
                     WHERE a2.teacher_id = t.id AND ts2.is_active = 1 AND ts2.day_of_week = ?
                       AND NOT (ts2.end_time <= ? OR ts2.start_time >= ?)) AS conflicts
             FROM teachers t
             WHERE t.status = 'active' AND t.employee_id IS NOT NULL AND t.id <> ?
             HAVING conflicts = 0
             ORDER BY name"
        );
        $stmt->execute([$dayName, $slot['start_time'], $slot['end_time'], $slot['original_teacher_id']]);
        $eligible = $stmt->fetchAll();

        // Exclude those already substituting in an overlapping slot that date
        $stmt = $pdo->prepare(
            "SELECT DISTINCT sa.substitute_teacher_id
             FROM substitute_assignments sa
             JOIN teaching_schedules ts ON ts.id = sa.schedule_id
             WHERE sa.substitute_date = ? AND NOT (ts.end_time <= ? OR ts.start_time >= ?)"
        );
        $stmt->execute([$date, $slot['start_time'], $slot['end_time']]);
        $busy = array_column($stmt->fetchAll(), 'substitute_teacher_id');

        $eligible = array_values(array_filter($eligible, fn($t) => !in_array($t['id'], array_map('intval', $busy), true)));

        json_response([
            'success' => true,
            'data' => [
                'eligible' => $eligible,
                'slot' => $slot,
                'day' => $dayName,
            ],
        ]);
    }

    /* ------------------------------------------------------------- create */
    if ($action === 'create') {
        $scheduleId = (int) ($in['schedule_id'] ?? 0);
        $subTeacherId = (int) ($in['substitute_teacher_id'] ?? 0);
        $date = (string) ($in['substitute_date'] ?? '');
        $reason = trim((string) ($in['reason'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            json_response(['success' => false, 'message' => 'A valid assignment date is required.'], 400);
        }
        if ($reason === '') {
            json_response(['success' => false, 'message' => 'A reason for the substitution is required.'], 400);
        }

        // Load the schedule with class info
        $stmt = $pdo->prepare(
            "SELECT ts.id, ts.day_of_week, ts.start_time, ts.end_time,
                    a.id AS assignment_id, a.teacher_id AS original_teacher_id, a.subject_id, a.section_id, a.room_id
             FROM teaching_schedules ts JOIN teacher_assignments a ON a.id = ts.assignment_id
             WHERE ts.id = ?"
        );
        $stmt->execute([$scheduleId]);
        $slot = $stmt->fetch();
        if (!$slot) {
            json_response(['success' => false, 'message' => 'Schedule not found.'], 404);
        }

        if ((string) $slot['day_of_week'] !== date('l', strtotime($date))) {
            json_response(['success' => false, 'message' => 'The selected date (' . date('l', strtotime($date)) . ') does not match this schedule day (' . $slot['day_of_week'] . ').'], 400);
        }

        if ($subTeacherId === (int) $slot['original_teacher_id']) {
            json_response(['success' => false, 'message' => 'The substitute must be a different teacher.'], 400);
        }

        $stmt = $pdo->prepare("SELECT id, status, employee_id FROM teachers WHERE id = ?");
        $stmt->execute([$subTeacherId]);
        $sub = $stmt->fetch();
        if (!$sub || $sub['status'] !== 'active') {
            json_response(['success' => false, 'message' => 'Substitute teacher must be an active teacher.'], 400);
        }

        // duplicate substitute for the same schedule+date
        $stmt = $pdo->prepare("SELECT id FROM substitute_assignments WHERE schedule_id = ? AND substitute_date = ?");
        $stmt->execute([$scheduleId, $date]);
        if ($stmt->fetch()) {
            json_response(['success' => false, 'message' => 'A substitute is already assigned for this schedule on that date.'], 409);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO substitute_assignments (original_teacher_id, substitute_teacher_id, subject_id, section_id, room_id, schedule_id, substitute_date, reason, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $slot['original_teacher_id'], $subTeacherId, $slot['subject_id'], $slot['section_id'],
            $slot['room_id'], $scheduleId, $date, $reason, $adminId,
        ]);
        $id = (int) $pdo->lastInsertId();

        audit_log($pdo, 'admin', $adminId, 'substitute.create', 'substitute_assignment', $id,
            "Substitute #$subTeacherId for teacher #{$slot['original_teacher_id']} on $date (schedule #$scheduleId) — $reason");

        json_response(['success' => true, 'message' => 'Substitute teacher assigned.', 'data' => ['id' => $id]], 201);
    }

    /* ------------------------------------------------------------- delete */
    if ($action === 'delete') {
        $id = (int) ($in['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM substitute_assignments WHERE id = ?");
        $stmt->execute([$id]);
        audit_log($pdo, 'admin', $adminId, 'substitute.delete', 'substitute_assignment', $id, 'Deleted substitute assignment');
        json_response(['success' => true, 'message' => 'Substitute assignment removed.']);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (PDOException $e) {
    error_log('admin substitutes error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'A database error occurred.'], 500);
}
