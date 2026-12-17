// reset-password.js - Reset password page functionality

document.addEventListener('DOMContentLoaded', function() {
    // Initialize CSRF token
    api.setCsrfToken(api.getCsrfToken());

    // Get token from URL parameter
    const urlParams = new URLSearchParams(window.location.search);
    const token = urlParams.get('token');

    if (token) {
        document.getElementById('resetToken').value = token;
    } else {
        showAlert('danger', 'Invalid reset link. No token provided.');
        setTimeout(() => {
            window.location.href = 'forgot-password.html';
        }, 2000);
        return;
    }

    // Toggle new password visibility
    const newPasswordInput = document.getElementById('newPassword');
    const toggleBtnNew = document.getElementById('toggleNewPassword');
    const eyeIconNew = document.getElementById('eyeIconNew');

    toggleBtnNew.addEventListener('click', function() {
        const type = newPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        newPasswordInput.setAttribute('type', type);

        if (type === 'password') {
            eyeIconNew.classList.remove('fa-eye-slash');
            eyeIconNew.classList.add('fa-eye');
        } else {
            eyeIconNew.classList.remove('fa-eye');
            eyeIconNew.classList.add('fa-eye-slash');
        }
    });

    // Form submission with AJAX
    document.getElementById('resetForm').addEventListener('submit', async function(e) {
        e.preventDefault();

        const newPassword = document.getElementById('newPassword').value;
        const confirmNewPassword = document.getElementById('confirmNewPassword').value;
        const token = document.getElementById('resetToken').value;

        // Validate passwords
        if (newPassword.length < 8) {
            document.getElementById('newPasswordError').textContent = 'Password must be at least 8 characters long.';
            return;
        }

        if (newPassword !== confirmNewPassword) {
            document.getElementById('confirmNewPasswordError').textContent = 'Passwords do not match.';
            return;
        }

        // Show loading state
        const btn = this.querySelector('button');
        const originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Resetting...';
        btn.disabled = true;

        try {
            const result = await api.fetch('reset-password.php', {
                method: 'POST',
                body: JSON.stringify({
                    newPassword: newPassword,
                    confirmNewPassword: confirmNewPassword,
                    token: token
                })
            });

            if (result.success) {
                showAlert('success', result.message || 'Password has been reset successfully!');
                // Redirect to login after delay
                setTimeout(() => {
                    window.location.href = 'login.html';
                }, 1500);
            } else {
                showAlert('danger', result.message || 'An error occurred while resetting password.');
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            }
        } catch (error) {
            showAlert('danger', error.message || 'Connection error. Please try again.');
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        }
    });
});