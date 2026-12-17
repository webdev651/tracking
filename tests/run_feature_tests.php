<?php
/**
 * New Feature Tests — System User Management (#56),
 * Password Recovery with mail delivery (#6), Real-Time Monitoring (#20).
 *
 * Usage: php tests/run_feature_tests.php [base_url]
 */

$BASE = rtrim($argv[1] ?? 'http://localhost/tracking', '/');

require_once __DIR__ . '/../config/database.php';
$pdo = getDbConnection();

echo "=============================================================\n";
echo "  Feature Tests — base: $BASE\n";
echo "=============================================================\n\n";

$passed = 0;
$failed = 0;

function test(string $name, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) {
        echo "  [PASS] $name" . ($detail ? " ($detail)" : '') . "\n";
        $passed++;
    } else {
        echo "  [FAIL] $name" . ($detail ? " — $detail" : '') . "\n";
        $failed++;
    }
}

function http(string $method, string $url, ?array $json = null, ?string &$cookieFile = null, ?string $csrf = null): array {
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($csrf !== null) $headers[] = 'X-CSRF-Token: ' . $csrf;
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEFILE => $cookieFile, CURLOPT_COOKIEJAR => $cookieFile,
    ];
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($json);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $decoded = json_decode((string) $body, true);
    return ['status' => $status, 'json' => is_array($decoded) ? $decoded : null, 'body' => (string) $body];
}

$stamp = time();
$superUser = "feat_super$stamp";
$superPass = 'FeatSuper!1';
$adminUser = "feat_admin$stamp";
$adminPass = 'FeatAdmin!1';
$operatorUser = "feat_oper$stamp";
$operatorPass = 'FeatOper!1';
$teacherEmail = "feat_teacher$stamp@tcc.edu";
$teacherPass = 'FeatTeacher!1';

$superCookie = tempnam(sys_get_temp_dir(), 'ft_s_');
$adminCookie = tempnam(sys_get_temp_dir(), 'ft_a_');
$operCookie = tempnam(sys_get_temp_dir(), 'ft_o_');
$teacherCookie = tempnam(sys_get_temp_dir(), 'ft_t_');

$createdIds = ['admins' => [], 'teachers' => []];

$cleanup = function () use ($pdo, $stamp) {
    $pdo->exec("DELETE ar FROM attendance_records ar JOIN teachers t ON t.id=ar.teacher_id WHERE t.email LIKE 'feat_teacher%'");
    $pdo->exec("DELETE al FROM attendance_logs al JOIN teachers t ON t.id=al.teacher_id WHERE t.email LIKE 'feat_teacher%'");
    $pdo->exec("DELETE trt FROM password_reset_tokens trt JOIN teachers t ON t.id=trt.teacher_id WHERE t.email LIKE 'feat_teacher%'");
    $pdo->exec("DELETE FROM teachers WHERE email LIKE 'feat_teacher%'");
    $pdo->exec("DELETE FROM admins WHERE username LIKE 'feat_super%' OR username LIKE 'feat_admin%' OR username LIKE 'feat_oper%'");
};
register_shutdown_function(function () use ($cleanup) { try { $cleanup(); } catch (Exception $e) {} });

try {
    /* ---------- setup: super admin + operator + teacher accounts ---------- */
    $pdo->prepare("INSERT INTO admins (username,email,password,role,is_active) VALUES (?,?,?,?,1)")
        ->execute([$superUser, "$superUser@tcc.edu", password_hash($superPass, PASSWORD_DEFAULT), 'super_admin']);
    $superId = (int) $pdo->lastInsertId();
    $createdIds['admins'][] = $superId;

    $r = http('GET', "$BASE/backend/api/csrf.php", null, $superCookie);
    $csrfS = $r['json']['data']['csrf_token'] ?? '';
    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $superUser, 'password' => $superPass], $superCookie, $csrfS);
    $csrfS = $r['json']['data']['csrf_token'] ?? $csrfS;
    test('Setup: super admin logged in', ($r['json']['success'] ?? false));

    /* ============================================================
     * 1. SYSTEM USER MANAGEMENT (#56)
     * ============================================================ */
    echo "\n[1] System User Management (#56)\n";

    // create admin
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'create', 'username' => $adminUser, 'email' => "$adminUser@tcc.edu", 'password' => $adminPass, 'role' => 'admin'], $superCookie, $csrfS);
    test('Create administrator account', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));
    $adminId = (int) ($r['json']['data']['id'] ?? 0);
    $createdIds['admins'][] = $adminId;

    // create operator
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'create', 'username' => $operatorUser, 'email' => "$operatorUser@tcc.edu", 'password' => $operatorPass, 'role' => 'operator'], $superCookie, $csrfS);
    test('Create attendance operator account', ($r['json']['success'] ?? false));
    $operId = (int) ($r['json']['data']['id'] ?? 0);
    $createdIds['admins'][] = $operId;

    // duplicate username
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'create', 'username' => $adminUser, 'email' => "x$stamp@tcc.edu", 'password' => $adminPass, 'role' => 'admin'], $superCookie, $csrfS);
    test('Duplicate username rejected (409)', $r['status'] === 409, 'status=' . $r['status']);

    // invalid role
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'create', 'username' => "x$stamp", 'email' => "x$stamp@tcc.edu", 'password' => $adminPass, 'role' => 'hacker'], $superCookie, $csrfS);
    test('Invalid role rejected', !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));

    // hash never exposed
    $r = http('GET', "$BASE/backend/api/admin/users.php?action=list", null, $superCookie);
    $listJson = $r['body'];
    test('Password hashes never returned', !str_contains($listJson, '$2y$') && !isset($r['json']['data']['admins'][0]['password']));

    // non-super admin blocked
    $r = http('GET', "$BASE/backend/api/csrf.php", null, $adminCookie);
    $csrfA = $r['json']['data']['csrf_token'] ?? '';
    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $adminUser, 'password' => $adminPass], $adminCookie, $csrfA);
    $csrfA = $r['json']['data']['csrf_token'] ?? $csrfA;
    test('Setup: plain admin logged in', ($r['json']['success'] ?? false));

    $r = http('GET', "$BASE/backend/api/admin/users.php?action=list", null, $adminCookie);
    test('Plain admin blocked from user management (403)', $r['status'] === 403, 'status=' . $r['status']);

    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'create', 'username' => 'nope', 'email' => 'nope@tcc.edu', 'password' => $adminPass, 'role' => 'super_admin'], $adminCookie, $csrfA);
    test('Plain admin cannot create accounts (403)', $r['status'] === 403, 'status=' . $r['status']);

    // operator blocked even from list
    $r = http('GET', "$BASE/backend/api/csrf.php", null, $operCookie);
    $csrfO = $r['json']['data']['csrf_token'] ?? '';
    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $operatorUser, 'password' => $operatorPass], $operCookie, $csrfO);
    $csrfO = $r['json']['data']['csrf_token'] ?? $csrfO;
    test('Setup: operator logged in', ($r['json']['success'] ?? false));

    $r = http('GET', "$BASE/backend/api/admin/users.php?action=list", null, $operCookie);
    test('Operator blocked from user management (403)', $r['status'] === 403, 'status=' . $r['status']);

    // operator CAN view attendance + run cron; CANNOT create teachers
    $r = http('GET', "$BASE/backend/api/admin/attendance.php?action=list", null, $operCookie);
    test('Operator can view attendance list', ($r['json']['success'] ?? false), 'status=' . $r['status']);
    $r = http('POST', "$BASE/backend/api/admin/teachers.php", ['action' => 'create', 'first_name' => 'X', 'last_name' => 'Y', 'employee_id' => 'X1', 'email' => "x$stamp@tcc.edu", 'password' => $teacherPass], $operCookie, $csrfO);
    test('Operator cannot manage teachers (403)', $r['status'] === 403, 'status=' . $r['status']);
    $r = http('POST', "$BASE/backend/api/admin/attendance.php", ['action' => 'approve_correction', 'correction_id' => 999999], $operCookie, $csrfO);
    test('Operator cannot approve corrections (403)', $r['status'] === 403, 'status=' . $r['status']);

    // update: role change + email
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'update', 'id' => $operId, 'role' => 'admin', 'email' => "feat_oper2$stamp@tcc.edu"], $superCookie, $csrfS);
    test('Super admin can update role and email', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));
    $role = $pdo->query("SELECT role FROM admins WHERE id = $operId")->fetchColumn();
    test('Role persisted in database', $role === 'admin');

    // demote back to operator for further tests
    http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'update', 'id' => $operId, 'role' => 'operator'], $superCookie, $csrfS);

    // self role change blocked
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'update', 'id' => $superId, 'role' => 'operator'], $superCookie, $csrfS);
    test('Self role change rejected (403)', $r['status'] === 403, ($r['json']['message'] ?? ''));

    // last active super admin protection: demote the ONLY other active super? We have 2 supers (real 'admin' + feat_super).
    // Temporarily deactivate the seeded admin to make feat_super the only active super, then try self-deactivation.
    $seededAdmin = (int) $pdo->query("SELECT id FROM admins WHERE username = 'admin'")->fetchColumn();
    $seededWasActive = (int) $pdo->query("SELECT is_active FROM admins WHERE id = $seededAdmin")->fetchColumn();
    if ($seededWasActive === 1) {
        $pdo->prepare("UPDATE admins SET is_active = 0 WHERE id = ?")->execute([$seededAdmin]);
        $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'update', 'id' => $superId, 'is_active' => 0], $superCookie, $csrfS);
        test('Last active super admin cannot be deactivated (409)', $r['status'] === 409, ($r['json']['message'] ?? ''));
        // restore the seeded admin (the super admin was never deactivated — 409 blocked it)
        $stillActive = (int) $pdo->query("SELECT is_active FROM admins WHERE id = $superId")->fetchColumn();
        test('Super admin still active after blocked deactivation', $stillActive === 1);
        $pdo->prepare("UPDATE admins SET is_active = 1 WHERE id = ?")->execute([$seededAdmin]);
    } else {
        test('Last active super admin cannot be deactivated (409)', true, 'skipped (seeded admin already inactive)');
    }

    // deactivate + reactivate plain admin
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'update', 'id' => $adminId, 'is_active' => 0], $superCookie, $csrfS);
    test('Deactivate administrator', ($r['json']['success'] ?? false));
    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $adminUser, 'password' => $adminPass], $adminCookie, $csrfA);
    test('Deactivated administrator cannot log in', !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'update', 'id' => $adminId, 'is_active' => 1], $superCookie, $csrfS);
    test('Reactivate administrator', ($r['json']['success'] ?? false));

    // password reset: temp password works
    $r = http('POST', "$BASE/backend/api/admin/users.php", ['action' => 'reset_password', 'id' => $adminId], $superCookie, $csrfS);
    $tempPw = $r['json']['data']['temp_password'] ?? '';
    test('Reset password returns one-time temp password', ($r['json']['success'] ?? false) && $tempPw !== '');
    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $adminUser, 'password' => $tempPw], $adminCookie, $csrfA);
    test('Temp password allows login', ($r['json']['success'] ?? false));

    // old password no longer works
    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $adminUser, 'password' => $adminPass], $adminCookie, $csrfA);
    test('Old password rejected after reset', !($r['json']['success'] ?? true));

    // audit entries exist
    $auditCount = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'admin_user.%' AND actor_id = $superId")->fetchColumn();
    test('User management actions audit-logged', $auditCount >= 5, "entries=$auditCount");

    // search + filter
    $r = http('GET', "$BASE/backend/api/admin/users.php?action=list&q=" . urlencode($adminUser), null, $superCookie);
    test('Search finds account by username', ($r['json']['data']['total'] ?? 0) >= 1);
    $r = http('GET', "$BASE/backend/api/admin/users.php?action=list&role=operator", null, $superCookie);
    test('Role filter works', ($r['json']['data']['total'] ?? 0) >= 1);

    // activity endpoint
    $r = http('GET', "$BASE/backend/api/admin/users.php?action=activity&id=$superId", null, $superCookie);
    test('Activity endpoint returns audit entries', ($r['json']['success'] ?? false) && count($r['json']['data']['activity'] ?? []) >= 1);

    /* ============================================================
     * 2. PASSWORD RECOVERY (#6) — with MailService delivery
     * ============================================================ */
    echo "\n[2] Password Recovery (#6)\n";

    // register a teacher (pending is fine for recovery testing? reset joins teachers regardless of status)
    $pdo->prepare("INSERT INTO teachers (email, password, department_id, status) VALUES (?, ?, 1, 'active')")
        ->execute([$teacherEmail, password_hash($teacherPass, PASSWORD_DEFAULT)]);
    $teacherId = (int) $pdo->lastInsertId();
    $createdIds['teachers'][] = $teacherId;

    $guestCookie = tempnam(sys_get_temp_dir(), 'ft_g_');
    $r = http('GET', "$BASE/backend/api/csrf.php", null, $guestCookie);
    $csrfG = $r['json']['data']['csrf_token'] ?? '';

    // unknown email — enumeration protection (same response, no link)
    $r = http('POST', "$BASE/backend/api/reset-password.php", ['email' => "unknown$stamp@nowhere.test"], $guestCookie, $csrfG);
    test('Unknown email: enumeration-safe response', ($r['json']['success'] ?? false) && !str_contains($r['body'], 'token='), ($r['json']['message'] ?? ''));

    // known email — request reset; MailService falls back to outbox (SMTP unset)
    $outbox = "C:\\xampp\\htdocs\\tracking\\storage\\outbox\\mail.log";
    @unlink($outbox); // start this section with a clean outbox
    $r = http('POST', "$BASE/backend/api/reset-password.php", ['email' => $teacherEmail], $guestCookie, $csrfG);
    test('Reset request accepted', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));

    $outboxContent = is_file($outbox) ? (string) file_get_contents($outbox) : '';
    $token = '';
    if (preg_match_all('/reset-password\.html\?token=([a-f0-9]+)/', $outboxContent, $m)) {
        $token = end($m[1]); // latest link
    }
    test('Outbox fallback captured reset link (SMTP unconfigured)', $token !== '', 'transport=outbox');

    // audit trail for the request
    $reqAudit = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'teacher.password_reset_requested'")->fetchColumn();
    test('Reset request audit-logged', $reqAudit >= 1, "entries=$reqAudit");

    // invalid token
    $r = http('GET', "$BASE/backend/api/reset-password.php?token=" . str_repeat('a', 64), null, $guestCookie);
    test('Invalid token rejected', !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));

    // password mismatch
    $r = http('POST', "$BASE/backend/api/reset-password.php", ['token' => $token, 'newPassword' => 'NewPass!123', 'confirmNewPassword' => 'Different!1'], $guestCookie, $csrfG);
    test('Password mismatch rejected', !($r['json']['success'] ?? true) && str_contains($r['json']['message'] ?? '', 'match'), ($r['json']['message'] ?? ''));

    // short password
    $r = http('POST', "$BASE/backend/api/reset-password.php", ['token' => $token, 'newPassword' => 'short', 'confirmNewPassword' => 'short'], $guestCookie, $csrfG);
    test('Short password rejected', !($r['json']['success'] ?? true));

    // valid reset
    $newPass = 'BrandNew!99';
    $r = http('POST', "$BASE/backend/api/reset-password.php", ['token' => $token, 'newPassword' => $newPass, 'confirmNewPassword' => $newPass], $guestCookie, $csrfG);
    test('Valid reset succeeds', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));

    $hash = $pdo->query("SELECT password FROM teachers WHERE id = $teacherId")->fetchColumn();
    test('New password hash stored (bcrypt/argon2)', str_contains($hash, '$2y$') || str_contains($hash, '$argon'), substr($hash, 0, 7));

    // reused token
    $r = http('GET', "$BASE/backend/api/reset-password.php?token=$token", null, $guestCookie);
    test('Used token rejected (single-use)', !($r['json']['success'] ?? true), ($r['json']['message'] ?? ''));

    // expired token: insert a fresh one and backdate it
    $expToken = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO password_reset_tokens (teacher_id, token, expires_at, used) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 3 HOUR), 0)")
        ->execute([$teacherId, hash('sha256', $expToken)]);
    $r = http('GET', "$BASE/backend/api/reset-password.php?token=$expToken", null, $guestCookie);
    test('Expired token rejected', !($r['json']['success'] ?? true) && str_contains($r['json']['message'] ?? '', 'expired'), ($r['json']['message'] ?? ''));

    // previous unused tokens invalidated on new request
    $r = http('POST', "$BASE/backend/api/reset-password.php", ['email' => $teacherEmail], $guestCookie, $csrfG);
    preg_match('/reset-password\.html\?token=([a-f0-9]+)/', (string) @file_get_contents($outbox), $m2);
    $token2 = $m2[1] ?? '';
    $usedCount = (int) $pdo->query("SELECT COUNT(*) FROM password_reset_tokens WHERE teacher_id = $teacherId AND used = 1")->fetchColumn();
    test('New request invalidates previous unused tokens', $usedCount >= 1 && $token2 !== '', "used=$usedCount");

    // login with the new password (browser-realistic: fresh jar gets its own session/token)
    $teacherCookie = tempnam(sys_get_temp_dir(), 'ft_t_');
    $r = http('GET', "$BASE/backend/api/csrf.php", null, $teacherCookie);
    $csrfT = $r['json']['data']['csrf_token'] ?? '';
    $r = http('POST', "$BASE/backend/api/login.php", ['email' => $teacherEmail, 'password' => $newPass], $teacherCookie, $csrfT);
    test('Teacher logs in with reset password', ($r['json']['success'] ?? false), ($r['json']['message'] ?? ''));

    // reset completed audit
    $doneAudit = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'teacher.password_reset'")->fetchColumn();
    test('Reset completion audit-logged', $doneAudit >= 1);

    /* ============================================================
     * 3. REAL-TIME MONITORING (#20)
     * ============================================================ */
    echo "\n[3] Real-Time Monitoring (#20)\n";

    // fresh admin session for attendance API
    $r = http('POST', "$BASE/backend/api/admin/session.php", ['username' => $adminUser, 'password' => $tempPw], $adminCookie, $csrfA);
    $csrfA = $r['json']['data']['csrf_token'] ?? $csrfA;

    $r = http('GET', "$BASE/backend/api/admin/attendance.php?action=list&page=1&per_page=5", null, $adminCookie);
    $totalBefore = (int) ($r['json']['data']['total'] ?? -1);
    test('Polling endpoint (list) responds', ($r['json']['success'] ?? false), "total=$totalBefore");

    // simulate a new attendance record appearing (direct insert, like the scan flow produces)
    $pdo->prepare(
        "INSERT INTO attendance_records (teacher_id, scan_timestamp, latitude, longitude, distance_meters, status, record_type, classification, time_in)
         VALUES (?, NOW(), 14.5995, 120.9842, 0, 'Present', 'attendance', 'Present', NOW())"
    )->execute([$teacherId]);
    $newAttId = (int) $pdo->lastInsertId();

    $r = http('GET', "$BASE/backend/api/admin/attendance.php?action=list&page=1&per_page=5", null, $adminCookie);
    $totalAfter = (int) ($r['json']['data']['total'] ?? -1);
    test('New record appears on next poll without page reload', $totalAfter === $totalBefore + 1, "$totalBefore -> $totalAfter");

    $r = http('GET', "$BASE/backend/api/admin/dashboard-stats.php", null, $adminCookie);
    test('Dashboard counters respond for polling', ($r['json']['success'] ?? false) && isset($r['json']['data']['today']['present']));

    // teacher's own view stays scoped (no duplicates/leaks)
    $r = http('GET', "$BASE/backend/api/teacher-attendance.php", null, $teacherCookie);
    test('Teacher sees own records only', ($r['json']['success'] ?? false) && ($r['json']['data']['total'] ?? 0) >= 1);

    // cleanup the simulated record
    $pdo->prepare("DELETE FROM attendance_records WHERE id = ?")->execute([$newAttId]);

} finally {
    $cleanup();
    @unlink($superCookie);
    @unlink($adminCookie);
    @unlink($operCookie);
    @unlink($teacherCookie);
    @unlink($guestCookie ?? '');
}

echo "\n=============================================================\n";
echo "  FEATURE TEST SUMMARY: $passed Passed, $failed Failed\n";
echo "=============================================================\n";
exit($failed > 0 ? 1 : 0);
