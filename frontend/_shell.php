<?php
/**
 * Teacher Page Shell — shared sidebar, topbar, CSS for all teacher pages.
 *
 * Usage:
 *   require __DIR__ . '/../includes/session.php';
 *   start_session();
 *   $TEACHER_ID = require_teacher_page();
 *   teacher_shell_start('Page Title', 'icon', 'active-key');
 *   ... content ...
 *   teacher_shell_end();
 */

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

/** Load the authenticated teacher's summary for the shell. */
function teacher_shell_user(): array {
    static $user = null;
    if ($user !== null) {
        return $user;
    }
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        "SELECT t.id, t.email, t.status, t.first_name, t.middle_name, t.last_name, t.employee_id,
                d.name AS department_name
         FROM teachers t LEFT JOIN departments d ON d.id = t.department_id
         WHERE t.id = ?"
    );
    $stmt->execute([get_teacher_id()]);
    $user = $stmt->fetch() ?: [];
    return $user;
}

function teacher_shell_start(string $title, string $icon = 'fa-table-columns', string $active = ''): void {
    $u = teacher_shell_user();
    $displayName = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
    $initial = strtoupper(substr($displayName !== '' ? $displayName : ($u['email'] ?? 'T'), 0, 1));
    $csrf = get_csrf_token() ?? ensure_csrf_token();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($title) ?> — Teacher | QR Attendance</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<script>window.CSRF_TOKEN = <?= json_encode($csrf) ?>;</script>
</head>
<body class="admin-body teacher-body">

<nav class="sidebar" id="sidebar">
    <a class="sidebar-brand" href="dashboard.php">
        <i class="fas fa-qrcode"></i>
        <span>TCC Attendance<small>Teacher Portal</small></span>
    </a>
    <ul class="sidebar-menu">
        <li><a href="dashboard.php" class="<?= $active === 'dashboard' ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> Dashboard</a></li>
        <li><a href="scan.php" class="<?= $active === 'scan' ? 'active' : '' ?>"><i class="fas fa-camera"></i> Scan QR Attendance</a></li>
        <li class="menu-label">My Classes</li>
        <li><a href="schedule.php" class="<?= $active === 'schedule' ? 'active' : '' ?>"><i class="fas fa-calendar-days"></i> Teaching Schedule</a></li>
        <li><a href="my-subjects.php" class="<?= $active === 'subjects' ? 'active' : '' ?>"><i class="fas fa-book"></i> Assigned Subjects</a></li>
        <li><a href="my-sections.php" class="<?= $active === 'sections' ? 'active' : '' ?>"><i class="fas fa-users-line"></i> Assigned Sections</a></li>
        <li><a href="my-rooms.php" class="<?= $active === 'rooms' ? 'active' : '' ?>"><i class="fas fa-door-open"></i> Assigned Rooms</a></li>
        <li class="menu-label">Attendance</li>
        <li><a href="attendance-history.php" class="<?= $active === 'history' ? 'active' : '' ?>"><i class="fas fa-clock-rotate-left"></i> Attendance History</a></li>
        <li class="menu-label">Account</li>
        <li><a href="account.php" class="<?= $active === 'account' ? 'active' : '' ?>"><i class="fas fa-user-tie"></i> Profile &amp; Settings</a></li>
    </ul>
    <div class="sidebar-footer">
        <div class="who"><i class="fas fa-chalkboard-user"></i> <?= htmlspecialchars($displayName !== '' ? $displayName : ($u['email'] ?? 'Teacher')) ?></div>
        <a href="#" id="teacherLogoutLink"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</nav>

<main class="main">
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:.9rem;">
            <button class="hamburger" id="hamburger" type="button" aria-label="Menu"><i class="fas fa-bars"></i></button>
            <div>
                <h1><i class="fas <?= htmlspecialchars($icon) ?>" style="color:var(--accent)"></i> <?= htmlspecialchars($title) ?></h1>
                <div class="crumb"><?= htmlspecialchars($u['employee_id'] ? ('Employee ID ' . $u['employee_id'] . ' • ') : '') ?><?= htmlspecialchars($u['department_name'] ?? 'No department') ?></div>
            </div>
        </div>
        <div class="user-chip">
            <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        </div>
    </div>
    <?php if (($u['status'] ?? '') !== 'active'): ?>
    <div class="notice warn" style="margin-bottom:1.2rem;"><i class="fas fa-triangle-exclamation"></i>
        Your account is <strong><?= htmlspecialchars($u['status'] ?? 'pending') ?></strong>. Attendance features are available only to approved, active teachers.</div>
    <?php elseif (empty($u['first_name']) || empty($u['employee_id'])): ?>
    <div class="notice warn" style="margin-bottom:1.2rem;"><i class="fas fa-id-card"></i>
        Your official profile has not been completed by the administrator yet — attendance scanning requires it.</div>
    <?php endif; ?>
<?php
}

function teacher_shell_end(): void {
    ?>
</main>

<div id="toastWrap"></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
window.TEACHER_API = '../backend/api/';
</script>
<script src="../assets/js/admin-common.js"></script>
<script>
/* Reuse admin-common helpers but point api() calls at teacher endpoints through teacherApi(). */
async function teacherApi(endpoint, options = {}) {
    const opts = {
        method: options.method || 'GET',
        headers: { 'X-CSRF-Token': CSRF_TOKEN },
        credentials: 'include',
    };
    if (options.body !== undefined) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(options.body);
    }
    const res = await fetch(window.TEACHER_API + endpoint, opts);
    let data;
    try { data = await res.json(); } catch (e) { throw new Error('Server returned an invalid response (' + res.status + ').'); }
    if (!res.ok || data.success === false) {
        if (res.status === 401) { window.location.href = 'login.php'; }
        throw new Error(data.message || 'Request failed (' + res.status + ').');
    }
    if (data.data && data.data.csrf_token) CSRF_TOKEN = data.data.csrf_token;
    return data;
}

document.addEventListener('DOMContentLoaded', async () => {
    document.getElementById('hamburger')?.addEventListener('click', () => document.getElementById('sidebar')?.classList.toggle('open'));
    try {
        const res = await fetch(window.TEACHER_API + 'check-auth.php', { credentials: 'include' });
        const data = await res.json();
        if (data.success && data.data && data.data.csrf_token) CSRF_TOKEN = data.data.csrf_token;
    } catch (e) { /* page guards handle redirect */ }
});
document.addEventListener('click', async (e) => {
    if (!e.target.closest('#teacherLogoutLink')) return;
    e.preventDefault();
    try { await fetch(window.TEACHER_API + 'logout.php', { credentials: 'include' }); } catch (err) {}
    window.location.href = 'login.php';
});
</script>
</body>
</html>
<?php
}
