<?php
session_start();
header("Content-Type: text/html; charset=utf-8");
require_once __DIR__ . '/config.php';
require __DIR__ . '/app/database.php';
require __DIR__ . '/app/bootstrap.php';

function aes_decrypt($base64_ciphertext)
{
    $key = hash("sha256", SECRET_KEY, true);
    $data = base64_decode($base64_ciphertext);
    if (!$data || strlen($data) < 16) {
        return false;
    }
    $iv = substr($data, 0, 16);
    $ciphertext = substr($data, 16);
    return openssl_decrypt(
        $ciphertext,
        "AES-256-CBC",
        $key,
        OPENSSL_RAW_DATA,
        $iv,
    );
}

$conn = connectToDatabase();
$conn->set_charset("utf8");
if ($conn->connect_error) {
    die("Veritabanı bağlantı hatası");
}

$error_message = "";
$max_attempts = 5;
$lockout_time = 900;
$attempt_window = 300;

function getClientIP()
{
    $ipKeys = [
        "HTTP_CF_CONNECTING_IP",
        "HTTP_CLIENT_IP",
        "HTTP_X_FORWARDED_FOR",
        "HTTP_X_FORWARDED",
        "HTTP_X_CLUSTER_CLIENT_IP",
        "HTTP_FORWARDED_FOR",
        "HTTP_FORWARDED",
        "REMOTE_ADDR",
    ];
    foreach ($ipKeys as $key) {
        if (array_key_exists($key, $_SERVER) === true) {
            foreach (explode(",", $_SERVER[$key]) as $ip) {
                $ip = trim($ip);
                if (
                    filter_var(
                        $ip,
                        FILTER_VALIDATE_IP,
                        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
                    ) !== false
                ) {
                    return $ip;
                }
            }
        }
    }
    return $_SERVER["REMOTE_ADDR"] ?? "0.0.0.0";
}

function basariliGirisKaydet($conn, $user, $role, $ip)
{
    $ua = $_SERVER["HTTP_USER_AGENT"] ?? "Bilinmiyor";
    $stmt = $conn->prepare(
        "INSERT INTO admin_giris_loglari (username, role, ip_adresi, user_agent) VALUES (?, ?, ?, ?)",
    );
    if ($stmt) {
        $stmt->bind_param("ssss", $user, $role, $ip, $ua);
        $stmt->execute();
        $stmt->close();
    }
}

$client_ip = getClientIP();
$ip_hash = hash("sha256", $client_ip . "security_salt_" . date("Y-m-d"));

if (!isset($_SESSION["security_data"])) {
    $_SESSION["security_data"] = [];
}
$current_time = time();
foreach ($_SESSION["security_data"] as $hash => $data) {
    if (
        isset($data["last_attempt"]) &&
        $current_time - $data["last_attempt"] > 86400
    ) {
        unset($_SESSION["security_data"][$hash]);
    }
}

if (!isset($_SESSION["security_data"][$ip_hash])) {
    $_SESSION["security_data"][$ip_hash] = [
        "attempts" => 0,
        "first_attempt" => $current_time,
        "last_attempt" => $current_time,
        "locked_until" => 0,
    ];
}

$security_data = &$_SESSION["security_data"][$ip_hash];
$is_locked = $security_data["locked_until"] > $current_time;

if ($current_time - $security_data["first_attempt"] > $attempt_window) {
    $security_data["attempts"] = 0;
    $security_data["first_attempt"] = $current_time;
    $security_data["locked_until"] = 0;
    $is_locked = false;
}
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $posted_csrf = (string)($_POST["csrf_token"] ?? "");
    if ($posted_csrf === "" || !hash_equals($_SESSION["admin_csrf_token"], $posted_csrf)) {
        $error_message = "Güvenlik doğrulaması (CSRF) başarısız. Lütfen tekrar deneyin.";
    } elseif ($is_locked) {
        $remaining_time = ceil(
            ($security_data["locked_until"] - $current_time) / 60,
        );
        $error_message = "IP adresiniz {$remaining_time} dakika boyunca engellenmiştir.";
    } else {
        $entered_username = isset($_POST["username"])
            ? trim($_POST["username"])
            : "";
        $entered_password = isset($_POST["password"]) ? (string)$_POST["password"] : "";
        $login_successful = false;

        $stmt = $conn->prepare(
            "SELECT password_aes, role, allowed_pages, allowed_tables, can_edit, can_delete FROM admin_hesaplari WHERE username = ?",
        );
        if ($stmt) {
            $stmt->bind_param("s", $entered_username);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $stmt->bind_result(
                    $db_pass_stored,
                    $db_role,
                    $db_pages,
                    $db_tables,
                    $db_can_edit,
                    $db_can_delete,
                );
                $stmt->fetch();

                // Verify modern password_hash (Argon2id/bcrypt) first, then legacy AES fallback
                $isValidPass = false;
                if (str_starts_with((string)$db_pass_stored, '$2y$') || str_starts_with((string)$db_pass_stored, '$argon2')) {
                    $isValidPass = password_verify($entered_password, (string)$db_pass_stored);
                } else {
                    $decrypted_password = aes_decrypt((string)$db_pass_stored);
                    $isValidPass = ($decrypted_password !== false && hash_equals($decrypted_password, $entered_password));
                }

                if ($isValidPass) {
                    session_regenerate_id(true);
                    $normalized_role = ($db_role === "admin" || $db_role === "superadmin" || $db_role === "god") ? "admin" : (string)$db_role;
                    $_SESSION["admin_logged_in"] = true;
                    $_SESSION["user_role"] = $normalized_role;
                    $_SESSION["username"] = $entered_username;
                    $_SESSION["allowed_pages"] = json_decode((string)$db_pages, true) ?? [];
                    $_SESSION["allowed_tables"] = json_decode((string)$db_tables, true) ?? [];
                    $_SESSION["can_edit"] = $db_can_edit;
                    $_SESSION["can_delete"] = $db_can_delete;
                    $_SESSION["show_welcome_animation"] = true;
                    basariliGirisKaydet($conn, $entered_username, $normalized_role, $client_ip);
                    $login_successful = true;
                    $stmt->close();
                    header("Location: admin/adminpaneli.php");
                    exit();
                }
            }
            $stmt->close();
        }

        if (!$login_successful) {
            if ($entered_username !== "") {
                $redacted = "[REDACTED]";
                $stmt = $conn->prepare(
                    "INSERT INTO yanlis_girisler (girilen_username, girilen_password, ip_adresi) VALUES (?, ?, ?)",
                );
                if ($stmt) {
                    $stmt->bind_param("sss", $entered_username, $redacted, $client_ip);
                    $stmt->execute();
                    $stmt->close();
                }
                $security_data["attempts"]++;
                $security_data["last_attempt"] = $current_time;
                if ($security_data["attempts"] == 1) {
                    $security_data["first_attempt"] = $current_time;
                }
                if ($security_data["attempts"] >= $max_attempts) {
                    $security_data["locked_until"] = $current_time + $lockout_time;
                    $error_message = "Çok fazla hatalı deneme. IP adresiniz 15 dakika engellenmiştir.";
                } else {
                    $remaining_attempts = $max_attempts - $security_data["attempts"];
                    $error_message = "Hatalı kimlik bilgisi. Kalan deneme: {$remaining_attempts}";
                }
            }
        } else {
            unset($_SESSION["security_data"][$ip_hash]);
        }
    }
}

if (
    !empty($_SESSION["admin_logged_in"]) &&
    $_SESSION["admin_logged_in"] === true
) {
    header("Location: admin/adminpaneli.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Admin - NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css?v=3">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="fotolar/logo.webp">
    <style>
    /* Tam ekran ve düzen hizalaması */
    body {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        margin: 0;
    }
    main {
        flex: 1;
        display: flex;
        flex-direction: column;
    }
    .admin-wrap {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
        width: 100%;
    }
    .admin-panel {
        width: 100%;
        max-width: 400px;
        padding: 32px 28px;
    }

   
    </style>
</head>
<body>
    <header class="dispatch-nav">
        <div class="container row">
            <a href="/" class="brandmark">
                <img src="/fotolar/logo.webp" alt="NiceShare">
                <span class="word">NiceShare</span>
              
            </a>
            <nav class="nav-links">
                <a href="index.php" class="btn btn-ghost"><i class="fas fa-arrow-left"></i> Geri Dön</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <div class="admin-wrap">
            <div class="ticket admin-panel">
                <div style="text-align:center; margin-bottom:28px;">
                    <span class="eyebrow">Yönetim Erişimi</span>
                    <h2 style="font-family:var(--font-display); font-weight:600; font-size:26px; margin-top:10px;">Yetkili Girişi</h2>
                    <p class="panel-hint" style="margin-top:6px; color:var(--text-dim); font-size:13px;">Sistem erişimi kayıt altına alınmaktadır.</p>
                </div>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-err" role="alert">
                        <i class="fas fa-exclamation-triangle"></i> <span><?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" autocomplete="off" style="display:flex; flex-direction:column; gap:18px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_csrf_token'], ENT_QUOTES, 'UTF-8') ?>" />
                    <div class="field-float">
                        <input class="input" type="text" name="username" id="f-username" placeholder=" " required minlength="3" maxlength="50" autocomplete="off">
                        <label for="f-username">kullanıcı adı</label>
                    </div>
                    <div class="field-float">
                        <input class="input" type="password" name="password" id="f-password" placeholder=" " required>
                        <label for="f-password">şifre</label>
                    </div>

                    <button type="submit" class="btn btn-brass btn-block" style="height:50px; margin-top:8px;">
                        <i class="fas fa-shield-alt"></i> Giriş Yap
                    </button>
                </form>

                <div style="text-align:center; margin-top:24px; border-top:1px solid var(--line); padding-top:16px;">
                    <a href="index.php" style="font-size:13px; color:var(--text-dim); text-decoration:none; font-weight:600;"><i class="fas fa-arrow-left"></i> Ana Sayfaya Dön</a>
                </div>
            </div>
        </div>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© <?= date("Y") ?> NiceShare</p>
            <div class="links">
                <a href="privacy.php">Gizlilik Politikası</a>
                <a href="terms.php">Hizmet Şartları</a>
            </div>
        </div>
    </footer>

    <script>
        const html = document.documentElement;
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme) { html.classList.add(savedTheme); }
        else { html.classList.add(window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); }
    </script>
</body>
</html>