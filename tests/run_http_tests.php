<?php
/**
 * HTTP Integration Test Suite
 *
 * Runs real requests against http://localhost/tracking/ through Apache,
 * with cookie jars for a teacher session and an admin session.
 *
 * Covers: CSRF enforcement, registration (pending), login, RBAC guards,
 * admin CRUD via HTTP, QR generation, the attendance scan workflow
 * (outside geofence / invalid QR / valid scan / time-out / duplicate),
 * attendance monitoring, corrections & approvals, reports + exports,
 * audit logs, settings, and logout.
 *
 * Creates isolated test data (httptest_*) and removes it afterwards.
 *
 * Usage: php tests/run_http_tests.php [base_url]
 *   default base: http://localhost/tracking
 */

$BASE = rtrim($argv[1] ?? 'http://localhost/tracking', '/');

require_once __DIR__ . '/../config/database.php';
$pdo = getDbConnection();

echo "=============================================================\n";
echo "  HTTP Integration Tests — base: $BASE\n";
echo "=============================================================\n\n";

$passed = 0;
$failed = 0;
$LAST_RAW = '';

function test(string $name, bool $ok, string $detail = ''): void {
    global $passed, $failed, $LAST_RAW;
    if ($ok) {
        echo "  [PASS] $name" . ($detail ? " ($detail)" : '') . "\n";
        $passed++;
    } else {
        echo "  [FAIL] $name" . ($detail ? " — $detail" : '') . "\n";
        if ($LAST_RAW !== '') {
            echo "         raw: " . substr(preg_replace('/\s+/', ' ', $LAST_RAW), 0, 220) . "\n";
        }
        $failed++;
    }
}

/* ---------------- HTTP helper with cookie jar ---------------- */
function http(string $method, string $url, ?array $json = null, ?string &$cookieFile = null, ?string $csrf = null, array &$info = []): array {
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($csrf !== null) {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($cookieFile !== null) {
        $opts[CURLOPT_COOKIEFILE] = $cookieFile;
        $opts[CURLOPT_COOKIEJAR] = $cookieFile;
    }
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($json);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $body = curl_exec($ch);
    $info = [
        'status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
        'content_type' => curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
        'error' => curl_error($ch),
    ];
    curl_close($ch);

    $data = null;
    $decoded = json_decode((string) $body, true);
    if (is_array($decoded)) {
        $data = $decoded;
    }
    $GLOBALS['LAST_RAW'] = (string) $body;
    return ['status' => $info['status'], 'body' => (string) $body, 'json' => $data, 'content_type' => $info['content_type']];
}

/* ---------------- Test data setup ---------------- */
$stamp = time();
$teacherEmail = "httptest_t$stamp@tcc.edu";
$teacherPass = 'HttpTest!Pass1';
$adminUser = "httptest_a$stamp";
$adminPass = 'HttpTest!Admin1';

// dedicated admin for the test (super_admin, deleted afterwards)
$pdo->prepare("INSERT INTO admins (username, email, password, role, is_active) VALUES (?, ?, ?, 'super_admin', 1)")
    ->execute([$adminUser, "httptest_a$stamp@tcc.edu", password_hash($adminPass, PASSWORD_DEFAULT)]);
$testAdminId = (int) $pdo->lastInsertId();

$teacherCookie = tempnam(sys_get_temp_dir(), 'ck_t_');
$adminCookie = tempnam(sys_get_temp_dir(), 'ck_a_');
$guestCookie = tempnam(sys_get_temp_dir(), 'ck_g_');

$cleanup = function () use ($pdo, $teacherEmail, $adminUser, $stamp) {
    // FK-safe order: attendance -> schedules -> assignments -> users
    $pdo->exec("DELETE ar FROM attendance_records ar JOIN teachers t ON t.id = ar.teacher_id WHERE t.email LIKE 'httptest_t%' AND t.created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $pdo->exec("DELETE ac FROM attendance_corrections ac JOIN attendance_records ar ON ar.id = ac.attendance_id JOIN teachers t ON t.id = ar.teacher_id WHERE t.email LIKE 'httptest_t%'");
    $pdo->exec("DELETE ts FROM teaching_schedules ts JOIN teacher_assignments a ON a.id = ts.assignment_id JOIN teachers t ON t.id = a.teacher_id WHERE t.email LIKE 'httptest_t%'");
    $pdo->exec("DELETE a FROM teacher_assignments a JOIN teachers t ON t.id = a.teacher_id WHERE t.email LIKE 'httptest_t%'");
    $pdo->exec("DELETE FROM teachers WHERE email LIKE 'httptest_t%'");
    $pdo->exec("DELETE FROM qr_codes WHERE name LIKE 'HTTPTEST%'");
    $pdo->exec("DELETE FROM admins WHERE username LIKE 'httptest_a%'");
};
register_shutdown_function(function () use ($cleanup) {
    try { $cleanup(); } catch (Exception $e) { /* best effort */ }
});

try {
    /* ============================================================
     * 1. CSRF bootstrap
     * ============================================================ */
    echo "[1] CSRF Bootstrap\n";
    $r = http('GET', "$BASE/backend/api/csrf.php", null, $guestCookie);
    test('GET csrf.php returns a token', $r['status'] === 200 && !empty($r['json']['data']['csrf_token'] ?? ''), 'status=' . $r['status']);
    $csrf0 = $r['json']['data']['csrf_token'] ?? '';

    /* ============================================================
     * 2. Teacher registration via HTTP
     * ============================================================ */
    echo "\n[2] Teacher Registration\n";
    $deptId = (int) $pdo->query("SELECT id FROM departments WHERE is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();

    // CSRF missing -> 403
    $r = http('POST', "$BASE/backend/api/register.php", ['email' => $teacherEmail, 'department_id' => $deptId, 'password' => $teacherPass, 'confirm_password' => $teacherPass], $guestCookie);
    test('Registration without CSRF token is rejected (403)', $r['status'] === 403, 'status=' . $r['status']);

    // With CSRF -> pending
    $r = http('POST', "$BASE/backend/api/register.php", ['email' => $teacherEmail, 'department_id' => $deptId, 'password' => $teacherPass, 'confirm_password' => $teacherPass], $guestCookie, $csrf0);
    test('Registration with CSRF succeeds', $r['status'] === 200 && ($r['json']['success'] ?? false), ($r['json']['message'] ?? $r['body']));
    test('Registration response mentions pending approval', str_contains(strtolower($r['json']['message'] ?? ''), 'pending'));

    $teacherId = (int) $pdo->query("SELECT id FROM teachers WHERE email = '$teacherEmail'")->fetchColumn();
    $status = $pdo->query("SELECT status FROM teachers WHERE id = $teacherId")->fetchColumn();
    test('Teacher stored with status=pending', $status === 'pending');

    // Duplicate email
    $r = http('POST', "$BASE/backend/api/register.php", ['email' => $teacherEmail, 'department_id' => $deptId, 'password' => $teacherPass, 'confirm_password' => $teacherPass], $guestCookie, $csrf0);
    test('Duplicate email registration rejected', !($r['json']['success'] ?? true) && isset($r['json']['errors']['email']));

    // Invalid email
    $r = http('POST', "$BASE/backend/api/register.php", ['email' => 'not-an-email', 'department_id' => $deptId, 'password' => $teacherPass, 'confirm_password' => $teacherPass], $guestCookie, $csrf0);
    test('Invalid email registration rejected', !($r['json']['success'] ?? true) && isset($r['json']['errors']['email']));

    /* ============================================================
     * 3. Teacher login
     * ============================================================ */
    echo "\n[3] Teacher Login\n";
    // Browser-realistic: the login page visit creates the session and its CSRF token
    $r = http('GET', "$BASE/backend/api/csrf.php", null, $teacherCookie);
    $csrfT = $r['json']['data']['csrf_token'] ?? '';

    $r = http('POST', "$BASE/backend/api/login.php", ['email' => $teacherEmail, 'password' => 'WrongPass!1'], $teacherCookie, $csrfT);
    test('Wrong password rejected', $r['status'] === 200 && !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));

    $r = http('POST', "$BASE/backend/api/login.php", ['email' => $teacherEmail, 'password' => $teacherPass], $teacherCookie, $csrfT);
    test('Pending account cannot log in', !($r['json']['success'] ?? true) && str_contains($r['json']['message'] ?? '', 'pending'), ($r['json']['message'] ?? ''));

    // Approve + complete profile (simulates admin approval with profile data)
    $pdo->prepare("UPDATE teachers SET status='active', first_name='Http', last_name='Tester', employee_id=?, approved_by=?, approved_at=NOW() WHERE id=?")
        ->execute(["HTT-$stamp", $testAdminId, $teacherId]);

    $r = http('POST', "$BASE/backend/api/login.php", ['email' => $teacherEmail, 'password' => $teacherPass], $teacherCookie, $csrfT);
    test('Approved teacher logs in', ($r['json']['success'] ?? false) && ($r['json']['redirect'] ?? '') === 'dashboard.php', ($r['json']['message'] ?? ''));
    $teacherCsrf = $r['json']['csrf_token'] ?? '';

    $r = http('GET', "$BASE/backend/api/check-auth.php", null, $teacherCookie);
    test('check-auth returns profile', ($r['json']['data']['authenticated'] ?? false) && ($r['json']['data']['user']['employee_id'] ?? '') === "HTT-$stamp");

    /* ============================================================
     * 4. RBAC — teacher blocked from admin APIs
     * ============================================================ */
    echo "\n[4] Role-Based Access Control\n";
    $r = http('GET', "$BASE/backend/api/admin/dashboard-stats.php", null, $teacherCookie);
    test('Teacher blocked from admin API (401)', $r['status'] === 401, 'status=' . $r['status']);
    $r = http('GET', "$BASE/backend/api/admin/teachers.php?action=list", null, $teacherCookie);
    test('Teacher blocked from teacher management (401)', $r['status'] === 401, 'status=' . $r['status']);

    /* ============================================================
     * 5. Admin login via HTTP
     * ============================================================ */
    echo "\n[5] Admin Login\n";
    $r = http('GET', "$BASE/backend/api/csrf.php", null, $adminCookie);
    $csrfA = $r['json']['data']['csrf_token'] ?? '';

    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $adminUser, 'password' => 'WrongPass!1'], $adminCookie, $csrfA);
    test('Admin wrong password rejected (401)', $r['status'] === 401, 'status=' . $r['status']);

    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $adminUser, 'password' => $adminPass], $adminCookie, $csrfA);
    test('Admin login succeeds', ($r['json']['success'] ?? false), ($r['json']['message'] ?? $r['body']));
    $csrfA = $r['json']['data']['csrf_token'] ?? $csrfA;

    $r = http('GET', "$BASE/backend/api/admin/session.php?action=check", null, $adminCookie);
    test('Admin session check authenticates', ($r['json']['data']['authenticated'] ?? false), 'role=' . ($r['json']['data']['admin']['role'] ?? '—'));

    /* ============================================================
     * 6. Admin catalog + assignment + schedule via HTTP
     * ============================================================ */
    echo "\n[6] Admin Catalog, Assignment & Schedule\n";
    $r = http('POST', "$BASE/backend/api/admin/catalog.php", ['resource' => 'subjects', 'action' => 'create', 'name' => "HTTPTEST Subject $stamp", 'code' => "HT$stamp"], $adminCookie, $csrfA);
    test('Subject created via HTTP', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));
    $subjId = (int) ($r['json']['data']['id'] ?? 0);

    $r = http('POST', "$BASE/backend/api/admin/catalog.php", ['resource' => 'sections', 'action' => 'create', 'name' => "HTTPTEST Section $stamp"], $adminCookie, $csrfA);
    test('Section created via HTTP', ($r['json']['success'] ?? false));
    $secId = (int) ($r['json']['data']['id'] ?? 0);

    $r = http('POST', "$BASE/backend/api/admin/catalog.php", ['resource' => 'rooms', 'action' => 'create', 'name' => "HTTPTEST Room $stamp", 'building' => 'Test', 'capacity' => 10], $adminCookie, $csrfA);
    test('Room created via HTTP', ($r['json']['success'] ?? false));
    $roomId = (int) ($r['json']['data']['id'] ?? 0);

    // CSRF enforcement on admin writes
    $r = http('POST', "$BASE/backend/api/admin/catalog.php", ['resource' => 'subjects', 'action' => 'create', 'name' => 'No CSRF'], $adminCookie);
    test('Admin write without CSRF rejected (403)', $r['status'] === 403, 'status=' . $r['status']);

    $r = http('POST', "$BASE/backend/api/admin/assignments.php", ['action' => 'create_assignment', 'teacher_id' => $teacherId, 'subject_id' => $subjId, 'section_id' => $secId, 'room_id' => $roomId, 'semester' => '1st', 'school_year' => '2026-2027'], $adminCookie, $csrfA);
    test('Class assignment created', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));
    $assignId = (int) ($r['json']['data']['id'] ?? 0);

    $day = date('l');
    $r = http('POST', "$BASE/backend/api/admin/assignments.php", ['action' => 'add_schedule', 'assignment_id' => $assignId, 'day_of_week' => $day, 'start_time' => '00:00', 'end_time' => '23:59'], $adminCookie, $csrfA);
    test("Teaching schedule added for $day", ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));
    $schedId = (int) ($r['json']['data']['id'] ?? 0);

    // Invalid schedule (end before start)
    $r = http('POST', "$BASE/backend/api/admin/assignments.php", ['action' => 'add_schedule', 'assignment_id' => $assignId, 'day_of_week' => $day, 'start_time' => '10:00', 'end_time' => '09:00'], $adminCookie, $csrfA);
    test('Invalid schedule (end <= start) rejected', !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));

    /* ============================================================
     * 7. Geofence config (read) + QR generation
     * ============================================================ */
    echo "\n[7] Geofence & QR Generation\n";
    $r = http('GET', "$BASE/backend/api/admin/geofence.php", null, $adminCookie);
    $gf = null;
    foreach (($r['json']['data']['locations'] ?? []) as $loc) {
        if ($loc['is_active'] == 1) { $gf = $loc; break; }
    }
    test('Active geofence readable', $gf !== null);

    $r = http('POST', "$BASE/backend/api/admin/qr-codes.php", ['action' => 'generate', 'name' => "HTTPTEST QR $stamp", 'expires_days' => 1], $adminCookie, $csrfA);
    test('QR generated, raw token returned once', ($r['json']['success'] ?? false) && !empty($r['json']['data']['token']), 'qr_id=' . ($r['json']['data']['id'] ?? '—'));
    $qrToken = $r['json']['data']['token'] ?? '';
    $qrId = (int) ($r['json']['data']['id'] ?? 0);

    $r = http('GET', "$BASE/backend/api/admin/qr-codes.php?action=list", null, $adminCookie);
    $qrRow = null;
    foreach (($r['json']['data']['qr_codes'] ?? []) as $q) {
        if ($q['id'] == $qrId) { $qrRow = $q; break; }
    }
    test('QR list hides token hash', $qrRow !== null && !isset($qrRow['token_hash']));

    /* ============================================================
     * 8. Attendance scan workflow (teacher session)
     * ============================================================ */
    echo "\n[8] Attendance Scan Workflow\n";
    $scanBody = fn($lat, $lng, $acc, $token) => http('POST', "$BASE/backend/api/attendance-scan.php",
        ['qr_token' => $token, 'latitude' => $lat, 'longitude' => $lng, 'accuracy' => $acc], $teacherCookie, $teacherCsrf);

    // 8a. Scan without CSRF
    $r = http('POST', "$BASE/backend/api/attendance-scan.php", ['qr_token' => $qrToken, 'latitude' => $gf['latitude'], 'longitude' => $gf['longitude'], 'accuracy' => 10], $teacherCookie);
    test('Scan without CSRF rejected (403)', $r['status'] === 403, 'status=' . $r['status']);

    // 8b. Invalid QR token
    $r = $scanBody($gf['latitude'], $gf['longitude'], 10, bin2hex(random_bytes(32)));
    test('Unknown QR token rejected', !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));
    test('Rejection mentions invalid QR', str_contains(strtolower($r['json']['message'] ?? ''), 'invalid'));

    // 8c. Outside geofence (~1.2 km away)
    $r = $scanBody($gf['latitude'] + 0.01, $gf['longitude'], 10, $qrToken);
    test('Outside geofence rejected', !($r['json']['success'] ?? true) && str_contains(strtolower($r['json']['message'] ?? ''), 'outside'), 'dist=' . ($r['json']['distance'] ?? '?'));

    // 8d. GPS accuracy too low
    $r = $scanBody($gf['latitude'], $gf['longitude'], 9999, $qrToken);
    test('Poor GPS accuracy rejected', !($r['json']['success'] ?? true) && str_contains(strtolower($r['json']['message'] ?? ''), 'accuracy'), ($r['json']['message'] ?? ''));

    // 8e. Valid scan inside geofence
    $r = $scanBody($gf['latitude'], $gf['longitude'], 10, $qrToken);
    test('Valid scan records attendance', ($r['json']['success'] ?? false) && in_array($r['json']['action'] ?? '', ['time_in', 'time_out']), ($r['json']['message'] ?? $r['body']));
    $attId = (int) ($r['json']['data']['attendance_id'] ?? 0);
    $classification = $r['json']['data']['status'] ?? '';
    test('Classification is Present or Late', in_array($classification, ['Present', 'Late']), "got=$classification");

    $row = $pdo->query("SELECT * FROM attendance_records WHERE id = $attId")->fetch();
    test('Record persisted with GPS + QR reference', $row && $row['record_type'] === 'attendance' && !empty($row['qr_code_id']) && $row['gps_accuracy'] == 10);

    // 8f. Second scan -> time-out recorded
    $r = $scanBody($gf['latitude'], $gf['longitude'], 10, $qrToken);
    test('Second scan records time-out', ($r['json']['success'] ?? false) && ($r['json']['action'] ?? '') === 'time_out', ($r['json']['message'] ?? ''));

    // 8g. Third scan -> duplicate rejected
    $r = $scanBody($gf['latitude'], $gf['longitude'], 10, $qrToken);
    test('Third scan rejected as duplicate', !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));

    // 8h. Scan attempts logged
    $logs = (int) $pdo->query("SELECT COUNT(*) FROM attendance_logs WHERE teacher_id = $teacherId")->fetchColumn();
    test('Scan attempts recorded in attendance_logs', $logs >= 5, "logs=$logs");

    /* ============================================================
     * 9. Teacher data APIs
     * ============================================================ */
    echo "\n[9] Teacher Data APIs\n";
    $r = http('GET', "$BASE/backend/api/teacher-data.php", null, $teacherCookie);
    test('teacher-data returns profile + schedule', ($r['json']['success'] ?? false) && count($r['json']['data']['today_schedule'] ?? []) >= 1);

    $r = http('GET', "$BASE/backend/api/teacher-attendance.php", null, $teacherCookie);
    test('teacher-attendance lists own records', ($r['json']['success'] ?? false) && ($r['json']['data']['total'] ?? 0) >= 1);

    $r = http('GET', "$BASE/backend/api/teacher-schedule.php?type=all", null, $teacherCookie);
    test('teacher-schedule returns assignments', ($r['json']['success'] ?? false) && count($r['json']['data']['schedule'] ?? []) >= 1);

    // teacher cannot read another teacher's record
    $other = (int) ($pdo->query("SELECT id FROM attendance_records WHERE teacher_id <> $teacherId AND record_type='attendance' LIMIT 1")->fetchColumn() ?: 0);
    if ($other > 0) {
        $r = http('GET', "$BASE/backend/api/teacher-attendance.php?id=$other", null, $teacherCookie);
        test('Teacher blocked from foreign attendance record (404)', $r['status'] === 404, 'status=' . $r['status']);
    }

    /* ============================================================
     * 10. Admin monitoring + corrections via HTTP
     * ============================================================ */
    echo "\n[10] Admin Monitoring & Corrections\n";
    $r = http('GET', "$BASE/backend/api/admin/attendance.php?action=list&teacher_id=$teacherId", null, $adminCookie);
    test('Attendance list shows the new record', ($r['json']['success'] ?? false) && ($r['json']['data']['total'] ?? 0) >= 1);

    $r = http('POST', "$BASE/backend/api/admin/attendance.php", ['action' => 'correct', 'attendance_id' => $attId, 'status' => 'Late', 'time_in' => date('Y-m-d') . ' 07:30', 'reason' => 'HTTP test correction'], $adminCookie, $csrfA);
    test('Correction request created', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));
    $corrId = (int) ($r['json']['data']['correction_id'] ?? 0);

    $r = http('GET', "$BASE/backend/api/admin/attendance.php?action=pending_corrections", null, $adminCookie);
    test('Pending corrections lists the request', count(array_filter($r['json']['data']['corrections'] ?? [], fn($c) => $c['id'] == $corrId)) === 1);

    $r = http('POST', "$BASE/backend/api/admin/attendance.php", ['action' => 'approve_correction', 'correction_id' => $corrId], $adminCookie, $csrfA);
    test('Correction approved', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));

    $row = $pdo->query("SELECT classification, time_in FROM attendance_records WHERE id = $attId")->fetch();
    test('Record updated to corrected status', $row['classification'] === 'Late', 'status=' . $row['classification']);

    $r = http('GET', "$BASE/backend/api/admin/audit-logs.php?q=correction", null, $adminCookie);
    test('Audit trail captures the correction', ($r['json']['data']['total'] ?? 0) >= 1);

    /* ============================================================
     * 11. Reports + exports
     * ============================================================ */
    echo "\n[11] Reports & Exports\n";
    $from = date('Y-m-d');
    $r = http('GET', "$BASE/backend/api/admin/reports.php?type=daily&from=$from", null, $adminCookie);
    test('Daily report JSON', ($r['json']['success'] ?? false) && ($r['json']['data']['summary']['total'] ?? 0) >= 1);

    $r = http('GET', "$BASE/backend/api/admin/reports.php?type=monthly&from=$from", null, $adminCookie);
    test('Monthly report JSON', ($r['json']['success'] ?? false));

    $r = http('GET', "$BASE/backend/api/admin/reports.php?type=department&from=$from", null, $adminCookie);
    test('Department summary JSON', ($r['json']['success'] ?? false));

    $r = http('GET', "$BASE/backend/api/admin/reports.php?type=daily&from=$from&export=xls", null, $adminCookie);
    test('Excel export returns Excel content type', str_contains($r['content_type'], 'ms-excel') && strlen($r['body']) > 500, $r['content_type']);
    test('Excel export contains SpreadsheetML header', str_contains($r['body'], 'urn:schemas-microsoft-com:office:spreadsheet'));

    $r = http('GET', "$BASE/backend/api/admin/reports.php?type=daily&from=$from&export=pdf", null, $adminCookie);
    test('PDF export returns PDF content type', str_contains($r['content_type'], 'application/pdf'), $r['content_type']);
    test('PDF export has valid PDF header + EOF marker', str_starts_with($r['body'], '%PDF-1.4') && str_contains($r['body'], '%%PDF'));

    /* ============================================================
     * 12. Settings, dashboard stats, cron
     * ============================================================ */
    echo "\n[12] Settings & Cron\n";
    $r = http('POST', "$BASE/backend/api/admin/settings.php", ['settings' => ['attendance_grace_period_minutes' => '15']], $adminCookie, $csrfA);
    test('Settings saved via HTTP', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));
    $r = http('GET', "$BASE/backend/api/admin/settings.php", null, $adminCookie);
    test('Settings read back', ($r['json']['data']['settings']['attendance_grace_period_minutes']['setting_value'] ?? '') === '15');

    $r = http('GET', "$BASE/backend/api/admin/dashboard-stats.php", null, $adminCookie);
    test('Dashboard stats live from DB', ($r['json']['success'] ?? false) && isset($r['json']['data']['today']['present']));

    // Cron smoke tests via CLI run separately; here verify the web token guard
    $r = http('GET', "$BASE/cron/absences.php");
    test('Cron HTTP without token blocked (403)', $r['status'] === 403, 'status=' . $r['status']);

    /* ============================================================
     * 13. Logout flows
     * ============================================================ */
    echo "\n[13] Logout\n";
    $r = http('DELETE', "$BASE/backend/api/admin/session.php", null, $adminCookie, $csrfA);
    test('Admin logout succeeds', ($r['json']['success'] ?? false));
    $r = http('GET', "$BASE/backend/api/admin/session.php?action=check", null, $adminCookie);
    test('Admin session cleared', !($r['json']['data']['authenticated'] ?? true));

    $r = http('GET', "$BASE/backend/api/logout.php", null, $teacherCookie);
    test('Teacher logout executes', $r['status'] === 200 || $r['status'] === 302, 'status=' . $r['status']);
    $r = http('GET', "$BASE/backend/api/check-auth.php", null, $teacherCookie);
    test('Teacher session cleared', !($r['json']['data']['authenticated'] ?? true));

} finally {
    $cleanup();
    @unlink($teacherCookie);
    @unlink($adminCookie);
    @unlink($guestCookie);
}

echo "\n=============================================================\n";
echo "  HTTP TEST SUMMARY: $passed Passed, $failed Failed\n";
echo "=============================================================\n";
exit($failed > 0 ? 1 : 0);
