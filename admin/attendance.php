<?php
/**
 * Attendance Monitoring — records table with filters + scan activity.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/_guard.php';

$pdo = getDbConnection();
$departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
$teachers = $pdo->query("SELECT id, CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')) AS name FROM teachers ORDER BY first_name")->fetchAll();
$subjects = $pdo->query("SELECT id, name FROM subjects ORDER BY name")->fetchAll();
$sections = $pdo->query("SELECT id, name FROM sections ORDER BY name")->fetchAll();
$rooms = $pdo->query("SELECT id, name FROM rooms ORDER BY name")->fetchAll();

admin_layout_start('Attendance Monitoring', 'fa-clipboard-check', 'attendance');
?>
<p class="page-sub">Live attendance records with full GPS verification data. Use corrections &amp; approvals for changes — records are never silently overwritten.</p>
<div class="notice" id="liveStatus" style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem;"><i class="fas fa-satellite-dish"></i> Live monitoring active</div>
<div class="notice warn" id="liveError" style="display:none;margin-bottom:1rem;"></div>

<div class="card">
    <h2><i class="fas fa-table-list" style="color:var(--accent)"></i> Attendance Records</h2>
    <div class="inline-filters">
        <div style="max-width:220px;"><label>Search</label><input class="form" id="fQ" placeholder="Name, email, employee ID"></div>
        <div style="max-width:160px;"><label>Status</label>
            <select class="form" id="fStatus"><option value="">All</option>
                <option>Present</option><option>Late</option><option>Absent</option>
                <option>Substitute Present</option><option>Substitute Late</option>
            </select></div>
        <div style="max-width:170px;"><label>Department</label><select class="form" id="fDept"><option value="">All</option>
            <?php foreach ($departments as $d): ?><option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option><?php endforeach; ?>
        </select></div>
        <div style="max-width:170px;"><label>Teacher</label><select class="form" id="fTeacher"><option value="">All</option>
            <?php foreach ($teachers as $t): if (trim($t['name']) === '') continue; ?><option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option><?php endforeach; ?>
        </select></div>
        <div style="max-width:150px;"><label>Subject</label><select class="form" id="fSubject"><option value="">All</option>
            <?php foreach ($subjects as $s): ?><option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option><?php endforeach; ?>
        </select></div>
        <div style="max-width:150px;"><label>Section</label><select class="form" id="fSection"><option value="">All</option>
            <?php foreach ($sections as $s): ?><option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option><?php endforeach; ?>
        </select></div>
        <div style="max-width:130px;"><label>Room</label><select class="form" id="fRoom"><option value="">All</option>
            <?php foreach ($rooms as $r): ?><option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option><?php endforeach; ?>
        </select></div>
        <div style="max-width:150px;"><label>From</label><input type="date" class="form" id="fFrom"></div>
        <div style="max-width:150px;"><label>To</label><input type="date" class="form" id="fTo"></div>
        <div><label>&nbsp;</label><button class="btn" id="btnApply"><i class="fas fa-filter"></i> Apply</button></div>
        <div><label>&nbsp;</label><button class="btn secondary" id="btnExportXls"><i class="fas fa-file-excel"></i> Excel</button></div>
        <div><label>&nbsp;</label><button class="btn secondary" id="btnExportPdf"><i class="fas fa-file-pdf"></i> PDF</button></div>
    </div>
    <div id="attTable"></div>
    <div class="table-footer" id="pager"></div>
</div>

<div class="card">
    <h2><i class="fas fa-satellite-dish" style="color:var(--royal)"></i> Scan Activity Log (attempts &amp; rejections)</h2>
    <div class="inline-filters">
        <div style="max-width:200px;"><label>Result</label>
            <select class="form" id="logResult">
                <option value="all">All results</option>
                <option value="success">Success</option><option value="invalid_qr">Invalid QR</option>
                <option value="expired_qr">Expired QR</option><option value="inactive_qr">Inactive QR</option>
                <option value="outside_geofence">Outside Geofence</option><option value="duplicate">Duplicate</option>
                <option value="schedule_mismatch">Schedule Mismatch</option><option value="error">Error</option>
            </select></div>
        <div><label>&nbsp;</label><button class="btn secondary" id="btnLogReload"><i class="fas fa-rotate"></i> Refresh</button></div>
    </div>
    <div id="logTable"></div>
</div>

<script>
let page = 1;

function filterParams(extra = {}) {
    const p = new URLSearchParams(extra);
    const map = { q: 'fQ', status: 'fStatus', department_id: 'fDept', teacher_id: 'fTeacher', subject_id: 'fSubject', section_id: 'fSection', room_id: 'fRoom', from: 'fFrom', to: 'fTo' };
    for (const [k, id] of Object.entries(map)) {
        const v = document.getElementById(id).value;
        if (v) p.set(k, v);
    }
    return p;
}

async function loadRecords() {
    const p = filterParams({ page, per_page: 20 });
    const data = (await adminApi('attendance.php?action=list&' + p)).data;
    renderTable(document.getElementById('attTable'), [
        { label: 'Date', key: 'attendance_date' },
        { label: 'Teacher', render: r => '<strong>' + escapeHtml(r.teacher_name) + '</strong><br><span class="small muted mono">' + escapeHtml(r.employee_id || '') + '</span>' },
        { label: 'Dept', render: r => escapeHtml(r.department_name || '—') },
        { label: 'Class', render: r => escapeHtml(r.subject_name || '—') + '<br><span class="small muted">' + escapeHtml(r.section_name || '—') + ' / ' + escapeHtml(r.room_name || '—') + '</span>' },
        { label: 'Time In', render: r => r.time_in ? fmtTime(r.time_in) : '—' },
        { label: 'Time Out', render: r => r.time_out ? fmtTime(r.time_out) : '—' + (r.time_out_source ? ' <span class="badge secondary" style="font-size:.6rem;">' + escapeHtml(r.time_out_source) + '</span>' : '') },
        { label: 'Status', render: r => statusBadge(r.classification) + (r.is_substitute == 1 ? ' <span class="badge info">SUB</span>' : '') },
        { label: 'GPS', render: r => (r.gps_accuracy != null ? '<i class="fas fa-satellite-dish" title="Accuracy"></i> ' + Number(r.gps_accuracy).toFixed(0) + 'm' : '—') + (r.distance_meters != null ? ' <i class="fas fa-ruler" title="Distance"></i> ' + Number(r.distance_meters).toFixed(0) + 'm' : '') },
        { label: 'Actions', render: r => '<button class="btn sm secondary" onclick="correctRecord(' + r.id + ', \'' + escapeHtml(r.classification || '') + '\')"><i class="fas fa-pen-to-square"></i> Correct</button>' },
    ], data.records, 'No attendance records match the filters.');
    renderPager(document.getElementById('pager'), data.page, data.total_pages, data.total, data.per_page, (n) => { page = n; loadRecords(); });
}

function correctRecord(id, currentStatus) {
    openModal(
        '<div class="notice warn">Corrections preserve the original record in the audit trail. The change is applied once approved.</div>' +
        '<form id="cForm">' +
        '<div class="form-row"><div><label>Status</label><select class="form" name="status">' +
        ['', 'Present', 'Late', 'Absent', 'Substitute Present', 'Substitute Late'].map(s =>
            '<option value="' + s + '"' + (s === currentStatus ? ' selected' : '') + '>' + (s || '(keep current)') + '</option>').join('') +
        '</select></div><div>&nbsp;</div></div>' +
        '<div class="form-row"><div><label>Time In (optional)</label><input class="form" type="datetime-local" name="time_in"></div>' +
        '<div><label>Time Out (optional)</label><input class="form" type="datetime-local" name="time_out"></div></div>' +
        '<div class="mb-1"><label>Reason *</label><textarea class="form" name="reason" rows="2" required></textarea></div>' +
        '</form>'
    );
    setModalTitle('Correct Attendance Record #' + id);
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn amber" id="okBtn"><i class="fas fa-paper-plane"></i> Submit Correction</button>');
    document.getElementById('okBtn').onclick = async (e) => {
        const payload = formValues(document.getElementById('cForm'));
        payload.action = 'correct';
        payload.attendance_id = id;
        busyButton(e.currentTarget, true);
        try {
            const r = await adminApi('attendance.php', { method: 'POST', body: payload });
            toast(r.message, 'success');
            closeModal();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };
}

async function loadLogs() {
    const result = document.getElementById('logResult').value;
    const logs = (await adminApi('attendance.php?action=logs&result=' + encodeURIComponent(result))).data.logs;
    renderTable(document.getElementById('logTable'), [
        { label: 'Time', render: r => fmtDateTime(r.scan_timestamp) },
        { label: 'Teacher', render: r => escapeHtml(r.teacher_name || '—') },
        { label: 'Result', render: r => statusBadge(r.validation_result) },
        { label: 'Distance', render: r => r.distance_meters != null ? Number(r.distance_meters).toFixed(1) + ' m' : '—' },
        { label: 'Accuracy', render: r => r.gps_accuracy != null ? Number(r.gps_accuracy).toFixed(1) + ' m' : '—' },
        { label: 'IP', render: r => '<span class="mono small">' + escapeHtml(r.ip_address || '') + '</span>' },
        { label: 'Detail', render: r => '<span class="small">' + escapeHtml(r.error_message || '') + '</span>' },
    ], logs.slice(0, 50), 'No scan activity recorded.');
}

document.getElementById('btnApply').onclick = () => { page = 1; loadRecords(); loadLogs(); };
document.getElementById('btnLogReload').onclick = loadLogs;
document.getElementById('logResult').onchange = loadLogs;

document.getElementById('btnExportXls').onclick = () => {
    const p = filterParams({ type: 'custom' });
    window.open('reports.php?' + p.toString() + '&export=xls', '_blank');
};
document.getElementById('btnExportPdf').onclick = () => {
    const p = filterParams({ type: 'custom' });
    window.open('reports.php?' + p.toString() + '&export=pdf', '_blank');
};

// Initial load
loadRecords().then(loadLogs).catch((err) => toast(err.message, 'error'));

// Feature #20: real-time monitoring — refresh records + logs every 12s,
// preserving filters/pagination; pauses in hidden tabs; auto-recovers.
const refreshAll = async () => {
    await loadRecords();
    await loadLogs();
};
window.__liveMonitoring = startAutoRefresh(refreshAll, 12000, {
    statusEl: document.getElementById('liveStatus'),
    errorEl: document.getElementById('liveError'),
});
</script>
<?php admin_layout_end(); ?>
