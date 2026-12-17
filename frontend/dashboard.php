<?php
/**
 * Teacher Dashboard — profile, today's classes, attendance stats.
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('Teacher Dashboard', 'fa-chart-line', 'dashboard');
?>
<p class="page-sub" id="welcomeLine">Loading your information…</p>

<div class="quick-banner" style="background:linear-gradient(135deg,#0b192c,#1e3e62);color:#fff;padding:1.4rem 1.6rem;border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:1.4rem;flex-wrap:wrap;">
    <div>
        <h3 style="margin:0 0 6px 0;font-size:1.2rem;"><i class="fas fa-qrcode"></i> Ready to scan attendance?</h3>
        <p style="margin:0;color:#cbd5e1;font-size:.88rem;">Make sure you are inside the campus geofence, then scan the school QR code. Scanning verifies your schedule automatically.</p>
    </div>
    <a href="scan.php" class="btn" style="background:#41C9E2;color:#0b192c;font-weight:700;"><i class="fas fa-camera"></i> Scan QR Now</a>
</div>

<div class="grid-stats" id="statCards">
    <div class="stat-card navy"><div class="ic"><i class="fas fa-user-tie"></i></div><div><div class="v" id="stName" style="font-size:1.05rem;">—</div><div class="l" id="stEmployee">Employee ID —</div></div></div>
    <div class="stat-card green"><div class="ic"><i class="fas fa-calendar-check"></i></div><div><div class="v" id="stToday">—</div><div class="l">Today's Status</div></div></div>
    <div class="stat-card"><div class="ic"><i class="fas fa-calendar-days"></i></div><div><div class="v" id="stClasses">0</div><div class="l">Classes Today</div></div></div>
    <div class="stat-card green"><div class="ic"><i class="fas fa-circle-check"></i></div><div><div class="v" id="stPresent">0</div><div class="l">Present (This Month)</div></div></div>
    <div class="stat-card amber"><div class="ic"><i class="fas fa-clock"></i></div><div><div class="v" id="stLate">0</div><div class="l">Late (This Month)</div></div></div>
    <div class="stat-card red"><div class="ic"><i class="fas fa-circle-xmark"></i></div><div><div class="v" id="stAbsent">0</div><div class="l">Absent (This Month)</div></div></div>
</div>

<div class="grid-2">
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-calendar-day" style="color:var(--accent)"></i> Today's Classes</h2>
        <div id="todayTable"></div>
    </div>
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-chart-column" style="color:var(--accent)"></i> Attendance Trend (This Month)</h2>
        <div class="chart-box-sm"><canvas id="chartMonth"></canvas></div>
    </div>
</div>

<div class="card" style="margin-top:1.4rem;">
    <h2><i class="fas fa-clock-rotate-left" style="color:var(--royal)"></i> Recent Activity
        <span class="spacer"><a class="btn sm secondary" href="attendance-history.php">View Full History</a></span></h2>
    <div id="recentTable"></div>
</div>

<script>
async function loadDashboard() {
    const data = (await teacherApi('teacher-data.php')).data;
    const t = data.teacher;
    const name = [t.first_name, t.last_name].filter(Boolean).join(' ');
    document.getElementById('welcomeLine').textContent = 'Welcome back, ' + (name || t.email.split('@')[0]) + ' — ' + (t.department_name || 'No department assigned');
    document.getElementById('stName').textContent = name || t.email;
    document.getElementById('stEmployee').textContent = 'Employee ID ' + (t.employee_id || 'pending') + ' • ' + (t.department_name || 'No department');

    // Today's status from attendance rows
    const ta = data.today_attendance;
    if (ta) {
        const open = ta.time_out === null;
        document.getElementById('stToday').innerHTML = statusBadge(ta.classification) + (open ? ' <span class="badge info">in</span>' : ' <span class="badge secondary">out ' + fmtTime(ta.time_out) + '</span>');
        document.getElementById('stToday').style.fontSize = '1.05rem';
    } else {
        document.getElementById('stToday').innerHTML = '<span class="badge secondary">Not yet scanned</span>';
    }

    document.getElementById('stClasses').textContent = data.today_schedule.length;
    document.getElementById('stPresent').textContent = data.month.present_days || 0;
    document.getElementById('stLate').textContent = data.month.late_days || 0;
    document.getElementById('stAbsent').textContent = data.month.absent_days || 0;

    // Today's classes table
    renderTable(document.getElementById('todayTable'), [
        { label: 'Time', render: r => fmtTime(r.start_time) + ' – ' + fmtTime(r.end_time) },
        { label: 'Subject', render: r => escapeHtml(r.subject_name || '—') + (r.is_substitute == 1 ? ' <span class="badge primary">SUB</span>' : '') },
        { label: 'Section', key: 'section_name' },
        { label: 'Room', render: r => escapeHtml(r.room_name || '—') },
        { label: 'Status', render: r => r.attendance ? statusBadge(r.attendance.classification) : '<span class="badge secondary">Not scanned</span>' },
    ], data.today_schedule, 'No classes scheduled today. Attendance scanning verifies against your assigned schedule.');

    // Month trend chart (daily counts from recent + history endpoint not needed; use month aggregates)
    const trendData = [data.month.present_days || 0, data.month.late_days || 0, data.month.absent_days || 0];
    new Chart(document.getElementById('chartMonth'), {
        type: 'doughnut',
        data: {
            labels: ['Present', 'Late', 'Absent'],
            datasets: [{ data: trendData, backgroundColor: ['#16a34a', '#d97706', '#dc2626'] }],
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } } },
    });

    // Recent activity
    renderTable(document.getElementById('recentTable'), [
        { label: 'Date', render: r => fmtDateTime(r.scan_timestamp) },
        { label: 'Type', render: r => r.record_type === 'attendance' ? '<span class="badge info">Attendance</span>' : '<span class="badge secondary">Scan log</span>' },
        { label: 'Status', render: r => statusBadge(r.classification || r.status) },
        { label: 'Distance', render: r => r.distance_meters != null ? Number(r.distance_meters).toFixed(1) + ' m' : '—' },
    ], data.recent, 'No attendance activity yet — scan the QR code to get started.');
}

loadDashboard().catch((err) => toast(err.message, 'error'));
</script>
<?php teacher_shell_end(); ?>
