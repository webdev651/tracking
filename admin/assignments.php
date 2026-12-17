<?php
/**
 * Teacher Assignments & Teaching Schedules Management
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');

$pdo = getDbConnection();
$teachers = $pdo->query("SELECT id, employee_id, CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,''), ' (', email, ')') AS label FROM teachers WHERE status = 'active' ORDER BY first_name, last_name")->fetchAll();
$subjects = $pdo->query("SELECT id, name FROM subjects WHERE is_active = 1 ORDER BY name")->fetchAll();
$sections = $pdo->query("SELECT id, name FROM sections WHERE is_active = 1 ORDER BY name")->fetchAll();
$rooms = $pdo->query("SELECT id, name FROM rooms WHERE is_active = 1 ORDER BY name")->fetchAll();

admin_layout_start('Assignments & Schedules', 'fa-calendar-days', 'assignments');
?>
<p class="page-sub">Assign teachers to subject + section (+ room), then add weekly teaching schedules. Attendance scanning verifies against these schedules.</p>

<div class="card">
    <h2><i class="fas fa-table-list" style="color:var(--accent)"></i> Class Assignments
        <span class="spacer"><button class="btn green" id="btnAdd"><i class="fas fa-plus"></i> New Assignment</button></span></h2>
    <div id="assignTable"></div>
</div>

<script>
const TEACHERS = <?= json_encode(array_map(fn($t) => ['id' => (int)$t['id'], 'label' => $t['label']], $teachers)) ?>;
const SUBJECTS = <?= json_encode(array_map(fn($s) => ['id' => (int)$s['id'], 'label' => $s['name']], $subjects)) ?>;
const SECTIONS = <?= json_encode(array_map(fn($s) => ['id' => (int)$s['id'], 'label' => $s['name']], $sections)) ?>;
const ROOMS = <?= json_encode(array_map(fn($r) => ['id' => (int)$r['id'], 'label' => $r['name']], $rooms)) ?>;
const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function opts(list, selected) {
    return '<option value="">— Select —</option>' + list.map(x => '<option value="' + x.id + '" ' + (selected == x.id ? 'selected' : '') + '>' + escapeHtml(x.label) + '</option>').join('');
}
function nameOf(list, id) {
    const x = list.find(i => i.id == id);
    return x ? escapeHtml(x.label) : '<span class="muted">—</span>';
}

let cachedAssignments = [];

async function loadAssignments() {
    const assignments = (await adminApi('assignments.php?action=list')).data.assignments;
    cachedAssignments = assignments;
    renderTable(document.getElementById('assignTable'), [
        { label: 'Teacher', render: r => '<strong>' + escapeHtml(r.teacher_name) + '</strong><br><span class="small muted mono">' + escapeHtml(r.employee_id || '') + '</span>' },
        { label: 'Subject', render: r => escapeHtml(r.subject_name || '—') + ' <span class="small muted">(' + escapeHtml(r.subject_code || '') + ')</span>' },
        { label: 'Section', key: 'section_name' },
        { label: 'Room', render: r => escapeHtml(r.room_name || '—') },
        { label: 'Schedules', render: r => { if (!r.schedule_text) return '<span class="muted">None yet</span>'; return r.schedule_text.split('; ').map(s => '<span class="badge primary" style="margin:1px;">' + escapeHtml(s) + '</span>').join(' '); } },
        { label: 'S.Y.', render: r => escapeHtml([r.semester, r.school_year].filter(Boolean).join(' • ') || '—') },
        { label: 'Status', render: r => r.is_active == 1 ? '<span class="badge success">Active</span>' : '<span class="badge secondary">Inactive</span>' },
        { label: 'Actions', render: r =>
            '<div class="btn-group">' +
            '<button class="btn sm" onclick="manageSchedules(' + r.id + ')"><i class="fas fa-clock"></i> Schedules</button>' +
            '<button class="btn sm secondary" onclick="editAssignment(' + r.id + ')"><i class="fas fa-pen"></i></button>' +
            (r.is_active == 1
                ? '<button class="btn sm amber" onclick="toggleAssignment(' + r.id + ', 0)"><i class="fas fa-toggle-off"></i></button>'
                : '<button class="btn sm green" onclick="toggleAssignment(' + r.id + ', 1)"><i class="fas fa-toggle-on"></i></button>') +
            '<button class="btn sm red" onclick="deleteAssignment(' + r.id + ')"><i class="fas fa-trash"></i></button>' +
            '</div>' },
    ], assignments, 'No assignments yet. Create one to enable schedule-verified attendance.');
}

function openAssignmentForm(a = null) {
    openModal(
        '<form id="aForm">' +
        '<div class="mb-1"><label>Teacher *</label><select class="form" name="teacher_id" required>' + opts(TEACHERS, a?.teacher_id) + '</select></div>' +
        '<div class="form-row"><div><label>Subject *</label><select class="form" name="subject_id" required>' + opts(SUBJECTS, a?.subject_id) + '</select></div>' +
        '<div><label>Section *</label><select class="form" name="section_id" required>' + opts(SECTIONS, a?.section_id) + '</select></div></div>' +
        '<div class="form-row"><div><label>Room</label><select class="form" name="room_id">' + opts(ROOMS, a?.room_id) + '</select></div>' +
        '<div><label>Semester</label><input class="form" name="semester" placeholder="1st Sem" value="' + escapeHtml(a?.semester || '') + '"></div></div>' +
        '<div class="mb-1"><label>School Year</label><input class="form" name="school_year" placeholder="2026-2027" value="' + escapeHtml(a?.school_year || '') + '"></div>' +
        '</form>'
    );
    setModalTitle(a ? 'Edit Assignment' : 'New Class Assignment');
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Cancel</button><button class="btn green" id="saveA"><i class="fas fa-floppy-disk"></i> Save</button>');
    document.getElementById('saveA').onclick = async (e) => {
        busyButton(e.currentTarget, true);
        try {
            const payload = formValues(document.getElementById('aForm'));
            payload.action = a ? 'update_assignment' : 'create_assignment';
            if (a) payload.id = a.id;
            await adminApi('assignments.php', { method: 'POST', body: payload });
            toast(a ? 'Assignment updated.' : 'Assignment created. Add schedules next.', 'success');
            closeModal();
            loadAssignments();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };
}

document.getElementById('btnAdd').onclick = () => openAssignmentForm();

function editAssignment(id) {
    const a = cachedAssignments.find(x => x.id == id);
    if (!a) { toast('Assignment not found.', 'error'); return; }
    openAssignmentForm({
        id: a.id, teacher_id: a.teacher_id, subject_id: a.subject_id, section_id: a.section_id,
        room_id: a.room_id, semester: a.semester, school_year: a.school_year,
    });
}

async function toggleAssignment(id, activate) {
    try {
        await adminApi('assignments.php', { method: 'POST', body: { action: 'update_assignment', id, is_active: activate } });
        toast('Assignment ' + (activate ? 'activated' : 'deactivated') + '.', 'success');
        loadAssignments();
    } catch (err) { toast(err.message, 'error'); }
}

async function deleteAssignment(id) {
    if (!(await confirmDialog('Delete this assignment? Its teaching schedules will also be removed. Attendance history is kept.', 'Delete assignment'))) return;
    try {
        await adminApi('assignments.php', { method: 'POST', body: { action: 'delete_assignment', id } });
        toast('Assignment deleted.', 'success');
        loadAssignments();
    } catch (err) { toast(err.message, 'error'); }
}

/* ---------------- Schedules manager ---------------- */
async function manageSchedules(assignmentId) {
    const data = (await adminApi('assignments.php?action=teacher&id=' + assignmentId)).data;
    // find the assignment row among teacher's assignments
    const a = data.assignments.find(x => x.id == assignmentId);
    if (!a) { toast('Assignment not found.', 'error'); return; }

    openModal(
        '<p class="small muted" style="margin-top:0;">' + escapeHtml(a.subject_name || '') + ' — ' + escapeHtml(a.section_name || '') + ' (' + escapeHtml(a.room_name || 'no room') + ')</p>' +
        '<div id="schedList"></div><hr class="divider">' +
        '<form id="schedForm">' +
        '<div class="form-row-3">' +
        '<div><label>Day</label><select class="form" name="day_of_week">' + DAYS.map(d => '<option>' + d + '</option>').join('') + '</select></div>' +
        '<div><label>Start</label><input class="form" type="time" name="start_time" required></div>' +
        '<div><label>End</label><input class="form" type="time" name="end_time" required></div></div>' +
        '</form>'
    );
    setModalTitle('Teaching Schedules');
    setModalFoot('<button class="btn secondary" onclick="closeModal()">Close</button><button class="btn green" id="addSched"><i class="fas fa-plus"></i> Add Schedule</button>');

    const render = (schedules) => {
        renderTable(document.getElementById('schedList'), [
            { label: 'Day', key: 'day_of_week' },
            { label: 'Time', render: r => fmtTime(r.start_time) + ' – ' + fmtTime(r.end_time) },
            { label: 'Status', render: r => r.is_active == 1 ? '<span class="badge success">Active</span>' : '<span class="badge secondary">Inactive</span>' },
            { label: '', render: r =>
                '<div class="btn-group">' +
                '<button class="btn sm amber" onclick="toggleSched(' + r.id + ', ' + (r.is_active == 1 ? 0 : 1) + ')"><i class="fas fa-toggle-' + (r.is_active == 1 ? 'off' : 'on') + '"></i></button>' +
                '<button class="btn sm red" onclick="deleteSched(' + r.id + ')"><i class="fas fa-trash"></i></button></div>' },
        ], schedules, 'No schedules yet — attendance scanning requires at least one schedule.');
    };
    render(a.schedules);

    document.getElementById('addSched').onclick = async (e) => {
        busyButton(e.currentTarget, true);
        try {
            const payload = formValues(document.getElementById('schedForm'));
            payload.action = 'add_schedule';
            payload.assignment_id = assignmentId;
            await adminApi('assignments.php', { method: 'POST', body: payload });
            toast('Schedule added.', 'success');
            const fresh = (await adminApi('assignments.php?action=teacher&id=' + assignmentId)).data;
            render(fresh.assignments.find(x => x.id == assignmentId)?.schedules || []);
            busyButton(e.currentTarget, false);
            loadAssignments();
        } catch (err) { toast(err.message, 'error'); busyButton(e.currentTarget, false); }
    };

    window.toggleSched = async (id, activate) => {
        const s = a.schedules.find(x => x.id == id);
        try {
            await adminApi('assignments.php', { method: 'POST', body: { action: 'update_schedule', id, day_of_week: s.day_of_week, start_time: s.start_time.slice(0, 5), end_time: s.end_time.slice(0, 5), is_active: activate } });
            toast('Schedule updated.', 'success');
            const fresh = (await adminApi('assignments.php?action=teacher&id=' + assignmentId)).data;
            a.schedules = fresh.assignments.find(x => x.id == assignmentId)?.schedules || [];
            render(a.schedules);
            loadAssignments();
        } catch (err) { toast(err.message, 'error'); }
    };

    window.deleteSched = async (id) => {
        if (!(await confirmDialog('Delete this schedule?', 'Confirm'))) return;
        try {
            await adminApi('assignments.php', { method: 'POST', body: { action: 'delete_schedule', id } });
            toast('Schedule deleted.', 'success');
            const fresh = (await adminApi('assignments.php?action=teacher&id=' + assignmentId)).data;
            a.schedules = fresh.assignments.find(x => x.id == assignmentId)?.schedules || [];
            render(a.schedules);
            loadAssignments();
        } catch (err) { toast(err.message, 'error'); }
    };
}

loadAssignments().catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
