<?php
/**
 * Automatic Time-Out Processing (scheduled task)
 *
 * Closes attendance records that have a time-in but no time-out when the
 * scheduled class has ended (+ configured buffer). The recorded time-out is
 * the scheduled class end time (per the teaching schedule), marked
 * time_out_source='auto', preserving the auto/manual distinction.
 *
 * CLI:      php C:\xampp\htdocs\tracking\cron\auto-timeout.php
 * Web fallback (protected by CRON_TOKEN):
 *   https://localhost/tracking/cron/auto-timeout.php?token=<CRON_TOKEN>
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
 * Run the auto time-out pass. Returns a summary array.
 */
function process_auto_timeouts(?PDO $pdo = null, ?int $actorAdminId = null): array {
    $own = $pdo === null;
    if ($own) {
        $pdo = getDbConnection();
    }

    date_default_timezone_set('Asia/Manila');
    $now = new DateTime('now', new DateTimeZone('Asia/Manila'));
    $today = $now->format('Y-m-d');

    if (get_setting($pdo, 'auto_timeout_enabled', '1') !== '1') {
        if ($own && PHP_SAPI === 'cli') {
            echo "Auto time-out is disabled in settings; nothing done.\n";
        }
        return ['enabled' => false, 'closed' => 0];
    }

    $bufferMinutes = (int) get_setting($pdo, 'auto_timeout_after_minutes', '0');

    // Open records whose scheduled class has ended (+ buffer)
    $stmt = $pdo->prepare(
        "SELECT ar.id, ar.teacher_id, ar.time_in, ar.schedule_id,
                ts.start_time, ts.end_time,
                GREATEST(CONCAT(?, ' ', ts.end_time), ar.time_in) AS effective_end
         FROM attendance_records ar
         JOIN teaching_schedules ts ON ts.id = ar.schedule_id
         WHERE ar.record_type = 'attendance'
           AND ar.time_out IS NULL
           AND ar.attendance_date = ?
           AND DATE_ADD(CONCAT(?, ' ', ts.end_time), INTERVAL ? MINUTE) <= NOW()"
    );
    $stmt->execute([$today, $today, $today, $bufferMinutes]);
    $open = $stmt->fetchAll();

    $closed = 0;
    foreach ($open as $row) {
        $timeOut = $row['effective_end']; // scheduled end, or the time-in itself if it was after class end
        $stmt = $pdo->prepare(
            "UPDATE attendance_records SET time_out = ?, time_out_source = 'auto', auto_timeout = 1, updated_at = NOW()
             WHERE id = ? AND time_out IS NULL"
        );
        $stmt->execute([$timeOut, $row['id']]);
        $closed += $stmt->rowCount();
    }

    audit_log($pdo, $actorAdminId ? 'admin' : 'system', $actorAdminId, 'attendance.auto_timeout', 'attendance', null,
        "Auto time-out pass: $closed records closed on $today (buffer {$bufferMinutes}min)");

    if ($own && PHP_SAPI === 'cli') {
        echo "Auto time-out processed: $closed records closed on $today\n";
    }

    return ['enabled' => true, 'closed' => $closed, 'date' => $today, 'buffer_minutes' => $bufferMinutes];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        process_auto_timeouts();
    } catch (PDOException $e) {
        error_log('auto-timeout cron failed: ' . $e->getMessage());
        echo "Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
