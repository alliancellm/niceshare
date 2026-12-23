<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require __DIR__ . '/../database.php'; // Noktalı virgül eklendi

$mysqli = connectToDatabase();
$mysqli->set_charset("utf8mb4");

// IP Tespiti düzeltildi
$ip_address = $_SERVER["HTTP_CF_CONNECTING_IP"] ?? null;
if (!$ip_address && !empty($_SERVER["HTTP_X_FORWARDED_FOR"])) {
    $ip_parts = explode(",", $_SERVER["HTTP_X_FORWARDED_FOR"]);
    $ip_address = trim($ip_parts[0]);
}
if (!$ip_address || !filter_var($ip_address, FILTER_VALIDATE_IP)) {
    $ip_address = $_SERVER["REMOTE_ADDR"] ?? "0.0.0.0";
}

$user_agent = $_SERVER["HTTP_USER_AGENT"] ?? "";

// User-Agent tamamen boşsa engelle
if (empty($user_agent)) {
    http_response_code(403);
    exit("Access Denied");
}

// Bilinen basit kazıma (scraping) araçlarını engelle
$bad_bots = ["curl", "python-requests", "wget", "scrapy", "urllib"];
foreach ($bad_bots as $bot) {
    if (stripos($user_agent, $bot) !== false) {
        http_response_code(403);
        exit("Access Denied");
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $input = file_get_contents("php://input");
    $data = json_decode($input, true);

    if (isset($data["log_id"]) && is_numeric($data["log_id"])) {
        $log_id = intval($data["log_id"]);
        $fp_hash = $data["fpHash"] ?? "no_hash";
        $js_raw_data = $data["raw"] ?? [];
        $js_raw = json_encode($js_raw_data, JSON_UNESCAPED_UNICODE);

        $suspicion_reason = [];
        $score = 0;

        $weights = [
            "Headless Browser (webdriver=true)" => 100,
            "WebRTC IP Leak (Detected by JS)" => 80,
            "Canvas Fingerprint Blocked/Error" => 60,
            "UA Spoofing" => 70,
            "Platform Mismatch" => 50,
            "Low Plugin Count (Bot-like)" => 30,
            "GPU Info Blocked/Error" => 40,
            "Client Rects Blocked/Error" => 35,
            "Window Size Anomaly" => 40,
            "MathML Not Supported" => 25,
            "Local Storage Blocked" => 20,
            "IndexedDB Blocked" => 20,
            "Battery API Blocked" => 10,
            "Ad Blocker Detected" => 10,
        ];

        // Webdriver kontrolü
        if (
            isset($js_raw_data["webdriver"]) &&
            $js_raw_data["webdriver"] === true
        ) {
            $suspicion_reason[] = "Headless Browser (webdriver=true)";
        }

        // UA Spoofing kontrolü (strpos kontrolleri düzeltildi)
        $uaLower = strtolower($user_agent);
        $hasChromeObject =
            isset($js_raw_data["chrome"]) && $js_raw_data["chrome"] === true;
        $hasFirefoxObject =
            isset($js_raw_data["firefox"]) && $js_raw_data["firefox"] === true;
        $hasSafariObject =
            isset($js_raw_data["safari"]) && $js_raw_data["safari"] === true;
        $hasEdgeObject =
            isset($js_raw_data["edge"]) && $js_raw_data["edge"] === true;

        if (
            strpos($user_agent, "Chrome") !== false &&
            strpos($uaLower, "edge") === false &&
            strpos($uaLower, "opr") === false &&
            !$hasChromeObject
        ) {
            $suspicion_reason[] =
                "UA Spoofing (Claims Chrome, lacks JS object)";
        }
        if (strpos($user_agent, "Firefox") !== false && !$hasFirefoxObject) {
            $suspicion_reason[] =
                "UA Spoofing (Claims Firefox, lacks JS object)";
        }
        if (
            strpos($user_agent, "Safari") !== false &&
            strpos($uaLower, "chrome") === false &&
            strpos($uaLower, "edge") === false &&
            !$hasSafariObject
        ) {
            $suspicion_reason[] =
                "UA Spoofing (Claims Safari, lacks JS object)";
        }
        if (strpos($user_agent, "Edge") !== false && !$hasEdgeObject) {
            $suspicion_reason[] =
                "UA Spoofing (Claims Edge, JS object inconsistent)";
        }

        // Platform eşleşme kontrolü
        $js_platform = $js_raw_data["platform"] ?? "";
        $platformMatch = true;
        if (
            strpos($user_agent, "Windows") !== false &&
            strpos($js_platform, "Win") === false
        ) {
            $platformMatch = false;
        }
        if (
            strpos($user_agent, "Macintosh") !== false &&
            strpos($js_platform, "Mac") === false
        ) {
            $platformMatch = false;
        }
        if (
            strpos($user_agent, "Linux") !== false &&
            strpos($js_platform, "Linux") === false &&
            strpos($user_agent, "Android") === false
        ) {
            $platformMatch = false;
        }
        if (
            strpos($user_agent, "Android") !== false &&
            strpos($js_platform, "Android") === false &&
            strpos($js_platform, "Linux") === false
        ) {
            $platformMatch = false;
        }
        if (
            strpos($user_agent, "iPhone") !== false &&
            strpos($js_platform, "iPhone") === false
        ) {
            $platformMatch = false;
        }
        if (!$platformMatch) {
            $suspicion_reason[] = "Platform Mismatch (UA vs JS)";
        }

        // Plugin sayısı
        $pluginsCount = $js_raw_data["pluginsLength"] ?? 0;
        if ($pluginsCount < 2) {
            $suspicion_reason[] = "Low Plugin Count (Bot-like)";
        }

        // Canvas fingerprint
        $canvasHash = $js_raw_data["canvasHash"] ?? "";
        if ($canvasHash === "error" || empty($canvasHash)) {
            $suspicion_reason[] = "Canvas Fingerprint Blocked/Error";
        }

        // GPU bilgisi
        $gpuInfo = $js_raw_data["gpuModel"] ?? "";
        if (
            strpos($gpuInfo, "no_webgl") !== false ||
            strpos($gpuInfo, "unknown_gpu") !== false ||
            $gpuInfo === "error" ||
            empty($gpuInfo)
        ) {
            $suspicion_reason[] = "GPU Info Blocked/Error";
        }

        // Client Rects
        $clientRectsHash = $js_raw_data["clientRects"] ?? "";
        if ($clientRectsHash === "error" || empty($clientRectsHash)) {
            $suspicion_reason[] = "Client Rects Blocked/Error";
        }

        // Battery API
        $batteryInfo = $js_raw_data["battery"] ?? "Unknown";
        if ($batteryInfo === "Blocked/Error") {
            $suspicion_reason[] = "Battery API Blocked";
        }

        // WebRTC sızıntısı
        if (
            isset($js_raw_data["webrtcStatus"]) &&
            strpos($js_raw_data["webrtcStatus"], "Potansiyel Sızıntı") !== false
        ) {
            $suspicion_reason[] = "WebRTC IP Leak (Detected by JS)";
        }

        // Pencere boyutu anomalisi
        $screenWidth = $js_raw_data["screen"]["w"] ?? 0;
        $screenHeight = $js_raw_data["screen"]["h"] ?? 0;
        $windowOuterWidth = $js_raw_data["windowOuterWidth"] ?? 0;
        $windowOuterHeight = $js_raw_data["windowOuterHeight"] ?? 0;
        if (
            $windowOuterWidth > $screenWidth + 50 ||
            $windowOuterHeight > $screenHeight + 50 ||
            ($windowOuterWidth > 0 &&
                $windowOuterWidth === $screenWidth &&
                $windowOuterHeight === $screenHeight)
        ) {
            $suspicion_reason[] = "Window Size Anomaly (Bot-like)";
        }

        // Ad blocker
        if (
            isset($js_raw_data["hasAdBlocker"]) &&
            $js_raw_data["hasAdBlocker"] === true
        ) {
            $suspicion_reason[] = "Ad Blocker Detected";
        }

        // MathML
        if (
            isset($js_raw_data["mathMLSupported"]) &&
            $js_raw_data["mathMLSupported"] === false
        ) {
            $suspicion_reason[] = "MathML Not Supported (Bot-like)";
        }

        // Storage
        if (
            isset($js_raw_data["storageSupported"]) &&
            $js_raw_data["storageSupported"] === false
        ) {
            $suspicion_reason[] = "Local Storage Blocked";
        }
        if (
            isset($js_raw_data["indexedDBSupported"]) &&
            $js_raw_data["indexedDBSupported"] === false
        ) {
            $suspicion_reason[] = "IndexedDB Blocked";
        }

        // Score hesapla
        foreach ($suspicion_reason as $reason) {
            foreach ($weights as $key => $weight) {
                if (stripos($reason, $key) !== false) {
                    $score += $weight;
                    break;
                }
            }
        }

        // Mevcut notu al
        $initial_note = "";
        $stmt_note = $mysqli->prepare(
            "SELECT note FROM non_tr_logs_iki WHERE id = ?",
        );
        $stmt_note->bind_param("i", $log_id);
        $stmt_note->execute();
        $res_note = $stmt_note->get_result();
        if ($row_note = $res_note->fetch_assoc()) {
            $initial_note = $row_note["note"] ?? "";
        }
        $stmt_note->close();

        $final_note = $initial_note;
        if (!empty($suspicion_reason)) {
            $final_note .=
                " | JS-ANOMALY [score:$score]: " .
                implode(", ", $suspicion_reason);
        }

        // Güncelle
        $sql =
            "UPDATE non_tr_logs_iki SET js_fingerprint = ?, js_raw = ?, note = ? WHERE id = ?";
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param("sssi", $fp_hash, $js_raw, $final_note, $log_id);
        $stmt->execute();
        $stmt->close();

        // Score 100 üzeri veya kritik tespit → ban
        $criticals = [
            "Headless Browser (webdriver=true)",
            "WebRTC IP Leak (Detected by JS)",
            "Canvas Fingerprint Blocked/Error",
        ];
        $hasCritical = !empty(array_intersect($criticals, $suspicion_reason));

        if ($score >= 100 || $hasCritical) {
            $ban_reason =
                "Bot/Spoofing [score:$score]: " .
                implode(", ", $suspicion_reason);
            $stmt_ban = $mysqli->prepare(
                "INSERT IGNORE INTO banned_users (type, fingerprint_hash, reason) VALUES (?, ?, ?)",
            );

            $type_ip = "ip";
            $stmt_ban->bind_param("sss", $type_ip, $ip_address, $ban_reason);
            $stmt_ban->execute();

            if ($fp_hash !== "no_hash") {
                $type_fp = "fp";
                $stmt_ban->bind_param("sss", $type_fp, $fp_hash, $ban_reason);
                $stmt_ban->execute();
            }
            $stmt_ban->close();
        }
    }

    $mysqli->close();
    echo json_encode(["status" => "ok"]);
    exit();
}

// Ayar kontrolü
$res = $mysqli->query(
    "SELECT ayar_degeri FROM ayarlar WHERE ayar_anahtari='only_tr' LIMIT 1",
);
$row = $res ? $res->fetch_assoc() : null;
$trap_mode = intval($row["ayar_degeri"] ?? 0);

if ($trap_mode !== 1) {
    $mysqli->close();
    return;
}

// IP-API sorgusu
$ctx = stream_context_create(["http" => ["timeout" => 2]]);
$api_url = "http://ip-api.com/json/{$ip_address}?fields=status,countryCode,isp,org,proxy,hosting";
$json_response = @file_get_contents($api_url, false, $ctx);
$ip_data = json_decode($json_response, true);

$detected_country = "XX";
$is_vpn = false;
$isp_info = "Unknown";

if ($ip_data && isset($ip_data["status"]) && $ip_data["status"] === "success") {
    $detected_country = strtoupper($ip_data["countryCode"]);
    $isp_info = trim(($ip_data["isp"] ?? "") . " " . ($ip_data["org"] ?? ""));

    if (
        (isset($ip_data["proxy"]) && $ip_data["proxy"]) ||
        (isset($ip_data["hosting"]) && $ip_data["hosting"])
    ) {
        $is_vpn = true;
    }

    $vpn_keywords = [
        "VPN",
        "Proxy",
        "Tor",
        "Hosting",
        "Cloud",
        "Datacenter",
        "DigitalOcean",
        "Hetzner",
        "OVH",
        "Amazon",
        "AWS",
        "Google",
        "Microsoft",
        "Azure",
        "Oracle",
        "Choopa",
        "Linode",
        "Vultr",
        "Leaseweb",
        "Alibaba",
        "Hostinger",
        "Contabo",
    ];
    foreach ($vpn_keywords as $k) {
        if (stripos($isp_info, $k) !== false) {
            $is_vpn = true;
            break;
        }
    }
}

$headers_json = json_encode(
    [
        "accept" => $_SERVER["HTTP_ACCEPT"] ?? null,
        "lang" => $_SERVER["HTTP_ACCEPT_LANGUAGE"] ?? null,
        "referer" => $_SERVER["HTTP_REFERER"] ?? null,
    ],
    JSON_UNESCAPED_UNICODE,
);
$server_env_json = json_encode(
    [
        "REMOTE_ADDR" => $_SERVER["REMOTE_ADDR"] ?? null,
        "REQUEST_URI" => $_SERVER["REQUEST_URI"] ?? null,
    ],
    JSON_UNESCAPED_UNICODE,
);

$note = "ISP: $isp_info | VPN: " . ($is_vpn ? "YES" : "NO");
if ($detected_country !== "TR") {
    $note .= " | Blocked: Country";
}

$sql =
    "INSERT INTO non_tr_logs_iki (ip_text, ip, detected_country, user_agent, headers, server_env, note) VALUES (?, INET6_ATON(?), ?, ?, ?, ?, ?)";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param(
    "sssssss",
    $ip_address,
    $ip_address,
    $detected_country,
    $user_agent,
    $headers_json,
    $server_env_json,
    $note,
);
$stmt->execute();
$last_log_id = $mysqli->insert_id;
$stmt->close();

$js_loader_script = "<script>window.logId = {$last_log_id};</script>\n<script src=\"sss.js\"></script>";

// Ban kontrolü (ip, ua ve fp türlerini kapsayacak şekilde güncellendi)
$stmt_ban_check = $mysqli->prepare(
    "SELECT id FROM banned_users WHERE (type = 'ip' AND fingerprint_hash = ?) OR (type = 'ua' AND fingerprint_hash = ?) OR (type = 'fp' AND fingerprint_hash = ?) LIMIT 1",
);
$stmt_ban_check->bind_param("sss", $ip_address, $user_agent, $ip_address);
$stmt_ban_check->execute();
$res_ban = $stmt_ban_check->get_result();
$is_banned = $res_ban && $res_ban->num_rows > 0;
$stmt_ban_check->close();

if ($is_banned) {
    $mysqli->close();
    http_response_code(403);
    echo getBanPage($js_loader_script);
    exit();
}

if ($detected_country === "TR" && !$is_vpn) {
    echo $js_loader_script;
    $mysqli->close();
    return;
} else {
    $mysqli->close();
    http_response_code(403);
    echo getBlockPage($js_loader_script);
    exit();
}

// --- HTML fonksiyonları ---

function getBanPage($js_loader_script)
{
    return <<<HTML
    <!DOCTYPE html>
    <html lang="tr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Yasaklandınız</title>
        <script src="https://kit.fontawesome.com/d299f7f544.js" crossorigin="anonymous"></script>
        <link href="https://fonts.googleapis.com/css2?family=Baloo+Da+2:wght@400..800&display=swap" rel="stylesheet">
        <style>
            * { box-sizing: border-box; font-family: "Baloo Da 2", cursive; margin: 0; padding: 0; }
            body { background-image: linear-gradient(rgba(0,0,0,0.2),rgba(0,0,0,0.2)),url('../fotolar/sec_arkaplan.png'); background-size: cover; background-position: center; background-attachment: fixed; display: flex; justify-content: center; align-items: center; min-height: 100vh; padding: 20px; color: #2d3436; }
            .wrapper { position: relative; display: flex; flex-direction: column; align-items: center; background: rgba(255,255,255,0.85); backdrop-filter: blur(20px); padding: 60px 25px 30px; border-radius: 20px; box-shadow: 0 20px 50px rgba(0,0,0,0.5); max-width: 600px; width: 100%; text-align: center; animation: popUp 0.6s cubic-bezier(0.68,-0.55,0.27,1.55); margin: 20px 0; }
            .logo-badge { position: absolute; top: -45px; left: 50%; transform: translateX(-50%); width: 90px; height: 90px; background: #d63031; border-radius: 50%; border: 4px solid #fff; display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 25px rgba(0,0,0,0.3); }
            .logo-badge img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
            h1 { display: flex; align-items: center; justify-content: center; gap: 10px; font-size: 26px; color: #2d3436; margin-bottom: 10px; font-weight: 800; margin-top: 15px; }
            .icon-test { color: #dc3545; font-size: 28px; }
            h2 { font-size: 16px; color: #d63031; background: rgba(214,48,49,0.1); padding: 6px 16px; border-radius: 50px; display: inline-block; margin-bottom: 20px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; }
            p { font-size: 16px; color: #636e72; line-height: 1.6; margin-bottom: 25px; }
            p strong { color: #2d3436; font-weight: 700; }
            .footer-bar { width: 100%; border-top: 1px solid #dfe6e9; padding-top: 15px; font-size: 13px; color: #b2bec3; display: flex; justify-content: center; gap: 20px; font-weight: 500; margin-top: 25px; }
            @keyframes popUp { 0% { transform: scale(0.8); opacity: 0; } 100% { transform: scale(1); opacity: 1; } }
        </style>
    </head>
    <body>
        <div class="wrapper">
            <div class="logo-badge"><img src="../fotolar/image2.png" alt="Logo" onerror="this.style.display='none';"></div>
            <h1><i class="fas fa-ban icon-test"></i> Yasaklandınız</h1>
            <h2>SİSTEME ERİŞİMİNİZ ENGELLENDİ</h2>
            <p>Cihazınız veya ağ bağlantınız üzerinden <strong>sistem kurallarını ihlal eden</strong> veya kötü niyetli aktiviteler tespit edilmiştir.<br><br><em>Güvenlik politikalarımız gereği bu siteye erişiminiz kalıcı olarak durdurulmuştur.</em></p>
            <div class="footer-bar"><span><i class="fas fa-shield-alt"></i> NiceShare Secure</span></div>
        </div>
        {$js_loader_script}
    </body>
    </html>
    HTML;
}

function getBlockPage($js_loader_script)
{
    return <<<HTML
    <!DOCTYPE html>
    <html lang="tr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Erişim Engellendi</title>
        <script src="https://kit.fontawesome.com/d299f7f544.js" crossorigin="anonymous"></script>
        <link href="https://fonts.googleapis.com/css2?family=Baloo+Da+2:wght@400..800&display=swap" rel="stylesheet">
        <style>
            * { box-sizing: border-box; font-family: "Baloo Da 2", cursive; margin: 0; padding: 0; }
            body { background-image: linear-gradient(rgba(0,0,0,0.2),rgba(0,0,0,0.2)),url('../fotolar/sec_arkaplan.png'); background-size: cover; background-position: center; background-attachment: fixed; display: flex; justify-content: center; align-items: center; min-height: 100vh; padding: 20px; color: #2d3436; }
            .wrapper { position: relative; display: flex; flex-direction: column; align-items: center; background: rgba(255,255,255,0.85); backdrop-filter: blur(20px); padding: 60px 25px 30px; border-radius: 20px; box-shadow: 0 20px 50px rgba(0,0,0,0.5); max-width: 600px; width: 100%; text-align: center; animation: popUp 0.6s cubic-bezier(0.68,-0.55,0.27,1.55); margin: 20px 0; }
            .logo-badge { position: absolute; top: -45px; left: 50%; transform: translateX(-50%); width: 90px; height: 90px; background: #d63031; border-radius: 50%; border: 4px solid #fff; display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 25px rgba(0,0,0,0.3); }
            .logo-badge img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
            h1 { display: flex; align-items: center; justify-content: center; gap: 10px; font-size: 26px; color: #2d3436; margin-bottom: 10px; font-weight: 800; margin-top: 15px; }
            .icon-test { color: #dc3545; font-size: 28px; }
            h2 { font-size: 16px; color: #d63031; background: rgba(214,48,49,0.1); padding: 6px 16px; border-radius: 50px; display: inline-block; margin-bottom: 20px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; }
            p { font-size: 16px; color: #636e72; line-height: 1.6; margin-bottom: 25px; }
            p strong { color: #2d3436; font-weight: 700; }
            .refresh-btn { cursor: pointer; display: inline-flex; align-items: center; gap: 8px; padding: 12px 35px; background-color: #d63031; color: #fff; border: none; border-radius: 50px; font-size: 15px; font-weight: 700; margin-bottom: 25px; transition: all 0.3s ease; box-shadow: 0 5px 15px rgba(214,48,49,0.3); }
            .refresh-btn:hover { background-color: #c0392b; transform: translateY(-3px); }
            .footer-bar { width: 100%; border-top: 1px solid #dfe6e9; padding-top: 15px; font-size: 13px; color: #b2bec3; display: flex; justify-content: center; gap: 20px; font-weight: 500; margin-top: 25px; }
            @keyframes popUp { 0% { transform: scale(0.8); opacity: 0; } 100% { transform: scale(1); opacity: 1; } }
        </style>
    </head>
    <body>
        <div class="wrapper">
            <div class="logo-badge"><img src="../fotolar/image2.png" alt="Logo" onerror="this.style.display='none';"></div>
            <h1><i class="fas fa-hand-paper icon-test"></i> Erişim Engellendi</h1>
            <h2>VPN / PROXY / BOT TESPİT EDİLDİ</h2>
            <p>Sistemimiz bağlantınızda <strong>şüpheli ağ trafiği, VPN/Proxy kullanımı veya bot aktivitesi</strong> algıladı.<br><br><em>Lütfen VPN/Proxy'nizi kapatın veya gerçek bir tarayıcı kullanın ve tekrar deneyin.</em></p>
            <button class="refresh-btn" onclick="window.location.reload(true)"><i class="fas fa-sync-alt"></i> Tekrar Dene</button>
            <div class="footer-bar"><span><i class="fas fa-lock"></i> NiceShare Secure</span></div>
        </div>
        {$js_loader_script}
    </body>
    </html>
    HTML;
}
?>
