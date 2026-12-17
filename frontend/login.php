<?php
/**
 * Teacher Login Page - QR Code-Based Teacher Attendance Monitoring System with Geofencing
 * Split-screen layout. Authentication is handled by backend/api/login.php via assets/js/login.js.
 */
require_once __DIR__ . '/../includes/session.php';
start_session();
if (is_authenticated()) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Login - QR Code-Based Teacher Attendance Monitoring System with Geofencing</title>
    <link rel="stylesheet" href="../assets/css/login/login-split.css?v=4">
</head>
<body>

<main class="login-shell">
    <a class="back-home" href="../index.php">&larr; Back to Home</a>

    <!-- The artwork (logo, title, tagline, teacher, QR sign, geofence, feature highlights) is the page background on desktop. -->
    <h1 class="sr-only">Talisay City College QR Code-Based Teacher Attendance Monitoring System with Geofencing. Smarter Management. Brighter Future.</h1>

    <!-- Tablet/mobile: branding banner cropped from the artwork + feature highlights -->
    <div class="brand-banner" role="img" aria-label="Talisay City College QR Code-Based Teacher Attendance Monitoring System with Geofencing. Smarter Management. Brighter Future."></div>
    <ul class="m-features">
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 L20 6 V12 C20 16.5 16.5 20 12 21 C7.5 20 4 16.5 4 12 V6 Z"/><path d="M9 12 L11 14 L15 10"/></svg>Secure Access</li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 9 L12 4 L22 9 L12 14 Z"/><path d="M6 11.5 V16 C6 17.5 9 19 12 19 C15 19 18 17.5 18 16 V11.5"/></svg>Academic Excellence</li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20 V13 M12 20 V6 M19 20 V10"/></svg>Real-Time Monitoring</li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12 L8 8 L12 10 L16 8 L21 12"/><path d="M8 8 L3 12 L8 17 L10 15 M16 8 L21 12 L16 17 L12 14 L9 16"/></svg>Better Service</li>
    </ul>

    <section class="login-card" id="loginCard" aria-label="Teacher login">
        <header class="card-head">
            <div class="logo-badge" role="img" aria-label="Talisay City College logo"></div>
            <h2>Teacher Login</h2>
            <p>Welcome back! Please sign in to your account.</p>
        </header>

        <form id="loginForm" novalidate>
            <div class="field" id="emailField">
                <label class="sr-only" for="email">Email address</label>
                <div class="input-wrap">
                    <span class="input-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7 L12 13 L21 7"/></svg></span>
                    <input type="email" id="email" name="email" placeholder="Enter your email address" autocomplete="email" required aria-describedby="emailError">
                </div>
                <p class="field-error" id="emailError" role="alert"></p>
            </div>

            <div class="field" id="passwordField">
                <label class="sr-only" for="password">Password</label>
                <div class="input-wrap">
                    <span class="input-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11 V8 A4 4 0 0 1 16 8 V11"/></svg></span>
                    <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required aria-describedby="passwordError">
                    <button type="button" class="toggle-pw" id="togglePassword" aria-label="Show password" aria-pressed="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12 C5 6.5 9 5 12 5 C15 5 19 6.5 22 12 C19 17.5 15 19 12 19 C9 19 5 17.5 2 12 Z"/><circle cx="12" cy="12" r="3"/><path id="eyeSlash" d="M4 4 L20 20"/></svg>
                    </button>
                </div>
                <p class="field-error" id="passwordError" role="alert"></p>
            </div>

            <div class="form-options">
                <label class="remember"><input type="checkbox" id="rememberMe" name="remember"> Remember Me</label>
                <a class="forgot" href="forgot-password.html">Forgot Password?</a>
            </div>

            <button type="submit" class="btn-login" id="loginBtn">
                <span class="spinner" aria-hidden="true"></span>
                <svg class="btn-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4 H18 A2 2 0 0 1 20 6 V18 A2 2 0 0 1 18 20 H14"/><path d="M4 12 H15 M11 8 L15 12 L11 16"/></svg>
                <span id="loginBtnText">Login</span>
            </button>

            <div class="form-message" id="loginMessage" role="status" aria-live="polite"></div>

            <!-- Google sign-in stays hidden until OAuth is configured on the backend -->
            <div class="or-separator"><span>OR</span></div>
            <button type="button" class="btn-google" id="btnGoogle">
                <svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4.1 7.1-10.1 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.7c-.5-1.4-.8-3-.8-4.7s.3-3.2.8-4.7l-7.9-6.1C.9 16.4 0 20.1 0 24s.9 7.6 2.6 10.8l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.8 2.3-8.4 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg>
                Continue with Google
            </button>

            <p class="register-link">Don't have an account? <a href="register.html">Register Here</a></p>
        </form>
    </section>
</main>

<script src="../assets/js/api.js"></script>
<script src="../assets/js/login.js"></script>
</body>
</html>
