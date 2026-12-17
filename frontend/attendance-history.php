<?php
/**
 * Attendance History (teacher's own records)
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('Attendance History', 'fa-clock-rotate-left', 'history');
?>
<p class="page-sub">Your complete attendance records. Click a record for full verification details (GPS, QR, schedule).</p>

<div class="card">
    <div class="inline-filters">
        <div style="max-width:170px;"><label>Status</label>
            <select class="form" id="fStatus"><option value="">All statuses</option>
                <option>Present</option><option>Late</option><option>Absent</option>
                <option>Substitute Present</option><option>Substitute Late</option>
            </select></div>
        <div style="max-width:150px;"><label>From</label><input type="date" class="form" id="fFrom"></div>
        <div style="max-width:150px;"><label>To</label><input type="date" class="form" id="fTo"></div>
        <div><label>&nbsp;</label><button class="btn" id="btnApply"><i class="fas fa-filter"></i> Apply</button></div>
    </div>
    <div id="historyTable"></div>
    <div class="table-footer" id="pager"></div>
</div>

<script>
let page = 1;

async function load() {
    const p = new URLSearchParams({ page, per_page: 20 });
    if (document.getElementById('fStatus').value) p.set('status', document.getElementById('fStatus').value);
    if (document.getElementById('fFrom').value) p.set('from', document.getElementById('fFrom').value);
    if (document.getElementById('fTo').value) p.set('to', document.getElementById('fTo').value);

    const data = (await teacherApi('teacher-attendance.php?' + p)).data;
    renderTable(document.getElementById('historyTable'), [
        { label: 'Date', key: 'attendance_date' },
        { label: 'Subject', render: r => escapeHtml(r.subject_name || '—') },
        { label: 'Section', key: 'section_name' },
        { label: 'Room', render: r => escapeHtml(r.room_name || '—') },
        { label: 'Time In', render: r => r.time_in ? fmtTime(r.time_in) : '—' },
        { label: 'Time Out', render: r => r.time_out ? fmtTime(r.time_out) : '—' + (r.time_out_source ? ' <span class="badge secondary" style="font-size:.6rem;">' + escapeHtml(r.time_out_source) + '</span>' : '') },
        { label: 'Status', render: r => statusBadge(r.classification) + (r.is_substitute == 1 ? ' <span class="badge info">SUB</span>' : '') },
        { label: '', render: r => '<a class="btn sm secondary" href="attendance-details.php?id=' + r.id + '"><i class="fas fa-eye"></i> Details</a>' },
    ], data.records, 'No attendance records found.');
    renderPager(document.getElementById('pager'), data.page, data.total_pages, data.total, data.per_page, (n) => { page = n; load(); });
}

document.getElementById('btnApply').onclick = () => { page = 1; load(); };
load().catch((err) => toast(err.message, 'error'));
</script>
<?php teacher_shell_end(); ?>
