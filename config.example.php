<?php
/**
 * Manual configuration template for NiceShare.
 * Copy to `config.local.php` if you prefer manual configuration over `/install.php`.
 * NEVER commit `config.local.php` to Git.
 */

// Database driver: 'mysql' or 'sqlite'
define('DB_DRIVER', 'mysql');

// MySQL / MariaDB settings (used when DB_DRIVER === 'mysql')
define('DB_HOST', 'localhost');
define('DB_PORT', 3306);
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'niceshare');
define('DB_PREFIX', '');

// SQLite settings (used when DB_DRIVER === 'sqlite')
define('DB_SQLITE_PATH', __DIR__ . '/data/niceshare.sqlite');

// Application encryption secret (generate 64 random hex chars)
define('SECRET_KEY', 'replace_with_a_strong_64_char_random_hex_secret');

// Optional Cloudflare Turnstile secret key
define('TURNSTILE_SECRET_KEY', '');

// Mark installation as complete (also requires `.installed.lock`)
define('APP_INSTALLED', true);
