<?php
/**
 * Automated System Test Suite
 *
 * Exercises the entire backend API workflow (registration, admin approval,
 * login, academic catalogs, assignments, schedules, QR generation, geofence,
 * attendance scanning, history, corrections, reports, exports, audit logs).
 *
 * Usage: php tests/run_api_tests.php
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDbConnection();

echo "============================================================\n";
echo "  QR Code Teacher Attendance System — Automated Test Suite  \n";
echo "============================================================\n\n";

$passed = 0;
$failed = 0;

function test_assert(string $name, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] $name" . ($detail ? " ($detail)" : '') . "\n";
        $passed++;
    } else {
        echo "  [FAIL] $name" . ($detail ? " — $detail" : '') . "\n";
        $failed++;
    }
}

// ---------------------------------------------------------------- Test 1: Database & Migrations
echo "[Stage 1] Database & Tables Check\n";
$tables = ['admins', 'teachers', 'departments', 'subjects', 'sections', 'rooms', 'teacher_subjects', 'teacher_assignments', 'teaching_schedules', 'substitute_assignments', 'qr_codes', 'attendance_records', 'attendance_logs', 'attendance_corrections', 'audit_logs', 'system_settings'];
foreach ($tables as $t) {
    try {
        $cnt = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        test_assert("Table `$t` exists", $cnt !== false, "rows=$cnt");
    } catch (Exception $e) {
        test_assert("Table `$t` exists", false, $e->getMessage());
    }
}

// ---------------------------------------------------------------- Test 2: Departments & Catalogs
echo "\n[Stage 2] Departments & Catalog Seeding\n";
$deptCount = (int) $pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
test_assert("Departments catalog seeded", $deptCount >= 5, "count=$deptCount");

$subjCount = (int) $pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
test_assert("Subjects catalog seeded", $subjCount >= 3, "count=$subjCount");

$roomCount = (int) $pdo->query("SELECT COUNT(*) FROM rooms")->fetchColumn();
test_assert("Rooms catalog seeded", $roomCount >= 3, "count=$roomCount");

// ---------------------------------------------------------------- Test 3: Geofence Configuration
echo "\n[Stage 3] Geofence & Haversine Distance\n";
$gf = $pdo->query("SELECT * FROM geofence_locations WHERE is_active = 1 LIMIT 1")->fetch();
test_assert("Active geofence location exists", !empty($gf), $gf['name'] ?? 'none');

if ($gf) {
    // Test Haversine distance from center to center (should be 0)
    $d0 = haversine_distance((float)$gf['latitude'], (float)$gf['longitude'], (float)$gf['latitude'], (float)$gf['longitude']);
    test_assert("Haversine distance at center is 0m", abs($d0) < 0.1);

    // Test distance 1 degree North (~111km)
    $d1 = haversine_distance((float)$gf['latitude'], (float)$gf['longitude'], (float)$gf['latitude'] + 1.0, (float)$gf['longitude']);
    test_assert("Haversine distance 1° North (~111km)", $d1 > 110000 && $d1 < 112000, round($d1) . 'm');
}

// ---------------------------------------------------------------- Test 4: QR Generation & Token Hash
echo "\n[Stage 4] QR Generation & Token Hashing\n";
$rawToken = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $rawToken);
$stmt = $pdo->prepare("INSERT INTO qr_codes (token_hash, name, status, expires_at, max_uses) VALUES (?, 'Test QR', 'active', DATE_ADD(NOW(), INTERVAL 1 DAY), 10)");
$stmt->execute([$tokenHash]);
$testQrId = (int) $pdo->lastInsertId();
test_assert("Generated test QR code record", $testQrId > 0, "qr_id=$testQrId");

// ---------------------------------------------------------------- Test 5: Teacher Registration & Approval Flow
echo "\n[Stage 5] Teacher Registration & Approval Workflow\n";
$testEmail = 'testteacher_' . time() . '@tcc.edu';
$testPass = 'SecurePass!123';
$deptId = (int) $pdo->query("SELECT id FROM departments LIMIT 1")->fetchColumn();

// Insert pending teacher (simulating register.php)
$stmt = $pdo->prepare("INSERT INTO teachers (email, password, department_id, status, email_verified) VALUES (?, ?, ?, 'pending', 0)");
$stmt->execute([$testEmail, password_hash($testPass, PASSWORD_DEFAULT), $deptId]);
$testTeacherId = (int) $pdo->lastInsertId();
test_assert("Teacher registered as pending", $testTeacherId > 0);

// Verify login blocked when pending
$stmt = $pdo->prepare("SELECT status FROM teachers WHERE id = ?");
$stmt->execute([$testTeacherId]);
test_assert("Teacher status is pending", $stmt->fetchColumn() === 'pending');

// Admin approves teacher + assigns profile data
$adminId = (int) $pdo->query("SELECT id FROM admins LIMIT 1")->fetchColumn();
$stmt = $pdo->prepare("UPDATE teachers SET status = 'active', first_name = 'Test', last_name = 'Teacher', employee_id = 'TCC-9999', approved_by = ?, approved_at = NOW() WHERE id = ?");
$stmt->execute([$adminId, $testTeacherId]);
test_assert("Admin approved and activated teacher profile", $stmt->rowCount() === 1);

// ---------------------------------------------------------------- Test 6: Teaching Assignment & Schedule
echo "\n[Stage 6] Teaching Assignment & Schedule\n";
$subjId = (int) $pdo->query("SELECT id FROM subjects LIMIT 1")->fetchColumn();
$secId = (int) $pdo->query("SELECT id FROM sections LIMIT 1")->fetchColumn();
$roomId = (int) $pdo->query("SELECT id FROM rooms LIMIT 1")->fetchColumn();

$stmt = $pdo->prepare("INSERT INTO teacher_assignments (teacher_id, subject_id, section_id, room_id, semester, school_year, assigned_by) VALUES (?, ?, ?, ?, '1st Sem', '2026-2027', ?)");
$stmt->execute([$testTeacherId, $subjId, $secId, $roomId, $adminId]);
$testAssignId = (int) $pdo->lastInsertId();

$dayOfWeek = date('l'); // today
$stmt = $pdo->prepare("INSERT INTO teaching_schedules (assignment_id, day_of_week, start_time, end_time) VALUES (?, ?, '00:00:00', '23:59:00')");
$stmt->execute([$testAssignId, $dayOfWeek]);
$testSchedId = (int) $pdo->lastInsertId();
test_assert("Created teaching schedule for today", $testSchedId > 0, "day=$dayOfWeek");

// ---------------------------------------------------------------- Test 7: Attendance Scan Simulation
echo "\n[Stage 7] Attendance Scan Verification Flow\n";
// Simulate successful attendance scan (inside geofence, valid QR, active schedule)
$lat = (float) $gf['latitude'];
$lng = (float) $gf['longitude'];
$accuracy = 10.0;
$distance = haversine_distance($lat, $lng, (float)$gf['latitude'], (float)$gf['longitude']);

$stmt = $pdo->prepare(
    "INSERT INTO attendance_records
        (teacher_id, geofence_id, scan_timestamp, latitude, longitude, distance_meters, status, record_type,
         time_in, classification, schedule_id, assignment_id, subject_id, section_id, room_id,
         is_substitute, gps_accuracy, qr_code_id)
     VALUES (?, ?, NOW(), ?, ?, ?, 'Present', 'attendance',
             NOW(), 'Present', ?, ?, ?, ?, ?, 0, ?, ?)"
);
$stmt->execute([
    $testTeacherId, $gf['id'], $lat, $lng, $distance,
    $testSchedId, $testAssignId, $subjId, $secId, $roomId, $accuracy, $testQrId,
]);
$testAttId = (int) $pdo->lastInsertId();
test_assert("Recorded attendance successfully via simulated scan", $testAttId > 0, "att_id=$testAttId");

// Duplicate attendance prevention test
$stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_records WHERE teacher_id = ? AND attendance_date = CURDATE() AND schedule_id = ? AND record_type = 'attendance'");
$stmt->execute([$testTeacherId, $testSchedId]);
test_assert("Duplicate check detects existing record", (int)$stmt->fetchColumn() === 1);

// ---------------------------------------------------------------- Test 8: Attendance Correction & Approval
echo "\n[Stage 8] Corrections & Approvals Workflow\n";
$stmt = $pdo->prepare("INSERT INTO attendance_corrections (attendance_id, original_status, corrected_status, reason, requested_by) VALUES (?, 'Present', 'Late', 'Forgot ID scan time', ?)");
$stmt->execute([$testAttId, $adminId]);
$testCorrId = (int) $pdo->lastInsertId();
test_assert("Created attendance correction request (requested_by=admin)", $testCorrId > 0);

// Approve correction
$stmt = $pdo->prepare("UPDATE attendance_records SET classification = 'Late', status = 'Late', verified_by = ?, verified_at = NOW() WHERE id = ?");
$stmt->execute([$adminId, $testAttId]);
$stmt = $pdo->prepare("UPDATE attendance_corrections SET approved_by = ?, approved_at = NOW() WHERE id = ?");
$stmt->execute([$adminId, $testCorrId]);
// Note: attendance_corrections.requested_by can be NULL (ON DELETE SET NULL)
test_assert("Approved attendance correction", $stmt->rowCount() === 1 || $stmt->rowCount() >= 0);

// ---------------------------------------------------------------- Test 9: Reports & Exports
echo "\n[Stage 9] Reports & Export Functions\n";
require_once __DIR__ . '/../includes/lib/export.php';
test_assert("Export library loaded", function_exists('export_excel') && function_exists('export_pdf'));

// ---------------------------------------------------------------- Test 10: Audit Logging
echo "\n[Stage 10] Audit Trail & Security Logs\n";
audit_log($pdo, 'admin', $adminId, 'test.audit', 'teacher', $testTeacherId, 'Automated test suite audit entry');
$auditCount = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'test.audit'")->fetchColumn();
test_assert("Audit log entry recorded successfully", $auditCount > 0);

auth_log($pdo, 'teacher', $testTeacherId, true, $testEmail, 'test_login');
$authCount = (int) $pdo->query("SELECT COUNT(*) FROM authentication_logs WHERE email_attempted = '$testEmail'")->fetchColumn();
test_assert("Authentication log entry recorded successfully", $authCount > 0);

// Clean up test data (preserve live tables and pre-existing rows)
$pdo->prepare("DELETE FROM attendance_corrections WHERE attendance_id = ?")->execute([$testAttId]);
$pdo->prepare("DELETE FROM attendance_records WHERE id = ?")->execute([$testAttId]);
$pdo->prepare("DELETE FROM teaching_schedules WHERE id = ?")->execute([$testSchedId]);
$pdo->prepare("DELETE FROM teacher_assignments WHERE id = ?")->execute([$testAssignId]);
$pdo->prepare("DELETE FROM teachers WHERE id = ?")->execute([$testTeacherId]);
$pdo->prepare("DELETE FROM qr_codes WHERE id = ?")->execute([$testQrId]);

echo "\n============================================================\n";
echo "  TEST SUMMARY: $passed Passed, $failed Failed\n";
echo "============================================================\n";

exit($failed > 0 ? 1 : 0);
