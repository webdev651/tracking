// api.js - Central API utility for Module A

/**
 * API base URL - relative paths work under http://localhost/tracking/
 * All Fetch requests use credentials: 'include' to support PHP sessions.
 */
const API_BASE = '../backend/api/';

/**
 * Generic fetch wrapper with JSON handling, error processing,
 * and session-based authentication support.
 *
 * @param {string} endpoint - API endpoint (e.g., 'login', 'register')
 * @param {object} options - Fetch options (method, body, etc.)
 * @returns {Promise<object>} Parsed JSON response
 */
async function apiFetch(endpoint, options = {}) {
    const url = `${API_BASE}${endpoint}`;

    const defaultOptions = {
        credentials: 'include', // Send cookies for PHP session support
        ...options,
    };
    // Merge headers and always attach the CSRF token for state-changing calls
    defaultOptions.headers = {
        'Content-Type': 'application/json',
        ...(options.headers || {}),
        'X-CSRF-Token': (typeof getCsrfToken === 'function' ? getCsrfToken() : '') || '',
    };

    try {
        const response = await fetch(url, defaultOptions);

        // Handle non-JSON responses
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            const text = await response.text();
            throw new Error(`Non-JSON response: ${response.status}`);
        }

        const result = await response.json();

        // Handle API errors
        if (!result.success && result.error) {
            throw new Error(result.error);
        }

        return {
            success: result.success === true,
            data: result.data || result,
            message: result.message,
            // Include raw response for debugging
            raw: result,
            // HTTP status code
            status: response.status,
        };
    } catch (error) {
        // Provide user-friendly error messages
        if (error.message.includes('Failed to fetch') || error.message.includes('NetworkError')) {
            throw new Error('Connection error. Please check your connection and try again.');
        }
        if (error.message.includes('401') || error.message.includes('Unauthorized')) {
            throw new Error('Session expired. Please log in again.');
        }
        if (error.message.includes('403') || error.message.includes('Forbidden')) {
            throw new Error('Access denied. You do not have permission for this action.');
        }
        throw new Error(error.message || 'An unexpected error occurred. Please try again.');
    }
}

/**
 * Check authentication status.
 * Returns a promise that resolves to the auth status object.
 * Used initially on page load for protected pages.
 *
 * @returns {Promise<object>} Auth status object
 */
async function checkAuthStatus() {
    const result = await apiFetch('check-auth.php');
    return result;
}

/**
 * Get the CSRF token from the session.
 * Used for POST requests that require CSRF protection.
 *
 * @returns {string|null} The CSRF token or null
 */
function getCsrfToken() {
    // Try to get from session storage or a meta tag
    const token = sessionStorage.getItem('csrf_token');
    if (token && token !== 'null' && token !== 'undefined') return token;

    // Check for meta tag
    const metaTag = document.querySelector('meta[name="csrf-token"]');
    if (metaTag) {
        const tagToken = metaTag.getAttribute('content');
        if (tagToken) {
            sessionStorage.setItem('csrf_token', tagToken);
            return tagToken;
        }
    }

    return null;
}

/**
 * Set the CSRF token in session storage.
 * Should be called after a successful login/register response.
 *
 * @param {string} token - The CSRF token value
 */
function setCsrfToken(token) {
    if (token && token !== 'null' && token !== 'undefined') {
        sessionStorage.setItem('csrf_token', token);
    } else {
        sessionStorage.removeItem('csrf_token');
    }
}

/**
 * Parse and display validation errors from API response.
 *
 * @param {object} result - API result object with errors property
 * @param {object} errorMap - Optional mapping of field names to display names
 */
function displayErrors(result, errorMap = {}) {
    const errors = result.errors || (result.raw && result.raw.errors) || {};

    // Clear existing error messages
    document.querySelectorAll('.text-danger').forEach(el => el.textContent = '');

    // Display each error
    Object.keys(errors).forEach(field => {
        const displayName = errorMap[field] || field.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/^[A-Z]/, letra => letra.toLowerCase());
        const errorElement = document.getElementById(`${field}Error`) || 
                            document.querySelector(`[data-field="${field}"]`);

        if (errorElement) {
            errorElement.textContent = errors[field] || `Invalid ${displayName}.`;
        }
    });

    // Generic error message if no field-specific errors
    if (Object.keys(errors).length === 0 && result.message) {
        showAlert('danger', result.message);
    }
}

/**
 * Show a styled alert notification at the top of the page.
 *
 * @param {string} type - Alert type (success, danger, warning, info)
 * @param {string} message - The message to display
 * @param {number} [duration=5000] - How long to show the alert (ms)
 * @returns {HTMLElement} The created alert element
 */
function showAlert(type, message, duration = 5000) {
    // Remove any existing alerts
    const existing = document.querySelector('.fixed-alert');
    if (existing) {
        existing.remove();
    }

    const alertDiv = document.createElement('div');
    alertDiv.className = `fixed-alert alert alert-${type} alert-dismissible fade show position-fixed top-0 start-50 translate-middle-x m-3 z-50`;
    alertDiv.style.width = '300px';
    alertDiv.setAttribute('role', 'alert');

    alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
    `;

    document.body.appendChild(alertDiv);

    // Auto-remove after duration
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, duration);

    return alertDiv;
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

/**
 * Check if an element has valid content.
 *
 * @param {string} str - The string to check
 * @returns {boolean} True if the string has non-whitespace content
 */
function hasContent(str) {
    return str && str.trim().length > 0;
}

/**
 * Export functions for use in other modules.
 * In a browser environment, these become global functions.
 */
window.api = {
    fetch: apiFetch,
    checkAuth: checkAuthStatus,
    getCsrfToken,
    setCsrfToken,
    displayErrors,
    showAlert,
    formatDate,
    hasContent,
};

/**
 * Bootstrap the CSRF token for visitors who don't have one yet
 * (sessionStorage empty and no meta tag). Fetches it from the API.
 */
(async function bootstrapCsrf() {
    if (!getCsrfToken()) {
        try {
            const res = await fetch(`${API_BASE}csrf.php`, { credentials: 'include' });
            const data = await res.json();
            if (data.success && data.data && data.data.csrf_token) {
                setCsrfToken(data.data.csrf_token);
            }
        } catch (e) {
            console.warn('CSRF bootstrap failed:', e);
        }
    }
})();
