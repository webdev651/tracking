<?php
/**
 * QR Attendance Scan API — the core attendance workflow endpoint.
 *
 * Validates, in order:
 *   1. Authenticated, approved (active) teacher session
 *   2. CSRF token
 *   3. QR token (SHA-256 hash lookup, status active, not expired)
 *   4. GPS payload (ranges, required accuracy)
 *   5. Geofence (Haversine distance vs configured radius, accuracy cap)
 *   6. Official teacher profile (must be linked/completed by the admin)
 *   7. Teaching schedule (assignment valid for today, within the scan window)
 *   8. Substitute assignment (when the teacher substitutes today)
 *   9. Classification: Present / Late / Substitute Present / Substitute Late
 *  10. Duplicate prevention: time-in dedupe + time-out on re-scan
 *
 * Every attempt is persisted to attendance_logs for auditing.
 */

require_once __DIR__ . '/_bootstrap.php';

$teacherId = require_auth();

$input = get_input();

// ---------------------------------------------------------------- CSRF
require_csrf();

// ---------------------------------------------------------------- Input
$qrToken   = trim((string) ($input['qr_token'] ?? $input['qr_hash'] ?? ''));
$lat       = isset($input['latitude']) ? (float) $input['latitude'] : null;
$lng       = isset($input['longitude']) ? (float) $input['longitude'] : null;
$accuracy  = isset($input['accuracy']) && $input['accuracy'] !== null ? (float) $input['accuracy'] : null;
$now       = new DateTime('now', new DateTimeZone('Asia/Manila'));
$today     = $now->format('Y-m-d');
$nowTime   = $now->format('H:i:s');
$nowStamp  = $now->format('Y-m-d H:i:s');
$ip        = $_SERVER['REMOTE_ADDR'] ?? null;
$ua        = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500) ?: null;

/** Persist a scan attempt to the audit trail. */
$log_attempt = function (PDO $pdo, string $result, ?int $qrId, ?float $lat, ?float $lng, ?float $acc, float $distance, ?string $message) use ($teacherId, $ip, $ua): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO attendance_logs (teacher_id, qr_code_id, scan_timestamp, latitude, longitude, gps_accuracy, distance_meters, validation_result, error_message, ip_address, user_agent)
             VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$teacherId, $qrId, $lat, $lng, $acc, $distance, $result, $message, $ip, $ua]);
    } catch (PDOException $e) {
        error_log('attendance_logs insert failed: ' . $e->getMessage());
    }
};

if ($lat === null || $lng === null) {
    $pdo = getDbConnection();
    $log_attempt($pdo, 'error', null, null, null, $accuracy, 0, 'GPS coordinates missing');
    json_response(['success' => false, 'message' => 'GPS location is required. Enable location services and try again.'], 400);
}

if ($qrToken === '') {
    $pdo = getDbConnection();
    $log_attempt($pdo, 'error', null, $lat, $lng, $accuracy, 0, 'QR token missing');
    json_response(['success' => false, 'message' => 'QR code data is required.'], 400);
}

if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || $accuracy !== null && ($accuracy < 0 || $accuracy > 10000)) {
    $pdo = getDbConnection();
    $log_attempt($pdo, 'error', null, $lat, $lng, $accuracy, 0, 'GPS payload out of range');
    json_response(['success' => false, 'message' => 'GPS coordinates are invalid.'], 400);
}

try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    // ---------------------------------------------------------------- Teacher account + profile
    $stmt = $pdo->prepare(
        "SELECT t.id, t.email, t.status, t.first_name, t.last_name, t.middle_name, t.employee_id, t.department_id
         FROM teachers t WHERE t.id = ?"
    );
    $stmt->execute([$teacherId]);
    $teacher = $stmt->fetch();

    if (!$teacher || $teacher['status'] !== 'active') {
        $pdo->rollBack();
        $log_attempt($pdo, 'schedule_mismatch', null, $lat, $lng, $accuracy, 0, 'Teacher account not active');
        json_response(['success' => false, 'message' => 'Your account is not active. Attendance is only available to approved teachers.'], 403);
    }

    if (empty($teacher['first_name']) || empty($teacher['last_name']) || empty($teacher['employee_id'])) {
        $pdo->rollBack();
        $log_attempt($pdo, 'schedule_mismatch', null, $lat, $lng, $accuracy, 0, 'Profile incomplete');
        json_response(['success' => false, 'message' => 'Your official teacher profile has not been completed by the administrator yet. Please contact the administration office.'], 403);
    }

    // ---------------------------------------------------------------- QR token validation
    $tokenHash = hash('sha256', $qrToken);
    $stmt = $pdo->prepare("SELECT id, status, expires_at, max_uses, use_count FROM qr_codes WHERE token_hash = ? LIMIT 1");
    $stmt->execute([$tokenHash]);
    $qr = $stmt->fetch();

    $qrId = $qr['id'] ?? null;

    if (!$qr) {
        $pdo->rollBack();
        $log_attempt($pdo, 'invalid_qr', null, $lat, $lng, $accuracy, 0, 'Unknown QR token');
        json_response(['success' => false, 'message' => 'Invalid QR code. This code is not recognized by the system.'], 400);
    }
    if ($qr['status'] !== 'active') {
        $pdo->rollBack();
        $log_attempt($pdo, 'inactive_qr', $qrId, $lat, $lng, $accuracy, 0, 'QR status: ' . $qr['status']);
        json_response(['success' => false, 'message' => 'This QR code is ' . $qr['status'] . ' and cannot be used for attendance.'], 400);
    }
    if ($qr['expires_at'] !== null && strtotime($qr['expires_at']) < $now->getTimestamp()) {
        $pdo->rollBack();
        $log_attempt($pdo, 'expired_qr', $qrId, $lat, $lng, $accuracy, 0, 'QR expired at ' . $qr['expires_at']);
        json_response(['success' => false, 'message' => 'This QR code has expired. Please ask the administrator for a current QR code.'], 400);
    }
    if ($qr['max_uses'] !== null && (int) $qr['use_count'] >= (int) $qr['max_uses']) {
        $pdo->rollBack();
        $log_attempt($pdo, 'inactive_qr', $qrId, $lat, $lng, $accuracy, 0, 'QR max uses reached');
        json_response(['success' => false, 'message' => 'This QR code has reached its usage limit and can no longer be used.'], 400);
    }

    // ---------------------------------------------------------------- Geofence validation
    $stmt = $pdo->prepare("SELECT id, name, latitude, longitude, radius_meters, max_accuracy_meters FROM geofence_locations WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
    $stmt->execute();
    $geofence = $stmt->fetch();

    if (!$geofence) {
        $pdo->rollBack();
        $log_attempt($pdo, 'error', $qrId, $lat, $lng, $accuracy, 0, 'No active geofence configured');
        json_response(['success' => false, 'message' => 'No school geofence is configured. Please contact the administrator.'], 400);
    }

    $maxAccuracy = (int) ($geofence['max_accuracy_meters'] ?: get_setting($pdo, 'max_gps_accuracy_meters', '100'));
    if ($accuracy === null) {
        $pdo->rollBack();
        $log_attempt($pdo, 'error', $qrId, $lat, $lng, null, 0, 'GPS accuracy unavailable');
        json_response(['success' => false, 'message' => 'GPS accuracy is unavailable. Wait for a stronger location fix and try again.'], 400);
    }
    if ($accuracy > $maxAccuracy) {
        $pdo->rollBack();
        $log_attempt($pdo, 'error', $qrId, $lat, $lng, $accuracy, 0, "Accuracy {$accuracy}m exceeds cap {$maxAccuracy}m");
        json_response([
            'success' => false,
            'message' => sprintf('GPS accuracy (%.0fm) is too low. The system requires accuracy within %dm. Move to an open area and try again.', $accuracy, $maxAccuracy),
        ], 400);
    }

    $distance = haversine_distance($lat, $lng, (float) $geofence['latitude'], (float) $geofence['longitude']);
    $radius = (int) $geofence['radius_meters'];

    if ($distance > $radius) {
        $pdo->rollBack();
        $log_attempt($pdo, 'outside_geofence', $qrId, $lat, $lng, $accuracy, $distance, "Distance " . round($distance, 1) . "m > radius {$radius}m");
        json_response([
            'success' => false,
            'message' => sprintf('You are %.0f meters from %s, outside the authorized boundary (%dm). Attendance rejected.', $distance, $geofence['name'], $radius),
            'distance' => round($distance, 1),
            'inside_geofence' => false,
            'gps_accuracy' => round($accuracy, 1),
        ], 400);
    }

    // ---------------------------------------------------------------- Schedule resolution (Asia/Manila today)
    $dayName = $now->format('l'); // Monday..Sunday

    // Earliest scan offset before class start, grace and cutoff from settings
    $graceMinutes    = (int) get_setting($pdo, 'attendance_grace_period_minutes', '15');
    $scanEarlyMin    = (int) get_setting($pdo, 'attendance_scan_early_minutes', '30');
    $scanLateMin     = (int) get_setting($pdo, 'attendance_scan_until_minutes', '30');

    // Own assigned schedules today (substitute assignments for this teacher handled below)
    $stmt = $pdo->prepare(
        "SELECT s.id AS schedule_id, a.id AS assignment_id, a.teacher_id, a.subject_id, a.section_id, a.room_id,
                sub.name AS subject_name, sub.code AS subject_code,
                sec.name AS section_name, r.name AS room_name,
                s.start_time, s.end_time,
                0 AS is_substitute, CAST(NULL AS UNSIGNED) AS substitute_id
         FROM teaching_schedules s
         JOIN teacher_assignments a ON a.id = s.assignment_id AND a.is_active = 1
         LEFT JOIN subjects sub  ON sub.id  = a.subject_id
         LEFT JOIN sections sec  ON sec.id  = a.section_id
         LEFT JOIN rooms r       ON r.id    = a.room_id
         WHERE a.teacher_id = ? AND s.is_active = 1 AND s.day_of_week = ?
           AND (a.effective_from IS NULL OR a.effective_from <= ?)
           AND (a.effective_to IS NULL OR a.effective_to >= ?)
           AND NOT EXISTS (
                SELECT 1 FROM schedule_exceptions se
                WHERE se.schedule_id = s.id AND se.exception_date = ? AND se.type = 'cancelled'
           )"
    );
    $stmt->execute([$teacherId, $dayName, $today, $today, $today]);
    $schedules = $stmt->fetchAll();

    // Substitute assignments for this teacher today
    $stmt = $pdo->prepare(
        "SELECT sa.id AS substitute_id, sa.schedule_id, sa.original_teacher_id,
                sa.subject_id, sa.section_id, sa.room_id,
                sub.name AS subject_name, sub.code AS subject_code,
                sec.name AS section_name, r.name AS room_name,
                ts.start_time, ts.end_time,
                1 AS is_substitute
         FROM substitute_assignments sa
         LEFT JOIN teaching_schedules ts ON ts.id = sa.schedule_id
         LEFT JOIN subjects sub ON sub.id = sa.subject_id
         LEFT JOIN sections sec ON sec.id = sa.section_id
         LEFT JOIN rooms r      ON r.id  = sa.room_id
         WHERE sa.substitute_teacher_id = ? AND sa.substitute_date = ?
           AND (sa.schedule_id IS NULL OR ts.is_active = 1)"
    );
    $stmt->execute([$teacherId, $today]);
    foreach ($stmt->fetchAll() as $subRow) {
        if ($subRow['schedule_id'] === null) {
            continue; // full-day substitutes without a concrete schedule need admin manual attendance
        }
        $schedules[] = $subRow;
    }

    // Keep only schedules whose scan window contains "now"
    $eligible = [];
    foreach ($schedules as $s) {
        $startTs = strtotime($today . ' ' . $s['start_time']);
        $endTs   = strtotime($today . ' ' . $s['end_time']);
        $windowStart = $startTs - $scanEarlyMin * 60;
        $windowEnd   = $endTs + $scanLateMin * 60;
        $ts = $now->getTimestamp();
        if ($ts >= $windowStart && $ts <= $windowEnd) {
            $eligible[] = $s;
        }
    }

    if (empty($eligible)) {
        $pdo->rollBack();
        $log_attempt($pdo, 'schedule_mismatch', $qrId, $lat, $lng, $accuracy, $distance, 'No schedule in scan window');
        json_response([
            'success' => false,
            'message' => 'No teaching schedule at this time. Attendance is verified against your assigned schedule (scanning opens ' . $scanEarlyMin . ' minutes before class and closes ' . $scanLateMin . ' minutes after it ends).',
            'distance' => round($distance, 1),
            'inside_geofence' => true,
            'gps_accuracy' => round($accuracy, 1),
        ], 400);
    }

    // Prefer a schedule without an existing attendance record yet
    $chosen = null;
    foreach ($eligible as $s) {
        $stmt = $pdo->prepare(
            "SELECT id, time_in, time_out, classification FROM attendance_records
             WHERE teacher_id = ? AND attendance_date = ? AND schedule_id = ? AND record_type = 'attendance' LIMIT 1"
        );
        $stmt->execute([$teacherId, $today, $s['schedule_id']]);
        $existing = $stmt->fetch();
        if (!$existing || $existing['time_out'] === null) {
            $chosen = $s;
            $existingRow = $existing;
            break;
        }
    }
    if ($chosen === null) {
        // All eligible schedules already have complete records
        $pdo->rollBack();
        $log_attempt($pdo, 'duplicate', $qrId, $lat, $lng, $accuracy, $distance, 'All schedules already recorded');
        json_response([
            'success' => false,
            'message' => 'Attendance already recorded for all of your current schedules today.',
            'distance' => round($distance, 1),
            'inside_geofence' => true,
            'gps_accuracy' => round($accuracy, 1),
        ], 400);
    }

    $schedule   = $chosen;
    $scheduleId = (int) $schedule['schedule_id'];

    // ---------------------------------------------------------------- Record time-in or time-out
    if (!empty($existingRow)) {
        // Re-scan inside window with an open record -> record time-out (manual scan).
        // The UPDATE's "time_out IS NULL" guard makes same-instant re-scans race-safe.
        $stmt = $pdo->prepare(
            "UPDATE attendance_records SET time_out = ?, time_out_source = 'scan', updated_at = NOW()
             WHERE id = ? AND time_out IS NULL"
        );
        $stmt->execute([$nowStamp, $existingRow['id']]);
        $updated = $stmt->rowCount() > 0;

        if ($updated) {
            $stmt = $pdo->prepare("UPDATE qr_codes SET use_count = use_count + 1, last_used_at = NOW() WHERE id = ?");
            $stmt->execute([$qrId]);

            $log_attempt($pdo, 'success', $qrId, $lat, $lng, $accuracy, $distance, 'Time-out recorded');

            audit_log($pdo, 'teacher', $teacherId, 'attendance.timeout_scan', 'attendance', (int) $existingRow['id'],
                'Time-out recorded via scan for schedule #' . $scheduleId);

            $pdo->commit();

            json_response([
                'success' => true,
                'action' => 'time_out',
                'message' => 'Time-out recorded at ' . $now->format('g:i A') . '. Attendance complete for ' . ($schedule['subject_name'] ?? 'class') . '.',
                'data' => [
                    'attendance_id' => (int) $existingRow['id'],
                    'status' => $existingRow['classification'] ?? 'Present',
                    'time_in' => $existingRow['time_in'],
                    'time_out' => $nowStamp,
                    'subject' => $schedule['subject_name'] ?? null,
                    'section' => $schedule['section_name'] ?? null,
                    'room' => $schedule['room_name'] ?? null,
                    'distance_meters' => round($distance, 1),
                    'inside_geofence' => true,
                    'gps_accuracy' => round($accuracy, 1),
                ],
            ]);
        }

        $pdo->rollBack();
        $log_attempt($pdo, 'duplicate', $qrId, $lat, $lng, $accuracy, $distance, 'Duplicate scan (already complete)');
        json_response(['success' => false, 'message' => 'Duplicate scan. Attendance is already complete for this schedule.'], 400);
    }

    // New time-in record
    $isLate = strtotime($nowTime) > (strtotime($schedule['start_time']) + $graceMinutes * 60);
    $classification = classify_attendance((bool) $schedule['is_substitute'], $isLate);

    $stmt = $pdo->prepare(
        "INSERT INTO attendance_records
            (teacher_id, geofence_id, scan_timestamp, latitude, longitude, distance_meters, status, record_type,
             time_in, classification, schedule_id, assignment_id, subject_id, section_id, room_id,
             is_substitute, substitute_id, gps_accuracy, qr_code_id)
         VALUES (?, ?, NOW(), ?, ?, ?, ?, 'attendance',
                 NOW(), ?, ?, ?, ?, ?, ?,
                 ?, ?, ?, ?)"
    );
    $stmt->execute([
        $teacherId,
        $geofence['id'],
        $lat,
        $lng,
        $distance,
        $classification,             // legacy status column mirrors classification
        $classification,
        $scheduleId,
        $schedule['assignment_id'] ?? null,
        $schedule['subject_id'] ?? null,
        $schedule['section_id'] ?? null,
        $schedule['room_id'] ?? null,
        (int) $schedule['is_substitute'],
        $schedule['substitute_id'] ?? null,
        $accuracy,
        $qrId,
    ]);
    $attendanceId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare("UPDATE qr_codes SET use_count = use_count + 1, last_used_at = NOW() WHERE id = ?");
    $stmt->execute([$qrId]);

    $log_attempt($pdo, 'success', $qrId, $lat, $lng, $accuracy, $distance, "Time-in recorded ($classification)");

    audit_log($pdo, 'teacher', $teacherId, 'attendance.timein_scan', 'attendance', $attendanceId,
        "Time-in recorded via scan ($classification) for schedule #$scheduleId");

    $pdo->commit();

    json_response([
        'success' => true,
        'action' => 'time_in',
        'message' => sprintf(
            '%s recorded at %s for %s (%s, %s). You are %.0fm from the school boundary.',
            $classification,
            $now->format('g:i A'),
            $schedule['subject_name'] ?? 'class',
            $schedule['section_name'] ?? '—',
            $schedule['room_name'] ?? 'no room',
            $distance
        ),
        'data' => [
            'attendance_id' => $attendanceId,
            'status' => $classification,
            'is_late' => $isLate,
            'is_substitute' => (bool) $schedule['is_substitute'],
            'time_in' => $nowStamp,
            'subject' => $schedule['subject_name'] ?? null,
            'subject_code' => $schedule['subject_code'] ?? null,
            'section' => $schedule['section_name'] ?? null,
            'room' => $schedule['room_name'] ?? null,
            'schedule_start' => substr($schedule['start_time'], 0, 5),
            'schedule_end' => substr($schedule['end_time'], 0, 5),
            'distance_meters' => round($distance, 1),
            'inside_geofence' => true,
            'gps_accuracy' => round($accuracy, 1),
        ],
    ]);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Attendance scan error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'A server error occurred during attendance verification. Please try again.'], 500);
}
