<?php
// 1. ÇIKTI TAMPONLAMASINI BAŞLAT (En üst satır olmalı)
// Bu, blocker.php'nin ekrana basacağı kodları havuzda tutar, hemen basmaz.
ob_start();

session_start(); 

// 2. DOSYALARI DAHİL ET
// blocker.php burada çalışır, DB işlemlerini yapar ama echo'ladığı JS kodu tamponda bekler.
require_once 'blocker.php';
require_once 'database.php';

// --- DOĞRUDAN YAPILAN SALDIRININ TAM URL'SİNİ YAKALA VE LOGLA ---

// Gerekli sunucu bilgilerini topla
$ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
$request_method = $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN';
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Bilinmiyor';

// Saldırganın tarayıcısına girdiği TAM URL'yi yeniden oluşturuyoruz
$protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
$full_attacking_url = $protocol . "://" . ($_SERVER['HTTP_HOST'] ?? 'UNKNOWN_HOST') . ($_SERVER['REQUEST_URI'] ?? '/');

// 3. VERİTABANINA KAYDET (attack_logs tablosuna)
if (function_exists('connectToDatabase')) {
    $dbConnection = connectToDatabase();
    if ($dbConnection) {
        $logQuery = "INSERT INTO attack_logs (ip_address, full_url, request_method, user_agent) VALUES (?, ?, ?, ?)";
        $stmt = $dbConnection->prepare($logQuery);
        if ($stmt) {
            // Veritabanına bu sayfanın çağrıldığı tam URL'yi kaydediyoruz.
            $stmt->bind_param("ssss", $ip_address, $full_attacking_url, $request_method, $user_agent);
            $stmt->execute();
            $stmt->close();
        }
        $dbConnection->close();
    }
}

// Tamponda bekleyen JS kodlarını (blocker.php'den gelen) ekrana bas.
ob_end_flush();

// Sabit ve güvenli bir hata mesajı
$errorMessage = 'Güvenlik politikası ihlali nedeniyle isteğiniz engellendi.';
?>
<!DOCTYPE html>
<html class="light" lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Hata - NiceShare</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com" rel="preconnect" />
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700;900&amp;display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        primary: "#1173d4", "primary-dark": "#357abd", "background-light": "#f6f7f8", "background-dark": "#101922", success: "#28a745", "error-red": "#DC3545",
                    },
                    fontFamily: { display: ["Inter", "sans-serif"] },
                },
            },
        };
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .hamburger-line { transition: transform 0.3s ease, opacity 0.3s ease; }
        .hamburger-menu.active .hamburger-line:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .hamburger-menu.active .hamburger-line:nth-child(2) { opacity: 0; }
        .hamburger-menu.active .hamburger-line:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }
    </style>
</head>
<body class="bg-background-light dark:bg-background-dark text-slate-800 dark:text-slate-200 font-display">
    <div class="relative flex min-h-screen w-full flex-col group/design-root">
        <header class="w-full flex justify-center sticky top-0 bg-background-light/80 dark:bg-background-dark/80 backdrop-blur-sm z-20">
            <div class="w-full max-w-5xl px-4">
                <div class="flex items-center justify-between whitespace-nowrap border-b border-solid border-slate-200 dark:border-slate-800 py-4">
                    <a href="index.php" class="flex items-center gap-3 text-slate-900 dark:text-white">
                        <span class="material-symbols-outlined text-primary text-2xl"> share </span>
                        <h2 class="text-xl font-bold tracking-tight">NiceShare</h2>
                    </a>
                    <div class="relative">
                        <button id="hamburger-button" class="hamburger-menu h-10 w-10 flex flex-col justify-center items-center gap-1.5 rounded-lg hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors">
                            <div class="hamburger-line h-0.5 w-6 bg-slate-800 dark:bg-slate-200 rounded-full"></div>
                            <div class="hamburger-line h-0.5 w-6 bg-slate-800 dark:bg-slate-200 rounded-full"></div>
                            <div class="hamburger-line h-0.5 w-6 bg-slate-800 dark:bg-slate-200 rounded-full"></div>
                        </button>
                        <div id="dropdown-menu" class="absolute top-12 right-0 bg-white dark:bg-slate-800 rounded-lg shadow-lg w-48 p-2 border dark:border-slate-700 hidden opacity-0 transform -translate-y-2 transition-all duration-300">
                             <a href="index.php" class="flex items-center gap-3 px-3 py-2 text-sm text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-md"><i class="fas fa-home w-4 text-center text-primary"></i>Ana Sayfa</a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main class="w-full flex flex-1 justify-center items-center py-10 px-4">
            <div class="flex flex-col w-full max-w-2xl text-center">
                <div class="rounded-xl shadow-lg bg-white dark:bg-slate-900/50 dark:border dark:border-slate-800 w-full p-8 sm:p-12">
                    <div class="flex flex-col items-center gap-4">
                        <div class="text-error-red text-6xl mb-4">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <h1 class="text-slate-900 dark:text-white text-3xl sm:text-4xl font-black leading-tight tracking-tighter">Bir Hata Oluştu!</h1>
                        <p class="text-slate-500 dark:text-slate-400 text-base sm:text-lg max-w-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-500/30 rounded-lg px-4 py-3 mt-2">
                            <?php 
                           
                                echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); 
                            ?>
                        </p>
                        <a href="index.php" class="mt-6 w-full sm:w-auto flex items-center justify-center rounded-lg h-12 px-6 bg-primary text-white text-base font-bold shadow-lg shadow-primary/20 hover:bg-primary-dark transition-colors">
                            <i class="fas fa-arrow-left mr-2"></i>
                            Ana Sayfaya Dön
                        </a>
                    </div>
                </div>
            </div>
        </main>
        
        <footer class="w-full flex justify-center py-8 mt-10 border-t border-slate-200 dark:border-slate-800">
            <div class="w-full max-w-5xl px-4 flex flex-col sm:flex-row justify-between items-center gap-4">
                <p class="text-sm text-slate-500 dark:text-slate-400">© 2025 NiceShare. Tüm hakları saklıdır.</p>
                <div class="flex items-center gap-6">
                    <a class="text-sm text-slate-500 dark:text-slate-400 hover:text-primary dark:hover:text-primary" href="privacy.php">Gizlilik Politikası</a>
                    <a class="text-sm text-slate-500 dark:text-slate-400 hover:text-primary dark:hover:text-primary" href="terms.php">Hizmet Şartları</a>
                </div>
            </div>
        </footer>
    </div>
    <script>
        const hamburgerButton = document.getElementById('hamburger-button');
        const dropdownMenu = document.getElementById('dropdown-menu');

        hamburgerButton.addEventListener('click', e => {
            e.stopPropagation();
            const isActive = hamburgerButton.classList.toggle('active');
            dropdownMenu.classList.toggle('hidden');
            if (isActive) {
                requestAnimationFrame(() => {
                    dropdownMenu.classList.remove('opacity-0', '-translate-y-2');
                });
            } else {
                dropdownMenu.classList.add('opacity-0', '-translate-y-2');
            }
        });

        document.addEventListener('click', () => {
            if (hamburgerButton.classList.contains('active')) {
                hamburgerButton.classList.remove('active');
                dropdownMenu.classList.add('opacity-0', '-translate-y-2');
                setTimeout(() => dropdownMenu.classList.add('hidden'), 300);
            }
        });
    </script>
</body>
</html>