<?php
// 1. OTURUM VE ÇIKTI TAMPONU BAŞLATMA
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();

require_once __DIR__ . '/database.php';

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
        "SELECT ayar_anahtari, ayar_degeri FROM ayarlar WHERE ayar_anahtari IN ('bakim_modu_aktif', 'cloudflare_turnstile_enabled')"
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
?>