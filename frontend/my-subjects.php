<?php
/**
 * Assigned Subjects (teacher's own)
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('Assigned Subjects', 'fa-book', 'subjects');
?>
<p class="page-sub">Subjects the administrator has assigned to you. You can view but not modify these.</p>

<div class="card">
    <h2><i class="fas fa-table-list" style="color:var(--accent)"></i> Subjects (from class assignments)</h2>
    <div id="subjectTable"></div>
</div>

<div class="card">
    <h2><i class="fas fa-layer-group" style="color:var(--royal)"></i> Teaching Load Registry</h2>
    <div id="loadTable"></div>
</div>

<script>
async function load() {
    const data = (await teacherApi('teacher-schedule.php?type=subjects')).data;
    renderTable(document.getElementById('subjectTable'), [
        { label: 'Code', key: 'code' },
        { label: 'Subject', key: 'name' },
        { label: 'Units', render: r => escapeHtml(r.units ?? '—') },
        { label: 'Department', render: r => escapeHtml(r.department_name || '—') },
    ], data.subjects, 'No subjects assigned through class assignments yet.');
    renderTable(document.getElementById('loadTable'), [
        { label: 'Code', key: 'code' },
        { label: 'Subject', key: 'name' },
        { label: 'Units', render: r => escapeHtml(r.units ?? '—') },
    ], data.subject_load, 'No registered teaching load yet.');
}
load().catch((err) => toast(err.message, 'error'));
</script>
<?php teacher_shell_end(); ?>
