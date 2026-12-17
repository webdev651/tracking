<?php
/**
 * Assigned Sections (teacher's own)
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('Assigned Sections', 'fa-users-line', 'sections');
?>
<p class="page-sub">Sections assigned to you by the administrator. You can view but not modify these.</p>

<div class="card">
    <h2><i class="fas fa-users-rectangle" style="color:var(--accent)"></i> My Sections</h2>
    <div id="sectionTable"></div>
</div>

<script>
async function load() {
    const data = (await teacherApi('teacher-schedule.php?type=sections')).data;
    renderTable(document.getElementById('sectionTable'), [
        { label: 'Section', key: 'name' },
        { label: 'Grade / Year Level', render: r => escapeHtml(r.grade_level || '—') },
    ], data.sections, 'No sections assigned yet.');
}
load().catch((err) => toast(err.message, 'error'));
</script>
<?php teacher_shell_end(); ?>
