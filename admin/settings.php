<?php
/**
 * System Settings — attendance rules, security, admin account.
 */
require_once __DIR__ . '/_guard.php';
admin_page_require_role('admin');

$isSuper = ($ADMIN_ROLE === 'super_admin');
admin_layout_start('System Settings', 'fa-gear', 'settings');
?>
<p class="page-sub">Attendance timing rules, security limits, and your administrator account.</p>

<div class="grid-2-even">
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-clock" style="color:var(--accent)"></i> Attendance Rules</h2>
        <form id="settingsForm">
            <div class="form-row">
                <div><label>Expected Arrival Time</label><input class="form" type="time" name="attendance_arrival_time" id="sArrival"></div>
                <div><label>Grace Period (minutes)</label><input class="form" type="number" min="0" max="120" name="attendance_grace_period_minutes" id="sGrace"></div>
            </div>
            <div class="form-row">
                <div><label>Absence Cutoff (minutes after start)</label><input class="form" type="number" min="5" max="240" name="absence_cutoff_minutes" id="sCutoff"></div>
                <div><label>Scanning Opens (minutes before start)</label><input class="form" type="number" min="0" max="120" name="attendance_scan_early_minutes" id="sEarly"></div>
            </div>
            <div class="form-row">
                <div><label>Scanning Closes (minutes after end)</label><input class="form" type="number" min="0" max="120" name="attendance_scan_until_minutes" id="sUntil"></div>
                <div><label>Auto Time-out Buffer (minutes after end)</label><input class="form" type="number" min="0" max="120" name="auto_timeout_after_minutes" id="sBuffer"></div>
            </div>
            <div class="form-row">
                <div><label>Auto Time-out Enabled</label><select class="form" name="auto_timeout_enabled" id="sAutoEnabled"><option value="1">Enabled</option><option value="0">Disabled</option></select></div>
                <div><label>Teacher Registration Open</label><select class="form" name="registration_enabled" id="sRegistration"><option value="1">Open</option><option value="0">Closed</option></select></div>
            </div>
            <div class="form-row">
                <div><label>Default QR Expiry (days)</label><input class="form" type="number" min="1" max="365" name="qr_default_expiry_days" id="sQrDays"></div>
                <div><label>School Name</label><input class="form" name="school_name" id="sSchool"></div>
            </div>
            <div class="mb-1"><label>School Address</label><input class="form" name="school_address" id="sAddress"></div>
            <button type="submit" class="btn green"><i class="fas fa-floppy-disk"></i> Save Settings</button>
        </form>
    </div>

    <div>
        <div class="card">
            <h2><i class="fas fa-shield-halved" style="color:var(--royal)"></i> Security Limits</h2>
            <form id="securityForm">
                <div class="form-row">
                    <div><label>Max Failed Logins</label><input class="form" type="number" min="3" max="20" name="login_max_attempts" id="sMaxAttempts"></div>
                    <div><label>Lockout Duration (minutes)</label><input class="form" type="number" min="5" max="120" name="login_lockout_minutes" id="sLockout"></div>
                </div>
                <div class="form-row">
                    <div><label>Max GPS Accuracy (meters)</label><input class="form" type="number" min="5" max="1000" name="max_gps_accuracy_meters" id="sMaxGps"></div>
                    <div>&nbsp;</div>
                </div>
                <button type="submit" class="btn navy"><i class="fas fa-floppy-disk"></i> Save Security Limits</button>
            </form>
        </div>

        <div class="card">
            <h2><i class="fas fa-key" style="color:var(--amber)"></i> My Administrator Account</h2>
            <form id="pwForm">
                <div class="mb-1"><label>Current Password</label><input class="form" type="password" id="curPw" required autocomplete="current-password"></div>
                <div class="form-row">
                    <div><label>New Password (min 8)</label><input class="form" type="password" id="newPw" minlength="8" required autocomplete="new-password"></div>
                    <div><label>Confirm New Password</label><input class="form" type="password" id="newPw2" minlength="8" required autocomplete="new-password"></div>
                </div>
                <button type="submit" class="btn amber"><i class="fas fa-rotate-key"></i> Change Password</button>
            </form>
            <hr class="divider">
            <div id="userMgmtCard" style="display:none;margin-bottom:.9rem;">
                <h2 style="font-size:.9rem;"><i class="fas fa-user-gear"></i> System User Management</h2>
                <p class="small muted" id="userStats" style="margin:0 0 .5rem;">—</p>
                <a class="btn navy sm" href="users.php"><i class="fas fa-user-gear"></i> Manage System Users</a>
            </div>
            <hr class="divider">
            <h2 style="font-size:.9rem;"><i class="fas fa-shield-halved"></i> Scheduled Tasks</h2>
            <p class="small muted" style="margin:0;">
                Run <span class="mono">php cron/absences.php</span> and
                <span class="mono">php cron/auto-timeout.php</span> on a schedule (Windows Task Scheduler / cron).
                See README for setup. The buttons on the dashboard run the same logic on demand.
            </p>
        </div>
    </div>
</div>

<script>
async function load() {
    const data = (await adminApi('settings.php')).data;
    const s = data.settings;
    if (data.user_stats) {
        document.getElementById('userMgmtCard').style.display = 'block';
        document.getElementById('userStats').textContent =
            data.user_stats.total + ' administrator account(s), ' + data.user_stats.active + ' active, ' +
            data.user_stats.active_super_admins + ' active super administrator(s).';
    }
    const map = {
        sArrival: 'attendance_arrival_time', sGrace: 'attendance_grace_period_minutes', sCutoff: 'absence_cutoff_minutes',
        sEarly: 'attendance_scan_early_minutes', sUntil: 'attendance_scan_until_minutes', sBuffer: 'auto_timeout_after_minutes',
        sAutoEnabled: 'auto_timeout_enabled', sRegistration: 'registration_enabled', sQrDays: 'qr_default_expiry_days',
        sSchool: 'school_name', sAddress: 'school_address',
        sMaxAttempts: 'login_max_attempts', sLockout: 'login_lockout_minutes', sMaxGps: 'max_gps_accuracy_meters',
    };
    for (const [id, key] of Object.entries(map)) {
        const el = document.getElementById(id);
        if (el && s[key]) el.value = s[key].setting_value;
    }
    // fix time-only field (HH:MM)
    const arrival = document.getElementById('sArrival');
    if (arrival.value.length > 5) arrival.value = arrival.value.slice(0, 5);
}

document.getElementById('settingsForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = { settings: formValues(e.target) };
    try {
        const r = await adminApi('settings.php', { method: 'POST', body: payload });
        toast(r.message, 'success');
    } catch (err) { toast(err.message, 'error'); }
});

document.getElementById('securityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = { settings: formValues(e.target) };
    try {
        const r = await adminApi('settings.php', { method: 'POST', body: payload });
        toast(r.message, 'success');
    } catch (err) { toast(err.message, 'error'); }
});

document.getElementById('pwForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const newPw = document.getElementById('newPw').value;
    const newPw2 = document.getElementById('newPw2').value;
    if (newPw !== newPw2) { toast('New passwords do not match.', 'error'); return; }
    try {
        const r = await adminApi('settings.php', {
            method: 'POST',
            body: { action: 'change_admin_password', current_password: document.getElementById('curPw').value, new_password: newPw },
        });
        toast(r.message, 'success');
        document.getElementById('pwForm').reset();
    } catch (err) { toast(err.message, 'error'); }
});

load().catch((err) => toast(err.message, 'error'));
</script>
<?php admin_layout_end(); ?>
