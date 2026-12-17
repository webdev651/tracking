<?php
/**
 * Attendance Reports — daily/weekly/monthly/custom/teacher/department/status + exports.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/_guard.php';

$pdo = getDbConnection();
$departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
$teachers = $pdo->query("SELECT id, CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')) AS name FROM teachers WHERE status='active' ORDER BY first_name")->fetchAll();

admin_layout_start('Attendance Reports', 'fa-file-export', 'reports');
?>
<p class="page-sub">Generate attendance reports from real records and download them as Excel or PDF.</p>

<div class="card">
    <h2><i class="fas fa-sliders" style="color:var(--accent)"></i> Report Parameters</h2>
    <div class="inline-filters">
        <div style="max-width:180px;"><label>Report Type</label>
            <select class="form" id="rType">
                <option value="daily">Daily</option>
                <option value="weekly">Weekly</option>
                <option value="monthly">Monthly</option>
                <option value="custom">Custom Range</option>
                <option value="teacher">Teacher Report</option>
                <option value="department">Department Summary</option>
            </select></div>
        <div style="max-width:160px;"><label>From (date)</label><input type="date" class="form" id="rFrom" value="<?= date('Y-m-d') ?>"></div>
        <div style="max-width:160px;" id="wrapTo"><label>To (date)</label><input type="date" class="form" id="rTo" value="<?= date('Y-m-d') ?>"></div>
        <div style="max-width:170px;"><label>Department</label><select class="form" id="rDept"><option value="">All</option>
            <?php foreach ($departments as $d): ?><option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option><?php endforeach; ?></select></div>
        <div style="max-width:200px;" id="wrapTeacher"><label>Teacher</label><select class="form" id="rTeacher"><option value="">All</option>
            <?php foreach ($teachers as $t): if (trim($t['name']) === '') continue; ?><option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option><?php endforeach; ?></select></div>
        <div style="max-width:170px;"><label>Status Filter</label><select class="form" id="rStatus"><option value="">All statuses</option>
            <option>Present</option><option>Late</option><option>Absent</option>
            <option>Substitute Present</option><option>Substitute Late</option></select></div>
        <div><label>&nbsp;</label><button class="btn" id="btnRun"><i class="fas fa-magnifying-glass-chart"></i> Generate</button></div>
        <div><label>&nbsp;</label><button class="btn green" id="btnXls"><i class="fas fa-file-excel"></i> Excel</button></div>
        <div><label>&nbsp;</label><button class="btn red" id="btnPdf"><i class="fas fa-file-pdf"></i> PDF</button></div>
    </div>
</div>

<div class="card">
    <h2 id="reportTitle"><i class="fas fa-chart-simple" style="color:var(--royal)"></i> Report Preview</h2>
    <div class="grid-stats" id="summaryCards" style="display:none;">
        <div class="stat-card green"><div class="ic"><i class="fas fa-circle-check"></i></div><div><div class="v" id="sumTotal">0</div><div class="l">Total Records</div></div></div>
        <div class="stat-card green"><div class="ic"><i class="fas fa-user-check"></i></div><div><div class="v" id="sumPresent">0</div><div class="l">Present</div></div></div>
        <div class="stat-card amber"><div class="ic"><i class="fas fa-clock"></i></div><div><div class="v" id="sumLate">0</div><div class="l">Late</div></div></div>
        <div class="stat-card red"><div class="ic"><i class="fas fa-circle-xmark"></i></div><div><div class="v" id="sumAbsent">0</div><div class="l">Absent</div></div></div>
    </div>
    <div id="reportTable"></div>
</div>

<script>
function reportParams() {
    const p = new URLSearchParams({
        type: document.getElementById('rType').value,
        from: document.getElementById('rFrom').value || '<?= date('Y-m-d') ?>',
    });
    if (p.get('type') === 'custom' || p.get('type') === 'teacher' || p.get('type') === 'department') {
        p.set('to', document.getElementById('rTo').value || p.get('from'));
    }
    const dept = document.getElementById('rDept').value;
    if (dept) p.set('department_id', dept);
    const teacher = document.getElementById('rTeacher').value;
    if (teacher && p.get('type') === 'teacher') p.set('teacher_id', teacher);
    const status = document.getElementById('rStatus').value;
    if (status) p.set('status', status);
    return p;
}

async function runReport() {
    const data = (await adminApi('reports.php?' + reportParams())).data;
    document.getElementById('reportTitle').innerHTML = '<i class="fas fa-chart-simple" style="color:var(--royal)"></i> ' + escapeHtml(data.title);

    if (data.summary) {
        document.getElementById('summaryCards').style.display = 'grid';
        document.getElementById('sumTotal').textContent = data.summary.total;
        document.getElementById('sumPresent').textContent = data.summary.present;
        document.getElementById('sumLate').textContent = data.summary.late;
        document.getElementById('sumAbsent').textContent = data.summary.absent;
    } else {
        document.getElementById('summaryCards').style.display = 'none';
    }

    renderTable(document.getElementById('reportTable'), data.headers.map((h, i) => ({ label: h, render: r => escapeHtml(r[i] ?? '') })), data.rows, 'No records found for these parameters.');
}

document.getElementById('btnRun').onclick = () => runReport().catch((err) => toast(err.message, 'error'));
document.getElementById('btnXls').onclick = () => window.open('reports.php?' + reportParams().toString() + '&export=xls', '_blank');
document.getElementById('btnPdf').onclick = () => window.open('reports.php?' + reportParams().toString() + '&export=pdf', '_blank');

document.getElementById('rType').addEventListener('change', (e) => {
    const t = e.target.value;
    document.getElementById('wrapTeacher').style.display = t === 'teacher' ? '' : 'none';
    document.getElementById('wrapTo').style.display = (t === 'daily') ? 'none' : '';
});

document.getElementById('wrapTeacher').style.display = 'none';
runReport().catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
