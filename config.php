<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Europe/Istanbul');

// Database configuration (override via environment variables in production)
define('DB_HOST', getenv('NICESHARE_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('NICESHARE_DB_USER') ?: 'your_db_user');
define('DB_PASS', getenv('NICESHARE_DB_PASS') ?: 'your_db_password');
define('DB_NAME', getenv('NICESHARE_DB_NAME') ?: 'niceshare');

// Application encryption secret (MUST be changed in production)
if (!defined('SECRET_KEY')) {
    define('SECRET_KEY', getenv('NICESHARE_SECRET_KEY') ?: 'change_this_to_a_strong_random_secret_key');
}

// Cloudflare Turnstile secret key (optional, used when turnstile is enabled in settings)
if (!defined('TURNSTILE_SECRET_KEY')) {
    define('TURNSTILE_SECRET_KEY', getenv('NICESHARE_TURNSTILE_SECRET') ?: '');
}
