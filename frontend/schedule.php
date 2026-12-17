<?php
/**
 * My Teaching Schedule
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('My Teaching Schedule', 'fa-calendar-days', 'schedule');
?>
<p class="page-sub">Your weekly teaching schedule and upcoming substitute duties. Attendance scanning verifies against these schedules.</p>

<div class="card">
    <h2><i class="fas fa-calendar-week" style="color:var(--accent)"></i> Weekly Schedule</h2>
    <div id="scheduleTable"></div>
</div>

<div class="card">
    <h2><i class="fas fa-repeat" style="color:var(--royal)"></i> My Substitute Duties (upcoming)</h2>
    <div id="dutyTable"></div>
</div>

<script>
async function load() {
    const data = (await teacherApi('teacher-schedule.php?type=schedule')).data;

    renderTable(document.getElementById('scheduleTable'), [
        { label: 'Day', key: 'day_of_week' },
        { label: 'Time', render: r => fmtTime(r.start_time) + ' – ' + fmtTime(r.end_time) },
        { label: 'Subject', render: r => escapeHtml(r.subject_name || '—') + ' <span class="small muted">(' + escapeHtml(r.subject_code || '') + ')</span>' },
        { label: 'Section', key: 'section_name' },
        { label: 'Room', render: r => escapeHtml(r.room_name || '—') },
        { label: 'S.Y.', render: r => escapeHtml([r.semester, r.school_year].filter(Boolean).join(' • ') || '—') },
    ], data.schedule, 'No teaching schedules assigned yet. Contact the administrator if you expect classes.');

    renderTable(document.getElementById('dutyTable'), [
        { label: 'Date', key: 'substitute_date' },
        { label: 'Time', render: r => r.start_time ? fmtTime(r.start_time) + ' – ' + fmtTime(r.end_time) : '—' },
        { label: 'Subject', key: 'subject_name' },
        { label: 'Section', key: 'section_name' },
        { label: 'Room', render: r => escapeHtml(r.room_name || '—') },
        { label: 'Substituting For', key: 'original_teacher_name' },
        { label: 'Reason', render: r => '<span class="small">' + escapeHtml(r.reason || '') + '</span>' },
    ], data.substitute_duties, 'No upcoming substitute duties.');
}

load().catch((err) => toast(err.message, 'error'));
</script>
<?php teacher_shell_end(); ?>
