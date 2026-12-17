<?php
/**
 * Attendance Record Details (teacher's own record only)
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('Attendance Details', 'fa-magnifying-glass', 'history');

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
?>
<p class="page-sub">Full verification data for one of your attendance records.</p>

<div class="card" id="detailsCard">
    <p class="muted">Loading record…</p>
</div>

<script>
const RECORD_ID = <?= json_encode($id) ?>;

async function load() {
    if (!RECORD_ID) {
        document.getElementById('detailsCard').innerHTML = '<p class="muted">No record selected.</p>';
        return;
    }
    const data = (await teacherApi('teacher-attendance.php?id=' + RECORD_ID)).data;
    const r = data.record;

    const subInfo = r.is_substitute == 1
        ? '<div class="k">Substitute For</div><div>' + escapeHtml(r.substitute_for || '—') + '</div>'
        : '';

    document.getElementById('detailsCard').innerHTML =
        '<h2><i class="fas fa-clipboard-check" style="color:var(--accent)"></i> Record #' + r.id + ' — ' + escapeHtml(r.attendance_date || '') + ' ' + statusBadge(r.classification || r.status) + '</h2>' +
        '<div class="grid-2-even">' +
        '<div><h2 style="font-size:.9rem;">Attendance</h2><div class="kv">' +
        '<div class="k">Time In</div><div>' + (r.time_in ? fmtDateTime(r.time_in) : 'Not recorded') + '</div>' +
        '<div class="k">Time Out</div><div>' + (r.time_out ? fmtDateTime(r.time_out) : 'Open (no time-out yet)') + '</div>' +
        '<div class="k">Time Out Source</div><div>' + escapeHtml(r.time_out_source || '—') + '</div>' +
        '<div class="k">Subject</div><div>' + escapeHtml(r.subject_name || '—') + '</div>' +
        '<div class="k">Section</div><div>' + escapeHtml(r.section_name || '—') + '</div>' +
        '<div class="k">Room</div><div>' + escapeHtml(r.room_name || '—') + '</div>' +
        '<div class="k">Schedule</div><div>' + (r.schedule_start ? fmtTime(r.schedule_start) + ' – ' + fmtTime(r.schedule_end) : '—') + '</div>' +
        subInfo +
        '</div></div>' +
        '<div><h2 style="font-size:.9rem;">Verification</h2><div class="kv">' +
        '<div class="k">GPS Verified</div><div>' + (r.latitude !== null && r.latitude !== '0.00000000' ? 'Yes' : (r.classification === 'Absent' ? 'N/A (absence record)' : 'No')) + '</div>' +
        '<div class="k">Latitude</div><div>' + escapeHtml(r.latitude ?? '—') + '</div>' +
        '<div class="k">Longitude</div><div>' + escapeHtml(r.longitude ?? '—') + '</div>' +
        '<div class="k">GPS Accuracy</div><div>' + (r.gps_accuracy !== null ? '± ' + Number(r.gps_accuracy).toFixed(1) + ' m' : '—') + '</div>' +
        '<div class="k">Distance from School</div><div>' + (r.distance_meters !== null ? Number(r.distance_meters).toFixed(1) + ' m' : '—') + '</div>' +
        '<div class="k">Geofence</div><div>' + escapeHtml(r.geofence_name || '—') + '</div>' +
        '<div class="k">QR Reference</div><div>' + (r.qr_code_id ? 'QR code #' + r.qr_code_id : '—') + '</div>' +
        '</div></div>' +
        '</div>' +
        '<div style="margin-top:1rem;"><a class="btn secondary" href="attendance-history.php"><i class="fas fa-arrow-left"></i> Back to History</a></div>';
}

load().catch((err) => { document.getElementById('detailsCard').innerHTML = '<p class="muted">' + escapeHtml(err.message) + '</p>'; });
</script>
<?php teacher_shell_end(); ?>
