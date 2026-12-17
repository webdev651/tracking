<?php
/**
 * Teacher Dashboard Backend API
 *
 * Returns dashboard statistics, today's attendance status,
 * recent attendance activities, and geofence status.
 */

require_once __DIR__ . '/_bootstrap.php';

$teacherId = require_auth();

try {
    $pdo = getDbConnection();

    // Today's attendance status
    $stmt = $pdo->prepare("SELECT id, scan_timestamp, distance_meters, status FROM attendance_records WHERE teacher_id = ? AND DATE(scan_timestamp) = CURDATE() ORDER BY scan_timestamp DESC LIMIT 1");
    $stmt->execute([$teacherId]);
    $todayAttendance = $stmt->fetch();

    $isTodayPresent = $todayAttendance && $todayAttendance['status'] === 'Present';

    // Total attendance this month
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_records WHERE teacher_id = ? AND status = 'Present' AND MONTH(scan_timestamp) = MONTH(CURRENT_DATE()) AND YEAR(scan_timestamp) = YEAR(CURRENT_DATE())");
    $stmt->execute([$teacherId]);
    $monthTotal = $stmt->fetchColumn();

    // Last scan info
    $stmt = $pdo->prepare("SELECT scan_timestamp FROM attendance_records WHERE teacher_id = ? ORDER BY scan_timestamp DESC LIMIT 1");
    $stmt->execute([$teacherId]);
    $lastScan = $stmt->fetchColumn();

    // Recent activities (last 5)
    $stmt = $pdo->prepare("SELECT scan_timestamp, status, distance_meters FROM attendance_records WHERE teacher_id = ? ORDER BY scan_timestamp DESC LIMIT 5");
    $stmt->execute([$teacherId]);
    $recentActivities = $stmt->fetchAll();

    // Active geofence
    $stmt = $pdo->prepare("SELECT name, radius_meters FROM geofence_locations WHERE is_active = 1 LIMIT 1");
    $stmt->execute();
    $geofence = $stmt->fetch();

    json_response([
        'success' => true,
        'data' => [
            'today_present' => $isTodayPresent,
            'today_record' => $todayAttendance,
            'month_total' => (int)$monthTotal,
            'last_scan' => $lastScan ? date('M j, Y, g:i A', strtotime($lastScan)) : 'No scans yet',
            'geofence_name' => $geofence['name'] ?? 'Main Campus',
            'recent_activities' => $recentActivities
        ]
    ]);

} catch (PDOException $e) {
    error_log("Dashboard API error: " . $e->getMessage());
    json_response([
        'success' => false,
        'message' => 'Failed to load dashboard data.'
    ], 500);
}
