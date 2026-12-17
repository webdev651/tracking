<?php
/**
 * Substitute Teacher Management
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');

$pdo = getDbConnection();
$schedules = $pdo->query(
    "SELECT ts.id,
            CONCAT(COALESCE(t.first_name,''),' ',COALESCE(t.last_name,'')) AS teacher_name,
            sub.name AS subject_name, sec.name AS section_name,
            CONCAT(ts.day_of_week, ' ', TIME_FORMAT(ts.start_time, '%H:%i'), '-', TIME_FORMAT(ts.end_time, '%H:%i')) AS slot
     FROM teaching_schedules ts
     JOIN teacher_assignments a ON a.id = ts.assignment_id AND a.is_active = 1
     JOIN teachers t ON t.id = a.teacher_id
     LEFT JOIN subjects sub ON sub.id = a.subject_id
     LEFT JOIN sections sec ON sec.id = a.section_id
     WHERE ts.is_active = 1
     ORDER BY teacher_name, ts.day_of_week, ts.start_time"
)->fetchAll();

admin_layout_start('Substitute Teachers', 'fa-repeat', 'substitutes');
?>
<p class="page-sub">Officially assign a substitute teacher for a specific schedule and date. The substitute must pass the same QR + GPS verification. The original teacher is not marked absent on reassigned days.</p>

<div class="card">
    <h2><i class="fas fa-plus-circle" style="color:var(--accent)"></i> New Substitute Assignment
        <span class="spacer"></span></h2>
    <form id="subForm">
        <div class="form-row-3">
            <div><label>Class Schedule *</label>
                <select class="form" name="schedule_id" id="selSchedule" required>
                    <option value="">— Select schedule —</option>
                    <?php foreach ($schedules as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= htmlspecialchars($s['teacher_name'] . ' — ' . $s['subject_name'] . ' (' . $s['section_name'] . ') ' . $s['slot']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label>Date *</label><input type="date" class="form" name="substitute_date" id="subDate" required></div>
            <div><label>Substitute Teacher *</label><select class="form" name="substitute_teacher_id" id="selSub" required><option value="">— pick a date first —</option></select></div>
        </div>
        <div class="form-row">
            <div><label>Reason *</label><input class="form" name="reason" placeholder="e.g. Official business travel, sick leave" required></div>
            <div style="display:flex;align-items:flex-end;"><button type="button" class="btn green" id="btnCreate" style="width:100%;justify-content:center;"><i class="fas fa-user-plus"></i> Assign Substitute</button></div>
        </div>
    </form>
    <p class="small muted" id="eligibilityNote" style="margin:0;">Only active teachers free at that time slot are listed as eligible substitutes.</p>
</div>

<div class="card">
    <h2><i class="fas fa-list" style="color:var(--royal)"></i> Substitute Assignments</h2>
    <div id="subTable"></div>
</div>

<script>
document.getElementById('subDate').value = new Date().toISOString().slice(0, 10);

document.getElementById('subDate').addEventListener('change', loadEligible);
document.getElementById('selSchedule').addEventListener('change', loadEligible);

async function loadEligible() {
    const scheduleId = document.getElementById('selSchedule').value;
    const date = document.getElementById('subDate').value;
    const sel = document.getElementById('selSub');
    const note = document.getElementById('eligibilityNote');
    sel.innerHTML = '<option value="">— pick a date first —</option>';
    if (!scheduleId || !date) { note.textContent = 'Select a schedule and date to list eligible substitutes.'; return; }
    note.textContent = 'Checking availability...';
    try {
        const data = (await adminApi('substitutes.php?action=eligible_teachers&schedule_id=' + scheduleId + '&date=' + date)).data;
        if (!data.eligible.length) {
            note.textContent = 'No eligible substitute teachers found for this slot (active, profile complete, and free at that time).';
            return;
        }
        sel.innerHTML = '<option value="">— Select substitute —</option>' + data.eligible.map(t =>
            '<option value="' + t.id + '">' + escapeHtml(t.name + (t.employee_id ? ' (' + t.employee_id + ')' : '')) + '</option>').join('');
        note.textContent = data.day + ' — ' + data.eligible.length + ' eligible teacher(s) free during this slot.';
    } catch (err) { note.textContent = err.message; }
}

document.getElementById('btnCreate').onclick = async (e) => {
    const payload = formValues(document.getElementById('subForm'));
    if (!payload.schedule_id || !payload.substitute_teacher_id || !payload.substitute_date || !payload.reason) {
        toast('Please complete all fields before assigning.', 'error');
        return;
    }
    busyButton(e.currentTarget, true);
    try {
        payload.action = 'create';
        const r = await adminApi('substitutes.php', { method: 'POST', body: payload });
        toast(r.message, 'success');
        document.getElementById('subForm').reset();
        document.getElementById('subDate').value = new Date().toISOString().slice(0, 10);
        loadEligible();
        loadSubs();
    } catch (err) { toast(err.message, 'error'); }
    busyButton(e.currentTarget, false);
};

async function loadSubs() {
    const subs = (await adminApi('substitutes.php?action=list')).data.substitutes;
    renderTable(document.getElementById('subTable'), [
        { label: 'Date', key: 'substitute_date' },
        { label: 'Original Teacher', key: 'original_teacher_name' },
        { label: 'Substitute', render: r => '<strong>' + escapeHtml(r.substitute_teacher_name) + '</strong>' },
        { label: 'Class', render: r => escapeHtml(r.subject_name || '—') + ' / ' + escapeHtml(r.section_name || '—') + ' / ' + escapeHtml(r.room_name || 'no room') },
        { label: 'Time', render: r => r.day_of_week ? escapeHtml(r.day_of_week + ' ' + r.start_time + '-' + r.end_time) : '—' },
        { label: 'Reason', render: r => '<span class="small">' + escapeHtml(r.reason || '') + '</span>' },
        { label: 'Created By', render: r => escapeHtml(r.created_by_name || '—') },
        { label: '', render: r => '<button class="btn sm red" onclick="delSub(' + r.id + ')"><i class="fas fa-trash"></i></button>' },
    ], subs, 'No substitute assignments recorded.');
}

async function delSub(id) {
    if (!(await confirmDialog('Remove this substitute assignment?', 'Confirm'))) return;
    try {
        await adminApi('substitutes.php', { method: 'POST', body: { action: 'delete', id } });
        toast('Substitute assignment removed.', 'success');
        loadSubs();
    } catch (err) { toast(err.message, 'error'); }
}

loadSubs().catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
