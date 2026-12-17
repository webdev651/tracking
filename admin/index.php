<?php
/**
 * Administrator Dashboard — live statistics and charts.
 */
require_once __DIR__ . '/_guard.php';
admin_layout_start('Administrator Dashboard', 'fa-chart-line', 'dashboard');
?>
<p class="page-sub">Real-time overview of teacher attendance, accounts, and system activity.</p>

<div class="notice" id="liveStatus" style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem;"><i class="fas fa-satellite-dish"></i> Live monitoring active</div>
<div class="notice warn" id="liveError" style="display:none;margin-bottom:1rem;"></div>

<div class="grid-stats" id="statCards">
    <div class="stat-card navy"><div class="ic"><i class="fas fa-users"></i></div><div><div class="v" id="stTotal">—</div><div class="l">Registered Teachers</div></div></div>
    <div class="stat-card green"><div class="ic"><i class="fas fa-user-check"></i></div><div><div class="v" id="stActive">—</div><div class="l">Active Teachers</div></div></div>
    <div class="stat-card amber"><div class="ic"><i class="fas fa-user-clock"></i></div><div><div class="v" id="stPending">—</div><div class="l">Pending Accounts</div></div></div>
    <div class="stat-card green"><div class="ic"><i class="fas fa-circle-check"></i></div><div><div class="v" id="stPresent">—</div><div class="l">Present Today</div></div></div>
    <div class="stat-card amber"><div class="ic"><i class="fas fa-clock"></i></div><div><div class="v" id="stLate">—</div><div class="l">Late Today</div></div></div>
    <div class="stat-card red"><div class="ic"><i class="fas fa-circle-xmark"></i></div><div><div class="v" id="stAbsent">—</div><div class="l">Absent Today</div></div></div>
    <div class="stat-card"><div class="ic"><i class="fas fa-repeat"></i></div><div><div class="v" id="stSubs">—</div><div class="l">Substitute Today</div></div></div>
    <div class="stat-card navy"><div class="ic"><i class="fas fa-qrcode"></i></div><div><div class="v" id="stQr">—</div><div class="l">Active QR Codes</div></div></div>
</div>

<div class="grid-2">
    <div class="card">
        <h2><i class="fas fa-chart-column" style="color:var(--accent)"></i> Daily Attendance — This Month
            <span class="spacer small muted" id="rangeNote"></span></h2>
        <div class="chart-box"><canvas id="chartDaily"></canvas></div>
    </div>
    <div class="card">
        <h2><i class="fas fa-building-columns" style="color:var(--accent)"></i> Department Summary (This Month)</h2>
        <div class="chart-box-sm"><canvas id="chartDept"></canvas></div>
    </div>
</div>

<div class="card">
    <h2><i class="fas fa-clock-rotate-left" style="color:var(--accent)"></i> Recent Attendance Activity</h2>
    <div id="recentTable"></div>
</div>

<div class="grid-2-even">
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-triangle-exclamation" style="color:var(--amber)"></i> Items Needing Attention</h2>
        <div id="attentionList"></div>
    </div>
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-bolt" style="color:var(--accent)"></i> Quick Actions</h2>
        <div class="btn-group" style="gap:.6rem;">
            <a class="btn" href="qr-codes.php"><i class="fas fa-qrcode"></i> Generate QR</a>
            <a class="btn secondary" href="approvals.php"><i class="fas fa-user-check"></i> Approvals</a>
            <a class="btn secondary" href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a>
            <a class="btn secondary" href="reports.php"><i class="fas fa-file-export"></i> Reports</a>
            <button class="btn amber" id="btnRunAbsences"><i class="fas fa-user-slash"></i> Run Absence Check</button>
            <button class="btn secondary" id="btnRunTimeouts"><i class="fas fa-hourglass-end"></i> Run Auto Time-out</button>
        </div>
        <p class="small muted" style="margin-bottom:0;">The two run buttons execute the same logic as the scheduled cron tasks (cron/absences.php and cron/auto-timeout.php).</p>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', async () => {
    let dailyChart = null, deptChart = null;

    async function loadStats() {
        const data = (await adminApi('dashboard-stats.php')).data;

        document.getElementById('stTotal').textContent = data.teachers.total;
        document.getElementById('stActive').textContent = data.teachers.active;
        document.getElementById('stPending').textContent = data.teachers.pending;
        document.getElementById('stPresent').textContent = data.today.present;
        document.getElementById('stLate').textContent = data.today.late;
        document.getElementById('stAbsent').textContent = data.today.absent;
        document.getElementById('stSubs').textContent = data.today.substitute;
        document.getElementById('stQr').textContent = data.active_qr_codes;

        // Daily series chart
        const labels = data.daily_series.map(r => r.attendance_date.substring(5));
        const present = data.daily_series.map(r => Number(r.present) || 0);
        const late = data.daily_series.map(r => Number(r.late) || 0);
        const absent = data.daily_series.map(r => Number(r.absent) || 0);

        if (dailyChart) dailyChart.destroy();
        dailyChart = new Chart(document.getElementById('chartDaily'), {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    { label: 'Present', data: present, backgroundColor: '#16a34a', borderRadius: 4 },
                    { label: 'Late', data: late, backgroundColor: '#d97706', borderRadius: 4 },
                    { label: 'Absent', data: absent, backgroundColor: '#dc2626', borderRadius: 4 },
                ],
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } },
            },
        });

        // Department summary
        const dLabels = data.department_summary.map(r => r.department);
        if (deptChart) deptChart.destroy();
        deptChart = new Chart(document.getElementById('chartDept'), {
            type: 'doughnut',
            data: {
                labels: dLabels.length ? dLabels : ['No data'],
                datasets: [{
                    data: dLabels.length ? data.department_summary.map(r => (Number(r.present) || 0) + (Number(r.late) || 0) + (Number(r.absent) || 0)) : [1],
                    backgroundColor: ['#008DDA', '#41C9E2', '#1e3e62', '#16a34a', '#d97706', '#94a3b8', '#7c3aed', '#db2777'],
                }],
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 10 } } } } },
        });

        // Recent table
        renderTable(document.getElementById('recentTable'), [
            { label: 'Date', key: 'attendance_date' },
            { label: 'Teacher', key: 'teacher_name' },
            { label: 'Employee ID', key: 'employee_id' },
            { label: 'Subject', key: 'subject_name' },
            { label: 'Time In', render: r => r.time_in ? fmtTime(r.time_in) : '—' },
            { label: 'Status', render: r => statusBadge(r.classification) },
        ], data.recent, 'No attendance recorded yet.');

        // Attention list
        const items = [];
        if (data.pending_accounts > 0) items.push('<div class="notice warn" style="margin-bottom:.6rem;"><i class="fas fa-user-clock"></i> ' + data.pending_accounts + ' teacher registration(s) awaiting approval. <a href="approvals.php">Review now</a></div>');
        if (data.pending_corrections > 0) items.push('<div class="notice warn" style="margin-bottom:.6rem;"><i class="fas fa-pen-to-square"></i> ' + data.pending_corrections + ' attendance correction(s) awaiting approval. <a href="corrections.php">Review now</a></div>');
        if (data.active_qr_codes === 0) items.push('<div class="notice" style="margin-bottom:.6rem;"><i class="fas fa-qrcode"></i> No active QR code. Teachers cannot scan until one is generated. <a href="qr-codes.php">Generate QR</a></div>');
        if (!items.length) items.push('<p class="muted small" style="margin:0;">Everything looks good — no pending approvals and an active QR code exists.</p>');
        document.getElementById('attentionList').innerHTML = items.join('');
    }

    document.getElementById('btnRunAbsences').addEventListener('click', async (e) => {
        if (!(await confirmDialog('Process absences now? Teachers whose attendance window has passed without a record will be marked Absent.', 'Run absence processing'))) return;
        busyButton(e.currentTarget, true, 'Processing...');
        try {
            const r = await adminApi('attendance.php?action=run_absences');
            toast('Marked ' + r.data.marked_absent + ' teacher(s) absent.', 'success');
            loadStats();
        } catch (err) { toast(err.message, 'error'); }
        busyButton(e.currentTarget, false);
    });

    document.getElementById('btnRunTimeouts').addEventListener('click', async (e) => {
        busyButton(e.currentTarget, true, 'Processing...');
        try {
            const r = await adminApi('attendance.php?action=run_timeouts');
            toast('Closed ' + r.data.closed + ' attendance record(s) with automatic time-out.', 'success');
            loadStats();
        } catch (err) { toast(err.message, 'error'); }
        busyButton(e.currentTarget, false);
    });

    loadStats().catch((err) => toast(err.message, 'error'));

    // Feature #20: real-time dashboard — refresh stats, counters, and the
    // recent activity table every 12 seconds; pauses in hidden tabs.
    startAutoRefresh(loadStats, 12000, {
        statusEl: document.getElementById('liveStatus'),
        errorEl: document.getElementById('liveError'),
    });
});
</script>
<?php admin_layout_end(); ?>
