<?php
/**
 * Teacher Assignments & Schedule API
 *
 * Returns ONLY the authenticated teacher's own academic assignments:
 * subjects, sections, rooms, and the weekly teaching schedule.
 *
 * Optional query params:
 *   type=subjects|sections|rooms|schedule|all (default all)
 */

require_once __DIR__ . '/_bootstrap.php';

$teacherId = require_auth();
$type = $_GET['type'] ?? 'all';

try {
    $pdo = getDbConnection();

    $payload = [];

    if ($type === 'all' || $type === 'subjects') {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT sub.id, sub.code, sub.name, sub.units, d.name AS department_name
             FROM teacher_assignments a
             JOIN subjects sub ON sub.id = a.subject_id
             LEFT JOIN departments d ON d.id = sub.department_id
             WHERE a.teacher_id = ? AND a.is_active = 1
             ORDER BY sub.name"
        );
        $stmt->execute([$teacherId]);
        $payload['subjects'] = $stmt->fetchAll();

        // subjects the teacher is registered under via teacher_subjects
        $stmt = $pdo->prepare(
            "SELECT sub.id, sub.code, sub.name, sub.units
             FROM teacher_subjects ts JOIN subjects sub ON sub.id = ts.subject_id
             WHERE ts.teacher_id = ? ORDER BY sub.name"
        );
        $stmt->execute([$teacherId]);
        $payload['subject_load'] = $stmt->fetchAll();
    }

    if ($type === 'all' || $type === 'sections') {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT sec.id, sec.name, sec.grade_level
             FROM teacher_assignments a
             JOIN sections sec ON sec.id = a.section_id
             WHERE a.teacher_id = ? AND a.is_active = 1
             ORDER BY sec.name"
        );
        $stmt->execute([$teacherId]);
        $payload['sections'] = $stmt->fetchAll();
    }

    if ($type === 'all' || $type === 'rooms') {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT r.id, r.name, r.building, r.capacity
             FROM teacher_assignments a
             JOIN rooms r ON r.id = a.room_id
             WHERE a.teacher_id = ? AND a.is_active = 1
             ORDER BY r.building, r.name"
        );
        $stmt->execute([$teacherId]);
        $payload['rooms'] = $stmt->fetchAll();
    }

    if ($type === 'all' || $type === 'schedule') {
        // Full weekly schedule with class details
        $stmt = $pdo->prepare(
            "SELECT s.id AS schedule_id, s.day_of_week, s.start_time, s.end_time,
                    sub.name AS subject_name, sub.code AS subject_code,
                    sec.name AS section_name, r.name AS room_name,
                    a.semester, a.school_year
             FROM teaching_schedules s
             JOIN teacher_assignments a ON a.id = s.assignment_id AND a.is_active = 1
             LEFT JOIN subjects sub ON sub.id = a.subject_id
             LEFT JOIN sections sec ON sec.id = a.section_id
             LEFT JOIN rooms r ON r.id = a.room_id
             WHERE a.teacher_id = ? AND s.is_active = 1
             ORDER BY FIELD(s.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), s.start_time"
        );
        $stmt->execute([$teacherId]);
        $payload['schedule'] = $stmt->fetchAll();

        // Substitute duties (upcoming, today and later)
        $stmt = $pdo->prepare(
            "SELECT sa.id, sa.substitute_date, sa.reason, ts.start_time, ts.end_time,
                    sub.name AS subject_name, sec.name AS section_name, r.name AS room_name,
                    CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS original_teacher_name
             FROM substitute_assignments sa
             LEFT JOIN teaching_schedules ts ON ts.id = sa.schedule_id
             LEFT JOIN subjects sub ON sub.id = sa.subject_id
             LEFT JOIN sections sec ON sec.id = sa.section_id
             LEFT JOIN rooms r ON r.id = sa.room_id
             LEFT JOIN teachers t ON t.id = sa.original_teacher_id
             WHERE sa.substitute_teacher_id = ? AND sa.substitute_date >= CURDATE()
             ORDER BY sa.substitute_date, ts.start_time"
        );
        $stmt->execute([$teacherId]);
        $payload['substitute_duties'] = $stmt->fetchAll();
    }

    json_response(['success' => true, 'data' => $payload]);
} catch (PDOException $e) {
    error_log("teacher-schedule error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to load assignments.'], 500);
}
