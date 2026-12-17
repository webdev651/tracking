<?php
/**
 * Admin Layout — shared sidebar, topbar, and footer.
 *
 * Usage:
 *   require __DIR__ . '/_guard.php';
 *   admin_layout_start('Page Title', 'icons', 'active-page-id');
 *   ... page content ...
 *   admin_layout_end();
 */

function admin_layout_start(string $title, string $icon = 'fa-table-columns', string $active = ''): void {
    global $ADMIN_USERNAME, $ADMIN_ROLE, $CSRF_TOKEN, $ADMIN_ID;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($title) ?> — Admin | QR Attendance System</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<script>window.CSRF_TOKEN = <?= json_encode($CSRF_TOKEN) ?>;</script>
</head>
<body class="admin-body">

<nav class="sidebar" id="sidebar">
    <a class="sidebar-brand" href="index.php">
        <img src="../assets/images/tcc-logo.png" alt="TCC" style="width:36px;height:36px;object-fit:contain;flex:none;">
        <span>Talisay City College<small>Admin Attendance Portal</small></span>
    </a>
    <ul class="sidebar-menu">
        <li><a href="index.php" class="<?= $active === 'dashboard' ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> Dashboard</a></li>
        <li class="menu-label">People</li>
        <li><a href="teachers.php" class="<?= $active === 'teachers' ? 'active' : '' ?>"><i class="fas fa-users"></i> Teachers</a></li>
        <li><a href="approvals.php" class="<?= $active === 'approvals' ? 'active' : '' ?>"><i class="fas fa-user-check"></i> Registration Approvals</a></li>
        <li class="menu-label">Academics</li>
        <li><a href="departments.php" class="<?= $active === 'departments' ? 'active' : '' ?>"><i class="fas fa-building-columns"></i> Departments</a></li>
        <li><a href="subjects.php" class="<?= $active === 'subjects' ? 'active' : '' ?>"><i class="fas fa-book"></i> Subjects</a></li>
        <li><a href="sections.php" class="<?= $active === 'sections' ? 'active' : '' ?>"><i class="fas fa-users-line"></i> Sections</a></li>
        <li><a href="rooms.php" class="<?= $active === 'rooms' ? 'active' : '' ?>"><i class="fas fa-door-open"></i> Rooms</a></li>
        <li><a href="assignments.php" class="<?= $active === 'assignments' ? 'active' : '' ?>"><i class="fas fa-calendar-days"></i> Assignments &amp; Schedules</a></li>
        <li><a href="substitutes.php" class="<?= $active === 'substitutes' ? 'active' : '' ?>"><i class="fas fa-repeat"></i> Substitute Teachers</a></li>
        <li class="menu-label">Attendance</li>
        <li><a href="attendance.php" class="<?= $active === 'attendance' ? 'active' : '' ?>"><i class="fas fa-clipboard-check"></i> Attendance Monitoring</a></li>
        <li><a href="corrections.php" class="<?= $active === 'corrections' ? 'active' : '' ?>"><i class="fas fa-pen-to-square"></i> Corrections &amp; Approvals</a></li>
        <li><a href="reports.php" class="<?= $active === 'reports' ? 'active' : '' ?>"><i class="fas fa-file-export"></i> Reports</a></li>
        <li class="menu-label">System</li>
        <li><a href="qr-codes.php" class="<?= $active === 'qr' ? 'active' : '' ?>"><i class="fas fa-qrcode"></i> QR Code Management</a></li>
        <li><a href="geofence.php" class="<?= $active === 'geofence' ? 'active' : '' ?>"><i class="fas fa-location-crosshairs"></i> Geofence Configuration</a></li>
        <?php if ($ADMIN_ROLE === 'super_admin'): ?>
        <li><a href="users.php" class="<?= $active === 'users' ? 'active' : '' ?>"><i class="fas fa-user-gear"></i> System Users</a></li>
        <?php endif; ?>
        <?php if ($ADMIN_ROLE !== 'operator'): ?>
        <li><a href="audit-logs.php" class="<?= $active === 'audit' ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i> Audit Logs</a></li>
        <?php endif; ?>
        <li><a href="settings.php" class="<?= $active === 'settings' ? 'active' : '' ?>"><i class="fas fa-gear"></i> System Settings</a></li>
    </ul>
    <div class="sidebar-footer">
        <div class="who"><i class="fas fa-user-shield"></i> <?= htmlspecialchars($ADMIN_USERNAME) ?> <span style="opacity:.6">(<?= htmlspecialchars($ADMIN_ROLE) ?>)</span></div>
        <a href="#" id="adminLogoutLink"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</nav>

<main class="main">
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:.9rem;">
            <button class="hamburger" id="hamburger" type="button" aria-label="Menu"><i class="fas fa-bars"></i></button>
            <div>
                <h1><i class="fas <?= htmlspecialchars($icon) ?>" style="color:var(--accent)"></i> <?= htmlspecialchars($title) ?></h1>
                <div class="crumb">QR Code-Based Teacher Attendance Monitoring System with Geofencing</div>
            </div>
        </div>
        <div class="user-chip">
            <div class="avatar"><?= strtoupper(substr($ADMIN_USERNAME, 0, 1)) ?></div>
        </div>
    </div>
<?php
}

function admin_layout_end(): void {
    ?>
</main>

<div id="toastWrap"></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="../assets/js/admin-common.js"></script>
<script>
document.addEventListener('click', async (e) => {
    const link = e.target.closest('#adminLogoutLink');
    if (!link) return;
    e.preventDefault();
    try {
        await fetch('../backend/api/admin/session.php', { method: 'DELETE', credentials: 'include', headers: { 'X-CSRF-Token': CSRF_TOKEN } });
    } catch (err) { /* proceed */ }
    window.location.href = 'login.php';
});
</script>
</body>
</html>
<?php
}
