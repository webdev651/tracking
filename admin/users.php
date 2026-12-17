<?php
/**
 * System User Management (Feature #56) — super administrator only.
 */
require_once __DIR__ . '/_guard.php';

if ($ADMIN_ROLE !== 'super_admin') {
    http_response_code(403);
    echo '<div style="font-family:sans-serif;padding:3rem;text-align:center;"><h1>403</h1><p>System user management requires Super Administrator privileges.</p><a href="index.php">Back to dashboard</a></div>';
    exit;
}

admin_layout_start('System Users', 'fa-user-gear', 'users');
?>
<p class="page-sub">Manage administrator accounts and roles: <span class="badge primary">Super Administrator</span> <span class="badge info">Administrator</span> <span class="badge secondary">Attendance Operator</span></p>

<div class="grid-stats">
    <div class="stat-card navy"><div class="ic"><i class="fas fa-user-shield"></i></div><div><div class="v" id="stTotal">—</div><div class="l">Total Administrators</div></div></div>
    <div class="stat-card green"><div class="ic"><i class="fas fa-circle-check"></i></div><div><div class="v" id="stActive">—</div><div class="l">Active</div></div></div>
    <div class="stat-card amber"><div class="ic"><i class="fas fa-crown"></i></div><div><div class="v" id="stSuper">—</div><div class="l">Active Super Admins</div></div></div>
</div>

<div class="card">
    <h2><i class="fas fa-table-list" style="color:var(--accent)"></i> Administrator Accounts
        <span class="spacer"><button class="btn green" id="btnAdd"><i class="fas fa-plus"></i> New Administrator</button></span></h2>
    <div class="inline-filters">
        <div style="max-width:240px;"><label>Search</label><input class="form" id="fQ" placeholder="Username or email"></div>
        <div style="max-width:190px;"><label>Role</label>
            <select class="form" id="fRole"><option value="">All roles</option>
                <option value="super_admin">Super Administrator</option>
                <option value="admin">Administrator</option>
                <option value="operator">Attendance Operator</option>
            </select></div>
        <div style="max-width:150px;"><label>Status</label>
            <select class="form" id="fStatus"><option value="">All</option><option value="1">Active</option><option value="0">Inactive</option></select></div>
        <div><label>&nbsp;</label><button class="btn" id="btnApply"><i class="fas fa-filter"></i> Apply</button></div>
    </div>
    <div id="usersTable"></div>
    <div class="table-footer" id="pager"></div>
</div>

<script>
let page = 1;

async function load() {
    const p = new URLSearchParams({ action: 'list', page, per_page: 20 });
    if (document.getElementById('fQ').value) p.set('q', document.getElementById('fQ').value);
    if (document.getElementById('fRole').value) p.set('role', document.getElementById('fRole').value);
    if (document.getElementById('fStatus').value !== '') p.set('status', document.getElementById('fStatus').value);

    const data = (await adminApi('users.php?' + p)).data;
    document.getElementById('stTotal').textContent = data.total;
    document.getElementById('stActive').textContent = data.admins.filter(a => a.is_active == 1).length || '—';
    document.getElementById('stSuper').textContent = data.active_super_admins;

    renderTable(document.getElementById('usersTable'), [
        { label: 'ID', key: 'id' },
        { label: 'Username', render: r => '<strong>' + escapeHtml(r.username) + '</strong>' + (r.id === window.__selfId ? ' <span class="badge info">you</span>' : '') },
        { label: 'Email', key: 'email' },
        { label: 'Role', render: r => '<span class="badge ' + (r.role === 'super_admin' ? 'primary' : r.role === 'admin' ? 'info' : 'secondary') + '">' + escapeHtml(r.role_label) + '</span>' },
        { label: 'Status', render: r => r.is_active == 1 ? '<span class="badge success">Active</span>' : '<span class="badge danger">Inactive</span>' },
        { label: 'Last Login', render: r => r.last_login ? fmtDateTime(r.last_login) : 'Never' },
        { label: 'Created', render: r => fmtDateTime(r.created_at) },
        { label: 'Actions', render: r => {
            const btns = [];
            btns.push('<button class="btn sm secondary" onclick="editUser(' + r.id + ')"><i class="fas fa-pen"></i> Edit</button>');
            btns.push('<button class="btn sm amber" onclick="resetPw(' + r.id + ')"><i class="fas fa-key"></i> Reset Password</button>');
            btns.push('<button class="btn sm secondary" onclick="viewActivity(' + r.id + ')"><i class="fas fa-clock-rotate-left"></i> Activity</button>');
            if (r.is_active == 1 && r.id !== window.__selfId) btns.push('<button class="btn sm red" onclick="toggleUser(' + r.id + ', 0)"><i class="fas fa-user-slash"></i> Deactivate</button>');
            if (r.is_active == 0) btns.push('<button class="btn sm green" onclick="toggleUser(' + r.id + ', 1)"><i class="fas fa-user-check"></i> Activate</button>');
            return '<div class="btn-group">' + btns.join('') + '</div>';
        } },
    ], data.admins, 'No administrator accounts match the filters.');
    renderPager(document.getElementById('pager'), data.page, data.total_pages, data.total, data.per_page, (n) => { page = n; load(); });
}

function openUserForm(a = null) {
    openModal(
        '<form id="uForm">' +
        '<div class="form-row"><div><label>Username *</label><input class="form" name="username" value="' + escapeHtml(a?.username || '') + '" ' + (a ? 'disabled' : 'required pattern="[a-zA-Z0-9_.\\-]{3,50}"') + '></div>' +
        '<div><label>Email *</label><input class="form" type="email" name="email" value="' + escapeHtml(a?.email || '') + '" required></div></div>' +
        (a ? '' : '<div class="form-row"><div><label>Password * (min 8)</label><input class="form" type="password" name="password" minlength="8" required autocomplete="new-password"></div>' +
        '<div><label>Role *</label><select class="form" name="role" required>' +
            '<option value="operator">Attendance Operator</option>' +
            '<option value="admin">Administrator</option>' +
            '<option value="super_admin">Super Administrator</option>' +
        '</select></div></div>' +
        (a ? '<div class="form-row"><div><label>Role</label><select class="form" name="role">' +
            ['super_admin', 'admin', 'operator'].map(r => '<option value="' + r + '"' + (a.role === r ? ' selected' : '') + '>' + ({super_admin: 'Super Administrator', admin: 'Administrator', operator: 'Attendance Operator'})[r] + '</option>').join('') +
        '</select></div>' +
        '<div><label>Status</label><select class="form" name="is_active"><option value="1"' + (a.is_active == 1 ? ' selected' : '') + '>Active</option><option value="0"' + (a.is_active == 0 ? ' selected' : '') + '>Inactive</option></select></div></div>' : '') +
        '</form>' +
        (a ? '<p class="small muted" style="margin:.6rem 0 0;">Leave role unchanged to keep it. Self role changes and deactivating the last active super administrator are blocked.</p>' : '')
    );
    setModalTitle(a ? 'Edit Administrator — ' + a.username : 'New Administrator Account');
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn green" id="saveBtn"><i class="fas fa-floppy-disk"></i> Save</button>');
    document.getElementById('saveBtn').onclick = async (e) => {
        busyButton(e.currentTarget, true);
        try {
            const form = document.getElementById('uForm');
            const payload = formValues(form);
            payload.action = a ? 'update' : 'create';
            if (a) {
                payload.id = a.id;
                // disabled inputs are excluded by FormData; only send changed role/status
                if (!payload.role || payload.role === a.role) delete payload.role;
                if (payload.is_active === undefined || String(payload.is_active) === String(a.is_active)) delete payload.is_active;
                if (!payload.email || payload.email === a.email) delete payload.email;
                if (!Object.keys(payload).some(k => ['role','is_active','email'].includes(k))) {
                    toast('Nothing to update.', 'info'); closeModal(); return;
                }
            }
            const r = await adminApi('users.php', { method: 'POST', body: payload });
            toast(r.message, 'success');
            closeModal();
            load();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };
}

document.getElementById('btnAdd').onclick = () => openUserForm();

function editUser(id) {
    adminApi('users.php?action=get&id=' + id).then((res) => openUserForm(res.data.admin));
}

async function toggleUser(id, activate) {
    if (!(await confirmDialog(activate ? 'Activate this administrator account?' : 'Deactivate this administrator account? They will be locked out immediately.', 'Confirm'))) return;
    try {
        const r = await adminApi('users.php', { method: 'POST', body: { action: 'update', id, is_active: activate } });
        toast(r.message, 'success');
        load();
    } catch (err) { toast(err.message, 'error'); }
}

async function resetPw(id) {
    if (!(await confirmDialog('Generate a new temporary password for this administrator? Their current password stops working immediately.', 'Reset password'))) return;
    try {
        const r = (await adminApi('users.php', { method: 'POST', body: { action: 'reset_password', id } })).data;
        openModal(
            '<div class="notice warn"><i class="fas fa-triangle-exclamation"></i> <strong>Shown once.</strong> ' +
            (r.emailed ? 'The temporary password was also emailed to the account address.' : 'SMTP is not configured — copy it now and share it securely.') + '</div>' +
            '<label>Temporary Password</label><div class="token-code" id="tempPw">' + escapeHtml(r.temp_password) + '</div>'
        );
        setModalTitle('Temporary Password Issued');
        setModalFoot('<button class="btn" id="copyBtn"><i class="fas fa-copy"></i> Copy</button><button class="btn secondary" onclick="closeModal();load();">Done</button>');
        document.getElementById('copyBtn').onclick = async () => {
            try { await navigator.clipboard.writeText(r.temp_password); toast('Copied.', 'success'); } catch (e) { toast('Select and copy manually.', 'info'); }
        };
        load();
    } catch (err) { toast(err.message, 'error'); }
}

async function viewActivity(id) {
    const data = (await adminApi('users.php?action=activity&id=' + id)).data.activity;
    openModal('<div id="actTable"></div>');
    setModalTitle('Administrator Activity (last 100 audit entries)');
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Close</button>');
    renderTable(document.getElementById('actTable'), [
        { label: 'Time', render: r => fmtDateTime(r.created_at) },
        { label: 'Action', render: r => '<span class="mono small">' + escapeHtml(r.action) + '</span>' },
        { label: 'Target', render: r => r.target_type ? escapeHtml(r.target_type + ' #' + r.target_id) : '—' },
        { label: 'Details', render: r => '<span class="small">' + escapeHtml((r.details || '').substring(0, 120)) + '</span>' },
    ], data, 'No recorded activity for this account.');
}

document.getElementById('btnApply').onclick = () => { page = 1; load(); };
document.getElementById('fQ').addEventListener('keydown', (e) => { if (e.key === 'Enter') { page = 1; load(); } });

// capture the current admin's own id to tag the "you" badge
adminApi('users.php?action=list&page=1&per_page=100').then((res) => {
    const self = (res.data.admins || []).find(a => a.username === '<?= htmlspecialchars($ADMIN_USERNAME) ?>');
    window.__selfId = self ? self.id : -1;
    load();
}).catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
