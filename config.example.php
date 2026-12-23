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

// Geo-restriction settings (activated via 'Sadece TR Erişimi' toggle in Admin Panel)
define('GEO_ALLOWED_COUNTRIES', ['TR']);
// Set true ONLY if your site is proxied through Cloudflare (enables O(1) CF-IPCountry check)
define('GEO_TRUST_CLOUDFLARE_HEADER', false);
// Fallback if GeoIP API is unreachable when not behind Cloudflare ('open' or 'closed')
define('GEO_FAIL_MODE', 'open');

// Mark installation as complete (also requires `.installed.lock`)
define('APP_INSTALLED', true);
