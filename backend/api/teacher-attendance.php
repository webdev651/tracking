<?php
/**
 * Teacher Attendance History API
 *
 * Returns the authenticated teacher's OWN attendance records.
 * Teachers can never read another teacher's records here.
 *
 * Optional query params:
 *   id          -> single record details (must belong to this teacher)
 *   status      -> Present|Late|Absent|Substitute Present|Substitute Late
 *   from / to   -> date range (YYYY-MM-DD)
 *   page, per_page -> pagination
 */

require_once __DIR__ . '/_bootstrap.php';

$teacherId = require_auth();

try {
    $pdo = getDbConnection();

    // ----- Single record detail -----
    if (!empty($_GET['id'])) {
        $id = (int) $_GET['id'];
        $stmt = $pdo->prepare(
            "SELECT ar.*, sub.name AS subject_name, sub.code AS subject_code,
                    sec.name AS section_name, r.name AS room_name, g.name AS geofence_name,
                    ts.start_time AS schedule_start, ts.end_time AS schedule_end,
                    CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS substitute_for
             FROM attendance_records ar
             LEFT JOIN subjects sub ON sub.id = ar.subject_id
             LEFT JOIN sections sec ON sec.id = ar.section_id
             LEFT JOIN rooms r ON r.id = ar.room_id
             LEFT JOIN geofence_locations g ON g.id = ar.geofence_id
             LEFT JOIN teaching_schedules ts ON ts.id = ar.schedule_id
             LEFT JOIN substitute_assignments sa ON sa.id = ar.substitute_id
             LEFT JOIN teachers t ON t.id = sa.original_teacher_id
             WHERE ar.id = ? AND ar.teacher_id = ?"
        );
        $stmt->execute([$id, $teacherId]);
        $record = $stmt->fetch();

        if (!$record) {
            json_response(['success' => false, 'message' => 'Attendance record not found.'], 404);
        }

        json_response(['success' => true, 'data' => ['record' => $record]]);
    }

    // ----- Filtered history list -----
    $conditions = ["ar.teacher_id = ?", "ar.record_type = 'attendance'"];
    $params = [$teacherId];

    if (!empty($_GET['status']) && in_array($_GET['status'], ['Present', 'Late', 'Absent', 'Substitute Present', 'Substitute Late'], true)) {
        $conditions[] = "ar.classification = ?";
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'])) {
        $conditions[] = "ar.attendance_date >= ?";
        $params[] = $_GET['from'];
    }
    if (!empty($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'])) {
        $conditions[] = "ar.attendance_date <= ?";
        $params[] = $_GET['to'];
    }

    $where = implode(' AND ', $conditions);

    // Count for pagination
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_records ar WHERE $where");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(100, max(5, (int) ($_GET['per_page'] ?? 20)));
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT ar.id, ar.attendance_date, ar.time_in, ar.time_out, ar.time_out_source,
                   ar.classification, ar.status, ar.distance_meters, ar.gps_accuracy,
                   sub.name AS subject_name, sub.code AS subject_code,
                   sec.name AS section_name, r.name AS room_name, ar.is_substitute
            FROM attendance_records ar
            LEFT JOIN subjects sub ON sub.id = ar.subject_id
            LEFT JOIN sections sec ON sec.id = ar.section_id
            LEFT JOIN rooms r ON r.id = ar.room_id
            WHERE $where
            ORDER BY ar.attendance_date DESC, ar.time_in DESC
            LIMIT $perPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    json_response([
        'success' => true,
        'data' => [
            'records' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ],
    ]);
} catch (PDOException $e) {
    error_log("teacher-attendance error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to load attendance history.'], 500);
}
