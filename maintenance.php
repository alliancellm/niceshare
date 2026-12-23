<?php
session_start();
require_once __DIR__ . '/app/database.php';
require __DIR__ . '/app/bootstrap.php';

// Veritabanından sadece bakım modu ayarını çekiyoruz.
$conn = connectToDatabase();
$ayar_sorgusu = $conn->query(
    "SELECT ayar_degeri FROM ayarlar WHERE ayar_anahtari = 'bakim_modu_aktif'",
);
$bakim_modu_etkin = false;
if ($ayar_sorgusu && $ayar_sorgusu->num_rows > 0) {
    $satir = $ayar_sorgusu->fetch_assoc();
    if ($satir["ayar_degeri"] == "1") {
        $bakim_modu_etkin = true;
    }
}
$conn->close();

$isAdmin =
    isset($_SESSION["admin_logged_in"]) &&
    $_SESSION["admin_logged_in"] === true;

// Eğer bakım modu aktif değilse ve giriş yapan admin değilse, ana sayfaya yönlendir.
if (!$bakim_modu_etkin && !$isAdmin) {
    header("Location: index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
<title>NiceShare · Bakımdayız</title>
<link rel="stylesheet" href="assets/niceshare.css">
<link rel="icon" type="image/png" href="fotolar/logo.webp">
<link rel="apple-touch-icon" href="fotolar/logo.webp">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    html,body{ height:100%; }
    body{ display:flex; flex-direction:column; min-height:100vh; min-height:100dvh; background:var(--bg); }
    .page-content{ flex:1 0 auto; display:flex; align-items:center; justify-content:center; padding:60px 20px; }

    .maint-ticket{
        width:100%; max-width:520px;
        padding:48px 40px 40px;
        text-align:center;
        display:flex; flex-direction:column; align-items:center;
    }
    .maint-stamp{
        width:76px; height:76px; border-radius:50%;
        display:flex; align-items:center; justify-content:center;
        background:color-mix(in srgb, var(--brass) 16%, transparent);
        border:1px solid color-mix(in srgb, var(--brass) 40%, transparent);
        color:var(--brass);
        font-size:30px;
        margin-bottom:24px;
    }
    .maint-ticket h1{
        font-family:var(--font-display); font-weight:600;
        font-size:clamp(28px,6vw,38px);
        letter-spacing:-.01em;
        margin-top:14px;
    }
    .maint-ticket p{
        color:var(--text-dim); font-size:15px; line-height:1.7;
        max-width:380px; margin:14px 0 30px;
    }

    .loading-bar{
        position:relative; overflow:hidden;
        height:4px; width:100%; max-width:280px;
        background:var(--line); border-radius:999px;
    }
    .loading-bar::before{
        content:''; position:absolute; top:0; left:0; height:100%; width:40%;
        background:var(--brass); border-radius:999px;
        animation:loading-anim 1.6s ease-in-out infinite;
    }
    @keyframes loading-anim{
        0%{ transform:translateX(-100%); }
        50%{ width:60%; }
        100%{ transform:translateX(250%); width:40%; }
    }

    .maint-meta{
        margin-top:26px;
        font-family:var(--font-mono); font-size:10.5px; letter-spacing:.1em; text-transform:uppercase;
        color:var(--text-dim);
        display:flex; align-items:center; gap:8px;
    }
    .maint-meta .pulse{
        width:6px; height:6px; border-radius:50%; background:var(--brass);
        box-shadow:0 0 0 3px color-mix(in srgb, var(--brass) 25%, transparent);
        animation:pulse 1.6s ease-in-out infinite;
    }
    @keyframes pulse{ 0%,100%{ opacity:1; } 50%{ opacity:.35; } }
</style>
</head>
<body>

<div id="preloader">
    <div class="logo-box">
        <div class="shimmer"></div>
        <img src="fotolar/logo.webp" alt="Logo" class="loader-logo">
    </div>
</div>

<nav class="dispatch-nav">
    <div class="container row">
        <a href="index.php" class="brandmark">
            <img src="fotolar/logo.webp" alt="NiceShare">
            <span class="word">NiceShare</span>
          
        </a>
    </div>
</nav>

<div class="page-content">
    <div class="ticket maint-ticket">

        <div class="maint-stamp">
            <i class="fas fa-tools"></i>
        </div>
        <h1>Şu An Bakımdayız</h1>
        <p>Sizlere daha iyi bir hizmet sunabilmek için kısa bir mola verdik. En kısa sürede geri döneceğiz.</p>
        <div class="loading-bar"></div>
        <div class="maint-meta">
            <span class="pulse"></span>
            <span>Durum kontrol ediliyor…</span>
        </div>
    </div>
</div>

<footer class="dispatch-footer">
    <div class="container row">
        <p>&copy; <?= date("Y") ?> NiceShare. Tüm hakları saklıdır.</p>
        <div class="links">
            <a href="privacy.php">Gizlilik Politikası</a>
            <a href="terms.php">Hizmet Şartları</a>
        </div>
    </div>
</footer>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const colorSchemeQuery = window.matchMedia('(prefers-color-scheme: dark)');
    const html = document.documentElement;
    const savedTheme = localStorage.getItem('theme');
    if (savedTheme) { html.classList.remove('light', 'dark'); html.classList.add(savedTheme); }
    else { html.classList.add(colorSchemeQuery.matches ? 'dark' : 'light'); }

    colorSchemeQuery.addEventListener('change', (e) => {
        if (!localStorage.getItem('theme')) {
            html.classList.remove('light', 'dark');
            html.classList.add(e.matches ? 'dark' : 'light');
        }
    });
});

window.addEventListener('load', () => {
    const preloader = document.getElementById('preloader');
    if (preloader) preloader.classList.add('hidden');
});
setTimeout(() => {
    const preloader = document.getElementById('preloader');
    if (preloader && !preloader.classList.contains('hidden')) preloader.classList.add('hidden');
}, 4000);

(() => {
    let maintBusy = false;
    setInterval(() => {
        if (document.hidden || maintBusy) return;
        maintBusy = true;
        fetch('/check_maintenance.php', { cache: 'no-store', credentials: 'same-origin' })
            .then(res => (res.ok ? res.json() : null))
            .then(data => {
                if (data && !data.maintenance && !data.data) {
                    window.location.href = '/index.php';
                }
            })
            .catch(() => {})
            .finally(() => { maintBusy = false; });
    }, 15000);
})();
</script>
</body>
</html>