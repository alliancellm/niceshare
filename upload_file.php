<?php
header('Content-Type: text/html; charset=utf-8');
session_start();
require_once __DIR__ . '/app/database.php';
require_once __DIR__ . '/app/users.php';
require_once __DIR__ . '/app/rate_limiter.php';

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
checkRateLimit($conn_rl, 'file_upload', 10, 10);
$conn_rl->close();
	
date_default_timezone_set('Europe/Istanbul');
$uploadDir = 'uploads/';
if (!file_exists($uploadDir)) { mkdir($uploadDir, 0777, true); }

function generateSimpleFileName($suffix = 'dsy', $len = 7) {
    $letters = 'abcdefghijkmnopqrstuvwxyz';
    $digits  = '23456789';
    $chars   = $letters . $digits;
    $id = '';
    for ($i = 0; $i < $len; $i++) { $id .= $chars[random_int(0, strlen($chars) - 1)]; }
    if (!preg_match('/\d/', $id)) {
        $pos = random_int(0, $len - 1);
        $id[$pos] = $digits[random_int(0, strlen($digits) - 1)];
    }
    return $id . $suffix;
}

if (isset($_POST["submit"])) {
    if (isset($_FILES["fileToUpload"])) {
        $files = $_FILES["fileToUpload"];
        
        $isFileArray = is_array($files['name']);
        $fileCount = $isFileArray ? count($files['name']) : 1;
        
        $protectionStatus = isset($_POST['protectWithPassword']) ? (int)$_POST['protectWithPassword'] : 0;
        $passwordHash = null;
        if ($protectionStatus == 1) {
            if (!empty($_POST['filePassword'])) {
                $passwordHash = password_hash($_POST['filePassword'], PASSWORD_DEFAULT);
            } else {
                header("Location: error.php?msg=Şifre girilmedi.");
                exit;
            }
        } elseif ($protectionStatus == 2) {
            $passwordHash = 'E2EE';
        }

        $viewLimit = isset($_POST['viewLimit']) ? (int)$_POST['viewLimit'] : 0;
        if($viewLimit > 999) $viewLimit = 999;
        
        $expiryMinutes = isset($_POST['expiryMinutes']) ? (int)$_POST['expiryMinutes'] : 10080;
        $uniqueID = generateSimpleFileName();
        $dbConnection = connectToDatabase();
        $userId = isLoggedIn() ? $_SESSION['user_id'] : null;

        $finalFilePath = "";
        $finalOriginalName = "";
        $finalFileType = "";

        if ($fileCount > 1) {
            $zip = new ZipArchive();
            $zipFileName = $uniqueID . ".zip";
            $zipFilePath = $uploadDir . $zipFileName;
            
            if ($zip->open($zipFilePath, ZipArchive::CREATE) === TRUE) {
                for ($i = 0; $i < $fileCount; $i++) {
                    if ($files['error'][$i] == 0) {
                        $zip->addFile($files['tmp_name'][$i], $files['name'][$i]);
                    }
                }
                $zip->close();
                
                $finalFilePath = $zipFilePath;
                $finalOriginalName = "Dosya_Paketi_" . $uniqueID . ".zip";
                $finalFileType = "application/zip";
            } else {
                header("Location: error.php?msg=ZIP oluşturulamadı.");
                exit;
            }
        } else {
            $fileName = $isFileArray ? $files["name"][0] : $files["name"];
            $fileType = $isFileArray ? $files["type"][0] : $files["type"];
            $fileTmpName = $isFileArray ? $files["tmp_name"][0] : $files["tmp_name"];
            $fileError = $isFileArray ? $files["error"][0] : $files["error"];
            $fileSize = $isFileArray ? $files["size"][0] : $files["size"];

            if ($fileError != 0) {
                header("Location: error.php?msg=Dosya yüklenirken hata.");
                exit;
            }

            $maxUploadMb = 10;
            $maxRes = $dbConnection->query("SELECT ayar_degeri FROM ayarlar WHERE ayar_anahtari = 'max_upload_mb'");
            if ($maxRes && ($maxRow = $maxRes->fetch_assoc())) {
                $cfgMb = (int)$maxRow['ayar_degeri'];
                if ($cfgMb >= 1 && $cfgMb <= 135) {
                    $maxUploadMb = $cfgMb;
                }
            }
            if ($fileSize > $maxUploadMb * 1024 * 1024) {
                header("Location: error.php?msg=" . urlencode("Dosya boyutu sınırı ({$maxUploadMb} MB) aşıldı."));
                exit;
            }

            $blockedExtensions = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'htaccess', 'shtml', 'cgi', 'pl', 'jsp', 'asp', 'aspx', 'sh', 'bat', 'exe'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if ($fileExtension === 'enc') {
                $parts = explode('.', $fileName);
                if (count($parts) > 2) $fileExtension = strtolower($parts[count($parts) - 2]);
                else $fileExtension = 'txt';
            }
            $fileExtension = preg_replace('/[^a-z0-9]/', '', $fileExtension);
            if ($fileExtension === '' || in_array($fileExtension, $blockedExtensions, true)) {
                header("Location: error.php?msg=Bu dosya türü güvenlik nedeniyle engellenmiştir.");
                exit;
            }

            $newFileName = $uniqueID . "." . $fileExtension . ($protectionStatus == 2 ? ".enc" : "");
            $finalFilePath = $uploadDir . $newFileName;
            $finalOriginalName = $fileName;
            $finalFileType = $fileType;

            if (!move_uploaded_file($fileTmpName, $finalFilePath)) {
                header("Location: error.php?msg=Dosya kaydedilemedi.");
                exit;
            }
        }

        $expireTime = date('Y-m-d H:i:s', strtotime("+ $expiryMinutes minutes"));
        $query = "INSERT INTO files (file_id, original_name, file_path, expire_time, file_type, is_protected, password, user_id, view_limit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $dbConnection->prepare($query);
        $stmt->bind_param("sssssisii", $uniqueID, $finalOriginalName, $finalFilePath, $expireTime, $finalFileType, $protectionStatus, $passwordHash, $userId, $viewLimit);

        if ($stmt->execute()) {
            $redirectUrl = "result.php?type=file&id=$uniqueID";
            header("Location: $redirectUrl");
            exit;
        } else {
            if (file_exists($finalFilePath)) unlink($finalFilePath);
            header("Location: error.php?msg=Veritabanı hatası.");
            exit;
        }
        $stmt->close();
        mysqli_close($dbConnection);

    } else {
        header("Location: error.php?msg=Dosya seçilmedi.");
        exit;
    }
} else {
    header("Location: index.php");
    exit;
}
?>