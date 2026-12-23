<?php
header('Content-Type: text/html; charset=utf-8');
session_start();
require_once 'database.php';
require_once 'users.php';
require_once 'rate_limiter.php';

function log_security_event($reason, $target_script) {
    static $db_conn = null;
    if ($db_conn === null) {
        $db_conn = connectToDatabase();
    }
    if (!$db_conn) return;
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    $query = "INSERT INTO security_logs (ip_address, reason, target_script) VALUES (?, ?, ?)";
    $stmt = $db_conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("sss", $ip_address, $reason, $target_script);
        $stmt->execute();
        $stmt->close();
    }
}

$conn_check = connectToDatabase();
$ayar_sorgusu = $conn_check->query("SELECT ayar_degeri FROM ayarlar WHERE ayar_anahtari = 'cloudflare_turnstile_enabled'");
$sonuc = $ayar_sorgusu->fetch_assoc();
$cloudflare_etkin = ($sonuc && $sonuc['ayar_degeri'] == '1');
$conn_check->close();

$isAdmin = isset($_SESSION["admin_logged_in"]) && $_SESSION["admin_logged_in"] === true;

if (
    empty($_SESSION['csrf_token']) ||
    empty($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    log_security_event('Geçersiz CSRF token', basename($_SERVER['SCRIPT_NAME']));
    header('Location: error.php?msg=Güvenlik hatası.');
    exit;
}

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$conn_rl = connectToDatabase();
checkRateLimit($conn_rl, 'text_share', 20, 10);  
$conn_rl->close();
	
if ($cloudflare_etkin && !$isAdmin) {
    $script_name = basename($_SERVER['SCRIPT_NAME']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['cf-turnstile-response'])) {
        log_security_event('Geçersiz istek metodu veya eksik token', $script_name);
        header('Location: error.php?msg=Güvenlik hatası. Geçersiz istek.');
        exit;
    }
    $token = $_POST['cf-turnstile-response'];
    $secretKey = defined('TURNSTILE_SECRET_KEY') ? TURNSTILE_SECRET_KEY : '';
    $data = ['secret' => $secretKey, 'response' => $token, 'remoteip' => $_SERVER['REMOTE_ADDR']];
    $options = ['http' => ['header' => "Content-type: application/x-www-form-urlencoded\r\n", 'method' => 'POST', 'content' => http_build_query($data)]];
    $context  = stream_context_create($options);
    $result = file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $context);
    if ($result === FALSE) {
        log_security_event('Cloudflare API\'sine ulaşılamadı', $script_name);
        header("Location: error.php?msg=Güvenlik sunucusuna ulaşılamadı.");
        exit;
    }
    $response = json_decode($result, true);
    if (!isset($response['success']) || !$response['success']) {
        $error_codes = isset($response['error-codes']) ? implode(', ', $response['error-codes']) : 'yok';
        log_security_event('Başarısız doğrulama. Hata kodları: ' . $error_codes, $script_name);
        header("Location: error.php?msg=Bot doğrulaması başarısız oldu.");
        exit;
    }
}

function generateUniqueID($suffix = 'mtn', $len = 7){
    $letters = 'abcdefghijkmnopqrstuvwxyz';
    $digits  = '23456789';
    $chars = $letters . $digits;
    $id = '';
    for($i=0;$i<$len;$i++){ $id .= $chars[random_int(0, strlen($chars)-1)]; }
    if(!preg_match('/\d/',$id)){
        $pos = random_int(0, $len-1);
        $id[$pos] = $digits[random_int(0, strlen($digits)-1)];
    }
    return $id . $suffix;
}

if (isset($_POST["submit"])) {
    if (isset($_POST["textContent"]) && !empty($_POST["textContent"])) {
        $textContent = $_POST["textContent"];
        
        if (strlen($textContent) > 1500 * 1024) {
            header("Location: error.php?msg=Metin boyutu çok büyük.");
            exit;
        }
        
        $protectionStatus = isset($_POST['protectWithPassword']) ? (int)$_POST['protectWithPassword'] : 0;
        $passwordHash = null;
        if ($protectionStatus == 1) {
            if (!empty($_POST['textPassword'])) {
                $passwordHash = password_hash($_POST['textPassword'], PASSWORD_DEFAULT);
            } else {
                header("Location: error.php?msg=Şifre girilmedi.");
                exit;
            }
        } elseif ($protectionStatus == 2) {
            $passwordHash = 'E2EE';
        }

        $viewLimit = isset($_POST['viewLimit']) ? (int)$_POST['viewLimit'] : 0;
        if($viewLimit > 999) $viewLimit = 999;
        
        $expiryMinutes = isset($_POST['expiryMinutes']) ? (int)$_POST['expiryMinutes'] : 14400;
        
        $uniqueID = generateUniqueID();
        $dbConnection = connectToDatabase();
        $expireTime = date('Y-m-d H:i:s', strtotime("+ $expiryMinutes minutes"));
        $userId = isLoggedIn() ? $_SESSION['user_id'] : null;
        
        $query = "INSERT INTO texts (text_id, content, expire_time, is_protected, password, user_id, view_limit) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $dbConnection->prepare($query);
        $stmt->bind_param("sssisii", $uniqueID, $textContent, $expireTime, $protectionStatus, $passwordHash, $userId, $viewLimit);
        
        if ($stmt->execute()) {
            $redirectUrl = "result.php?type=text&id=$uniqueID";
            header("Location: $redirectUrl");
            exit;
        } else {
            header("Location: error.php?msg=Veritabanı hatası.");
            exit;
        }
        $stmt->close();
        $dbConnection->close();
    } else {
        header("Location: error.php?msg=Metin girin.");
        exit;
    }
} else {
    header("Location: index.php");
    exit;
}
?>