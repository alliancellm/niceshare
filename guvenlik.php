<?php
// guvenlik.php
if (session_status() == PHP_SESSION_NONE) session_start();

require_once "database.php";
$db = connectToDatabase();

$db->set_charset("utf8mb4");

// 2. Temel Bilgiler
$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'];
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

// KRİTİK: Mozilla ile başlamayanları direkt şutla (Bot, Script vs.)
if (stripos($ua, 'Mozilla') !== 0) {
    http_response_code(403);
    exit("Erişim Reddedildi: Geçersiz Tarayıcı.");
}

// 3. JS'den Gelen POST Verisini İşle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && strpos($_SERVER['REQUEST_URI'], 'log_submit') !== false) {
    $data = json_decode(file_get_contents("php://input"), true);
    if ($data && isset($data['log_id'])) {
        $log_id = intval($data['log_id']);
        $fp = $data['fp'];
        $platform = $data['platform'];
        $raw = json_encode($data['raw']);
        
        $stmt = $db->prepare("UPDATE sistem_analiz SET js_fp = ?, platform = ?, ham_veri = ? WHERE id = ?");
        $stmt->bind_param("sssi", $fp, $platform, $raw, $log_id);
        $stmt->execute();
    }
    echo json_encode(['status' => 'ok']);
    exit;
}

// 4. Ban Kontrolü
$ban_check = $db->query("SELECT id FROM banned_users WHERE fingerprint_hash = '$ip' LIMIT 1");
$is_banned = ($ban_check->num_rows > 0);

// 5. VPN ve Ülke Kontrolü (Sadece ilk girişte yap)
$is_vpn = 0;
$country = 'XX';
if (!$is_banned) {
    $api = @json_decode(file_get_contents("http://ip-api.com/json/{$ip}?fields=status,countryCode,proxy,hosting"), true);
    if ($api && $api['status'] === 'success') {
        $country = $api['countryCode'];
        if ($api['proxy'] || $api['hosting']) $is_vpn = 1;
    }
}

// 6. Kaydı Oluştur
$stmt = $db->prepare("INSERT INTO sistem_analiz (ip, ulke, ua, is_vpn) VALUES (?, ?, ?, ?)");
$stmt->bind_param("sssi", $ip, $country, $ua, $is_vpn);
$stmt->execute();
$last_id = $db->insert_id;

/*
// 7. Engelleme Gerekliyse Ekranı Bas ve Dur
if ($is_banned || $country !== 'TR' || $is_vpn) {
    // Senin verdiğin o Banlı HTML kodunu buraya koyuyoruz (Kısaltılmış haliyle örneklendi)
    include 'yasakli_ekrani.php'; // HTML kısmını bu dosyaya koyarsan guvenlik.php de temiz kalır
    echo "<script>const LOG_ID = $last_id;</script><script src='ssss.js'></script>";
    exit;
}

// Eğer her şey yolundaysa, index.php için değişkenleri hazırla
$js_kodum = "<script>const LOG_ID = $last_id;</script><script src='ssss.js'></script>";

*/
?>
