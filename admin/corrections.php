<?php
/**
 * Attendance Corrections & Approvals
 */
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');
admin_layout_start('Corrections & Approvals', 'fa-pen-to-square', 'corrections');
?>
<p class="page-sub">Every correction stores the original values, the reason, and the approver. Records are never silently overwritten.</p>

<div class="card">
    <h2><i class="fas fa-hourglass-half" style="color:var(--amber)"></i> Pending Corrections</h2>
    <div id="pendingTable"></div>
</div>

<div class="card">
    <h2><i class="fas fa-circle-check" style="color:var(--green)"></i> Approval History</h2>
    <div id="historyTable"></div>
</div>

<script>
async function loadPending() {
    const corrections = (await adminApi('attendance.php?action=pending_corrections')).data.corrections;
    renderTable(document.getElementById('pendingTable'), [
        { label: 'Requested', render: r => fmtDateTime(r.created_at) },
        { label: 'Teacher', render: r => '<strong>' + escapeHtml(r.teacher_name) + '</strong><br><span class="small muted mono">' + escapeHtml(r.employee_id || '') + '</span>' },
        { label: 'Class', render: r => escapeHtml(r.subject_name || '—') + ' / ' + escapeHtml(r.section_name || '—') },
        { label: 'Date', key: 'attendance_date' },
        { label: 'Original', render: r => statusBadge(r.original_status) + '<br><span class="small muted">' + (r.current_time_in ? fmtTime(r.current_time_in) : 'no time-in') + ' → ' + (r.current_time_out ? fmtTime(r.current_time_out) : '—') + '</span>' },
        { label: 'Correct To', render: r => statusBadge(r.corrected_status) + '<br><span class="small muted">' + (r.requested_time_in ? 'in ' + fmtTime(r.requested_time_in) : '') + (r.requested_time_out ? ' out ' + (r.requested_time_out === 'NULL' ? '(clear)' : fmtTime(r.requested_time_out)) : '') + '</span>' },
        { label: 'Reason', render: r => '<span class="small">' + escapeHtml(r.reason) + '</span>' },
        { label: 'Requested By', render: r => escapeHtml(r.requested_by_name || '—') },
        { label: 'Actions', render: r =>
            '<div class="btn-group">' +
            '<button class="btn sm green" onclick="approveCorr(' + r.id + ')"><i class="fas fa-check"></i> Approve</button>' +
            '<button class="btn sm red" onclick="rejectCorr(' + r.id + ')"><i class="fas fa-xmark"></i> Reject</button>' +
            '</div>' },
    ], corrections, 'No pending corrections.');
}

async function loadHistory() {
    // Corrections already decided live in the same table filtered by approved_by IS NOT NULL
    const corrections = (await adminApi('attendance.php?action=pending_corrections')).data.corrections; // endpoint returns pending only; history from audit
    const logs = (await adminApi('audit-logs.php?action=&q=correction')).data.logs;
    const corrLogs = logs.filter(l => l.action.startsWith('attendance.correction'));
    renderTable(document.getElementById('historyTable'), [
        { label: 'Time', render: r => fmtDateTime(r.created_at) },
        { label: 'Action', render: r => '<span class="badge ' + (r.action.includes('approved') ? 'success' : 'danger') + '">' + escapeHtml(r.action.replace('attendance.', '')) + '</span>' },
        { label: 'Attendance ID', key: 'target_id' },
        { label: 'Admin', render: r => escapeHtml('#' + (r.actor_id ?? '—')) },
        { label: 'Details', render: r => '<span class="small mono">' + escapeHtml((r.details || '').substring(0, 140)) + '</span>' },
    ], corrLogs, 'No correction history yet.');
}

async function approveCorr(id) {
    openModal(
        '<div class="notice">Approving applies the requested status and time changes immediately. The original values remain in the audit trail.</div>' +
        '<div class="mb-1"><label>Approval Notes (optional)</label><textarea class="form" id="apprNotes" rows="2"></textarea></div>'
    );
    setModalTitle('Approve Correction #' + id);
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn green" id="okBtn"><i class="fas fa-check"></i> Approve &amp; Apply</button>');
    document.getElementById('okBtn').onclick = async (e) => {
        busyButton(e.currentTarget, true);
        try {
            const r = await adminApi('attendance.php', { method: 'POST', body: { action: 'approve_correction', correction_id: id, notes: document.getElementById('apprNotes').value } });
            toast(r.message, 'success');
            closeModal();
            loadPending();
            loadHistory();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };
}

async function rejectCorr(id) {
    if (!(await confirmDialog('Reject this correction? The attendance record stays unchanged.', 'Reject correction'))) return;
    try {
        const r = await adminApi('attendance.php', { method: 'POST', body: { action: 'reject_correction', correction_id: id } });
        toast(r.message, 'success');
        loadPending();
    } catch (err) { toast(err.message, 'error'); }
}

loadPending().then(loadHistory).catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
