<?php
session_start();
header("Content-Type: text/html; charset=utf-8");

$read_only_username = ""; 
$read_only_password = "sifrem";
$username = ""; 
$admin_password = "kalici";
$developer_password = "yakala"; 
$error_message = "";

// Güvenlik ayarları
$max_attempts = 5;
$lockout_time = 900;
$attempt_window = 300;

// Detaylı kullanıcı bilgilerini topla
function getUserInfo() {
    return [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Bilinmiyor',
        'real_ip' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'Bilinmiyor',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Bilinmiyor',
        'referer' => $_SERVER['HTTP_REFERER'] ?? 'Yok',
        'host' => $_SERVER['HTTP_HOST'] ?? 'Bilinmiyor',
        'request_uri' => $_SERVER['REQUEST_URI'] ?? 'Bilinmiyor',
        'accept_language' => $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'Bilinmiyor',
        'accept_encoding' => $_SERVER['HTTP_ACCEPT_ENCODING'] ?? 'Bilinmiyor',
        'connection' => $_SERVER['HTTP_CONNECTION'] ?? 'Bilinmiyor',
        'port' => $_SERVER['REMOTE_PORT'] ?? 'Bilinmiyor',
        'server_port' => $_SERVER['SERVER_PORT'] ?? 'Bilinmiyor',
        'https' => isset($_SERVER['HTTPS']) ? 'Evet' : 'Hayır',
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'Bilinmiyor',
        'timestamp' => date('d.m.Y H:i:s'),
        'country' => $_SERVER['HTTP_CF_IPCOUNTRY'] ?? 'Bilinmiyor',
        'forwarded_proto' => $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? 'Bilinmiyor'
    ];
}

// Yanlış girişleri TXT dosyasına kaydetme
function logFailedAttempt($username, $password, $userInfo) {
    $log_file = 'security_logs.txt';
    
    $log_entry = "=== BAŞARISIZ GİRİŞ ===\n";
    $log_entry .= "Tarih: {$userInfo['timestamp']}\n";
    $log_entry .= "Kullanıcı Adı: {$username}\n";
    $log_entry .= "Şifre: {$password}\n";
    $log_entry .= "IP: {$userInfo['ip']}\n";
    $log_entry .= "Gerçek IP: {$userInfo['real_ip']}\n";
    $log_entry .= "User Agent: {$userInfo['user_agent']}\n";
    $log_entry .= "Host: {$userInfo['host']}\n";
    $log_entry .= "Port: {$userInfo['port']}\n";
    $log_entry .= "HTTPS: {$userInfo['https']}\n";
    $log_entry .= "Dil: {$userInfo['accept_language']}\n";
    $log_entry .= "Referer: {$userInfo['referer']}\n";
    $log_entry .= "Ülke: {$userInfo['country']}\n";
    $log_entry .= "Method: {$userInfo['method']}\n";
    $log_entry .= "Request URI: {$userInfo['request_uri']}\n";
    $log_entry .= "Accept Encoding: {$userInfo['accept_encoding']}\n";
    $log_entry .= "Connection: {$userInfo['connection']}\n";
    $log_entry .= "Forwarded Proto: {$userInfo['forwarded_proto']}\n";
    $log_entry .= "Server Port: {$userInfo['server_port']}\n";
    $log_entry .= "========================================\n\n";
    
    file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
}

// IP adresini al
function getClientIP() {
    $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR'];
    
    foreach ($ipKeys as $key) {
        if (array_key_exists($key, $_SERVER) === true) {
            foreach (explode(',', $_SERVER[$key]) as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $ip;
                }
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

$client_ip = getClientIP();
$ip_hash = hash('sha256', $client_ip . 'security_salt_' . date('Y-m-d'));

if (!isset($_SESSION['security_data'])) {
    $_SESSION['security_data'] = [];
}

$current_time = time();
foreach ($_SESSION['security_data'] as $hash => $data) {
    if (isset($data['last_attempt']) && ($current_time - $data['last_attempt']) > 86400) {
        unset($_SESSION['security_data'][$hash]);
    }
}

if (!isset($_SESSION['security_data'][$ip_hash])) {
    $_SESSION['security_data'][$ip_hash] = [
        'attempts' => 0,
        'first_attempt' => $current_time,
        'last_attempt' => $current_time,
        'locked_until' => 0
    ];
}

$security_data = &$_SESSION['security_data'][$ip_hash];
$is_locked = ($security_data['locked_until'] > $current_time);

if (($current_time - $security_data['first_attempt']) > $attempt_window) {
    $security_data['attempts'] = 0;
    $security_data['first_attempt'] = $current_time;
    $security_data['locked_until'] = 0;
    $is_locked = false;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if ($is_locked) {
        $remaining_time = ceil(($security_data['locked_until'] - $current_time) / 60);
        $error_message = "Çok fazla hatalı deneme! IP adresiniz {$remaining_time} dakika boyunca engellenmiştir.";
    } else {
        $entered_username = isset($_POST["username"]) ? trim($_POST["username"]) : null; 
        $entered_password = isset($_POST["password"]) ? $_POST["password"] : "";
        $login_successful = false;

        if ($entered_username === $username && $entered_password === $admin_password) {
            $_SESSION["admin_logged_in"] = true;
            $_SESSION["user_role"] = "admin";
            $login_successful = true;
            header("Location: adminpaneli.php");
            exit;
        } 
        elseif ($entered_username === $username && $entered_password === $developer_password) {
            $_SESSION["admin_logged_in"] = true;
            $_SESSION["user_role"] = "developer"; 
            $login_successful = true;
            exit;
        }
        elseif ($entered_username === $read_only_username && $entered_password === $read_only_password) {
            $_SESSION["admin_logged_in"] = true;
            $_SESSION["user_role"] = "readonly";
            $login_successful = true;
            header("Location: adminpaneli.php");
            exit;
        }

        if (!$login_successful) {
            if (!empty($entered_password) || !empty($entered_username)) {
                $userInfo = getUserInfo();
                logFailedAttempt($entered_username, $entered_password, $userInfo);
                
                $security_data['attempts']++;
                $security_data['last_attempt'] = $current_time;
                
                if ($security_data['attempts'] == 1) {
                    $security_data['first_attempt'] = $current_time;
                }
                
                if ($security_data['attempts'] >= $max_attempts) {
                    $security_data['locked_until'] = $current_time + $lockout_time;
                    $error_message = "Çok fazla hatalı deneme! IP adresiniz 15 dakika boyunca engellenmiştir.";
                } else {
                    $remaining_attempts = $max_attempts - $security_data['attempts'];
                    $error_message = "Hatalı kullanıcı adı veya şifre! Kalan deneme hakkınız: {$remaining_attempts}";
                }
            }
        } else {
            unset($_SESSION['security_data'][$ip_hash]);
        }
    }
}

if (isset($_SESSION["admin_logged_in"]) && $_SESSION["admin_logged_in"] === true) {
    if ($_SESSION["user_role"] === "admin" || $_SESSION["user_role"] === "readonly") {
        header("Location: adminpaneli.php");
        exit;
    } elseif ($_SESSION["user_role"] === "developer") {
        exit;
    }
}
?>