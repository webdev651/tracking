<?php
/**
 * Admin Reports API
 *
 * GET with parameters -> JSON list
 * GET &export=xls|pdf -> file download
 *
 * Parameters:
 *   type=daily|weekly|monthly|custom|teacher|department|status
 *   from, to   (custom range; daily ignores `to`; weekly uses the week of `from`;
 *               monthly uses the month of `from`)
 *   department_id, teacher_id, status (optional filters)
 */

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../../includes/lib/export.php';

$adminId = admin_guard();
$pdo = getDbConnection();

$type = $_GET['type'] ?? 'daily';
$from = $_GET['from'] ?? date('Y-m-d');
$to = $_GET['to'] ?? $from;
$status = $_GET['status'] ?? '';
$departmentId = $_GET['department_id'] ?? '';
$teacherId = $_GET['teacher_id'] ?? '';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = date('Y-m-d');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = $from;
}

switch ($type) {
    case 'daily':
        $to = $from;
        $rangeLabel = 'Daily — ' . date('F j, Y', strtotime($from));
        break;
    case 'weekly':
        $from = date('Y-m-d', strtotime('monday this week', strtotime($from)));
        $to = date('Y-m-d', strtotime('sunday this week', strtotime($from)));
        $rangeLabel = 'Weekly — ' . date('M j', strtotime($from)) . ' to ' . date('M j, Y', strtotime($to));
        break;
    case 'monthly':
        $from = date('Y-m-01', strtotime($from));
        $to = date('Y-m-t', strtotime($from));
        $rangeLabel = 'Monthly — ' . date('F Y', strtotime($from));
        break;
    case 'custom':
    case 'teacher':
    case 'department':
    case 'status':
        if ($to < $from) {
            $to = $from;
        }
        $rangeLabel = 'Custom — ' . date('M j, Y', strtotime($from)) . ' to ' . date('M j, Y', strtotime($to));
        break;
    default:
        $type = 'daily';
        $to = $from;
        $rangeLabel = 'Daily — ' . date('F j, Y', strtotime($from));
}

try {
    $conditions = ["ar.record_type = 'attendance'", "ar.attendance_date >= ?", "ar.attendance_date <= ?"];
    $params = [$from, $to];

    if ($status !== '' && in_array($status, ['Present', 'Late', 'Absent', 'Substitute Present', 'Substitute Late'], true)) {
        $conditions[] = 'ar.classification = ?';
        $params[] = $status;
    }
    if ($departmentId !== '') {
        $conditions[] = 't.department_id = ?';
        $params[] = (int) $departmentId;
    }
    if ($type === 'teacher' && $teacherId !== '') {
        $conditions[] = 'ar.teacher_id = ?';
        $params[] = (int) $teacherId;
    }
    if ($type === 'department' && $departmentId !== '') {
        // department summary mode handled below
    }

    $where = implode(' AND ', $conditions);

    /* ---------------------------------------------- department summary mode */
    if ($type === 'department') {
        $stmt = $pdo->prepare(
            "SELECT COALESCE(d.name, 'Unassigned') AS department,
                    COUNT(*) AS total_records,
                    SUM(ar.classification IN ('Present','Substitute Present')) AS present,
                    SUM(ar.classification IN ('Late','Substitute Late')) AS late,
                    SUM(ar.classification = 'Absent') AS absent
             FROM attendance_records ar
             JOIN teachers t ON t.id = ar.teacher_id
             LEFT JOIN departments d ON d.id = t.department_id
             WHERE $where
             GROUP BY d.id, d.name
             ORDER BY department"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $headers = ['Department', 'Total Records', 'Present', 'Late', 'Absent', 'Attendance Rate'];
        $outRows = [];
        foreach ($rows as $r) {
            $total = (int) $r['total_records'];
            $rate = $total > 0 ? round((((int) $r['present'] + (int) $r['late']) / $total) * 100, 1) . '%' : '—';
            $outRows[] = [$r['department'], $total, (int) $r['present'], (int) $r['late'], (int) $r['absent'], $rate];
        }

        $title = 'Department Attendance Report — ' . $rangeLabel;
        $meta = [
            'School: ' . get_setting($pdo, 'school_name', 'Talisay City College'),
            'Generated: ' . date('M j, Y g:i A') . ' by administrator #' . $adminId,
        ];

        if (($_GET['export'] ?? '') === 'xls') {
            export_excel('department_attendance_report_' . $from . '_' . $to, $title, $headers, $outRows);
        }
        if (($_GET['export'] ?? '') === 'pdf') {
            export_pdf('department_attendance_report_' . $from . '_' . $to . '.pdf', $title, $meta, $headers, $outRows);
        }
        json_response(['success' => true, 'data' => ['title' => $title, 'headers' => $headers, 'rows' => $outRows]]);
    }

    /* ---------------------------------------------- detailed rows */
    $stmt = $pdo->prepare(
        "SELECT ar.attendance_date, ar.time_in, ar.time_out, ar.time_out_source, ar.classification,
                CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name, t.employee_id,
                COALESCE(d.name, '—') AS department,
                COALESCE(sub.name, '—') AS subject, COALESCE(sec.name, '—') AS section, COALESCE(r.name, '—') AS room,
                ar.is_substitute, ar.distance_meters, ar.gps_accuracy
         FROM attendance_records ar
         JOIN teachers t ON t.id = ar.teacher_id
         LEFT JOIN departments d ON d.id = t.department_id
         LEFT JOIN subjects sub ON sub.id = ar.subject_id
         LEFT JOIN sections sec ON sec.id = ar.section_id
         LEFT JOIN rooms r ON r.id = ar.room_id
         WHERE $where
         ORDER BY ar.attendance_date, teacher_name, ar.time_in"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Summary block
    $present = 0; $late = 0; $absent = 0;
    foreach ($rows as $r) {
        if (in_array($r['classification'], ['Present', 'Substitute Present'], true)) { $present++; }
        elseif (in_array($r['classification'], ['Late', 'Substitute Late'], true)) { $late++; }
        elseif ($r['classification'] === 'Absent') { $absent++; }
    }
    $total = count($rows);

    $title = 'Teacher Attendance Report — ' . $rangeLabel;
    $meta = [
        'School: ' . get_setting($pdo, 'school_name', 'Talisay City College'),
        'Generated: ' . date('M j, Y g:i A') . ' by administrator #' . $adminId,
        "Records: $total   Present: $present   Late: $late   Absent: $absent"
            . ($status !== '' ? "   Filter: $status" : '')
            . ($departmentId !== '' ? "   Department ID: $departmentId" : '')
            . ($type === 'teacher' && $teacherId !== '' ? "   Teacher ID: $teacherId" : ''),
    ];

    $headers = ['Date', 'Teacher', 'Employee ID', 'Department', 'Subject', 'Section', 'Room', 'Status', 'Time In', 'Time Out', 'Time Out Source', 'Distance (m)', 'GPS Accuracy (m)'];

    $outRows = [];
    foreach ($rows as $r) {
        $outRows[] = [
            $r['attendance_date'],
            $r['teacher_name'],
            $r['employee_id'] ?? '',
            $r['department'],
            $r['subject'],
            $r['section'],
            $r['room'],
            $r['classification'] ?? $r['status'],
            $r['time_in'] ? date('g:i A', strtotime($r['time_in'])) : '',
            $r['time_out'] ? date('g:i A', strtotime($r['time_out'])) : '',
            $r['time_out_source'] ?? '',
            $r['distance_meters'] !== null ? round((float) $r['distance_meters'], 1) : '',
            $r['gps_accuracy'] !== null ? round((float) $r['gps_accuracy'], 1) : '',
        ];
    }

    if (($_GET['export'] ?? '') === 'xls') {
        export_excel('attendance_report_' . $from . '_' . $to, $title, $headers, $outRows);
    }
    if (($_GET['export'] ?? '') === 'pdf') {
        export_pdf('attendance_report_' . $from . '_' . $to . '.pdf', $title, $meta, $headers, $outRows);
    }

    json_response([
        'success' => true,
        'data' => [
            'title' => $title,
            'summary' => ['total' => $total, 'present' => $present, 'late' => $late, 'absent' => $absent],
            'headers' => $headers,
            'rows' => $outRows,
        ],
    ]);
} catch (PDOException $e) {
    error_log('admin reports error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to generate report.'], 500);
}
