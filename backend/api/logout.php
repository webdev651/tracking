<?php
/**
 * Teacher Logout Backend
 *
 * Handles teacher logout by properly terminating the session
 * and invalidating authentication data.
 */

require_once __DIR__ . '/_bootstrap.php';

logout_teacher();

// Redirect to login page
header('Location: ../../frontend/login.php');
exit;
