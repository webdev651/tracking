<?php
/**
 * Administrator Login
 */
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

start_session();
ensure_csrf_token();

if (is_admin_authenticated()) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Administrator Login — QR Attendance System</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">
<div class="admin-login-wrap">
    <a href="../index.php" class="admin-back-home"><i class="fas fa-arrow-left"></i> Back to Home</a>
    <div class="admin-login-card">
        <div class="logo"><img src="../assets/images/tcc-logo.png" alt="Talisay City College" style="width:64px;height:64px;object-fit:contain;display:inline-block;"></div>
        <h1>Administrator Login</h1>
        <p class="sub">QR Code-Based Teacher Attendance Monitoring System with Geofencing</p>

        <div class="login-msg" id="loginMsg"></div>

        <form id="loginForm" novalidate>
            <div class="mb-1">
                <label for="username">Username or Email</label>
                <input type="text" class="form" id="username" autocomplete="username" required>
            </div>
            <div class="mb-1">
                <label for="password">Password</label>
                <input type="password" class="form" id="password" autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn navy" id="loginBtn" style="width:100%;justify-content:center;padding:.7rem;">
                <i class="fas fa-right-to-bracket"></i> Sign In
            </button>
        </form>

        <p class="small muted" style="text-align:center;margin-top:1.2rem;">
            <a href="../frontend/login.php" style="color:var(--royal);text-decoration:none;font-weight:500;">Teacher login</a> &middot;
            <a href="../index.php" style="color:var(--royal);text-decoration:none;font-weight:500;">Back to home</a>
        </p>
    </div>
</div>

<script>
const CSRF = '<?= htmlspecialchars(get_csrf_token()) ?>';

document.getElementById('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('loginBtn');
    const msg = document.getElementById('loginMsg');
    msg.className = 'login-msg';
    btn.disabled = true;
    btn.innerHTML = '<span class="spin"><i class="fas fa-circle-notch"></i></span> Signing in...';
    try {
        const res = await fetch('../backend/api/admin/session.php', {
            method: 'POST',
            credentials: 'include',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify({
                username: document.getElementById('username').value.trim(),
                password: document.getElementById('password').value,
            }),
        });
        const data = await res.json();
        if (data.success) {
            msg.className = 'login-msg ok';
            msg.textContent = 'Login successful. Loading dashboard...';
            setTimeout(() => window.location.href = 'index.php', 500);
        } else {
            throw new Error(data.message || 'Login failed.');
        }
    } catch (err) {
        msg.className = 'login-msg error';
        msg.textContent = err.message;
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-right-to-bracket"></i> Sign In';
    }
});
</script>
</body>
</html>
