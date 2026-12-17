<?php
/**
 * Admin Dashboard Statistics API
 *
 * All values are computed live from MySQL. No hardcoded numbers.
 */

require_once __DIR__ . '/_bootstrap.php';
admin_guard();

try {
    $pdo = getDbConnection();
    $today = date('Y-m-d');

    // Teacher account counts
    $teacherCounts = [];
    foreach ($pdo->query("SELECT status, COUNT(*) c FROM teachers GROUP BY status") as $row) {
        $teacherCounts[$row['status']] = (int) $row['c'];
    }
    $totalTeachers = (int) $pdo->query("SELECT COUNT(*) FROM teachers")->fetchColumn();

    // Today's attendance classification counts
    $stmt = $pdo->prepare(
        "SELECT classification, COUNT(*) c FROM attendance_records
         WHERE record_type = 'attendance' AND attendance_date = ?
         GROUP BY classification"
    );
    $stmt->execute([$today]);
    $todayCounts = ['Present' => 0, 'Late' => 0, 'Absent' => 0, 'Substitute Present' => 0, 'Substitute Late' => 0];
    foreach ($stmt->fetchAll() as $row) {
        if (array_key_exists($row['classification'], $todayCounts)) {
            $todayCounts[$row['classification']] = (int) $row['c'];
        }
    }

    // Present = Present + Substitute Present; Late = Late + Substitute Late
    $todayPresent = $todayCounts['Present'] + $todayCounts['Substitute Present'];
    $todayLate = $todayCounts['Late'] + $todayCounts['Substitute Late'];

    // Monthly summary (current month per day)
    $stmt = $pdo->prepare(
        "SELECT attendance_date,
                SUM(classification IN ('Present','Substitute Present')) AS present,
                SUM(classification IN ('Late','Substitute Late')) AS late,
                SUM(classification = 'Absent') AS absent
         FROM attendance_records
         WHERE record_type = 'attendance'
           AND attendance_date >= DATE_FORMAT(?, '%Y-%m-01') AND attendance_date <= ?
         GROUP BY attendance_date ORDER BY attendance_date"
    );
    $stmt->execute([$today, $today]);
    $dailySeries = $stmt->fetchAll();

    // Department summary (this month)
    $stmt = $pdo->prepare(
        "SELECT COALESCE(d.name, 'Unassigned') AS department,
                SUM(ar.classification IN ('Present','Substitute Present')) AS present,
                SUM(ar.classification IN ('Late','Substitute Late')) AS late,
                SUM(ar.classification = 'Absent') AS absent
         FROM attendance_records ar
         JOIN teachers t ON t.id = ar.teacher_id
         LEFT JOIN departments d ON d.id = t.department_id
         WHERE ar.record_type = 'attendance'
           AND ar.attendance_date >= DATE_FORMAT(?, '%Y-%m-01') AND ar.attendance_date <= ?
         GROUP BY d.id ORDER BY department"
    );
    $stmt->execute([$today, $today]);
    $deptSummary = $stmt->fetchAll();

    // Recent attendance activity (with names)
    $stmt = $pdo->prepare(
        "SELECT ar.id, ar.attendance_date, ar.time_in, ar.classification,
                CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name,
                t.employee_id, sub.name AS subject_name
         FROM attendance_records ar
         JOIN teachers t ON t.id = ar.teacher_id
         LEFT JOIN subjects sub ON sub.id = ar.subject_id
         WHERE ar.record_type = 'attendance'
         ORDER BY ar.scan_timestamp DESC LIMIT 8"
    );
    $stmt->execute();
    $recent = $stmt->fetchAll();

    // Pending approvals + pending corrections
    $pendingAccounts = (int) $pdo->query("SELECT COUNT(*) FROM teachers WHERE status = 'pending'")->fetchColumn();
    $pendingCorrections = (int) $pdo->query("SELECT COUNT(*) FROM attendance_corrections WHERE approved_by IS NULL")->fetchColumn();
    $activeQr = (int) $pdo->query("SELECT COUNT(*) FROM qr_codes WHERE status = 'active' AND (expires_at IS NULL OR expires_at > NOW())")->fetchColumn();

    json_response([
        'success' => true,
        'data' => [
            'teachers' => [
                'total' => $totalTeachers,
                'active' => $teacherCounts['active'] ?? 0,
                'pending' => $teacherCounts['pending'] ?? 0,
                'inactive' => $teacherCounts['inactive'] ?? 0,
                'suspended' => $teacherCounts['suspended'] ?? 0,
            ],
            'today' => [
                'present' => $todayPresent,
                'late' => $todayLate,
                'absent' => $todayCounts['Absent'],
                'substitute' => $todayCounts['Substitute Present'] + $todayCounts['Substitute Late'],
                'raw' => $todayCounts,
            ],
            'daily_series' => $dailySeries,
            'department_summary' => $deptSummary,
            'recent' => $recent,
            'pending_accounts' => $pendingAccounts,
            'pending_corrections' => $pendingCorrections,
            'active_qr_codes' => $activeQr,
        ],
    ]);
} catch (PDOException $e) {
    error_log('admin dashboard-stats error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to load dashboard statistics.'], 500);
}
