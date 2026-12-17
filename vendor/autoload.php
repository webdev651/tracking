<?php
/**
 * Minimal autoloader for the vendored PHPMailer library.
 *
 * PHPMailer is vendored directly (no Composer required) to preserve the
 * project's no-Composer/no-npm constraint while still providing real SMTP
 * email delivery. Only the src/ classes are needed at runtime.
 */

spl_autoload_register(function (string $class): void {
    $prefix = 'PHPMailer\\PHPMailer\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/phpmailer/phpmailer/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
