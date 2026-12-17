<?php
/**
 * Admin Page Guard
 *
 * Include at the top of every admin page. Redirects non-admins to login.
 * Also embeds the CSRF token for the page's JavaScript.
 */

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/_layout.php';

start_session();
$ADMIN_ID = require_admin_page();
$ADMIN_USERNAME = $_SESSION['admin_username'] ?? 'admin';
$ADMIN_ROLE = get_admin_role() ?? 'admin';
$CSRF_TOKEN = get_csrf_token() ?? ensure_csrf_token();

/** Role hierarchy for page guards (Feature #56). */
function admin_page_has_role(string $minimum): bool {
    global $ADMIN_ROLE;
    $levels = ['operator' => 1, 'admin' => 2, 'super_admin' => 3];
    return ($levels[$ADMIN_ROLE] ?? 0) >= ($levels[$minimum] ?? 99);
}

/** Block the current page for roles below $minimum. */
function admin_page_require_role(string $minimum): void {
    if (!admin_page_has_role($minimum)) {
        http_response_code(403);
        echo '<div style="font-family:Segoe UI,sans-serif;padding:3rem;text-align:center;background:#f4f7fb;min-height:60vh;">'
           . '<h1 style="color:#0b192c;">403</h1>'
           . '<p style="color:#64748b;">This page requires ' . htmlspecialchars($minimum) . ' privileges or higher.</p>'
           . '<a href="index.php" style="color:#008DDA;">Back to dashboard</a></div>';
        exit;
    }
}
