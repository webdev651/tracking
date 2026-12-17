// password-recovery.js - Forgot password page functionality

document.addEventListener('DOMContentLoaded', function() {
    // Initialize CSRF token
    api.setCsrfToken(api.getCsrfToken());

    // Form submission with AJAX
    document.getElementById('forgotForm').addEventListener('submit', async function(e) {
        e.preventDefault();

        const formData = {
            email: document.getElementById('email').value.trim().toLowerCase()
        };

        // Show loading state
        const btn = this.querySelector('button');
        const originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Sending...';
        btn.disabled = true;

        try {
            const result = await api.fetch('reset-password.php', {
                method: 'POST',
                body: JSON.stringify(formData)
            });

            if (result.success) {
                showAlert('success', result.message || 'If that email is registered, a reset link has been sent.');
                // Redirect to login after delay
                setTimeout(() => {
                    window.location.href = 'login.html';
                }, 2000);
            } else {
                showAlert('danger', result.message || 'An error occurred.');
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