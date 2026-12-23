<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/app/db.php';

// ------------------------------------------------------------------
// 1. HARD INSTALLATION LOCK (Server-side enforcement)
// ------------------------------------------------------------------
if (isAppInstalled()) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="tr" class="dark">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Kurulum Kilitli — NiceShare</title>
        <link rel="stylesheet" href="/assets/niceshare.css?v=3" />
        <link rel="icon" type="image/png" href="/fotolar/logo.webp" />
    </head>
    <body>
        <header class="dispatch-nav">
            <div class="container row">
                <a href="/" class="brandmark">
                    <img src="/fotolar/logo.webp" alt="NiceShare" />
                    <span class="word">NiceShare</span>
                </a>
                <nav class="nav-links">
                    <a href="/index.php">Ana Sayfa</a>
                    <a href="/admin.php" class="accent">Yönetim Paneli</a>
                </nav>
            </div>
        </header>
        <main class="container" style="padding:56px 20px; max-width:560px;">
            <div class="ticket" style="padding:32px;">
                <span class="eyebrow">Kurulum Kilitli</span>
                <h1 style="font-size:28px; margin-top:12px;">NiceShare zaten kurulu.</h1>
                <p style="color:var(--text-dim); margin:14px 0 22px; line-height:1.6;">
                    Güvenlik nedeniyle kurulum sihirbazı kilitlenmiştir. Yeniden kurulum veya mevcut yapılandırmanın üzerine yazılması engellenir.
                </p>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a href="/index.php" class="btn btn-brass">Ana Sayfaya Git</a>
                    <a href="/admin.php" class="btn btn-ghost">Admin Girişi</a>
                </div>
            </div>
        </main>
    </body>
    </html>
    <?php
    exit();
}

// ------------------------------------------------------------------
// 2. CSRF & SESSION WIZARD STATE
// ------------------------------------------------------------------
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}
if (!isset($_SESSION['install_state']) || !is_array($_SESSION['install_state'])) {
    $_SESSION['install_state'] = [
        'step' => 1,
        'db' => [
            'driver' => extension_loaded('pdo_mysql') ? 'mysql' : (extension_loaded('pdo_sqlite') ? 'sqlite' : 'mysql'),
            'host' => 'localhost',
            'port' => 3306,
            'name' => '',
            'user' => '',
            'pass' => '',
            'prefix' => '',
            'sqlite_file' => 'niceshare_' . bin2hex(random_bytes(4)) . '.sqlite',
            'tested' => false,
        ],
        'admin' => [
            'username' => '',
            'email' => '',
            'site_name' => 'NiceShare',
            'site_lang' => 'tr',
            'max_upload_mb' => 10,
        ],
    ];
}

function verify_install_csrf(): bool
{
    $posted = (string)($_POST['csrf_token'] ?? '');
    return $posted !== '' && hash_equals($_SESSION['install_csrf'], $posted);
}

function write_file_atomic(string $targetPath, string $content, int $mode = 0600): void
{
    $dir = dirname($targetPath);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        throw new RuntimeException('Hedef dizin oluşturulamadı.');
    }
    $tmpPath = $targetPath . '.tmp.' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmpPath, $content, LOCK_EX) === false) {
        throw new RuntimeException('Geçici yapılandırma dosyası yazılamadı.');
    }
    @chmod($tmpPath, $mode);
    if (!@rename($tmpPath, $targetPath)) {
        @unlink($tmpPath);
        throw new RuntimeException('Yapılandırma dosyası atomik olarak kaydedilemedi.');
    }
    @chmod($targetPath, $mode);
}

// ------------------------------------------------------------------
// 3. ENVIRONMENT & PERMISSION CHECKS (Step 1)
// ------------------------------------------------------------------
$hasPdoMysql = extension_loaded('pdo_mysql');
$hasMysqli = extension_loaded('mysqli');
$hasPdoSqlite = extension_loaded('pdo_sqlite');
$hasAnyDbDriver = $hasPdoMysql || $hasPdoSqlite;

$uploadsDir = NICESHARE_ROOT . '/uploads';
$envChecks = [
    [
        'label' => 'PHP Sürümü (>= 8.0)',
        'value' => PHP_VERSION,
        'ok' => version_compare(PHP_VERSION, '8.0.0', '>='),
        'required' => true,
    ],
    [
        'label' => 'PDO MySQL Sürücüsü (pdo_mysql)',
        'value' => $hasPdoMysql ? 'Aktif' : 'Eksik',
        'ok' => $hasPdoMysql,
        'required' => false,
    ],
    [
        'label' => 'MySQLi Eklentisi (mysqli)',
        'value' => $hasMysqli ? 'Aktif' : 'Eksik',
        'ok' => $hasMysqli,
        'required' => false,
    ],
    [
        'label' => 'PDO SQLite Sürücüsü (pdo_sqlite)',
        'value' => $hasPdoSqlite ? 'Aktif' : 'Eksik',
        'ok' => $hasPdoSqlite,
        'required' => false,
    ],
    [
        'label' => 'OpenSSL Eklentisi',
        'value' => extension_loaded('openssl') ? 'Aktif' : 'Eksik',
        'ok' => extension_loaded('openssl'),
        'required' => true,
    ],
    [
        'label' => 'ZipArchive Eklentisi (çoklu yükleme)',
        'value' => class_exists('ZipArchive') ? 'Aktif' : 'Eksik',
        'ok' => class_exists('ZipArchive'),
        'required' => false,
    ],
    [
        'label' => 'Proje Kök Dizini Yazılabilir (config.local.php & kilit)',
        'value' => is_writable(NICESHARE_ROOT) ? 'Yazılabilir' : 'Yazılamıyor',
        'ok' => is_writable(NICESHARE_ROOT),
        'required' => true,
    ],
    [
        'label' => 'Yükleme Dizini (uploads/)',
        'value' => (is_dir($uploadsDir) && is_writable($uploadsDir)) ? 'Yazılabilir' : (is_writable(NICESHARE_ROOT) ? 'Oluşturulabilir' : 'Yazılamıyor'),
        'ok' => (is_dir($uploadsDir) && is_writable($uploadsDir)) || is_writable(NICESHARE_ROOT),
        'required' => true,
    ],
    [
        'label' => 'Yükleme Sınırları (upload_max / post_max)',
        'value' => ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size'),
        'ok' => true,
        'required' => false,
    ],
];

$envCanProceed = $hasAnyDbDriver;
foreach ($envChecks as $chk) {
    if ($chk['required'] && !$chk['ok']) {
        $envCanProceed = false;
    }
}

// ------------------------------------------------------------------
// 4. HANDLE WIZARD FORM SUBMISSIONS
// ------------------------------------------------------------------
$step = max(1, min(4, (int)($_GET['step'] ?? $_SESSION['install_state']['step'] ?? 1)));
$errorMsg = '';
$successMsg = '';
$installCompleted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_install_csrf()) {
        $errorMsg = 'Güvenlik doğrulaması (CSRF) başarısız. Lütfen sayfayı yenileyip tekrar deneyin.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'step1_next') {
            if (!$envCanProceed) {
                $errorMsg = 'Devam etmek için zorunlu ortam gereksinimlerinin ve en az bir veritabanı sürücüsünün (MySQL veya SQLite) aktif olması gerekir.';
                $step = 1;
            } else {
                $_SESSION['install_state']['step'] = 2;
                $step = 2;
            }
        } elseif ($action === 'test_db' || $action === 'step2_next') {
            $driver = strtolower(trim((string)($_POST['db_driver'] ?? 'mysql')));
            $dbState = &$_SESSION['install_state']['db'];
            $dbState['driver'] = $driver;
            $dbState['tested'] = false;

            if ($driver === 'mysql') {
                $dbState['host'] = trim((string)($_POST['db_host'] ?? 'localhost'));
                $dbState['port'] = (int)($_POST['db_port'] ?? 3306);
                $dbState['name'] = trim((string)($_POST['db_name'] ?? ''));
                $dbState['user'] = trim((string)($_POST['db_user'] ?? ''));
                $dbState['pass'] = (string)($_POST['db_pass'] ?? '');
                $dbState['prefix'] = trim((string)($_POST['db_prefix'] ?? ''));
            } elseif ($driver === 'sqlite') {
                $dbState['sqlite_file'] = trim((string)($_POST['sqlite_file'] ?? ''));
                $dbState['prefix'] = trim((string)($_POST['db_prefix'] ?? ''));
            }

            try {
                db_validate_prefix($dbState['prefix']);
                if ($driver === 'mysql') {
                    if (!$hasPdoMysql) {
                        throw new RuntimeException('MySQL sürücüsü (pdo_mysql) bu sunucuda aktif değil.');
                    }
                    $pdo = db_create_pdo([
                        'driver' => 'mysql',
                        'host' => $dbState['host'],
                        'port' => $dbState['port'],
                        'name' => $dbState['name'],
                        'user' => $dbState['user'],
                        'pass' => $dbState['pass'],
                    ]);
                    $pdo->query('SELECT 1');
                } elseif ($driver === 'sqlite') {
                    if (!$hasPdoSqlite) {
                        throw new RuntimeException('SQLite sürücüsü (pdo_sqlite) bu sunucuda aktif değil.');
                    }
                    $resolvedPath = db_resolve_sqlite_path($dbState['sqlite_file']);
                    $pdo = db_create_pdo(['driver' => 'sqlite', 'sqlite_path' => $resolvedPath]);
                    $pdo->query('SELECT 1');
                } else {
                    throw new InvalidArgumentException('Geçerli bir veritabanı türü seçin.');
                }

                $dbState['tested'] = true;
                if ($action === 'test_db') {
                    $successMsg = 'Veritabanı bağlantısı başarıyla doğrulandı.';
                    $step = 2;
                } else {
                    $_SESSION['install_state']['step'] = 3;
                    $step = 3;
                }
            } catch (InvalidArgumentException|RuntimeException $e) {
                $errorMsg = $e->getMessage();
                $step = 2;
            } catch (PDOException $e) {
                // Sanitized error without leaking credentials or DSN
                $errorMsg = 'Veritabanına bağlanılamadı. Lütfen sunucu adresi, veritabanı adı, kullanıcı adı ve parolayı kontrol edin.';
                $step = 2;
            }
        } elseif ($action === 'step3_complete') {
            $adminUser = trim((string)($_POST['admin_username'] ?? ''));
            $adminEmail = trim((string)($_POST['admin_email'] ?? ''));
            $adminPass = (string)($_POST['admin_password'] ?? '');
            $adminPass2 = (string)($_POST['admin_password_confirm'] ?? '');
            $siteName = trim((string)($_POST['site_name'] ?? 'NiceShare'));
            if ($siteName === '' || mb_strlen($siteName) > 60) {
                $siteName = 'NiceShare';
            }
            $siteLang = strtolower(trim((string)($_POST['site_lang'] ?? 'tr')));
            if (!in_array($siteLang, ['tr', 'en'], true)) {
                $siteLang = 'tr';
            }
            $maxUploadMb = max(1, min(135, (int)($_POST['max_upload_mb'] ?? 10)));

            $_SESSION['install_state']['admin']['username'] = $adminUser;
            $_SESSION['install_state']['admin']['email'] = $adminEmail;
            $_SESSION['install_state']['admin']['site_name'] = $siteName;
            $_SESSION['install_state']['admin']['site_lang'] = $siteLang;
            $_SESSION['install_state']['admin']['max_upload_mb'] = $maxUploadMb;

            if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $adminUser)) {
                $errorMsg = 'Yönetici kullanıcı adı 3–50 karakter uzunluğunda olmalı ve yalnızca harf, rakam veya alt çizgi (_) içermelidir.';
                $step = 3;
            } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                $errorMsg = 'Geçerli bir e-posta adresi girin.';
                $step = 3;
            } elseif (strlen($adminPass) < 10) {
                $errorMsg = 'Yönetici parolası en az 10 karakter olmalıdır.';
                $step = 3;
            } elseif ($adminPass !== $adminPass2) {
                $errorMsg = 'Girilen parolalar birbiriyle eşleşmiyor.';
                $step = 3;
            } elseif (empty($_SESSION['install_state']['db']['tested'])) {
                $errorMsg = 'Önce Adım 2 üzerinden veritabanı bağlantısını doğrulayın.';
                $step = 2;
            } else {
                $dbCfg = $_SESSION['install_state']['db'];
                $driver = $dbCfg['driver'];
                $prefix = db_validate_prefix($dbCfg['prefix'] ?? '');

                try {
                    // 1) Connect & create schema idempotently
                    $sqlitePath = '';
                    if ($driver === 'sqlite') {
                        $sqlitePath = db_resolve_sqlite_path($dbCfg['sqlite_file']);
                        $pdo = db_create_pdo(['driver' => 'sqlite', 'sqlite_path' => $sqlitePath]);
                        // Protect data/ directory from direct HTTP access
                        $htaccessData = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
                        write_file_atomic(NICESHARE_DATA_DIR . '/.htaccess', $htaccessData, 0644);
                    } else {
                        $pdo = db_create_pdo([
                            'driver' => 'mysql',
                            'host' => $dbCfg['host'],
                            'port' => (int)$dbCfg['port'],
                            'name' => $dbCfg['name'],
                            'user' => $dbCfg['user'],
                            'pass' => $dbCfg['pass'],
                        ]);
                    }

                    db_create_schema($pdo, $driver, $prefix);

                    // Save site customization settings
                    $updSet = $pdo->prepare("UPDATE `{$prefix}ayarlar` SET ayar_degeri = ? WHERE ayar_anahtari = ?");
                    $updSet->execute([$siteName, 'site_name']);
                    $updSet->execute([$siteLang, 'site_lang']);
                    $updSet->execute([(string)$maxUploadMb, 'max_upload_mb']);

                    // 2) Hash admin password with Argon2id (or bcrypt fallback)
                    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                    $passwordHash = password_hash($adminPass, $hashAlgo);
                    if ($passwordHash === false) {
                        throw new RuntimeException('Parola özeti oluşturulamadı.');
                    }

                    // 3) Insert initial admin safely (never overwrite existing admin)
                    $pdo->beginTransaction();
                    try {
                        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `{$prefix}admin_hesaplari` WHERE username = ?");
                        $checkStmt->execute([$adminUser]);
                        if ((int)$checkStmt->fetchColumn() > 0) {
                            throw new RuntimeException('Bu kullanıcı adıyla zaten bir yönetici hesabı mevcut.');
                        }
                        $ins = $pdo->prepare(
                            "INSERT INTO `{$prefix}admin_hesaplari` (username, email, password_aes, role, allowed_pages, allowed_tables, can_edit, can_delete) VALUES (?, ?, ?, 'admin', ?, ?, 1, 1)"
                        );
                        $ins->execute([
                            $adminUser,
                            $adminEmail,
                            $passwordHash,
                            json_encode(['ALL']),
                            json_encode(['ALL']),
                        ]);
                        $pdo->commit();
                    } catch (Throwable $txErr) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        throw $txErr;
                    }

                    // 4) Generate strong SECRET_KEY & write config.local.php atomically
                    $secretKey = bin2hex(random_bytes(32));
                    $configLines = [
                        '<?php',
                        '// Auto-generated by NiceShare Setup Wizard on ' . gmdate('c'),
                        "define('DB_DRIVER', " . var_export($driver, true) . ');',
                        "define('DB_HOST', " . var_export((string)($dbCfg['host'] ?? 'localhost'), true) . ');',
                        "define('DB_PORT', " . (int)($dbCfg['port'] ?? 3306) . ');',
                        "define('DB_USER', " . var_export((string)($dbCfg['user'] ?? ''), true) . ');',
                        "define('DB_PASS', " . var_export((string)($dbCfg['pass'] ?? ''), true) . ');',
                        "define('DB_NAME', " . var_export((string)($dbCfg['name'] ?? ''), true) . ');',
                        "define('DB_PREFIX', " . var_export($prefix, true) . ');',
                        "define('DB_SQLITE_PATH', " . var_export($sqlitePath, true) . ');',
                        "define('SECRET_KEY', " . var_export($secretKey, true) . ');',
                        "define('APP_INSTALLED', true);",
                        '',
                    ];
                    write_file_atomic(NICESHARE_LOCAL_CONFIG, implode("\n", $configLines), 0600);

                    // 5) Write lock file ONLY after DB + config succeed
                    $lockPayload = json_encode([
                        'installed_at' => gmdate('c'),
                        'driver' => $driver,
                    ], JSON_PRETTY_PRINT) . "\n";
                    write_file_atomic(NICESHARE_LOCK_FILE, $lockPayload, 0600);

                    unset($_SESSION['install_state']);
                    $installCompleted = true;
                    $step = 4;
                } catch (RuntimeException|InvalidArgumentException $e) {
                    $errorMsg = $e->getMessage();
                    $step = 3;
                } catch (Throwable $e) {
                    $errorMsg = 'Kurulum tamamlanırken beklenmeyen bir veritabanı veya dosya yazma hatası oluştu. Kurulum kilitlenmedi; ayarları kontrol edip tekrar deneyebilirsiniz.';
                    $step = 3;
                }
            }
        }
    }
}

$dbState = $_SESSION['install_state']['db'] ?? [];
$adminState = $_SESSION['install_state']['admin'] ?? [];
?>
<!DOCTYPE html>
<html lang="tr" class="dark">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Kurulum Sihirbazı — NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css?v=3" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="icon" type="image/png" href="/fotolar/logo.webp" />
    <style>
        .setup-shell { max-width: 780px; margin: 36px auto 64px; padding: 0 20px; width: 100%; }
        .setup-card { padding: 28px; }
        .setup-head { margin-bottom: 22px; }
        .setup-head h1 { font-size: clamp(26px, 4vw, 34px); margin-top: 10px; }
        .setup-head p { color: var(--text-dim); font-size: 14px; margin: 8px 0 0; line-height: 1.55; }
        .driver-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; }
        @media (max-width: 640px) { .driver-grid { grid-template-columns: 1fr; } .setup-card { padding: 20px; } }
        .driver-card {
            display: flex; flex-direction: column; gap: 6px; padding: 16px;
            border-radius: var(--radius-sm); border: 1.5px solid var(--line-strong);
            background: var(--surface-2); cursor: pointer; transition: border-color .15s ease;
        }
        .driver-card.active { border-color: var(--brass); background: color-mix(in srgb, var(--brass) 8%, var(--surface-2)); }
        .driver-card.disabled { opacity: .55; cursor: not-allowed; }
        .driver-card input { position: absolute; opacity: 0; pointer-events: none; }
        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } }
        .form-actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--line); flex-wrap: wrap; }
        .field-hint { font-size: 12px; color: var(--text-dim); font-weight: 400; }
    </style>
</head>
<body>
    <header class="dispatch-nav">
        <div class="container row">
            <a href="/install.php" class="brandmark">
                <img src="/fotolar/logo.webp" alt="NiceShare" />
                <span class="word">NiceShare</span>
                <span class="badge badge-muted">Kurulum</span>
            </a>
            <nav class="nav-links" style="display:flex;">
                <button type="button" onclick="toggleTheme()" id="theme-toggle">
                    <i class="fas fa-moon" id="theme-icon"></i> <span id="theme-label">Tema</span>
                </button>
            </nav>
        </div>
    </header>

    <main class="setup-shell">
        <ol class="stepper" aria-label="Kurulum adımları">
            <li class="step-item <?= $step === 1 ? 'active' : ($step > 1 ? 'done' : '') ?>">
                <span class="step-num">01</span><span>Ortam</span>
            </li>
            <li class="step-item <?= $step === 2 ? 'active' : ($step > 2 ? 'done' : '') ?>">
                <span class="step-num">02</span><span>Veritabanı</span>
            </li>
            <li class="step-item <?= $step === 3 ? 'active' : ($step > 3 ? 'done' : '') ?>">
                <span class="step-num">03</span><span>Yönetici</span>
            </li>
            <li class="step-item <?= $step === 4 ? 'active done' : '' ?>">
                <span class="step-num">04</span><span>Tamamlandı</span>
            </li>
        </ol>

        <div class="ticket setup-card">
            <?php if ($errorMsg !== ''): ?>
                <div class="alert alert-err" role="alert">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>
            <?php if ($successMsg !== ''): ?>
                <div class="alert alert-ok" role="status">
                    <i class="fas fa-check-circle"></i>
                    <span><?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <?php if ($step === 1): ?>
                <div class="setup-head">
                    <span class="eyebrow">Adım 01 · Ortam ve İzinler</span>
                    <h1>NiceShare Kurulumu</h1>
                    <p>Kendi sunucunuzda dosya paylaşımı, metin/not paylaşımı ve şifreli sohbet modüllerini çalıştırmadan önce PHP sürümü, veritabanı sürücüleri ve dosya yazma izinleri kontrol edilir.</p>
                </div>

                <?php if (!$hasAnyDbDriver): ?>
                    <div class="alert alert-err">
                        <i class="fas fa-database"></i>
                        <span>Sunucuda ne <code>pdo_mysql</code> ne de <code>pdo_sqlite</code> sürücüsü aktif. Kurulum için en az biri gereklidir.</span>
                    </div>
                <?php endif; ?>

                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Bileşen</th>
                                <th>Değer</th>
                                <th>Durum</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($envChecks as $c): ?>
                                <tr>
                                    <td><?= htmlspecialchars($c['label'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="mono-num"><?= htmlspecialchars((string)$c['value'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?php if ($c['ok']): ?>
                                            <span class="badge badge-ok">Uygun</span>
                                        <?php elseif ($c['required']): ?>
                                            <span class="badge badge-err">Zorunlu</span>
                                        <?php else: ?>
                                            <span class="badge badge-warn">Opsiyonel</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <form method="POST" action="/install.php?step=1" class="form-actions">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['install_csrf'], ENT_QUOTES, 'UTF-8') ?>" />
                    <input type="hidden" name="action" value="step1_next" />
                    <span class="field-hint">Tüm zorunlu kontroller yeşil olduğunda devam edebilirsiniz.</span>
                    <button type="submit" class="btn btn-brass" <?= !$envCanProceed ? 'disabled' : '' ?>>
                        Veritabanı Seçimine Geç <i class="fas fa-arrow-right"></i>
                    </button>
                </form>

            <?php elseif ($step === 2): ?>
                <div class="setup-head">
                    <span class="eyebrow">Adım 02 · Veritabanı</span>
                    <h1>Veritabanı Yapılandırması</h1>
                    <p>MySQL (paylaşımlı hosting / InfinityFree önerilir) veya tek dosyalı SQLite seçin ve devam etmeden bağlantıyı doğrulayın.</p>
                </div>

                <form method="POST" action="/install.php?step=2" id="db-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['install_csrf'], ENT_QUOTES, 'UTF-8') ?>" />

                    <div class="driver-grid">
                        <label class="driver-card <?= ($dbState['driver'] ?? 'mysql') === 'mysql' ? 'active' : '' ?> <?= !$hasPdoMysql ? 'disabled' : '' ?>">
                            <input type="radio" name="db_driver" value="mysql" <?= ($dbState['driver'] ?? 'mysql') === 'mysql' ? 'checked' : '' ?> <?= !$hasPdoMysql ? 'disabled' : '' ?> onchange="switchDriver('mysql')" />
                            <div style="display:flex; justify-content:space-between; align-items:center;">
                                <strong>MySQL / MariaDB</strong>
                                <span class="badge <?= $hasPdoMysql ? 'badge-ok' : 'badge-err' ?>"><?= $hasPdoMysql ? 'Hazır' : 'Sürücü Yok' ?></span>
                            </div>
                            <span class="field-hint">InfinityFree ve çok kullanıcılı canlı ortamlar için önerilir (utf8mb4).</span>
                        </label>

                        <label class="driver-card <?= ($dbState['driver'] ?? '') === 'sqlite' ? 'active' : '' ?> <?= !$hasPdoSqlite ? 'disabled' : '' ?>">
                            <input type="radio" name="db_driver" value="sqlite" <?= ($dbState['driver'] ?? '') === 'sqlite' ? 'checked' : '' ?> <?= !$hasPdoSqlite ? 'disabled' : '' ?> onchange="switchDriver('sqlite')" />
                            <div style="display:flex; justify-content:space-between; align-items:center;">
                                <strong>SQLite (Tek Dosya)</strong>
                                <span class="badge <?= $hasPdoSqlite ? 'badge-ok' : 'badge-err' ?>"><?= $hasPdoSqlite ? 'Hazır' : 'Sürücü Yok' ?></span>
                            </div>
                            <span class="field-hint">Sıfır kurulum; korunan <code>data/</code> dizininde saklanır (WAL modu).</span>
                        </label>
                    </div>

                    <div id="mysql-fields" class="<?= ($dbState['driver'] ?? 'mysql') === 'mysql' ? '' : 'hidden' ?>">
                        <div class="form-grid">
                            <label class="field">
                                Veritabanı Sunucusu (Host)
                                <input class="input" type="text" name="db_host" value="<?= htmlspecialchars((string)($dbState['host'] ?? 'localhost'), ENT_QUOTES, 'UTF-8') ?>" placeholder="sqlXXX.infinityfree.com" />
                            </label>
                            <label class="field">
                                Port
                                <input class="input mono-num" type="number" name="db_port" value="<?= (int)($dbState['port'] ?? 3306) ?>" min="1" max="65535" />
                            </label>
                            <label class="field">
                                Veritabanı Adı
                                <input class="input" type="text" name="db_name" value="<?= htmlspecialchars((string)($dbState['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="if0_123456_niceshare" />
                            </label>
                            <label class="field">
                                Kullanıcı Adı
                                <input class="input" type="text" name="db_user" value="<?= htmlspecialchars((string)($dbState['user'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" autocomplete="off" />
                            </label>
                            <label class="field">
                                Parola
                                <input class="input" type="password" name="db_pass" value="<?= htmlspecialchars((string)($dbState['pass'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" autocomplete="new-password" />
                            </label>
                            <label class="field">
                                Tablo Öneki (Opsiyonel)
                                <input class="input mono-num" type="text" name="db_prefix" value="<?= htmlspecialchars((string)($dbState['prefix'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="ns_" maxlength="16" />
                            </label>
                        </div>
                    </div>

                    <div id="sqlite-fields" class="<?= ($dbState['driver'] ?? 'mysql') === 'sqlite' ? '' : 'hidden' ?>">
                        <div class="form-grid">
                            <label class="field">
                                SQLite Dosya Adı (<code>data/</code> içinde)
                                <input class="input mono-num" type="text" name="sqlite_file" value="<?= htmlspecialchars((string)($dbState['sqlite_file'] ?? 'niceshare.sqlite'), ENT_QUOTES, 'UTF-8') ?>" />
                                <span class="field-hint">Doğrudan HTTP erişimi <code>data/.htaccess</code> ile engellenir.</span>
                            </label>
                            <label class="field">
                                Tablo Öneki (Opsiyonel)
                                <input class="input mono-num" type="text" name="db_prefix" value="<?= htmlspecialchars((string)($dbState['prefix'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="ns_" maxlength="16" />
                            </label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="/install.php?step=1" class="btn btn-ghost"><i class="fas fa-arrow-left"></i> Geri</a>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button type="submit" name="action" value="test_db" class="btn btn-ghost">
                                <i class="fas fa-plug"></i> Bağlantıyı Test Et
                            </button>
                            <button type="submit" name="action" value="step2_next" class="btn btn-brass">
                                Doğrula ve Devam Et <i class="fas fa-arrow-right"></i>
                            </button>
                        </div>
                    </div>
                </form>

            <?php elseif ($step === 3): ?>
                <div class="setup-head">
                    <span class="eyebrow">Adım 03 · İlk Yönetici Hesabı</span>
                    <h1>Yönetici Hesabı Oluştur</h1>
                    <p>Bu hesap tam yetkili ilk sistem yöneticisi (<code>admin</code>) olarak oluşturulur ve parolanız güçlü kriptografik özetle saklanır.</p>
                </div>

                <form method="POST" action="/install.php?step=3" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['install_csrf'], ENT_QUOTES, 'UTF-8') ?>" />
                    <input type="hidden" name="action" value="step3_complete" />

                    <div class="form-grid">
                        <label class="field">
                            Kullanıcı Adı
                            <input class="input" type="text" name="admin_username" required minlength="3" maxlength="50" pattern="[a-zA-Z0-9_]+" value="<?= htmlspecialchars((string)($adminState['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="yonetici" />
                        </label>
                        <label class="field">
                            E-posta Adresi
                            <input class="input" type="email" name="admin_email" required value="<?= htmlspecialchars((string)($adminState['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="admin@alanadiniz.com" />
                        </label>
                        <label class="field">
                            Parola (En az 10 karakter)
                            <input class="input" type="password" name="admin_password" required minlength="10" autocomplete="new-password" />
                        </label>
                        <label class="field">
                            Parola Tekrarı
                            <input class="input" type="password" name="admin_password_confirm" required minlength="10" autocomplete="new-password" />
                        </label>
                        <label class="field">
                            Site Adı
                            <input class="input" type="text" name="site_name" maxlength="60" value="<?= htmlspecialchars((string)($adminState['site_name'] ?? 'NiceShare'), ENT_QUOTES, 'UTF-8') ?>" placeholder="NiceShare" />
                        </label>
                        <label class="field">
                            Varsayılan Dil (TR / EN)
                            <select class="input" name="site_lang">
                                <option value="tr" <?= ($adminState['site_lang'] ?? 'tr') === 'tr' ? 'selected' : '' ?>>Türkçe (TR)</option>
                                <option value="en" <?= ($adminState['site_lang'] ?? '') === 'en' ? 'selected' : '' ?>>English (EN)</option>
                            </select>
                        </label>
                        <label class="field">
                            Maksimum Dosya Boyutu (MB)
                            <input class="input mono-num" type="number" name="max_upload_mb" min="1" max="135" value="<?= (int)($adminState['max_upload_mb'] ?? 10) ?>" />
                            <span class="field-hint">InfinityFree ücretsiz planda 10 MB önerilir.</span>
                        </label>
                    </div>

                    <div class="form-actions">
                        <a href="/install.php?step=2" class="btn btn-ghost"><i class="fas fa-arrow-left"></i> Geri</a>
                        <button type="submit" class="btn btn-brass">
                            <i class="fas fa-lock"></i> Kurulumu Tamamla ve Kilitle
                        </button>
                    </div>
                </form>

            <?php else: ?>
                <div class="setup-head">
                    <span class="eyebrow">Adım 04 · Tamamlandı</span>
                    <h1>NiceShare Hazır</h1>
                    <p>Veritabanı şeması oluşturuldu, ilk yönetici hesabı kaydedildi, <code>config.local.php</code> atomik olarak yazıldı ve kurulum sihirbazı kilitlendi.</p>
                </div>

                <div class="alert alert-ok">
                    <i class="fas fa-shield-alt"></i>
                    <span><code>/install.php</code> ve <code>/setup</code> rotaları artık HTTP 403 ile kilitlidir.</span>
                </div>

                <div class="form-actions" style="border-top:none; padding-top:6px;">
                    <a href="/index.php" class="btn btn-ghost"><i class="fas fa-home"></i> Ana Sayfaya Git</a>
                    <a href="/admin.php" class="btn btn-brass"><i class="fas fa-user-shield"></i> Admin Paneline Giriş Yap</a>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© <?= date('Y') ?> NiceShare · Kurulum Sihirbazı</p>
            <div class="links">
                <span>Tek Ortak Tasarım Sistemi</span>
            </div>
        </div>
    </footer>

    <script>
        const html = document.documentElement;
        const savedTheme = localStorage.getItem('theme');
        html.classList.remove('dark', 'light');
        html.classList.add(savedTheme || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));

        function toggleTheme() {
            const next = html.classList.contains('dark') ? 'light' : 'dark';
            html.classList.remove('dark', 'light');
            html.classList.add(next);
            localStorage.setItem('theme', next);
        }

        function switchDriver(driver) {
            const mysqlBox = document.getElementById('mysql-fields');
            const sqliteBox = document.getElementById('sqlite-fields');
            if (!mysqlBox || !sqliteBox) return;
            mysqlBox.classList.toggle('hidden', driver !== 'mysql');
            sqliteBox.classList.toggle('hidden', driver !== 'sqlite');
            document.querySelectorAll('.driver-card').forEach(el => {
                const input = el.querySelector('input[type="radio"]');
                el.classList.toggle('active', input && input.value === driver);
            });
        }
    </script>
</body>
</html>
