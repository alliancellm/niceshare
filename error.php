<?php
declare(strict_types=1);

ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/database.php';

$statusCode = (int)(http_response_code() ?: 404);
$rawMsg = isset($_GET['msg']) ? trim((string)$_GET['msg']) : '';
if ($rawMsg !== '' && mb_strlen($rawMsg) <= 220) {
    $errorMessage = $rawMsg;
} elseif ($statusCode === 403) {
    $errorMessage = 'Bu kaynağa erişim izniniz bulunmamaktadır.';
} elseif ($statusCode === 404) {
    $errorMessage = 'Aradığınız sayfa veya paylaşım bulunamadı ya da süresi dolmuş olabilir.';
} else {
    $errorMessage = 'İsteğiniz işlenirken bir hata oluştu.';
}

// Log suspicious/invalid requests safely without breaking error page rendering
try {
    if (isAppInstalled()) {
        $dbConnection = connectToDatabase();
        if ($dbConnection && !$dbConnection->connect_error) {
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
            $request_method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Bilinmiyor';
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $full_url = $protocol . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/');

            $stmt = $dbConnection->prepare("INSERT INTO attack_logs (ip_address, full_url, request_method, user_agent) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssss", $ip_address, $full_url, $request_method, $user_agent);
                $stmt->execute();
                $stmt->close();
            }
            $dbConnection->close();
        }
    }
} catch (Throwable $e) {
    // Error page must never 500
}
ob_end_flush();
?>
<!DOCTYPE html>
<html lang="tr" class="dark">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Hata — NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css?v=3" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="icon" type="image/png" href="/fotolar/logo.webp" />
</head>
<body>
    <header class="dispatch-nav">
        <div class="container row">
            <a href="/index.php" class="brandmark">
                <img src="/fotolar/logo.webp" alt="NiceShare" />
                <span class="word">NiceShare</span>
            </a>
            <nav class="nav-links" style="display:flex;">
                <a href="/chat/index.php"><i class="fas fa-comments"></i> Sohbet</a>
                <a href="/index.php" class="accent"><i class="fas fa-home"></i> Ana Sayfa</a>
            </nav>
        </div>
    </header>

    <main class="container" style="display:flex; align-items:center; justify-content:center; padding:56px 20px;">
        <div class="ticket" style="width:100%; max-width:520px; padding:34px 28px; text-align:center;">
            <div style="width:68px; height:68px; margin:0 auto 18px; border-radius:50%; background:color-mix(in srgb, var(--seal) 14%, transparent); border:1px solid color-mix(in srgb, var(--seal) 35%, transparent); color:var(--seal-hi); display:flex; align-items:center; justify-content:center; font-size:28px;">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <span class="eyebrow">İstek Tamamlanamadı</span>
            <h1 style="font-size:clamp(26px, 5vw, 34px); margin-top:10px;">Bir Hata Oluştu</h1>

            <div class="alert alert-err" role="alert" style="margin:20px 0 24px; justify-content:center; text-align:center;">
                <span><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <div style="display:flex; justify-content:center; gap:10px; flex-wrap:wrap;">
                <a href="/index.php" class="btn btn-brass"><i class="fas fa-arrow-left"></i> Ana Sayfaya Dön</a>
                <a href="/chat/index.php" class="btn btn-ghost"><i class="fas fa-comments"></i> Sohbet</a>
            </div>
        </div>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© <?= date('Y') ?> NiceShare</p>
            <div class="links">
                <a href="/privacy.php">Gizlilik Politikası</a>
                <a href="/terms.php">Hizmet Şartları</a>
            </div>
        </div>
    </footer>

    <script>
        const html = document.documentElement;
        const saved = localStorage.getItem('theme');
        html.classList.remove('dark', 'light');
        html.classList.add(saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
    </script>
</body>
</html>
