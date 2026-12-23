<?php
session_start();
require_once 'database.php';

$conn = connectToDatabase();
$ayar_sorgusu = $conn->prepare("SELECT ayar_degeri FROM ayarlar WHERE ayar_anahtari = 'cloudflare_turnstile_enabled'");
$ayar_sorgusu->execute();
$sonuc = $ayar_sorgusu->get_result()->fetch_assoc();
$cloudflare_etkin_mi = ($sonuc && $sonuc['ayar_degeri'] == '1');
$conn->close();

$isAdmin = isset($_SESSION["admin_logged_in"]) && $_SESSION["admin_logged_in"] === true;

if (!$cloudflare_etkin_mi || $isAdmin) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cf-turnstile-response'])) {
        $token = $_POST['cf-turnstile-response'];
        $secretKey = '0x4AAAAAABrY9D-0F_7dtGxI2q30jXDm8yQ'; 

        $data = ['secret' => $secretKey, 'response' => $token, 'remoteip' => $_SERVER['REMOTE_ADDR']];
        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($data)
            ]
        ];
        $context  = stream_context_create($options);
        $result = file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $context);
        
        if ($result !== FALSE) {
            $response = json_decode($result, true);
            if ($response && isset($response['success']) && $response['success']) {
                $gecis_bileti = bin2hex(random_bytes(16));
                $_SESSION['gecis_bileti'] = $gecis_bileti;
                header('Location: index.php?pass=' . $gecis_bileti);
                exit;
            }
        }
    }
    header('Location: verify.php?error=1');
    exit;
}
?>
<!DOCTYPE html>
<html class="light" lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Güvenlik Kontrolü - NiceShare</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com" rel="preconnect" />
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700;900&amp;display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <script>
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        primary: "#1173d4", "primary-dark": "#357abd", "background-light": "#f6f7f8", "background-dark": "#101922", success: "#28a745", "error-red": "#DC3545",
                    },
                    fontFamily: { display: ["Inter", "sans-serif"] },
                    borderRadius: { DEFAULT: "0.25rem", lg: "0.5rem", xl: "0.75rem", full: "9999px" },
                },
            },
        };
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .spinner {
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s linear infinite;
        }
    </style>
</head>
<body class="bg-background-light dark:bg-background-dark text-slate-800 dark:text-slate-200 font-display flex min-h-screen items-center justify-center p-4">
    <div class="relative flex w-full max-w-md flex-col">
        <div class="flex items-center justify-center gap-3 text-slate-900 dark:text-white mb-6">
            <span class="material-symbols-outlined text-primary text-3xl">share</span>
            <h2 class="text-2xl font-bold tracking-tight">NiceShare</h2>
        </div>
        
        <div class="rounded-xl shadow-lg bg-white dark:bg-slate-900/50 dark:border dark:border-slate-800 w-full p-6 sm:p-8 space-y-6">
            <div class="text-center">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-primary/10 text-primary mb-4">
                    <i class="fas fa-shield-alt text-3xl"></i>
                </div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Güvenlik Kontrolü</h1>
                <p class="text-slate-600 dark:text-slate-400 mt-2">Devam etmeden önce insan olduğunuzu doğrulayın.</p>
            </div>

            <?php if (isset($_GET['error'])): ?>
                <div class="bg-error-red/10 border border-error-red/20 text-error-red p-3 rounded-lg text-sm flex items-center gap-3">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span>Doğrulama başarısız oldu. Lütfen tekrar deneyin.</span>
                </div>
            <?php endif; ?>

            <form action="verify.php" method="POST" id="verify-form" class="space-y-6">
                <div class="flex justify-center">
                    <div class="cf-turnstile" 
                         data-sitekey="0x4AAAAAABrY9PWPhrXWtn_Y" 
                         data-theme="light"
                         data-callback="onTurnstileSuccess">
                    </div>
                </div>
                
                <button type="submit" class="w-full flex items-center justify-center rounded-lg h-12 px-6 bg-primary text-white text-base font-bold shadow-lg shadow-primary/20 hover:bg-primary-dark transition-opacity" id="submitBtn">
                    <span class="button-text flex items-center justify-center">
                        <i class="fas fa-shield-alt mr-2"></i>
                        Doğrula ve Siteye Gir
                    </span>
                    <span class="loading-state hidden flex items-center justify-center gap-2">
                        <div class="spinner"></div>
                        <span>Doğrulanıyor...</span>
                    </span>
                </button>
            </form>
        </div>
        <footer class="w-full text-center py-6">
            <p class="text-sm text-slate-500 dark:text-slate-400">© 2025 NiceShare. Tüm hakları saklıdır.</p>
        </footer>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const submitBtn = document.getElementById('submitBtn');
            if (submitBtn) {
                 submitBtn.disabled = true;
                 submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
            }
        });

        function onTurnstileSuccess(token) {
            const submitBtn = document.getElementById('submitBtn');
            const buttonText = submitBtn.querySelector('.button-text');
            const loadingState = submitBtn.querySelector('.loading-state');
            
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
            buttonText.classList.add('hidden');
            loadingState.classList.remove('hidden');
            
            setTimeout(() => {
                document.getElementById('verify-form').submit();
            }, 500);
        }
    </script>
</body>
</html>