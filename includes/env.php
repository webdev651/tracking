<?php
/**
 * Minimal .env loader (no external dependencies).
 *
 * Reads KEY=VALUE lines from the project root `.env` file (if present) and
 * exposes them through env(). Real environment variables always take
 * precedence over .env values. Values are never echoed to output by this
 * library; callers decide what is safe to expose.
 */

if (!function_exists('env_load')) {
    /** Parse a .env file into an associative array (null on missing file). */
    function env_load(?string $path = null): ?array {
        static $cache = null;
        if ($path === null && $cache !== null) {
            return $cache;
        }
        $path = $path ?? dirname(__DIR__) . '/.env';
        if (!is_file($path)) {
            if ($path === dirname(__DIR__) . '/.env') {
                $cache = [];
            }
            return null;
        }
        $values = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // strip optional surrounding quotes
            if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }
        if ($path === dirname(__DIR__) . '/.env') {
            $cache = $values;
        }
        return $values;
    }
}

if (!function_exists('env')) {
    /**
     * Get a configuration value: real environment variable first, then .env,
     * then the default. Returns null only when the key is absent everywhere.
     */
    function env(string $key, ?string $default = null): ?string {
        $real = getenv($key, true) ?: getenv($key);
        if ($real !== false && $real !== '') {
            return $real;
        }
        $values = env_load();
        if (is_array($values) && array_key_exists($key, $values) && $values[$key] !== '') {
            return $values[$key];
        }
        return $default;
    }
}
