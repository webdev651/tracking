// teacher-account.js - Teacher account page functionality

document.addEventListener('DOMContentLoaded', function() {
    // Initialize CSRF token
    api.setCsrfToken(api.getCsrfToken());

    // Check authentication status on page load
    api.checkAuth()
        .then(result => {
            if (result.data && result.data.authenticated) {
                // User is authenticated - populate account data
                populateAccountData(result.data.user);
            } else {
                // Not authenticated - redirect to login
                showAlert('danger', result.message || 'Please log in to access your account.');
                setTimeout(() => {
                    window.location.href = 'login.html';
                }, 1500);
            }
        })
        .catch(error => {
            console.error('Auth check error:', error);
            showAlert('danger', error.message || 'Authentication check failed.');
            window.location.href = 'login.html';
        });
});

/**
 * Populate the account page with user data.
 *
 * @param {object} user - User data object from the API
 */
function populateAccountData(user) {
    // Populate basic info
    document.getElementById('accountEmail').textContent = user.email || 'Not provided';
    document.getElementById('accountStatus').innerHTML = `
        <span class="badge bg-${user.status === 'active' ? 'success' : user.status === 'pending' ? 'warning' : 'secondary'}">
            ${user.status.charAt(0).toUpperCase() + user.status.slice(1)}
        </span>
    `;

    document.getElementById('accountCreated').textContent = formatDate(user.created_at);
    document.getElementById('accountLastLogin').textContent = user.last_login ? formatDate(user.last_login) : 'Never';

    // Populate department if available
    if (user.department_id) {
        // We could fetch department name from API, but for now show ID
        document.getElementById('accountDepartment').textContent = `Department ${user.department_id}`;
    } else {
        document.getElementById('accountDepartment').textContent = 'Not assigned';
    }
}

/**
 * Format a date string to a readable format.
 *
 * @param {string} dateString - The date string to format
 * @returns {string} The formatted date
 */
function formatDate(dateString) {
    if (!dateString) return 'Never';
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

/* Export for API module */
window.api = window.api || {};
window.api.formatDate = formatDate;