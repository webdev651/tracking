// Application.js - Main JavaScript functions
// This file contains shared functionality used across the application.

/**
 * Check if user is authenticated
 * Redirects to login if not authenticated
 */
function checkAuth() {
    // Note: Authentication check is performed per-page
    // using PHP session validation at the top of each PHP file
}

/**
 * Show a toast notification
 * @param {string} message - The message to display
 * @param {string} type - The type (success, danger, warning, info)
 */
function showToast(message, type = 'info') {
    const colors = {
        success: '#27ae60',
        danger: '#e74c3c',
        warning: '#f39c12',
        info: '#3498db'
    };
    
    const toastContainer = document.getElementById('toast-container') || createToastContainer();
    
    const toast = document.createElement('div');
    toast.className = `toast align-items-center text-white bg-${type} border-0`;
    toast.setAttribute('role', 'alert');
    toast.setAttribute('aria-live', 'assertive');
    toast.setAttribute('aria-atomic', 'false');
    toast.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">
                ${message}
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    `;
    
    toastContainer.appendChild(toast);
    const bsToast = new bootstrap.Toast(toast);
    bsToast.show();
}

/**
 * Create toast container if it doesn't exist
 * @returns {HTMLElement} The toast container element
 */
function createToastContainer() {
    const container = document.createElement('div');
    container.id = 'toast-container';
    container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
    document.body.appendChild(container);
    return container;
}

/**
 * Format a date string to a readable format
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
 * Check if an element has valid content
 * @param {string} str - The string to check
 * @returns {boolean} True if the string has content
 */
function hasContent(str) {
    return str && str.trim().length > 0;
}

/**
 * Disable a form button temporarily
 * @param {HTMLElement} button - The button element
 * @param {string} text - The text to show during loading
 */
function setLoadingState(button, text = 'Processing...') {
    const originalHtml = button.innerHTML;
    button.dataset.originalHtml = originalHtml;
    button.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span>${text}`;
    button.disabled = true;
    return originalHtml;
}

/**
 * Restore a form button to its original state
 * @param {HTMLElement} button - The button element
 * @param {string} originalHtml - The original HTML (optional, retrieved from data attribute)
 */
function restoreButtonState(button, originalHtml) {
    const html = originalHtml || button.dataset.originalHtml;
    button.innerHTML = html;
    button.disabled = false;
}

/**
 * Validate that all required form fields are filled
 * @param {NodeListOf<HTMLElement>} fields - The form fields to validate
 * @returns {boolean} True if all fields are filled
 */
function validateRequiredFields(fields) {
    return Array.from(fields).every(field => hasContent(field.value));
}

/**
 * Scroll to the top of the page smoothly
 */
function scrollToTop() {
    window.scrollTo({
        top: 0,
        behavior: 'smooth'
    });
}

/**
 * Parse URL parameters
 * @returns {object} Object containing URL parameters
 */
function getUrlParams() {
    const params = new URLSearchParams(window.location.search);
    const result = {};
    for (const [key, value] of params) {
        result[key] = value;
    }
    return result;
}

export { checkAuth, showToast, formatDate, hasContent, setLoadingState, restoreButtonState, validateRequiredFields, scrollToTop, getUrlParams };
