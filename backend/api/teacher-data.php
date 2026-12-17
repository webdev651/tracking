<?php
/**
 * Teacher Dashboard Data API
 *
 * Returns the authenticated teacher's profile, today's schedule,
 * today's attendance and recent activity — all scoped to this teacher.
 */

require_once __DIR__ . '/_bootstrap.php';

$teacherId = require_auth();

try {
    $pdo = getDbConnection();

    // Profile + department
    $stmt = $pdo->prepare(
        "SELECT t.id, t.email, t.status, t.first_name, t.last_name, t.middle_name, t.employee_id, t.phone,
                t.department_id, d.name AS department_name, t.created_at, t.last_login, t.approved_at
         FROM teachers t LEFT JOIN departments d ON d.id = t.department_id
         WHERE t.id = ?"
    );
    $stmt->execute([$teacherId]);
    $teacher = $stmt->fetch();

    if (!$teacher) {
        json_response(['success' => false, 'message' => 'Teacher account not found.'], 404);
    }

    $today = date('Y-m-d');
    $dayName = date('l');

    // Today's schedule (own assignments + substitutes)
    $stmt = $pdo->prepare(
        "SELECT s.id AS schedule_id, s.start_time, s.end_time, sub.name AS subject_name, sub.code AS subject_code,
                sec.name AS section_name, r.name AS room_name, 0 AS is_substitute
         FROM teaching_schedules s
         JOIN teacher_assignments a ON a.id = s.assignment_id AND a.is_active = 1
         LEFT JOIN subjects sub ON sub.id = a.subject_id
         LEFT JOIN sections sec ON sec.id = a.section_id
         LEFT JOIN rooms r ON r.id = a.room_id
         WHERE a.teacher_id = ? AND s.is_active = 1 AND s.day_of_week = ?
           AND (a.effective_from IS NULL OR a.effective_from <= ?)
           AND (a.effective_to IS NULL OR a.effective_to >= ?)
           AND NOT EXISTS (SELECT 1 FROM schedule_exceptions se WHERE se.schedule_id = s.id AND se.exception_date = ? AND se.type = 'cancelled')
         ORDER BY s.start_time"
    );
    $stmt->execute([$teacherId, $dayName, $today, $today, $today]);
    $ownToday = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT sa.schedule_id, ts.start_time, ts.end_time, sub.name AS subject_name, sub.code AS subject_code,
                sec.name AS section_name, r.name AS room_name, 1 AS is_substitute
         FROM substitute_assignments sa
         JOIN teaching_schedules ts ON ts.id = sa.schedule_id
         LEFT JOIN subjects sub ON sub.id = sa.subject_id
         LEFT JOIN sections sec ON sec.id = sa.section_id
         LEFT JOIN rooms r ON r.id = sa.room_id
         WHERE sa.substitute_teacher_id = ? AND sa.substitute_date = ?
         ORDER BY ts.start_time"
    );
    $stmt->execute([$teacherId, $today]);
    $subToday = $stmt->fetchAll();

    $todaySchedule = array_merge($ownToday, $subToday);
    usort($todaySchedule, fn($a, $b) => strcmp($a['start_time'], $b['start_time']));

    // Attach attendance state per schedule
    foreach ($todaySchedule as &$row) {
        if ($row['schedule_id'] !== null) {
            $stmt = $pdo->prepare(
                "SELECT id, time_in, time_out, classification, status FROM attendance_records
                 WHERE teacher_id = ? AND attendance_date = ? AND schedule_id = ? AND record_type = 'attendance' LIMIT 1"
            );
            $stmt->execute([$teacherId, $today, $row['schedule_id']]);
            $row['attendance'] = $stmt->fetch() ?: null;
        } else {
            $row['attendance'] = null;
        }
    }
    unset($row);

    // Today's overall attendance (any record today, best status)
    $stmt = $pdo->prepare(
        "SELECT id, time_in, time_out, classification, status, distance_meters, gps_accuracy, scan_timestamp
         FROM attendance_records
         WHERE teacher_id = ? AND attendance_date = ? AND record_type = 'attendance'
         ORDER BY scan_timestamp DESC LIMIT 1"
    );
    $stmt->execute([$teacherId, $today]);
    $todayAttendance = $stmt->fetch() ?: null;

    // Month counters
    $stmt = $pdo->prepare(
        "SELECT
            SUM(classification IN ('Present','Late','Substitute Present','Substitute Late')) AS present_days,
            SUM(classification IN ('Late','Substitute Late')) AS late_days,
            SUM(classification = 'Absent') AS absent_days
         FROM attendance_records
         WHERE teacher_id = ? AND record_type = 'attendance'
           AND attendance_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
           AND attendance_date <= CURDATE()"
    );
    $stmt->execute([$teacherId]);
    $month = $stmt->fetch() ?: ['present_days' => 0, 'late_days' => 0, 'absent_days' => 0];

    // Recent activity (includes scan logs + attendance rows)
    $stmt = $pdo->prepare(
        "SELECT id, scan_timestamp, status, classification, distance_meters, record_type
         FROM attendance_records WHERE teacher_id = ? ORDER BY scan_timestamp DESC LIMIT 8"
    );
    $stmt->execute([$teacherId]);
    $recent = $stmt->fetchAll();

    json_response([
        'success' => true,
        'data' => [
            'teacher' => $teacher,
            'today_schedule' => $todaySchedule,
            'today_attendance' => $todayAttendance,
            'month' => array_map('intval', $month),
            'recent' => $recent,
        ],
    ]);
} catch (PDOException $e) {
    error_log("teacher-data error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to load dashboard data.'], 500);
}
