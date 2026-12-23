<?php
header('Content-Type: text/html; charset=utf-8');

if (file_exists(__DIR__ . "/config.php")) {
    require_once __DIR__ . "/config.php";
}
require_once __DIR__ . "/db.php";

function connectToDatabase() {
    $driver = defined('DB_DRIVER') ? strtolower((string)DB_DRIVER) : 'mysql';

    if ($driver === 'sqlite') {
        $pdo = db_pdo();
        return new NiceShareDB($pdo, 'sqlite');
    }

    $host = defined('DB_HOST') ? DB_HOST : 'localhost';
    $port = defined('DB_PORT') ? (int)DB_PORT : 3306;
    $user = defined('DB_USER') ? DB_USER : '';
    $pass = defined('DB_PASS') ? DB_PASS : '';
    $name = defined('DB_NAME') ? DB_NAME : 'niceshare';

    $connection = new mysqli($host, $user, $pass, $name, $port);
    
    if ($connection->connect_error) {
        die("Veritabanı bağlantısı kurulamadı.");
    }
    
    if (!$connection->set_charset("utf8mb4")) {
        exit();
    }
    
    return $connection;
}

function createTables() {
    $conn = connectToDatabase();
    
    $queries = [
        "CREATE TABLE IF NOT EXISTS ayarlar (
            ayar_anahtari VARCHAR(50) PRIMARY KEY,
            ayar_degeri VARCHAR(255)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            file_id VARCHAR(20) NOT NULL UNIQUE,
            original_name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            file_path VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            file_type VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            upload_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            expire_time DATETIME NOT NULL,
            download_count INT DEFAULT 0,
            is_protected TINYINT(1) DEFAULT 0,
            password VARCHAR(255) DEFAULT NULL,
            user_id INT DEFAULT NULL,
            view_limit INT DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS texts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            text_id VARCHAR(20) NOT NULL UNIQUE,
            content MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            upload_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            expire_time DATETIME NOT NULL,
            view_count INT DEFAULT 0,
            is_protected TINYINT(1) DEFAULT 0,
            password VARCHAR(255) DEFAULT NULL,
            user_id INT DEFAULT NULL,
            view_limit INT DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS admin_hesaplari (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password_aes VARCHAR(255) NOT NULL,
            role VARCHAR(50) DEFAULT 'admin',
            allowed_pages TEXT DEFAULT NULL,
            allowed_tables TEXT DEFAULT NULL,
            can_edit TINYINT(1) DEFAULT 0,
            can_delete TINYINT(1) DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS banned_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            type VARCHAR(50) NOT NULL,
            fingerprint_hash VARCHAR(255) NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_type_hash (type, fingerprint_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS banned_ips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(50) NOT NULL UNIQUE,
            reason VARCHAR(255),
            banned_until DATETIME,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS sistem_analiz (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            ulke VARCHAR(10) DEFAULT NULL,
            ua TEXT DEFAULT NULL,
            is_vpn TINYINT(1) DEFAULT 0,
            js_fp VARCHAR(255) DEFAULT NULL,
            platform VARCHAR(100) DEFAULT NULL,
            ham_veri LONGTEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS security_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(50) NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    target_script VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS action_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(50),
            action_type VARCHAR(50),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS admin_giris_loglari (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL,
            role VARCHAR(50) DEFAULT NULL,
            ip_adresi VARCHAR(45) NOT NULL,
            user_agent TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS yanlis_girisler (
            id INT AUTO_INCREMENT PRIMARY KEY,
            girilen_username VARCHAR(255) DEFAULT NULL,
            girilen_password VARCHAR(255) DEFAULT NULL,
            ip_adresi VARCHAR(45) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS attack_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            full_url TEXT NOT NULL,
            request_method VARCHAR(10) NOT NULL,
            user_agent TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS rate_limits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            action_type VARCHAR(50) NOT NULL,
            request_count INT DEFAULT 1,
            started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ip_action (ip_address, action_type),
            INDEX idx_started_at (started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) UNIQUE,
            email VARCHAR(100) UNIQUE,
            password VARCHAR(255),
            role VARCHAR(20) DEFAULT 'user',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",    

        "CREATE TABLE IF NOT EXISTS gelen_mesajlar (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kullanici_id INT NOT NULL,
    kullanici_adi VARCHAR(50) NOT NULL,
    konu VARCHAR(255) DEFAULT NULL,
    mesaj TEXT DEFAULT NULL,
    admin_yaniti TEXT DEFAULT NULL,
    cozuldu TINYINT(1) DEFAULT 0,
    kullanici_okudu TINYINT(1) DEFAULT 0,
    guncelleme_tarihi TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kullanici_id (kullanici_id),
    INDEX idx_cozuldu (cozuldu),
    INDEX idx_guncelleme_tarihi (guncelleme_tarihi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS chat_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    banned_until TIMESTAMP NULL DEFAULT NULL,
    last_seen TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
,
"CREATE TABLE IF NOT EXISTS chat_ip_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    action_type VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_action_time (ip_address, action_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS chat_public_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sender_id (sender_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS chat_private_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_private_chat (sender_id, receiver_id),
    INDEX idx_receiver_sender (receiver_id, sender_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS `non_tr_logs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `ip_text` VARCHAR(45) DEFAULT NULL,
  `detected_country` VARCHAR(100) DEFAULT NULL,
  `user_agent` TEXT DEFAULT NULL,
  `note` TEXT DEFAULT NULL,
  `js_fingerprint` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

"CREATE TABLE IF NOT EXISTS `non_tr_logs_iki` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `ip_text` VARCHAR(45) NOT NULL,
  `ip` VARBINARY(16) DEFAULT NULL,
  `detected_country` VARCHAR(5) DEFAULT 'XX',
  `user_agent` TEXT DEFAULT NULL,
  `headers` JSON DEFAULT NULL,
  `server_env` JSON DEFAULT NULL,
  `note` TEXT DEFAULT NULL,
  `js_fingerprint` VARCHAR(255) DEFAULT NULL,
  `js_raw` LONGTEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
,
"CREATE TABLE IF NOT EXISTS `chat_online` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `u` VARCHAR(50) NOT NULL UNIQUE,
  `a` INT UNSIGNED NOT NULL,
  INDEX `idx_a` (`a`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "INSERT IGNORE INTO ayarlar (ayar_anahtari, ayar_degeri) VALUES ('gelismis_guvenlik', '1')",
        "INSERT IGNORE INTO ayarlar (ayar_anahtari, ayar_degeri) VALUES ('bakim_modu_aktif', '0')"
    ];

    foreach ($queries as $query) {
        $conn->query($query);
    }

    $conn->close();
}

function cleanExpiredItems() {
    $conn = connectToDatabase();
    $currentTime = date('Y-m-d H:i:s');
    
    $expiredFilesQuery = "SELECT file_path FROM files WHERE expire_time < ?";
    $stmt = $conn->prepare($expiredFilesQuery);
    $stmt->bind_param("s", $currentTime);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($file = $result->fetch_assoc()) {
        if (file_exists($file['file_path'])) {
            unlink($file['file_path']);
        }
    }
    $stmt->close();
    
    $deleteExpiredFiles = "DELETE FROM files WHERE expire_time < ?";
    $stmt = $conn->prepare($deleteExpiredFiles);
    $stmt->bind_param("s", $currentTime);
    $stmt->execute();
    $stmt->close();
    
    $deleteExpiredTexts = "DELETE FROM texts WHERE expire_time < ?";
    $stmt = $conn->prepare($deleteExpiredTexts);
    $stmt->bind_param("s", $currentTime);
    $stmt->execute();
    $stmt->close();
    
    $conn->close();
}

createTables();
?>