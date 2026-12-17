<?php
/**
 * Teacher Profile & Account Settings
 *
 * Session-rendered (replaces teacher-account.html). Teachers can manage
 * permitted settings only: password change and email update. Employee ID,
 * name, department, and assignments are administrator-controlled.
 */
require_once __DIR__ . '/_shell.php';

$TEACHER_ID = require_teacher_page();
teacher_shell_start('Profile & Settings', 'fa-user-tie', 'account');

$u = teacher_shell_user();
$displayName = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
?>
<p class="page-sub">Your account information. Administrator-assigned details (name, employee ID, department, classes) cannot be edited here.</p>

<div class="grid-2-even">
    <div class="card" style="margin-bottom:0;">
        <h2><i class="fas fa-id-badge" style="color:var(--accent)"></i> Official Profile</h2>
        <div class="kv">
            <div class="k">Full Name</div><div><?= htmlspecialchars($displayName ?: 'Pending administrator setup') ?></div>
            <div class="k">Email (login)</div><div><?= htmlspecialchars($u['email'] ?? '') ?></div>
            <div class="k">Employee ID</div><div><?= htmlspecialchars($u['employee_id'] ?: 'Not yet assigned') ?></div>
            <div class="k">Department</div><div><?= htmlspecialchars($u['department_name'] ?? 'Not assigned') ?></div>
            <div class="k">Account Status</div><div><?= statusBadge($u['status'] ?? 'pending') ?></div>
            <div class="k">Member Since</div><div><?= htmlspecialchars($u['created_at'] ?? '—') ?></div>
        </div>
        <p class="small muted" style="margin:.9rem 0 0;">To correct any official information, contact the administration office — teachers cannot modify administrator-assigned data.</p>
    </div>

    <div>
        <div class="card">
            <h2><i class="fas fa-key" style="color:var(--amber)"></i> Change Password</h2>
            <form id="pwForm">
                <div class="mb-1"><label>Current Password</label><input class="form" type="password" id="curPw" required autocomplete="current-password"></div>
                <div class="mb-1"><label>New Password (min 8 characters)</label><input class="form" type="password" id="newPw" minlength="8" required autocomplete="new-password"></div>
                <div class="mb-1"><label>Confirm New Password</label><input class="form" type="password" id="newPw2" minlength="8" required autocomplete="new-password"></div>
                <button type="submit" class="btn"><i class="fas fa-floppy-disk"></i> Update Password</button>
            </form>
        </div>

        <div class="card" style="margin-bottom:0;">
            <h2><i class="fas fa-envelope" style="color:var(--royal)"></i> Update Email</h2>
            <form id="emailForm">
                <div class="mb-1"><label>New Email Address</label><input class="form" type="email" id="newEmail" required></div>
                <div class="mb-1"><label>Current Password (to confirm)</label><input class="form" type="password" id="emailPw" required autocomplete="current-password"></div>
                <button type="submit" class="btn navy"><i class="fas fa-paper-plane"></i> Update Email</button>
            </form>
        </div>
    </div>
</div>

<script>
document.getElementById('pwForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const newPw = document.getElementById('newPw').value;
    if (newPw !== document.getElementById('newPw2').value) { toast('New passwords do not match.', 'error'); return; }
    try {
        const r = await teacherApi('change-password.php', {
            method: 'POST',
            body: { current_password: document.getElementById('curPw').value, new_password: newPw, confirm_new_password: newPw2 },
        });
        toast(r.message || 'Password updated.', 'success');
        document.getElementById('pwForm').reset();
    } catch (err) { toast(err.message, 'error'); }
});

document.getElementById('emailForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const r = await teacherApi('update-account.php', {
            method: 'POST',
            body: { email: document.getElementById('newEmail').value, current_password: document.getElementById('emailPw').value },
        });
        toast(r.message || 'Email update requested.', 'success');
        document.getElementById('emailForm').reset();
        setTimeout(() => window.location.reload(), 1200);
    } catch (err) { toast(err.message, 'error'); }
});
</script>
<?php teacher_shell_end(); ?>
