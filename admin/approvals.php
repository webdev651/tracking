<?php
/**
 * Registration Approvals — review pending teacher accounts.
 */
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');
admin_layout_start('Registration Approvals', 'fa-user-check', 'approvals');
?>
<p class="page-sub">New teacher registrations remain <strong>pending</strong> until approved here. Approval activates the login and links the official profile.</p>

<div class="card">
    <h2><i class="fas fa-user-clock" style="color:var(--amber)"></i> Pending Registrations</h2>
    <div id="pendingTable"></div>
</div>

<div class="card">
    <h2><i class="fas fa-list-check" style="color:var(--accent)"></i> Recently Processed</h2>
    <div id="recentTable"></div>
</div>

<script>
async function loadPending() {
    const data = (await adminApi('teachers.php?action=list&status=pending&per_page=50')).data;

    renderTable(document.getElementById('pendingTable'), [
        { label: 'Email', key: 'email' },
        { label: 'Department', render: r => escapeHtml(r.department_name || '—') },
        { label: 'Registered', render: r => fmtDateTime(r.created_at) },
        { label: 'Actions', render: r =>
            '<div class="btn-group">' +
            '<button class="btn sm green" onclick="approve(' + r.id + ')"><i class="fas fa-check"></i> Approve</button>' +
            '<button class="btn sm red" onclick="reject(' + r.id + ')"><i class="fas fa-xmark"></i> Reject</button>' +
            '</div>' },
    ], data.teachers, 'No pending registrations. All caught up!');
}

async function loadRecent() {
    const all = (await adminApi('teachers.php?action=list&per_page=50')).data.teachers;
    const processed = all.filter(t => t.status !== 'pending').slice(0, 15);
    renderTable(document.getElementById('recentTable'), [
        { label: 'Teacher', render: r => escapeHtml([r.first_name, r.last_name].filter(Boolean).join(' ') || '(profile pending)') },
        { label: 'Email', key: 'email' },
        { label: 'Employee ID', render: r => escapeHtml(r.employee_id || '—') },
        { label: 'Status', render: r => statusBadge(r.status) },
        { label: 'Approved By', render: r => escapeHtml(r.approved_by_name || '—') },
        { label: 'Approved At', render: r => r.approved_at ? fmtDateTime(r.approved_at) : '—' },
    ], processed, 'Nothing processed yet.');
}

function approve(id) {
    openModal(
        '<div class="notice">Approving activates this account. Complete the official profile below — it can also be filled later from Teacher Management.</div>' +
        '<form id="apprForm">' +
        '<div class="form-row"><div><label>First Name</label><input class="form" name="first_name"></div>' +
        '<div><label>Last Name</label><input class="form" name="last_name"></div></div>' +
        '<div class="form-row"><div><label>Employee ID</label><input class="form" name="employee_id"></div><div>&nbsp;</div></div>' +
        '</form>'
    );
    setModalTitle('Approve Registration');
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn green" id="okBtn"><i class="fas fa-check"></i> Approve &amp; Activate</button>');
    document.getElementById('okBtn').onclick = async (e) => {
        busyButton(e.currentTarget, true);
        try {
            const payload = formValues(document.getElementById('apprForm'));
            payload.action = 'approve';
            payload.id = id;
            const r = await adminApi('teachers.php', { method: 'POST', body: payload });
            toast(r.message, 'success');
            closeModal();
            loadPending();
            loadRecent();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };
}

async function reject(id) {
    if (!(await confirmDialog('Reject this registration? The account will be deactivated and the teacher cannot log in.', 'Reject registration'))) return;
    try {
        const r = await adminApi('teachers.php', { method: 'POST', body: { action: 'reject', id } });
        toast(r.message, 'success');
        loadPending();
        loadRecent();
    } catch (err) { toast(err.message, 'error'); }
}

loadPending().then(loadRecent).catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
