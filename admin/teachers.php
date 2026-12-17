<?php
/**
 * Teacher Management — profiles, accounts, status control.
 */
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');
admin_layout_start('Teacher Management', 'fa-users', 'teachers');
?>
<p class="page-sub">Manage official teacher profiles, credentials, and account status. Teachers can never edit administrator-assigned information.</p>

<div class="card">
    <div class="inline-filters">
        <div style="max-width:260px;"><label>Search</label><input class="form" id="fSearch" placeholder="Name, email, or employee ID"></div>
        <div style="max-width:170px;"><label>Status</label>
            <select class="form" id="fStatus">
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="suspended">Suspended</option>
            </select></div>
        <div style="max-width:200px;"><label>Department</label><select class="form" id="fDept"><option value="">All departments</option></select></div>
        <div><label>&nbsp;</label><button class="btn" id="btnFilter"><i class="fas fa-filter"></i> Apply</button></div>
        <div style="margin-left:auto;"><label>&nbsp;</label><button class="btn green" id="btnAdd"><i class="fas fa-plus"></i> Add Teacher Profile</button></div>
    </div>
    <div id="teacherTable"></div>
    <div class="table-footer" id="pager"></div>
</div>

<script>
let page = 1, departments = [];

async function loadDepartments() {
    const items = (await adminApi('../departments.php' === '' ? '' : 'catalog.php?resource=departments')).data.items;
    departments = items;
    const sel = document.getElementById('fDept');
    items.forEach(d => {
        sel.insertAdjacentHTML('beforeend', '<option value="' + d.id + '">' + escapeHtml(d.name) + '</option>');
    });
}

function deptName(id) {
    const d = departments.find(x => x.id == id);
    return d ? escapeHtml(d.name) : '<span class="muted">—</span>';
}

async function loadTeachers() {
    const q = document.getElementById('fSearch').value.trim();
    const status = document.getElementById('fStatus').value;
    const dept = document.getElementById('fDept').value;
    const params = new URLSearchParams({ action: 'list', page, per_page: 15 });
    if (q) params.set('q', q);
    if (status) params.set('status', status);
    if (dept) params.set('department_id', dept);

    const data = (await adminApi('teachers.php?' + params)).data;

    renderTable(document.getElementById('teacherTable'), [
        { label: 'Teacher', render: r => '<strong>' + escapeHtml([r.first_name, r.last_name].filter(Boolean).join(' ') || '(profile pending)') + '</strong><br><span class="small muted">' + escapeHtml(r.email) + '</span>' },
        { label: 'Employee ID', render: r => r.employee_id ? '<span class="mono">' + escapeHtml(r.employee_id) + '</span>' : '<span class="muted">Not assigned</span>' },
        { label: 'Department', render: r => deptName(r.department_id) },
        { label: 'Phone', key: 'phone' },
        { label: 'Status', render: r => statusBadge(r.status) },
        { label: 'Registered', render: r => fmtDateTime(r.created_at) },
        { label: 'Last Login', render: r => r.last_login ? fmtDateTime(r.last_login) : 'Never' },
        { label: 'Actions', render: r =>
            '<div class="btn-group">' +
            '<button class="btn sm secondary" onclick="viewTeacher(' + r.id + ')"><i class="fas fa-eye"></i></button>' +
            '<button class="btn sm secondary" onclick="editTeacher(' + r.id + ')"><i class="fas fa-pen"></i></button>' +
            (r.status === 'pending' ? '<button class="btn sm green" onclick="setStatus(' + r.id + ',\'approve\')"><i class="fas fa-check"></i> Approve</button>' : '') +
            (r.status === 'active' ? '<button class="btn sm amber" onclick="setStatus(' + r.id + ',\'deactivate\')"><i class="fas fa-pause"></i></button>' : '') +
            (r.status !== 'active' && r.status !== 'pending' ? '<button class="btn sm green" onclick="setStatus(' + r.id + ',\'activate\')"><i class="fas fa-play"></i></button>' : '') +
            (r.status === 'active' ? '<button class="btn sm red" onclick="setStatus(' + r.id + ',\'suspend\')"><i class="fas fa-ban"></i></button>' : '') +
            '</div>' },
    ], data.teachers, 'No teachers match the filters.');

    renderPager(document.getElementById('pager'), data.page, data.total_pages, data.total, data.per_page, (p) => { page = p; loadTeachers(); });
}

async function viewTeacher(id) {
    const data = (await adminApi('teachers.php?action=get&id=' + id)).data;
    const t = data.teacher;
    openModal(
        '<div class="kv">' +
        '<div class="k">Name</div><div>' + escapeHtml([t.first_name, t.middle_name, t.last_name].filter(Boolean).join(' ') || '(profile pending)') + '</div>' +
        '<div class="k">Email</div><div>' + escapeHtml(t.email) + '</div>' +
        '<div class="k">Employee ID</div><div>' + escapeHtml(t.employee_id || '—') + '</div>' +
        '<div class="k">Department</div><div>' + escapeHtml(t.department_name || 'Not assigned') + '</div>' +
        '<div class="k">Phone</div><div>' + escapeHtml(t.phone || '—') + '</div>' +
        '<div class="k">Status</div><div>' + statusBadge(t.status) + '</div>' +
        '<div class="k">Approved</div><div>' + fmtDateTime(t.approved_at) + '</div>' +
        '<div class="k">Last login</div><div>' + (t.last_login ? fmtDateTime(t.last_login) : 'Never') + '</div>' +
        '</div><hr class="divider"><h2 style="font-size:.9rem;">Class Assignments</h2><div id="assignList"></div>'
    );
    setModalTitle('Teacher Profile');
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Close</button>');
    renderTable(document.getElementById('assignList'), [
        { label: 'Subject', key: 'subject_name' },
        { label: 'Section', key: 'section_name' },
        { label: 'Room', render: r => escapeHtml(r.room_name || '—') },
        { label: 'S.Y.', render: r => escapeHtml([r.semester, r.school_year].filter(Boolean).join(' • ') || '—') },
        { label: 'Status', render: r => r.is_active == 1 ? '<span class="badge success">Active</span>' : '<span class="badge secondary">Inactive</span>' },
    ], data.assignments, 'No class assignments yet.');
}

function profileFormFields(t = {}) {
    return '' +
    '<div class="form-row"><div><label>First Name *</label><input class="form" name="first_name" value="' + escapeHtml(t.first_name || '') + '" required></div>' +
    '<div><label>Middle Name</label><input class="form" name="middle_name" value="' + escapeHtml(t.middle_name || '') + '"></div></div>' +
    '<div class="form-row"><div><label>Last Name *</label><input class="form" name="last_name" value="' + escapeHtml(t.last_name || '') + '" required></div>' +
    '<div><label>Employee ID *</label><input class="form" name="employee_id" value="' + escapeHtml(t.employee_id || '') + '" required></div></div>' +
    '<div class="form-row"><div><label>Department</label><select class="form" name="department_id"><option value="">— None —</option>' +
        departments.map(d => '<option value="' + d.id + '" ' + (t.department_id == d.id ? 'selected' : '') + '>' + escapeHtml(d.name) + '</option>').join('') +
    '</select></div>' +
    '<div><label>Phone</label><input class="form" name="phone" value="' + escapeHtml(t.phone || '') + '"></div></div>';
}

function editTeacher(id) {
    adminApi('teachers.php?action=get&id=' + id).then((res) => {
        const t = res.data.teacher;
        openModal(
            '<form id="editForm">' + profileFormFields(t) +
            '<div class="form-row"><div><label>Email (login)</label><input class="form" name="email" type="email" value="' + escapeHtml(t.email) + '"></div>' +
            '<div><label>Reset Password (optional)</label><input class="form" name="password" type="password" minlength="8" placeholder="Leave blank to keep"></div></div>' +
            '</form>'
        );
        setModalTitle('Edit Teacher — ' + (t.first_name ? t.first_name + ' ' + t.last_name : t.email));
        setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn" id="saveBtn"><i class="fas fa-floppy-disk"></i> Save Changes</button>');
        document.getElementById('saveBtn').onclick = async (e) => {
            busyButton(e.currentTarget, true);
            try {
                const payload = formValues(document.getElementById('editForm'));
                payload.action = 'update';
                payload.id = id;
                if (!payload.password) delete payload.password;
                await adminApi('teachers.php', { method: 'POST', body: payload });
                toast('Teacher updated.', 'success');
                closeModal();
                loadTeachers();
            } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
        };
    });
}

document.getElementById('btnAdd').onclick = () => {
    openModal(
        '<div class="notice">Creates an official teacher profile <strong>and</strong> a working login account. The teacher is immediately active.</div>' +
        '<form id="addForm">' + profileFormFields() +
        '<div class="form-row"><div><label>Email (login) *</label><input class="form" name="email" type="email" required></div>' +
        '<div><label>Password *</label><input class="form" name="password" type="password" minlength="8" required></div></div>' +
        '</form>'
    );
    setModalTitle('Add Teacher Profile');
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn green" id="createBtn"><i class="fas fa-plus"></i> Create Teacher</button>');
    document.getElementById('createBtn').onclick = async (e) => {
        busyButton(e.currentTarget, true);
        try {
            const payload = formValues(document.getElementById('addForm'));
            payload.action = 'create';
            await adminApi('teachers.php', { method: 'POST', body: payload });
            toast('Teacher profile created.', 'success');
            closeModal();
            loadTeachers();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };
};

async function setStatus(id, action) {
    const labels = { approve: 'Approve this pending account? The teacher will be able to log in and scan attendance.', deactivate: 'Deactivate this account? The teacher will be locked out.', activate: 'Reactivate this account?', suspend: 'Suspend this account? The teacher will be locked out.' };
    if (!(await confirmDialog(labels[action] || 'Change account status?', 'Confirm'))) return;
    try {
        const r = await adminApi('teachers.php', { method: 'POST', body: { action, id } });
        toast(r.message, 'success');
        loadTeachers();
    } catch (err) { toast(err.message, 'error'); }
}

document.getElementById('btnFilter').onclick = () => { page = 1; loadTeachers(); };
['fSearch'].forEach(id => document.getElementById(id).addEventListener('keydown', (e) => { if (e.key === 'Enter') { page = 1; loadTeachers(); } }));

loadDepartments().then(loadTeachers).catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
