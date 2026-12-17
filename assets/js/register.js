// register.js - Registration page functionality

document.addEventListener('DOMContentLoaded', function() {
    // Load departments dynamically from API
    api.fetch('departments.php')
        .then(result => {
            if (result.success && Array.isArray(result.data)) {
                const departmentSelect = document.getElementById('department');
                result.data.forEach(dept => {
                    const option = document.createElement('option');
                    option.value = dept.id;
                    option.textContent = dept.name;
                    departmentSelect.appendChild(option);
                });
            }
        })
        .catch(error => {
            console.error('Error loading departments:', error);
            showInlineBanner('danger', 'Failed to load departments. Please try again.');
        });

    // Helper: show a clearly visible alert inside the registration card
    function showInlineBanner(type, message) {
        let banner = document.getElementById('registerAlertBanner');
        if (!banner) {
            banner = document.createElement('div');
            banner.id = 'registerAlertBanner';
            const form = document.getElementById('registerForm');
            form.parentNode.insertBefore(banner, form);
        }
        const isSuccess = type === 'success';
        banner.style.cssText = isSuccess
            ? 'padding:12px 14px;margin-bottom:14px;border-radius:8px;background:#e6f4ea;color:#1e7e34;border:1px solid #b7dfbf;font-size:0.9rem;'
            : 'padding:12px 14px;margin-bottom:14px;border-radius:8px;background:#fdecea;color:#b42318;border:1px solid #f5c2c7;font-size:0.9rem;';
        banner.textContent = message;
    }

    function clearFieldErrors() {
        ['emailError', 'departmentError', 'passwordErrorRegister', 'confirmPasswordErrorRegister'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.textContent = '';
        });
        const banner = document.getElementById('registerAlertBanner');
        if (banner) banner.remove();
    }

    function showFieldErrors(errors) {
        const idMap = {
            email: 'emailError',
            department: 'departmentError',
            department_id: 'departmentError',
            password: 'passwordErrorRegister',
            confirm_password: 'confirmPasswordErrorRegister'
        };
        Object.keys(errors).forEach(key => {
            const el = document.getElementById(idMap[key] || (key + 'Error'));
            if (el) el.textContent = errors[key];
        });
    }

    async function ensureCsrfReady() {
        const res = await fetch('../backend/api/csrf.php', {
            credentials: 'include',
            cache: 'no-store'
        });
        const json = await res.json();
        if (json.success && json.data && json.data.csrf_token) {
            api.setCsrfToken(json.data.csrf_token);
            return json.data.csrf_token;
        }
        return '';
    }

    // Warm up CSRF token immediately on load
    ensureCsrfReady().catch(() => {});

    // Toggle password visibility
    const passwordInputRegister = document.getElementById('password');
    const toggleBtnRegister = document.getElementById('togglePasswordRegister');
    const eyeIconRegister = document.getElementById('eyeIconRegister');

    toggleBtnRegister.addEventListener('click', function() {
        const type = passwordInputRegister.getAttribute('type') === 'password' ? 'text' : 'password';
        passwordInputRegister.setAttribute('type', type);
        eyeIconRegister.classList.toggle('fa-eye', type === 'password');
        eyeIconRegister.classList.toggle('fa-eye-slash', type !== 'password');
    });

    // Toggle confirm password visibility
    const confirmPasswordInput = document.getElementById('confirm_password');
    const toggleConfirmBtn = document.getElementById('toggleConfirmPassword');
    const eyeIconConfirm = document.getElementById('eyeIconConfirm');

    toggleConfirmBtn.addEventListener('click', function() {
        const type = confirmPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        confirmPasswordInput.setAttribute('type', type);
        eyeIconConfirm.classList.toggle('fa-eye', type === 'password');
        eyeIconConfirm.classList.toggle('fa-eye-slash', type !== 'password');
    });

    // Form submission with AJAX
    document.getElementById('registerForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        clearFieldErrors();

        const formData = {
            email: document.getElementById('email').value.trim().toLowerCase(),
            department_id: document.getElementById('department').value,
            password: document.getElementById('password').value,
            confirm_password: document.getElementById('confirm_password').value
        };

        const btn = this.querySelector('button[type="submit"]');
        const originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Registering...';
        btn.disabled = true;

        try {
            await ensureCsrfReady();
            const result = await api.fetch('register.php', {
                method: 'POST',
                body: JSON.stringify(formData)
            });

            if (result.success) {
                showInlineBanner('success', result.message || 'Registration submitted! Your account is pending administrator approval.');
                setTimeout(() => {
                    window.location.href = 'login.php';
                }, 2600);
            } else {
                const errors = (result.raw && result.raw.errors) ? result.raw.errors : (result.errors || {});
                if (Object.keys(errors).length > 0) {
                    showFieldErrors(errors);
                }
                showInlineBanner('danger', result.message || 'Please fix the errors below.');
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            }
        } catch (error) {
            showInlineBanner('danger', error.message || 'Connection error. Please try again.');
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        }
    });
});
