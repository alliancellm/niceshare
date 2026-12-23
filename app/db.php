<?php
declare(strict_types=1);

if (!defined('NICESHARE_ROOT')) {
    define('NICESHARE_ROOT', dirname(__DIR__));
}
if (!defined('NICESHARE_LOCK_FILE')) {
    define('NICESHARE_LOCK_FILE', NICESHARE_ROOT . '/.installed.lock');
}
if (!defined('NICESHARE_LOCAL_CONFIG')) {
    define('NICESHARE_LOCAL_CONFIG', NICESHARE_ROOT . '/config.local.php');
}
if (!defined('NICESHARE_DATA_DIR')) {
    define('NICESHARE_DATA_DIR', NICESHARE_ROOT . '/data');
}

/**
 * Single source of truth for installation state.
 */
function isAppInstalled(): bool
{
    return is_file(NICESHARE_LOCAL_CONFIG)
        && filesize(NICESHARE_LOCAL_CONFIG) > 0
        && is_file(NICESHARE_LOCK_FILE)
        && filesize(NICESHARE_LOCK_FILE) > 0;
}

/**
 * Redirect web traffic or return HTTP 503 JSON for API traffic if not installed.
 */
function requireInstalled(bool $forceApi = false): void
{
    $script = basename($_SERVER['PHP_SELF'] ?? '');
    if ($script === 'install.php' || isAppInstalled()) {
        return;
    }

    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    $isApi = $forceApi
        || isset($_GET['api'])
        || isset($_GET['ajax_count'])
        || $xhr === 'xmlhttprequest'
        || str_contains($accept, 'application/json');

    if ($isApi) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'error',
            'code' => 'NOT_INSTALLED',
            'message' => 'Uygulama henüz kurulmamış. Lütfen /install.php üzerinden kurulumu tamamlayın.',
            'setup_url' => '/install.php',
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    header('Location: /install.php', true, 302);
    exit();
}

/**
 * Validate and resolve a safe SQLite database path inside data/ (prevents path traversal).
 */
function db_resolve_sqlite_path(string $inputName): string
{
    $name = trim($inputName);
    if ($name === '') {
        throw new InvalidArgumentException('SQLite dosya adı boş olamaz.');
    }
    if (
        str_contains($name, '..')
        || str_contains($name, '/')
        || str_contains($name, '\\')
        || str_contains($name, "\0")
    ) {
        throw new InvalidArgumentException('Geçersiz SQLite dosya adı (dizin geçişine izin verilmez).');
    }
    if (!preg_match('/^[a-zA-Z0-9._-]{3,80}\.(sqlite|sqlite3|db)$/', $name)) {
        throw new InvalidArgumentException('SQLite dosya adı yalnızca harf, rakam, ., _, - içermeli ve .sqlite/.sqlite3/.db ile bitmelidir.');
    }
    return NICESHARE_DATA_DIR . '/' . $name;
}

/**
 * Validate optional table prefix.
 */
function db_validate_prefix(string $prefix): string
{
    $prefix = trim($prefix);
    if ($prefix === '') {
        return '';
    }
    if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,15}$/', $prefix)) {
        throw new InvalidArgumentException('Tablo öneki harfle başlamalı ve en fazla 16 karakter (harf, rakam, _) olmalıdır.');
    }
    return $prefix;
}

/**
 * Create a PDO connection for either MySQL or SQLite. Never silently falls back.
 */
function db_create_pdo(array $cfg): PDO
{
    $driver = strtolower((string)($cfg['driver'] ?? 'mysql'));

    if ($driver === 'sqlite') {
        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('Sunucuda pdo_sqlite eklentisi yüklü değil.');
        }
        $path = (string)($cfg['sqlite_path'] ?? '');
        if ($path === '') {
            throw new InvalidArgumentException('SQLite dosya yolu belirtilmedi.');
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            throw new RuntimeException('SQLite veri dizini oluşturulamadı.');
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('SQLite veri dizini yazılabilir değil.');
        }

        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA foreign_keys = ON;');
        @chmod($path, 0600);
        return $pdo;
    }

    if ($driver === 'mysql') {
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException('Sunucuda pdo_mysql eklentisi yüklü değil.');
        }
        $host = trim((string)($cfg['host'] ?? 'localhost'));
        $port = (int)($cfg['port'] ?? 3306);
        $name = trim((string)($cfg['name'] ?? ''));
        $user = (string)($cfg['user'] ?? '');
        $pass = (string)($cfg['pass'] ?? '');

        if ($host === '' || $name === '' || $user === '') {
            throw new InvalidArgumentException('MySQL host, veritabanı adı ve kullanıcı adı zorunludur.');
        }
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Geçersiz MySQL port numarası.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }

    throw new InvalidArgumentException('Desteklenmeyen veritabanı sürücüsü.');
}

/**
 * Get the configured application PDO instance.
 */
function db_pdo(): PDO
{
    $driver = defined('DB_DRIVER') ? DB_DRIVER : 'mysql';
    if ($driver === 'sqlite') {
        $path = defined('DB_SQLITE_PATH') ? DB_SQLITE_PATH : (NICESHARE_DATA_DIR . '/niceshare.sqlite');
        return db_create_pdo(['driver' => 'sqlite', 'sqlite_path' => $path]);
    }

    return db_create_pdo([
        'driver' => 'mysql',
        'host' => defined('DB_HOST') ? DB_HOST : 'localhost',
        'port' => defined('DB_PORT') ? (int)DB_PORT : 3306,
        'name' => defined('DB_NAME') ? DB_NAME : 'niceshare',
        'user' => defined('DB_USER') ? DB_USER : '',
        'pass' => defined('DB_PASS') ? DB_PASS : '',
    ]);
}

/**
 * Create all NiceShare tables idempotently for MySQL or SQLite.
 */
function db_create_schema(PDO $pdo, string $driver, string $prefix = ''): void
{
    $driver = strtolower($driver);
    $p = db_validate_prefix($prefix);
    $isSqlite = ($driver === 'sqlite');

    $pk = $isSqlite
        ? 'INTEGER PRIMARY KEY AUTOINCREMENT'
        : 'INT AUTO_INCREMENT PRIMARY KEY';
    $suffix = $isSqlite
        ? ''
        : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tinyint = $isSqlite ? 'INTEGER' : 'TINYINT(1)';
    $mediumtext = $isSqlite ? 'TEXT' : 'MEDIUMTEXT';
    $longtext = $isSqlite ? 'TEXT' : 'LONGTEXT';
    $datetime = $isSqlite ? 'TEXT' : 'DATETIME';
    $timestamp = $isSqlite ? 'TEXT' : 'TIMESTAMP';

    $tables = [
        "CREATE TABLE IF NOT EXISTS `{$p}ayarlar` (
            ayar_anahtari VARCHAR(50) PRIMARY KEY,
            ayar_degeri VARCHAR(255)
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}files` (
            id {$pk},
            file_id VARCHAR(20) NOT NULL UNIQUE,
            original_name VARCHAR(255) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            file_type VARCHAR(100) NOT NULL,
            upload_time {$timestamp} DEFAULT CURRENT_TIMESTAMP,
            expire_time {$datetime} NOT NULL,
            download_count INT DEFAULT 0,
            is_protected {$tinyint} DEFAULT 0,
            password VARCHAR(255) DEFAULT NULL,
            user_id INT DEFAULT NULL,
            view_limit INT DEFAULT 0
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}texts` (
            id {$pk},
            text_id VARCHAR(20) NOT NULL UNIQUE,
            content {$mediumtext} NOT NULL,
            upload_time {$timestamp} DEFAULT CURRENT_TIMESTAMP,
            expire_time {$datetime} NOT NULL,
            view_count INT DEFAULT 0,
            is_protected {$tinyint} DEFAULT 0,
            password VARCHAR(255) DEFAULT NULL,
            user_id INT DEFAULT NULL,
            view_limit INT DEFAULT 0
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}admin_hesaplari` (
            id {$pk},
            username VARCHAR(50) NOT NULL UNIQUE,
            email VARCHAR(150) DEFAULT NULL,
            password_aes VARCHAR(255) NOT NULL,
            role VARCHAR(50) DEFAULT 'admin',
            allowed_pages TEXT DEFAULT NULL,
            allowed_tables TEXT DEFAULT NULL,
            can_edit {$tinyint} DEFAULT 0,
            can_delete {$tinyint} DEFAULT 0
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}users` (
            id {$pk},
            username VARCHAR(50) UNIQUE,
            email VARCHAR(100) UNIQUE,
            password VARCHAR(255),
            role VARCHAR(20) DEFAULT 'user',
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}banned_users` (
            id {$pk},
            type VARCHAR(50) NOT NULL,
            fingerprint_hash VARCHAR(255) NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (type, fingerprint_hash)
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}banned_ips` (
            id {$pk},
            ip_address VARCHAR(50) NOT NULL UNIQUE,
            reason VARCHAR(255),
            banned_until {$datetime},
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}security_logs` (
            id {$pk},
            ip_address VARCHAR(50) NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            target_script VARCHAR(255) DEFAULT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}action_logs` (
            id {$pk},
            ip_address VARCHAR(50),
            action_type VARCHAR(50),
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}admin_giris_loglari` (
            id {$pk},
            username VARCHAR(50) NOT NULL,
            role VARCHAR(50) DEFAULT NULL,
            ip_adresi VARCHAR(45) NOT NULL,
            user_agent TEXT DEFAULT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}yanlis_girisler` (
            id {$pk},
            girilen_username VARCHAR(255) DEFAULT NULL,
            girilen_password VARCHAR(255) DEFAULT NULL,
            ip_adresi VARCHAR(45) NOT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}attack_logs` (
            id {$pk},
            ip_address VARCHAR(45) NOT NULL,
            full_url TEXT NOT NULL,
            request_method VARCHAR(10) NOT NULL,
            user_agent TEXT DEFAULT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}rate_limits` (
            id {$pk},
            ip_address VARCHAR(45) NOT NULL,
            action_type VARCHAR(50) NOT NULL,
            request_count INT DEFAULT 1,
            started_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}gelen_mesajlar` (
            id {$pk},
            kullanici_id INT NOT NULL,
            kullanici_adi VARCHAR(50) NOT NULL,
            konu VARCHAR(255) DEFAULT NULL,
            mesaj TEXT DEFAULT NULL,
            admin_yaniti TEXT DEFAULT NULL,
            cozuldu {$tinyint} DEFAULT 0,
            kullanici_okudu {$tinyint} DEFAULT 0,
            guncelleme_tarihi {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}sistem_analiz` (
            id {$pk},
            ip VARCHAR(45) NOT NULL,
            ulke VARCHAR(10) DEFAULT NULL,
            ua TEXT DEFAULT NULL,
            is_vpn {$tinyint} DEFAULT 0,
            js_fp VARCHAR(255) DEFAULT NULL,
            platform VARCHAR(100) DEFAULT NULL,
            ham_veri {$longtext} DEFAULT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}chat_users` (
            id {$pk},
            username VARCHAR(50) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            banned_until {$timestamp} NULL DEFAULT NULL,
            last_seen {$timestamp} NULL DEFAULT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}chat_ip_logs` (
            id {$pk},
            ip_address VARCHAR(45) NOT NULL,
            action_type VARCHAR(50) NOT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}chat_public_messages` (
            id {$pk},
            sender_id INT NOT NULL,
            message TEXT NOT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}chat_private_messages` (
            id {$pk},
            sender_id INT NOT NULL,
            receiver_id INT NOT NULL,
            message TEXT NOT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}chat_online` (
            id {$pk},
            u VARCHAR(50) NOT NULL UNIQUE,
            a INT NOT NULL
        ){$suffix}",

        "CREATE TABLE IF NOT EXISTS `{$p}non_tr_logs` (
            id {$pk},
            ip_text VARCHAR(45) DEFAULT NULL,
            detected_country VARCHAR(100) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            note TEXT DEFAULT NULL,
            js_fingerprint VARCHAR(255) DEFAULT NULL,
            js_raw {$longtext} DEFAULT NULL,
            headers TEXT DEFAULT NULL,
            created_at {$timestamp} DEFAULT CURRENT_TIMESTAMP
        ){$suffix}",
    ];

    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }

    // Seed default settings idempotently
    $defaults = [
        ['gelismis_guvenlik', '1'],
        ['bakim_modu_aktif', '0'],
        ['only_tr', '0'],
        ['site_name', 'NiceShare'],
        ['site_lang', 'tr'],
        ['max_upload_mb', '10'],
    ];
    $insertSql = $isSqlite
        ? "INSERT OR IGNORE INTO `{$p}ayarlar` (ayar_anahtari, ayar_degeri) VALUES (?, ?)"
        : "INSERT IGNORE INTO `{$p}ayarlar` (ayar_anahtari, ayar_degeri) VALUES (?, ?)";
    $stmt = $pdo->prepare($insertSql);
    foreach ($defaults as [$k, $v]) {
        $stmt->execute([$k, $v]);
    }
}

/**
 * Lightweight mysqli-compatible result wrapper for PDO queries (enables SQLite
 * across legacy mysqli-based endpoints without breaking existing code).
 */
class NiceShareResult
{
    private array $rows;
    private int $cursor = 0;
    public int $num_rows = 0;

    public function __construct(array $rows)
    {
        $this->rows = $rows;
        $this->num_rows = count($rows);
    }

    public function fetch_assoc(): ?array
    {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_row(): ?array
    {
        $row = $this->fetch_assoc();
        return $row === null ? null : array_values($row);
    }

    public function fetch_all(int $mode = MYSQLI_ASSOC): array
    {
        return $this->rows;
    }

    public function free(): void
    {
        $this->rows = [];
        $this->num_rows = 0;
    }
}

/**
 * Lightweight mysqli_stmt-compatible wrapper over PDOStatement.
 */
class NiceShareStmt
{
    private PDOStatement $stmt;
    private array $params = [];
    private array $rows = [];
    private array $boundTargets = [];
    private int $cursor = 0;
    public int $num_rows = 0;
    public string $error = '';

    public function __construct(PDOStatement $stmt)
    {
        $this->stmt = $stmt;
    }

    public function bind_param(string $types, mixed &...$vars): bool
    {
        $this->params = [];
        foreach ($vars as $v) {
            $this->params[] = $v;
        }
        return true;
    }

    public function execute(): bool
    {
        try {
            $ok = $this->stmt->execute($this->params);
            if ($this->stmt->columnCount() > 0) {
                $this->rows = $this->stmt->fetchAll(PDO::FETCH_ASSOC);
                $this->num_rows = count($this->rows);
                $this->cursor = 0;
            }
            return $ok;
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            return false;
        }
    }

    public function store_result(): bool
    {
        return true;
    }

    public function bind_result(mixed &...$vars): bool
    {
        $this->boundTargets = [];
        foreach ($vars as &$v) {
            $this->boundTargets[] = &$v;
        }
        return true;
    }

    public function fetch(): ?bool
    {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        $row = array_values($this->rows[$this->cursor++]);
        foreach ($this->boundTargets as $idx => &$target) {
            $target = $row[$idx] ?? null;
        }
        return true;
    }

    public function get_result(): NiceShareResult
    {
        return new NiceShareResult($this->rows);
    }

    public function close(): bool
    {
        $this->stmt->closeCursor();
        return true;
    }
}

/**
 * Lightweight mysqli-compatible connection wrapper over PDO (used for SQLite).
 */
class NiceShareDB
{
    public PDO $pdo;
    public string $driver;
    public ?string $connect_error = null;
    public string $error = '';
    public int $insert_id = 0;

    public function __construct(PDO $pdo, string $driver)
    {
        $this->pdo = $pdo;
        $this->driver = $driver;
    }

    private function adaptSql(string $sql): string
    {
        if ($this->driver !== 'sqlite') {
            return $sql;
        }
        // Adapt common MySQLisms to SQLite transparently
        if (preg_match("/^\s*SHOW\s+TABLES\s+LIKE\s+'([^']+)'\s*$/i", $sql, $m)) {
            return "SELECT name FROM sqlite_master WHERE type='table' AND name = '" . str_replace("'", "''", $m[1]) . "'";
        }
        if (preg_match('/^\s*SHOW\s+TABLES\s*$/i', $sql)) {
            return "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name";
        }
        if (preg_match('/^\s*SHOW\s+COLUMNS\s+FROM\s+`?([a-zA-Z0-9_]+)`?\s*$/i', $sql, $m)) {
            return "SELECT name AS Field, type AS Type, CASE WHEN \"notnull\"=0 THEN 'YES' ELSE 'NO' END AS \"Null\", CASE WHEN pk=1 THEN 'PRI' ELSE '' END AS \"Key\", dflt_value AS \"Default\", '' AS Extra FROM pragma_table_info('{$m[1]}')";
        }
        $sql = preg_replace('/\bINSERT\s+IGNORE\s+INTO\b/i', 'INSERT OR IGNORE INTO', $sql);
        $sql = preg_replace('/NOW\(\)\s*-\s*INTERVAL\s+(\d+)\s+MINUTE/i', "datetime('now', '-$1 minutes')", $sql);
        $sql = preg_replace('/\bNOW\(\)/i', "datetime('now')", $sql);
        return $sql;
    }

    public function set_charset(string $charset): bool
    {
        return true;
    }

    public function real_escape_string(string $str): string
    {
        $quoted = $this->pdo->quote($str);
        return ($quoted !== false && strlen($quoted) >= 2) ? substr($quoted, 1, -1) : addslashes($str);
    }

    public function prepare(string $sql): NiceShareStmt|false
    {
        try {
            return new NiceShareStmt($this->pdo->prepare($this->adaptSql($sql)));
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            return false;
        }
    }

    public function query(string $sql): NiceShareResult|bool
    {
        try {
            $stmt = $this->pdo->query($this->adaptSql($sql));
            if ($stmt === false) {
                return false;
            }
            if ($stmt->columnCount() > 0) {
                return new NiceShareResult($stmt->fetchAll(PDO::FETCH_ASSOC));
            }
            $this->insert_id = (int)$this->pdo->lastInsertId();
            return true;
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            return false;
        }
    }

    public function close(): bool
    {
        return true;
    }
}
