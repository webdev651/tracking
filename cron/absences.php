<?php
/**
 * Automatic Absence Processing (scheduled task)
 *
 * Marks eligible teachers Absent when:
 *  - they have an assigned class today (active assignment + active schedule),
 *  - no attendance record exists for that schedule (own or substitute),
 *  - the configured absence cutoff has passed (schedule start + cutoff),
 *  - the class is not cancelled (schedule_exceptions) and not reassigned
 *    (no substitute assigned for that date).
 *
 * CLI:      php C:\xampp\htdocs\tracking\cron\absences.php
 * Linux:    php /path/to/tracking/cron/absences.php
 * Web fallback (optional, protected by CRON_TOKEN in .env or define below):
 *   https://localhost/tracking/cron/absences.php?token=<CRON_TOKEN>
 */

if (PHP_SAPI !== 'cli') {
    // Web mode: require the CRON_TOKEN environment/.env value.
    // When no token is configured, HTTP access is denied entirely (CLI always works).
    require_once __DIR__ . '/../includes/env.php';
    $cronToken = env('CRON_TOKEN', '');
    if ($cronToken === '' || !isset($_GET['token']) || !hash_equals($cronToken, (string) $_GET['token'])) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Forbidden.']);
        exit;
    }
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

/**
 * Run the absence pass. Returns a summary array.
 *
 * @param PDO|null $pdo Existing connection (reused by the admin API).
 * @param int|null $actorAdminId Admin triggering manually (for audit).
 */
function process_absences(?PDO $pdo = null, ?int $actorAdminId = null): array {
    $own = $pdo === null;
    if ($own) {
        $pdo = getDbConnection();
    }

    date_default_timezone_set('Asia/Manila');
    $now = new DateTime('now', new DateTimeZone('Asia/Manila'));
    $today = $now->format('Y-m-d');
    $dayName = $now->format('l');

    $cutoffMinutes = (int) get_setting($pdo, 'absence_cutoff_minutes', '30');
    $marked = 0;
    $skipped = [];

    // Candidate schedules for today whose cutoff has passed
    $stmt = $pdo->prepare(
        "SELECT ts.id AS schedule_id, ts.start_time, ts.end_time,
                a.id AS assignment_id, a.teacher_id, a.subject_id, a.section_id, a.room_id,
                sub.name AS subject_name, sec.name AS section_name
         FROM teaching_schedules ts
         JOIN teacher_assignments a ON a.id = ts.assignment_id AND a.is_active = 1
         JOIN teachers t ON t.id = a.teacher_id AND t.status = 'active' AND t.employee_id IS NOT NULL
         LEFT JOIN subjects sub ON sub.id = a.subject_id
         LEFT JOIN sections sec ON sec.id = a.section_id
         WHERE ts.is_active = 1 AND ts.day_of_week = ?
           AND (a.effective_from IS NULL OR a.effective_from <= ?)
           AND (a.effective_to IS NULL OR a.effective_to >= ?)
           AND NOT EXISTS (SELECT 1 FROM schedule_exceptions se WHERE se.schedule_id = ts.id AND se.exception_date = ? AND se.type = 'cancelled')
           AND DATE_ADD(CONCAT(?, ' ', ts.start_time), INTERVAL ? MINUTE) <= NOW()"
    );
    $stmt->execute([$dayName, $today, $today, $today, $today, $cutoffMinutes]);
    $schedules = $stmt->fetchAll();

    foreach ($schedules as $s) {
        $teacherId = (int) $s['teacher_id'];
        $scheduleId = (int) $s['schedule_id'];

        // Skip reassigned classes (substitute assigned on this date)
        $stmt = $pdo->prepare("SELECT id FROM substitute_assignments WHERE schedule_id = ? AND substitute_date = ?");
        $stmt->execute([$scheduleId, $today]);
        if ($stmt->fetch()) {
            $skipped[] = "schedule #$scheduleId reassigned";
            continue;
        }

        // Skip when any valid attendance exists (own record for this schedule today)
        $stmt = $pdo->prepare(
            "SELECT id FROM attendance_records
             WHERE teacher_id = ? AND attendance_date = ? AND schedule_id = ? AND record_type = 'attendance'
             LIMIT 1"
        );
        $stmt->execute([$teacherId, $today, $scheduleId]);
        if ($stmt->fetch()) {
            continue;
        }

        // Insert Absent row (unique key also guards against double-insert races)
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO attendance_records
                    (teacher_id, scan_timestamp, latitude, longitude, distance_meters, status, record_type,
                     classification, schedule_id, assignment_id, subject_id, section_id, room_id, is_substitute)
                 VALUES (?, NOW(), 0, 0, 0, 'Absent', 'attendance', 'Absent', ?, ?, ?, ?, ?, 0)"
            );
            $stmt->execute([$teacherId, $scheduleId, $s['assignment_id'], $s['subject_id'], $s['section_id'], $s['room_id']]);
            $marked++;
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), '1062') === false && strpos($e->getMessage(), 'Duplicate') === false) {
                throw $e;
            }
        }
    }

    audit_log($pdo, $actorAdminId ? 'admin' : 'system', $actorAdminId, 'attendance.absences_processed', 'attendance', null,
        "Absence pass: $marked marked absent, cutoff {$cutoffMinutes}min, date $today");

    if ($own && PHP_SAPI === 'cli') {
        echo "Absences processed: $marked marked absent on $today (cutoff {$cutoffMinutes} min after start)\n";
        if ($skipped) {
            echo "Skipped (reassigned): " . count($skipped) . "\n";
        }
    }

    return ['marked_absent' => $marked, 'date' => $today, 'cutoff_minutes' => $cutoffMinutes, 'skipped_reassigned' => count($skipped)];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        process_absences();
    } catch (PDOException $e) {
        error_log('absences cron failed: ' . $e->getMessage());
        echo "Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
