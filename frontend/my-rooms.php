<?php
/**
 * Assigned Rooms (teacher's own)
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('Assigned Rooms', 'fa-door-open', 'rooms');
?>
<p class="page-sub">Rooms assigned to your classes by the administrator.</p>

<div class="card">
    <h2><i class="fas fa-door-closed" style="color:var(--accent)"></i> My Rooms</h2>
    <div id="roomTable"></div>
</div>

<script>
async function load() {
    const data = (await teacherApi('teacher-schedule.php?type=rooms')).data;
    renderTable(document.getElementById('roomTable'), [
        { label: 'Room', key: 'name' },
        { label: 'Building', render: r => escapeHtml(r.building || '—') },
        { label: 'Capacity', render: r => escapeHtml(r.capacity ?? '—') },
    ], data.rooms, 'No rooms assigned to your classes yet.');
}
load().catch((err) => toast(err.message, 'error'));
</script>
<?php teacher_shell_end(); ?>
