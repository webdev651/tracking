// login.js - Teacher login page behavior
// Talks to backend/api/login.php through api.js (session-based auth).

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('loginForm');
    if (!form) return;

    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const rememberInput = document.getElementById('rememberMe');
    const toggleBtn = document.getElementById('togglePassword');
    const loginBtn = document.getElementById('loginBtn');
    const loginBtnText = document.getElementById('loginBtnText');
    const messageBox = document.getElementById('loginMessage');
    const emailField = document.getElementById('emailField');
    const passwordField = document.getElementById('passwordField');
    const REMEMBER_KEY = 'teacher_login_email';
    const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    let submitting = false;

    // Keep the CSRF token helper initialized (api.js)
    try { api.setCsrfToken(api.getCsrfToken()); } catch (e) { /* not required for login */ }

    // --- Remember Me: restore the saved email address ---
    try {
        const saved = localStorage.getItem(REMEMBER_KEY);
        if (saved) {
            emailInput.value = saved;
            rememberInput.checked = true;
        }
    } catch (e) { /* storage unavailable */ }

    // --- Password visibility toggle ---
    toggleBtn.addEventListener('click', function () {
        const show = passwordInput.type === 'password';
        passwordInput.type = show ? 'text' : 'password';
        toggleBtn.setAttribute('aria-pressed', String(show));
        toggleBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        document.getElementById('eyeSlash').style.display = show ? 'none' : '';  // crossed eye = password hidden
        passwordInput.focus();
    });

    // --- Helpers ---
    function setFieldError(field, input, errorId, text) {
        const el = document.getElementById(errorId);
        el.textContent = text || '';
        field.classList.toggle('invalid', Boolean(text));
        input.setAttribute('aria-invalid', text ? 'true' : 'false');
    }

    function shakeCard() {
        const card = document.getElementById('loginCard');
        card.classList.remove('shake');
        void card.offsetWidth;
        card.classList.add('shake');
    }

    function showMessage(type, text) {
        if (type === 'error') shakeCard();
        messageBox.className = 'form-message show ' + type;
        messageBox.textContent = text;
    }

    function clearMessage() {
        messageBox.className = 'form-message';
        messageBox.textContent = '';
    }

    function setLoading(on) {
        submitting = on;
        loginBtn.disabled = on;
        loginBtn.classList.toggle('loading', on);
        loginBtn.setAttribute('aria-busy', String(on));
        loginBtnText.textContent = on ? 'Signing in...' : 'Login';
    }

    function validateEmail() {
        const value = emailInput.value.trim();
        let error = '';
        if (!value) error = 'Email address is required.';
        else if (!EMAIL_PATTERN.test(value)) error = 'Enter a valid email address, like name@school.edu.';
        setFieldError(emailField, emailInput, 'emailError', error);
        return !error;
    }

    function validatePassword() {
        const error = passwordInput.value ? '' : 'Password is required.';
        setFieldError(passwordField, passwordInput, 'passwordError', error);
        return !error;
    }

    emailInput.addEventListener('blur', function () { if (emailInput.value) validateEmail(); });
    emailInput.addEventListener('input', function () { if (emailField.classList.contains('invalid')) validateEmail(); });
    passwordInput.addEventListener('input', function () { if (passwordField.classList.contains('invalid')) validatePassword(); });

    // --- Submit ---
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (submitting) return; // block duplicate submissions

        clearMessage();
        const emailOk = validateEmail();
        const passwordOk = validatePassword();
        if (!emailOk || !passwordOk) {
            shakeCard();
            (emailOk ? passwordInput : emailInput).focus();
            return;
        }

        const payload = {
            email: emailInput.value.trim(),
            password: passwordInput.value,
            remember: rememberInput.checked
        };

        setLoading(true);

        try {
            try {
                const csrfRes = await fetch('../backend/api/csrf.php', { credentials: 'include', cache: 'no-store' });
                const csrfJson = await csrfRes.json();
                if (csrfJson.success && csrfJson.data && csrfJson.data.csrf_token) {
                    api.setCsrfToken(csrfJson.data.csrf_token);
                }
            } catch (e) { /* fallback to existing token */ }

            const result = await api.fetch('login.php', {
                method: 'POST',
                body: JSON.stringify(payload)
            });

            if (result.success) {
                // Remember Me: keep (or clear) the email for the next visit
                try {
                    if (payload.remember) localStorage.setItem(REMEMBER_KEY, payload.email);
                    else localStorage.removeItem(REMEMBER_KEY);
                } catch (err) { /* storage unavailable */ }

                showMessage('success', result.message || 'Login successful! Redirecting...');
                const target = (result.data && result.data.redirect) || result.raw.redirect || 'dashboard.php';
                setTimeout(function () { window.location.href = target; }, 700);
                return; // keep the button disabled while redirecting
            }

            showMessage('error', result.message || 'Login failed. Check your email and password, then try again.');
            passwordInput.value = '';
            passwordInput.focus();
        } catch (error) {
            showMessage('error', error.message || 'Connection error. Please try again.');
        }

        setLoading(false);
    });
});
