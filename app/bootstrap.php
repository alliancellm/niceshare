<?php
// 1. OTURUM VE ÇIKTI TAMPONU BAŞLATMA
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/i18n.php';

// İlk açılış kurulum kontrolü (kurulu değilse /install.php'ye yönlendir)
requireInstalled();

// 2. VERİTABANI BAĞLANTISI VE AYARLARIN ÇEKİLMESİ
$ayarlar = [];

try {
    $conn = connectToDatabase();
    
    if (!$conn || $conn->connect_error) {
        throw new Exception("Veritabanı bağlantısı kurulamadı.");
    }

    $conn->set_charset("utf8mb4");

    $ayar_sorgusu = $conn->query(
        "SELECT ayar_anahtari, ayar_degeri FROM ayarlar WHERE ayar_anahtari IN ('bakim_modu_aktif', 'cloudflare_turnstile_enabled', 'site_name', 'site_lang', 'max_upload_mb')"
    );

    if ($ayar_sorgusu) {
        while ($satir = $ayar_sorgusu->fetch_assoc()) {
            $ayarlar[$satir["ayar_anahtari"]] = $satir["ayar_degeri"];
        }
        $ayar_sorgusu->free();
    }
    // NOT: Sayfanın geri kalanında $conn kullanılacağı için bağlantı kapatılmadı.

} catch (Exception $e) {
    // Veritabanı hatasında güvenli tarafta kalmak için bakım modunu aktif et
    $ayarlar["bakim_modu_aktif"] = "1";
}

// 3. BAKIM MODU KONTROLÜ
$current_page = basename($_SERVER["PHP_SELF"]);
$bakim_modu_etkin = isset($ayarlar["bakim_modu_aktif"]) && $ayarlar["bakim_modu_aktif"] === "1";
$username = $_SESSION["username"]?? "yetkili";;
$user_role = $_SESSION["user_role"] ?? "guest";
$is_god = ($user_role === "god");

// Muaf tutulacak sayfalar
$exempt_pages = ["maintenance.php"];

if ($bakim_modu_etkin && !$is_god && !in_array($current_page, $exempt_pages, true)) {
    header("Location: /maintenance.php");
    exit();
}

if (!$bakim_modu_etkin && $current_page === "maintenance.php") {
    header("Location: /index.php");
    exit();
}

// 4. CRON'SUZ OTOMATİK LAZY CLEANUP (En fazla saatte 1 kez tetiklenir)
if (isAppInstalled() && isset($conn) && $conn && !$conn->connect_error) {
    $cleanupStamp = rtrim(sys_get_temp_dir(), '/\\') . '/niceshare_lazy_cleanup_' . md5(NICESHARE_ROOT) . '.ts';
    $lastRun = is_file($cleanupStamp) ? (int)@file_get_contents($cleanupStamp) : 0;
    if ((time() - $lastRun) >= 3600) {
        @file_put_contents($cleanupStamp, (string)time(), LOCK_EX);
        try {
            $nowTs = date('Y-m-d H:i:s');
            if ($stFiles = $conn->prepare("SELECT file_path FROM files WHERE expire_time < ? OR (view_limit > 0 AND download_count >= view_limit)")) {
                $stFiles->bind_param("s", $nowTs);
                $stFiles->execute();
                $resFiles = $stFiles->get_result();
                while ($row = $resFiles->fetch_assoc()) {
                    $fp = (string)($row['file_path'] ?? '');
                    if ($fp !== '') {
                        $abs = str_starts_with($fp, '/') ? $fp : (NICESHARE_ROOT . '/' . ltrim($fp, '/'));
                        if (is_file($abs)) {
                            @unlink($abs);
                        }
                    }
                }
                $stFiles->close();
            }
            if ($stDelF = $conn->prepare("DELETE FROM files WHERE expire_time < ? OR (view_limit > 0 AND download_count >= view_limit)")) {
                $stDelF->bind_param("s", $nowTs);
                $stDelF->execute();
                $stDelF->close();
            }
            if ($stDelT = $conn->prepare("DELETE FROM texts WHERE expire_time < ? OR (view_limit > 0 AND view_count >= view_limit)")) {
                $stDelT->bind_param("s", $nowTs);
                $stDelT->execute();
                $stDelT->close();
            }
        } catch (Throwable $e) {
            // Sessizce geç: kullanıcı isteğini kesme
        }
    }
}
?>