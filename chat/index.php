<?php

require __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/db.php';

try {
    $pdo = db_pdo();
} catch (Throwable $e) {
    http_response_code(503);
    die("Veritabanı bağlantısı kurulamadı.");
}

function get_ip()
{
    return $_SERVER["HTTP_CF_CONNECTING_IP"] ??
        ($_SERVER["HTTP_X_FORWARDED_FOR"] ??
            ($_SERVER["REMOTE_ADDR"] ?? "127.0.0.1"));
}

function encrypt_msg($text)
{
    $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length("aes-256-cbc"));
    $encrypted = openssl_encrypt($text, "aes-256-cbc", SECRET_KEY, 0, $iv);
    return base64_encode($encrypted . "::" . $iv);
}

function decrypt_msg($text)
{
    $data = base64_decode($text);
    if (strpos($data, "::") === false) {
        return $text;
    }
    [$encrypted_data, $iv] = explode("::", $data, 2);
    return openssl_decrypt($encrypted_data, "aes-256-cbc", SECRET_KEY, 0, $iv);
}

if (
    isset($_SESSION["chat"]["user_agent"]) &&
    $_SESSION["chat"]["user_agent"] !== ($_SERVER["HTTP_USER_AGENT"] ?? "")
) {
    unset($_SESSION["chat"]);
    unset($_SESSION["verified"]);
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function verify_csrf($token)
{
    return hash_equals($_SESSION["csrf_token"], $token);
}

if (empty($_SESSION["challenge"])) {
    $_SESSION["challenge"] = bin2hex(random_bytes(16));
}

if (isset($_GET["api"])) {
    $apiName = $_GET["api"] ?? "";
    header("Content-Type: application/json");

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        exit(json_encode(["status" => "error"]));
    }

    $raw = json_decode(file_get_contents("php://input"), true) ?: $_POST;

    if (!isset($raw["csrf_token"]) || !verify_csrf($raw["csrf_token"])) {
        exit(json_encode(["status" => "error", "msg" => "CSRF Token Invalid"]));
    }

    $ip = get_ip();

    if ($apiName === "verify") {
        if (empty($_SESSION["challenge"]) || !isset($raw["proof"])) {
            exit(json_encode(["status" => "error"]));
        }

        $expected = base64_encode(
            strrev($_SESSION["challenge"]) .
                ($_SERVER["HTTP_USER_AGENT"] ?? ""),
        );

        if (hash_equals($expected, $raw["proof"])) {
            $_SESSION["verified"] = true;
            unset($_SESSION["challenge"]);
            exit(json_encode(["status" => "ok"]));
        }

        unset($_SESSION["challenge"]);
        exit(json_encode(["status" => "error"]));
    }

    if (empty($_SESSION["verified"])) {
        http_response_code(403);
        exit(
            json_encode([
                "status" => "blocked",
                "msg" => "Verification required",
            ])
        );
    }

    if ($apiName === "logout") {
        unset($_SESSION["chat"]);
        unset($_SESSION["verified"]);
        exit(json_encode(["status" => "success"]));
    }

    if ($apiName === "upload_share") {
        if (!isset($_SESSION["chat"]["user_id"])) {
            exit(json_encode(["status" => "error", "msg" => "Oturum gerekli."]));
        }
        if (empty($_FILES["file"]) || $_FILES["file"]["error"] !== UPLOAD_ERR_OK) {
            exit(json_encode(["status" => "error", "msg" => "Dosya yüklenemedi."]));
        }

        $origName = basename((string)$_FILES["file"]["name"]);
        $fileSize = (int)$_FILES["file"]["size"];
        $fileType = (string)($_FILES["file"]["type"] ?: "application/octet-stream");
        $maxMb = function_exists("ns_max_upload_mb") ? ns_max_upload_mb() : 10;
        if ($fileSize <= 0 || $fileSize > $maxMb * 1024 * 1024) {
            exit(json_encode(["status" => "error", "msg" => "Dosya boyutu sınırı ({$maxMb} MB) aşıldı."]));
        }

        $blockedExt = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'htaccess', 'shtml', 'cgi', 'pl', 'jsp', 'asp', 'aspx', 'sh', 'bat', 'exe'];
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($origName, PATHINFO_EXTENSION)));
        if ($ext === '' || in_array($ext, $blockedExt, true)) {
            exit(json_encode(["status" => "error", "msg" => "Bu dosya türü güvenlik nedeniyle engellendi."]));
        }

        $letters = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $chars = $letters . $digits;
        $uid = '';
        for ($i = 0; $i < 7; $i++) {
            $uid .= $chars[random_int(0, strlen($chars) - 1)];
        }
        if (!preg_match('/\d/', $uid)) {
            $uid[random_int(0, 6)] = $digits[random_int(0, strlen($digits) - 1)];
        }
        $fileId = $uid . 'dsy';

        $uploadDirRel = 'uploads';
        $uploadDirAbs = dirname(__DIR__) . '/uploads';
        if (!is_dir($uploadDirAbs)) {
            @mkdir($uploadDirAbs, 0775, true);
        }
        if (!is_writable($uploadDirAbs)) {
            $uploadDirRel = 'data/uploads';
            $uploadDirAbs = dirname(__DIR__) . '/data/uploads';
            if (!is_dir($uploadDirAbs)) {
                @mkdir($uploadDirAbs, 0770, true);
            }
        }
        $relPath = $uploadDirRel . '/' . $fileId . '.' . $ext;
        $absPath = dirname(__DIR__) . '/' . $relPath;
        if (!move_uploaded_file($_FILES["file"]["tmp_name"], $absPath)) {
            exit(json_encode(["status" => "error", "msg" => "Dosya sunucuya kaydedilemedi."]));
        }

        $expireTime = date('Y-m-d H:i:s', strtotime('+7 days'));
        $pdo->prepare(
            "INSERT INTO files (file_id, original_name, file_path, file_type, expire_time, is_protected, view_limit) VALUES (?, ?, ?, ?, ?, 0, 0)"
        )->execute([$fileId, $origName, $relPath, $fileType, $expireTime]);

        $sender_id = $_SESSION["chat"]["user_id"];
        $receiver_id = (int)($raw["receiver_id"] ?? 0);
        $safeOrig = str_replace(['|', '[', ']'], '', $origName);
        $payload = htmlspecialchars("[SHARE_FILE|{$fileId}|{$safeOrig}]", ENT_QUOTES, "UTF-8");
        $enc = encrypt_msg($payload);

        if ($receiver_id === 0) {
            $pdo->prepare("INSERT INTO chat_public_messages (sender_id,message) VALUES (?,?)")->execute([$sender_id, $enc]);
        } else {
            $pdo->prepare("INSERT INTO chat_private_messages (sender_id,receiver_id,message) VALUES (?,?,?)")->execute([$sender_id, $receiver_id, $enc]);
        }

        exit(json_encode(["status" => "success", "file_id" => $fileId, "name" => $origName]));
    }

    if ($apiName === "auth") {
        $action = $raw["action"] ?? "";
        $username = trim($raw["username"] ?? "");
        $password = $raw["password"] ?? "";

        if ($username === "" || $password === "") {
            exit(
                json_encode([
                    "status" => "error",
                    "msg" => "Boş alan bırakmayın",
                ])
            );
        }

        if ($action === "register") {
            $tenMinAgo = date("Y-m-d H:i:s", time() - 600);
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM chat_ip_logs WHERE ip_address = ? AND action_type = 'register' AND created_at > ?",
            );
            $stmt->execute([$ip, $tenMinAgo]);
            if ($stmt->fetchColumn() >= 5) {
                exit(
                    json_encode(["status" => "error", "msg" => "Limit aşıldı"])
                );
            }

            $stmt = $pdo->prepare(
                "SELECT id FROM chat_users WHERE username = ?",
            );
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                exit(
                    json_encode([
                        "status" => "error",
                        "msg" => "Kullanıcı adı alınmış",
                    ])
                );
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $pdo->prepare(
                "INSERT INTO chat_users (username,password) VALUES (?,?)",
            )->execute([$username, $hash]);
            $pdo->prepare(
                "INSERT INTO chat_ip_logs (ip_address,action_type) VALUES (?, 'register')",
            )->execute([$ip]);

            exit(
                json_encode(["status" => "success", "msg" => "Kayıt başarılı"])
            );
        }

        if ($action === "login") {
            $fifteenMinAgo = date("Y-m-d H:i:s", time() - 900);
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM chat_ip_logs WHERE ip_address = ? AND action_type = 'failed_login' AND created_at > ?",
            );
            $stmt->execute([$ip, $fifteenMinAgo]);
            if ($stmt->fetchColumn() >= 5) {
                exit(
                    json_encode(["status" => "error", "msg" => "Limit aşıldı"])
                );
            }

            $stmt = $pdo->prepare(
                "SELECT id,password FROM chat_users WHERE username = ?",
            );
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user["password"])) {
                session_regenerate_id(true);
                $_SESSION["chat"] = [
                    "user_id" => $user["id"],
                    "username" => $username,
                    "user_agent" => $_SERVER["HTTP_USER_AGENT"] ?? "",
                ];
                exit(json_encode(["status" => "success"]));
            }

            $pdo->prepare(
                "INSERT INTO chat_ip_logs (ip_address,action_type) VALUES (?, 'failed_login')",
            )->execute([$ip]);
            exit(json_encode(["status" => "error", "msg" => "Hatalı giriş"]));
        }
    }

    if ($apiName === "send") {
        if (!isset($_SESSION["chat"]["user_id"])) {
            exit();
        }

        $sender_id = $_SESSION["chat"]["user_id"];
        $receiver_id = (int) ($raw["receiver_id"] ?? 0);
        $message = trim($raw["message"] ?? "");

        if ($message === "") {
            exit();
        }

        $message = htmlspecialchars($message, ENT_QUOTES, "UTF-8");
        $enc = encrypt_msg($message);

        if ($receiver_id === 0) {
            $pdo->prepare(
                "INSERT INTO chat_public_messages (sender_id,message) VALUES (?,?)",
            )->execute([$sender_id, $enc]);
        } else {
            $pdo->prepare(
                "INSERT INTO chat_private_messages (sender_id,receiver_id,message) VALUES (?,?,?)",
            )->execute([$sender_id, $receiver_id, $enc]);
        }

        exit(json_encode(["status" => "success"]));
    }

    if ($apiName === "upload_share") {
        if (!isset($_SESSION["chat"]["user_id"])) {
            exit(json_encode(["status" => "error", "msg" => "Oturum gerekli."]));
        }
        if (empty($_FILES["file"]) || $_FILES["file"]["error"] !== UPLOAD_ERR_OK) {
            exit(json_encode(["status" => "error", "msg" => "Dosya yüklenemedi."]));
        }

        $origName = basename((string)$_FILES["file"]["name"]);
        $fileSize = (int)$_FILES["file"]["size"];
        $fileType = (string)($_FILES["file"]["type"] ?: "application/octet-stream");
        $maxMb = function_exists("ns_max_upload_mb") ? ns_max_upload_mb() : 10;
        if ($fileSize <= 0 || $fileSize > $maxMb * 1024 * 1024) {
            exit(json_encode(["status" => "error", "msg" => "Dosya boyutu sınırı ({$maxMb} MB) aşıldı."]));
        }

        $blockedExt = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'htaccess', 'shtml', 'cgi', 'pl', 'jsp', 'asp', 'aspx', 'sh', 'bat', 'exe'];
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($origName, PATHINFO_EXTENSION)));
        if ($ext === '' || in_array($ext, $blockedExt, true)) {
            exit(json_encode(["status" => "error", "msg" => "Bu dosya türü güvenlik nedeniyle engellendi."]));
        }

        $letters = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $chars = $letters . $digits;
        $uid = '';
        for ($i = 0; $i < 7; $i++) {
            $uid .= $chars[random_int(0, strlen($chars) - 1)];
        }
        if (!preg_match('/\d/', $uid)) {
            $uid[random_int(0, 6)] = $digits[random_int(0, strlen($digits) - 1)];
        }
        $fileId = $uid . 'dsy';

        $uploadDirRel = 'uploads';
        $uploadDirAbs = dirname(__DIR__) . '/uploads';
        if (!is_dir($uploadDirAbs)) {
            @mkdir($uploadDirAbs, 0775, true);
        }
        if (!is_writable($uploadDirAbs)) {
            $uploadDirRel = 'data/uploads';
            $uploadDirAbs = dirname(__DIR__) . '/data/uploads';
            if (!is_dir($uploadDirAbs)) {
                @mkdir($uploadDirAbs, 0770, true);
            }
        }
        $relPath = $uploadDirRel . '/' . $fileId . '.' . $ext;
        $absPath = dirname(__DIR__) . '/' . $relPath;
        if (!move_uploaded_file($_FILES["file"]["tmp_name"], $absPath)) {
            exit(json_encode(["status" => "error", "msg" => "Dosya sunucuya kaydedilemedi."]));
        }

        $expireTime = date('Y-m-d H:i:s', strtotime('+7 days'));
        $pdo->prepare(
            "INSERT INTO files (file_id, original_name, file_path, file_type, expire_time, is_protected, view_limit) VALUES (?, ?, ?, ?, ?, 0, 0)"
        )->execute([$fileId, $origName, $relPath, $fileType, $expireTime]);

        $sender_id = $_SESSION["chat"]["user_id"];
        $receiver_id = (int)($raw["receiver_id"] ?? 0);
        $safeOrig = str_replace(['|', '[', ']'], '', $origName);
        $payload = htmlspecialchars("[SHARE_FILE|{$fileId}|{$safeOrig}]", ENT_QUOTES, "UTF-8");
        $enc = encrypt_msg($payload);

        if ($receiver_id === 0) {
            $pdo->prepare("INSERT INTO chat_public_messages (sender_id,message) VALUES (?,?)")->execute([$sender_id, $enc]);
        } else {
            $pdo->prepare("INSERT INTO chat_private_messages (sender_id,receiver_id,message) VALUES (?,?,?)")->execute([$sender_id, $receiver_id, $enc]);
        }

        exit(json_encode(["status" => "success", "file_id" => $fileId, "name" => $origName]));
    }

    if ($apiName === "sync") {
        if (!isset($_SESSION["chat"]["user_id"])) {
            exit();
        }

        $user_id = $_SESSION["chat"]["user_id"];
        $chat_user_id = (int) ($raw["chat_user_id"] ?? 0);
        $last_msg_id = (int) ($raw["last_msg_id"] ?? 0);

        $nowStr = date("Y-m-d H:i:s");
        $onlineThreshold = date("Y-m-d H:i:s", time() - 10);
        $pdo->prepare(
            "UPDATE chat_users SET last_seen = ? WHERE id = ?",
        )->execute([$nowStr, $user_id]);

        $stmt = $pdo->prepare(
            "SELECT id, username, CASE WHEN last_seen > ? THEN 1 ELSE 0 END AS is_online FROM chat_users WHERE id != ? ORDER BY is_online DESC, username ASC",
        );
        $stmt->execute([$onlineThreshold, $user_id]);
        $users = $stmt->fetchAll();

        $messages = [];
        if ($chat_user_id === 0) {
            $stmt = $pdo->prepare(
                "SELECT m.id, m.sender_id, u.username as sender_name, m.message FROM chat_public_messages m LEFT JOIN chat_users u ON m.sender_id = u.id WHERE m.id > ? ORDER BY m.id ASC",
            );
            $stmt->execute([$last_msg_id]);
            $messages = $stmt->fetchAll();
        } else {
            $stmt = $pdo->prepare(
                "SELECT id, sender_id, message FROM chat_private_messages WHERE id > ? AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)) ORDER BY id ASC",
            );
            $stmt->execute([
                $last_msg_id,
                $user_id,
                $chat_user_id,
                $chat_user_id,
                $user_id,
            ]);
            $messages = $stmt->fetchAll();
        }

        foreach ($messages as &$msg) {
            $msg["message"] = decrypt_msg($msg["message"]);
        }

        exit(
            json_encode([
                "status" => "success",
                "users" => $users,
                "messages" => $messages,
            ])
        );
    }

    exit();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<meta name="csrf-token" content="<?= $_SESSION["csrf_token"] ?? "" ?>">
<title>NiceShare · Sohbet</title>
<link rel="stylesheet" href="../assets/niceshare.css?v=3">
<link rel="icon" type="image/png" href="../fotolar/logo.webp">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="apple-touch-icon" href="../fotolar/logo.webp">
<style>
    html,body{ height:100%; height:100dvh; overflow:hidden; }
    body{ background:var(--bg); }
    :root{
      --brass:#c68a3d;
      --brass-hi:#e7ab5f;
      --seal:#a13f34;
      --seal-hi:#c65648;
      --ok:#6f9c76;
      --radius:16px;
      --radius-sm:10px;
      --font-display:'Fraunces', ui-serif, Georgia, serif;
      --font-body:'Public Sans', ui-sans-serif, system-ui, sans-serif;
      --font-mono:'JetBrains Mono', ui-monospace, monospace;
    }

    html.dark{
      --bg:#0f131a;
      --bg-2:#0b0e13;
      --surface:#171d26;
      --surface-2:#1e2530;
      --text:#efe8d6;
      --text-dim:#9c9686;
      --line:rgba(239,232,214,0.12);
      --line-strong:rgba(239,232,214,0.22);
      --shadow:0 18px 40px -18px rgba(0,0,0,0.65);
    }
    html.light{
      --bg:#f3efe4;
      --bg-2:#eae4d3;
      --surface:#fffdf8;
      --surface-2:#f7f2e6;
      --text:#181410;
      --text-dim:#6f6a5b;
      --line:rgba(24,20,16,0.12);
      --line-strong:rgba(24,20,16,0.22);
      --shadow:0 18px 40px -18px rgba(24,20,16,0.25);
    }

    /* ---------- Auth / gate page ---------- */
    .gate-page{ height:100%; display:flex; align-items:center; justify-content:center; flex-direction:column; padding:20px; }
    .gate-mark{ text-align:center; margin-bottom:30px; }
    .gate-mark .eyebrow{ justify-content:center; }
    .gate-mark h1{ font-size:clamp(38px,9vw,64px); font-weight:600; margin-top:10px; }
    .auth-form-box{ width:100%; max-width:380px; }
    .auth-input-row{ display:flex; flex-direction:column; gap:12px; margin-bottom:18px; }
    .auth-btns{ display:flex; gap:10px; }
    .btn-ink{ flex:1; height:46px; }
    .btn-outline{ flex:1; height:46px; }
    .auth-feedback{ margin-top:14px; font-family:var(--font-mono); font-size:11.5px; text-align:center; min-height:16px; color:var(--text-dim); }
    .auth-disclaimer{ margin-top:16px; text-align:center; font-size:12px; color:var(--text-dim); line-height:1.6; }

    .loader-box{ height:100%; display:flex; align-items:center; justify-content:center; flex-direction:column; font-family:var(--font-mono); font-size:12.5px; letter-spacing:1.5px; color:var(--text-dim); gap:14px; text-align:center; }

    /* ---------- Chat app shell ---------- */
    .app{ display:flex; flex-direction:row; height:100%; height:100dvh; width:100%; overflow:hidden; }

    .sidebar{ width:290px; flex-shrink:0; display:flex; flex-direction:column; border-right:1px solid var(--line); background:var(--surface); z-index:1000; }
    .sidebar-brand{ padding:20px 20px 16px; border-bottom:1px solid var(--line); display:flex; align-items:center; gap:10px; }
    .sidebar-brand .brand-name{ font-family:var(--font-display); font-weight:600; font-size:22px; }
    .sidebar-users{ flex:1; overflow-y:auto; display:flex; flex-direction:column; padding:10px; gap:6px; }

    .user-item{ display:flex; align-items:center; justify-content:space-between; padding:12px 14px; cursor:pointer; border-radius:12px; border:1px solid transparent; transition:background .15s ease, border-color .15s ease; }
    .user-item:hover{ background:var(--surface-2); }
    .user-item.active{ background:var(--brass); border-color:var(--brass); }
    .user-item.active .username, .user-item.active .status-text{ color:#1a1206; }
    .user-item-info{ display:flex; align-items:center; gap:10px; }
    .status-dot{ width:7px; height:7px; border-radius:50%; flex-shrink:0; }
    .status-dot.on{ background:var(--ok); box-shadow:0 0 0 3px color-mix(in srgb, var(--ok) 25%, transparent); }
    .status-dot.off{ background:var(--text-dim); }
    .username{ font-family:var(--font-mono); font-size:13px; font-weight:600; }
    .status-text{ font-family:var(--font-mono); font-size:10px; letter-spacing:.06em; text-transform:uppercase; }
    .on-text{ color:var(--ok); } .off-text{ color:var(--text-dim); }
    .user-item.active .on-text, .user-item.active .off-text{ color:#3a2f18; }

    .sidebar-me{ padding:16px 20px; border-top:1px solid var(--line); display:flex; align-items:center; justify-content:space-between; }
    .me-name{ font-family:var(--font-mono); font-size:13px; color:var(--text); }
    .me-name small{ font-size:9px; letter-spacing:.14em; text-transform:uppercase; color:var(--text-dim); display:block; margin-bottom:3px; font-family:var(--font-body); }
    .logout-link{ font-family:var(--font-body); font-size:11px; font-weight:700; letter-spacing:.04em; color:var(--text-dim); padding:6px 10px; border:1px solid var(--line-strong); border-radius:999px; cursor:pointer; transition:all .15s ease; }
    .logout-link:hover{ border-color:var(--seal); color:var(--seal); }

    .chat-col{ flex:1; display:flex; flex-direction:column; overflow:hidden; height:100%; }
    .chat-strip{ display:flex; align-items:center; padding:16px 26px; border-bottom:1px solid var(--line); background:var(--bg); flex-shrink:0; gap:14px; }
    .chat-strip-title{ font-family:var(--font-display); font-size:21px; font-weight:600; }
    .chat-strip-meta{ font-family:var(--font-mono); font-size:10.5px; letter-spacing:.06em; text-transform:uppercase; color:var(--brass); }

    .menu-btn{ display:none; background:var(--surface); border:1px solid var(--line); border-radius:10px; cursor:pointer; padding:0; align-items:center; justify-content:center; width:38px; height:38px; }
    .line{ fill:none; stroke:var(--text); stroke-width:6; stroke-linecap:round; transition:stroke-dasharray 400ms cubic-bezier(0.16,1,0.3,1), stroke-dashoffset 400ms cubic-bezier(0.16,1,0.3,1); }
    .line-top{ stroke-dasharray:60 207; } .line-middle{ stroke-dasharray:60 60; } .line-bottom{ stroke-dasharray:60 207; }
    .menu-btn.active .line-top{ stroke-dasharray:90 207; stroke-dashoffset:-134; }
    .menu-btn.active .line-middle{ stroke-dasharray:1 60; stroke-dashoffset:-30; opacity:0; }
    .menu-btn.active .line-bottom{ stroke-dasharray:90 207; stroke-dashoffset:-134; }

    .messages{ flex:1; overflow-y:auto; padding:26px; display:flex; flex-direction:column; gap:14px; background:
        radial-gradient(circle at 1px 1px, var(--line) 1px, transparent 0) 0 0/22px 22px; }
    .msg-row{ display:flex; flex-direction:column; animation:msgIn .18s ease both; max-width:640px; }
    @keyframes msgIn{ from{ opacity:0; transform:translateY(6px);} to{ opacity:1; transform:translateY(0);} }
    .msg-row.me{ align-items:flex-end; align-self:flex-end; }
    .msg-row.them{ align-items:flex-start; align-self:flex-start; }
    .msg-who{ font-family:var(--font-mono); font-size:10px; letter-spacing:.08em; text-transform:uppercase; color:var(--text-dim); margin-bottom:5px; padding:0 4px; }
    .msg-bubble{ max-width:100%; padding:12px 16px; font-family:var(--font-body); font-size:14.5px; line-height:1.55; word-break:break-word; border-radius:14px; }
    .msg-row.me .msg-bubble{ background:var(--brass); color:#1a1206; border-bottom-right-radius:4px; }
    .msg-row.them .msg-bubble{ background:var(--surface); color:var(--text); border:1px solid var(--line); border-bottom-left-radius:4px; }

    .input-bar{ display:flex; align-items:stretch; border-top:1px solid var(--line); flex-shrink:0; background:var(--surface); margin:14px 26px 20px; border-radius:999px; box-shadow:var(--shadow); overflow:hidden; }
    .input-prefix{ display:flex; align-items:center; padding:0 18px; font-family:var(--font-mono); font-size:16px; color:var(--brass); flex-shrink:0; user-select:none; }
    .input-bar input{ flex:1; padding:10px 8px; font-family:var(--font-body); font-size:15px; color:var(--text); background:transparent; border:none; outline:none; }
    .send-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 8px 16px;
      border-radius: 31px;
      border: none;
      background:var(--brass); color:#1a1206;
      font-weight: 500;
      cursor: pointer;
      transition: background-color 0.2s ease;
    }

    .send-btn:hover {
      background-color:#aa732f;
    }

    .send-btn:hover .send-icon {
      transform: translate(2px, -2px) rotate(-5deg);
    }

    .send-icon {
      transition: transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1);
    }

    .toast{ display:none; position:fixed; bottom:90px; left:50%; transform:translateX(-50%); background:var(--seal); color:#fff; font-family:var(--font-body); font-size:12px; font-weight:700; padding:11px 20px; border-radius:999px; z-index:999; white-space:nowrap; box-shadow:var(--shadow); }
    .overlay{ position:fixed; inset:0; background:rgba(10,8,4,0.55); z-index:999; backdrop-filter:blur(2px); opacity:0; pointer-events:none; transition:opacity .4s cubic-bezier(0.16,1,0.3,1); }
    .overlay.open{ opacity:1; pointer-events:auto; }

    .chat-strip-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      width: 100%;
    }

    .back-btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 12px;
      border-radius: 6px;
      border: 1px solid rgba(0, 0, 0, 0.15);
      background: transparent;
      color: inherit;
      font-size: 13px;
      font-weight: 500;
      cursor: pointer;
      transition: background-color 0.2s ease, transform 0.1s ease;
    }

    .back-btn:hover {
      background-color: rgba(0, 0, 0, 0.05);
    }

    .back-btn:active {
      transform: scale(0.96);
    }

    .chat-col{ min-height:0; }
    .messages{ min-height:0; }
    .sidebar-users{ min-height:0; }
    .chat-strip{ flex-shrink:0; }
    .input-bar{ flex-shrink:0; }
    .sidebar-me{ flex-shrink:0; }
    .sidebar-brand{ flex-shrink:0; }
    .input-bar:focus-within{
      box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent), var(--shadow);
    }
    @media (max-width:768px){
        .menu-btn{ display:flex; }
        .sidebar{ position:fixed; left:0; transform:translateX(-100%); top:0; bottom:0; width:82%; max-width:300px; transition:transform .4s cubic-bezier(0.16,1,0.3,1); box-shadow:4px 0 20px rgba(0,0,0,.25); }
        .sidebar.open{ transform:translateX(0); }
        .chat-col{ width:100%; }
        .messages{ padding:16px; }
        .msg-bubble{ font-size:14px; }
        .chat-strip{ padding:12px 16px; }
        .chat-strip-title{ font-size:19px; }
        .input-bar{ margin:10px 12px 14px; }
    }

</style>
</head>
<body>

    <div id="preloader">
        <div class="logo-box">
            <div class="shimmer"></div>
            <img src="/fotolar/logo.webp" alt="Logo" class="loader-logo">
        </div>
    </div>

<noscript>
    <div style="background:var(--seal); color:#fff; text-align:center; padding:20px; font-family:'JetBrains Mono', monospace;">
        HATA: SİTEYİ GÖRÜNTÜLEMEK İÇİN JAVASCRIPT AKTİF OLMALIDIR. BOT KORUMASI DEVREDE.
    </div>
</noscript>

<?php if (empty($_SESSION["verified"])): ?>
    <div class="loader-box" id="sec-loader">
        <svg width="34" height="34" viewBox="0 0 50 50" stroke="var(--brass)">
            <circle cx="25" cy="25" r="20" fill="none" stroke-width="4" stroke-dasharray="30 30">
                <animateTransform attributeName="transform" type="rotate" from="0 25 25" to="360 25 25" dur="1s" repeatCount="indefinite"/>
            </circle>
        </svg>
        <span>GÜVENLİK KONTROLÜ SAĞLANIYOR…</span>
    </div>
    <script>
        (async function () {
            try {
                const challenge = "<?= $_SESSION["challenge"] ?? "" ?>";
                const meta = document.querySelector('meta[name="csrf-token"]');
                const csrf = meta ? meta.getAttribute('content') : '';
                const proof = btoa(challenge.split("").reverse().join("") + navigator.userAgent);

                const res = await fetch("?api=verify", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ csrf_token: csrf, proof: proof })
                });
                const data = await res.json();

                if (data.status === "ok") {
                    location.reload();
                } else {
                    document.getElementById('sec-loader').innerHTML = '<span style="color:var(--seal);">DOĞRULAMA BAŞARISIZ. LÜTFEN SAYFAYI YENİLEYİN.</span>';
                }
            } catch (e) {
                document.getElementById('sec-loader').innerHTML = '<span style="color:var(--seal);">SUNUCU BAĞLANTISI KOPTU. SAYFAYI YENİLEYİN.</span>';
            }
        })();
    </script>
<?php else: ?>

    <?php if (!isset($_SESSION["chat"]["user_id"])): ?>
    <div class="gate-page">
        <div class="gate-mark">
            <span class="eyebrow">Özel Hat &middot; Uçtan Şifreli</span>
            <h1>NiceShare</h1>
        </div>
        <div class="ticket auth-form-box" style="padding:28px;">
            <form id="auth-form">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION[
                    "csrf_token"
                ] ?>">
                <div class="auth-input-row">
                    <div class="field-float">
                        <input class="input" type="text" name="username" id="f-username" placeholder=" " required minlength="3" maxlength="15" autocomplete="off">
                        <label for="f-username">kullanıcı adı</label>
                    </div>
                    <div class="field-float">
                        <input class="input" type="password" name="password" id="f-password" placeholder=" " required>
                        <label for="f-password">şifre</label>
                    </div>
                </div>
                <div class="auth-btns">
                    <button type="button" class="btn btn-brass btn-ink" onclick="submitAuth('login')">Giriş Yap</button>
                    <button type="button" class="btn btn-ghost btn-outline" onclick="submitAuth('register')">Kayıt Ol</button>
                </div>
                <p class="auth-disclaimer">Bu sohbet, NiceShare veya geliştiricileriyle bağlantılı değildir. NiceShare'e özel <b>ADMIN</b> hesabı kullanılır. Paylaştığınız mesajların tüm sorumluluğu size aittir.</p>
            </form>
            <div style="text-align:center; margin-top:24px; border-top:1px solid var(--line); padding-top:16px;">
                <a href="../index.php" style="font-size:13px; color:var(--text-dim); text-decoration:none; font-weight:600;"><i class="fas fa-arrow-left"></i> Ana Sayfaya Dön</a>
            </div>
            
            <div class="auth-feedback" id="auth-msg"></div>
        </div>
    </div>
    <?php else: ?>
    <div class="app">
        <div class="overlay" id="mobile-overlay"></div>
        <div class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <span class="brand-name">NiceShare</span>
                <span class="dot" style="background:var(--brass); width:6px; height:6px; border-radius:50%;"></span>
            </div>
            <div class="sidebar-users" id="contacts-rail">
                <div class="user-item active" id="pill-0" onclick="selectUser(0,'Herkese Açık Oda',true)">
                    <div class="user-item-info">
                        <span class="status-dot on"></span>
                        <span class="username">Herkese Açık Oda</span>
                    </div>
                    <span class="status-text on-text">Genel</span>
                </div>
            </div>
            <div class="sidebar-me">
                <div class="me-name">
                    <small>Oturum</small>
                    <?= htmlspecialchars($_SESSION["chat"]["username"]) ?>
                </div>
                <span class="logout-link" onclick="logoutApp()">Çıkış</span>
            </div>
        </div>

        <div class="chat-col">
            <div class="chat-strip">
                <button class="menu-btn" id="menuBtn" aria-label="Ana menü">
                    <svg width="35" height="35" viewBox="0 0 100 100">
                        <path class="line line-top" d="M 20,29.000046 H 80.000231 C 80.000231,29.000046 94.498839,28.817352 94.532987,66.711331 94.543142,77.980673 90.966081,81.670246 85.259173,81.668997 79.552261,81.667751 75.000211,74.999942 75.000211,74.999942 L 25.000021,25.000058" />
                        <path class="line line-middle" d="M 20,50 H 80" />
                        <path class="line line-bottom" d="M 20,70.999954 H 80.000231 C 80.000231,70.999954 94.498839,71.182648 94.532987,33.288669 94.543142,22.019327 90.966081,18.329754 85.259173,18.331003 79.552261,18.332249 75.000211,25.000058 75.000211,25.000058 L 25.000021,74.999942" />
                    </svg>
                </button>
                <div class="chat-strip-header">
                  <div>
                    <div class="chat-strip-title" id="chat-title">Herkese Açık Oda</div>
                    <div class="chat-strip-meta" id="chat-meta">Global &middot; Herkes okuyabilir</div>
                  </div>
                  <nav class="nav-links">
                      <a href="../index.php" class="btn btn-ghost"><i class="fas fa-arrow-left"></i> Geri Dön</a>
                  </nav>
                </div>
            </div>
            <div class="messages" id="chat-messages"></div>
            <div class="input-bar">
                <div class="input-prefix">
                  <svg width="12" height="16" viewBox="0 0 12 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M2.5 13.5L8 8L2.5 2.5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                  </svg>
                </div>
                <input type="file" id="chat-file-input" style="display:none;" onchange="uploadChatFile(this)">
                <button type="button" id="chat-attach-btn" onclick="document.getElementById('chat-file-input').click()" title="Sohbet İçinde Dosya Paylaş" style="display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:10px;border:1px solid var(--line-strong);background:transparent;color:var(--brass);cursor:pointer;flex-shrink:0;">
                  <i class="fas fa-paperclip"></i>
                </button>
                <input type="text" id="msg-input" placeholder="mesajınızı yazın…" autocomplete="off">
                <button class="send-btn" onclick="sendMessage()">

                  <svg class="send-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="22" y1="2" x2="11" y2="13"></line>
                    <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                  </svg>
                </button>
            </div>
        </div>
        <div class="toast" id="toast"></div>
    </div>
    <script>const MY_USER_ID = <?= $_SESSION["chat"]["user_id"] ?>;</script>


    <?php endif; ?>

    <?php if (empty($is_admin)): ?>
    <script>
    (() => {
        let maintBusy = false;
        setInterval(() => {
            if (document.hidden || maintBusy) return;
            maintBusy = true;
            fetch('/check_maintenance.php', { cache: 'no-store', credentials: 'same-origin' })
                .then(res => (res.ok ? res.json() : null))
                .then(data => { if (data && (data.maintenance || data.data)) window.location.href = '/maintenance.php'; })
                .catch(() => {})
                .finally(() => { maintBusy = false; });
        }, 15000);
    })();
    </script>
    <?php endif; ?>

    <style>
    /* GPU-friendly chat animations & micro-interactions */
    @keyframes nsMsgInMe {
        from { opacity: 0; transform: translate3d(14px, 8px, 0) scale(0.97); }
        to   { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
    }
    @keyframes nsMsgInThem {
        from { opacity: 0; transform: translate3d(-14px, 8px, 0) scale(0.97); }
        to   { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
    }
    @keyframes nsToastIn {
        from { opacity: 0; transform: translate3d(0, 10px, 0) scale(0.96); }
        to   { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
    }
    @keyframes nsInputSqueeze {
        0%   { transform: scale3d(1, 1, 1); }
        30%  { transform: scale3d(0.978, 0.90, 1) translateY(1px); }
        65%  { transform: scale3d(1.012, 1.035, 1) translateY(-1px); }
        100% { transform: scale3d(1, 1, 1); }
    }
    .input-bar.is-squeezing { animation: nsInputSqueeze 280ms cubic-bezier(.22,1,.36,1); will-change: transform; }
    .msg-row.is-new.me { animation: nsMsgInMe 240ms cubic-bezier(.22,1,.36,1) both; will-change: transform, opacity; }
    .msg-row.is-new.them { animation: nsMsgInThem 240ms cubic-bezier(.22,1,.36,1) both; will-change: transform, opacity; }
    .chat-messages { scroll-behavior: smooth; }
    .send-btn { transition: transform 140ms cubic-bezier(.22,1,.36,1), filter 160ms ease, opacity 160ms ease; }
    .send-btn:active { transform: scale(0.92); }
    .send-btn.is-sending { opacity: 0.65; pointer-events: none; }
    .toast.show { animation: nsToastIn 200ms cubic-bezier(.22,1,.36,1) both; }
    @media (prefers-reduced-motion: reduce) {
        .msg-row.is-new.me, .msg-row.is-new.them, .toast.show, .input-bar.is-squeezing { animation: none !important; }
        .chat-messages { scroll-behavior: auto; }
        .send-btn { transition: none; }
    }
    </style>


    <script>

    document.addEventListener('DOMContentLoaded', () => {

        const colorSchemeQuery = window.matchMedia('(prefers-color-scheme: dark)');
        const html = document.documentElement;
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme) { html.classList.remove('light', 'dark'); html.classList.add(savedTheme); }
        else { html.classList.add(colorSchemeQuery.matches ? 'dark' : 'light'); }
       // updateThemeLabel();

        colorSchemeQuery.addEventListener('change', (e) => {
            if (!localStorage.getItem('theme')) {
                html.classList.remove('light', 'dark');
                html.classList.add(e.matches ? 'dark' : 'light');
                //updateThemeLabel();
            }
        });

    });




    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    let currentChatUserId = 0;
    let lastMessageId = 0;

    const menuBtn = document.getElementById('menuBtn');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('mobile-overlay');

    function toggleMenu() {
        if(menuBtn) menuBtn.classList.toggle('active');
        if(sidebar) sidebar.classList.toggle('open');
        if(overlay) overlay.classList.toggle('open');
    }

    if(menuBtn) menuBtn.addEventListener('click', toggleMenu);
    if(overlay) overlay.addEventListener('click', toggleMenu);

    function showToast(msg) {
        const t = document.getElementById('toast');
        if (!t) return;
        t.textContent = msg;
        t.style.display = 'block';
        clearTimeout(t._t);
        t._t = setTimeout(() => t.style.display = 'none', 4000);
    }

    async function submitAuth(action) {
        const username = document.querySelector('input[name="username"]').value;
        const password = document.querySelector('input[name="password"]').value;
        const box = document.getElementById('auth-msg');
        box.textContent = '...';
        box.style.color = 'var(--text-dim)';
        try {
            const res = await fetch('?api=auth', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action, username, password, csrf_token: csrfToken })
            });
            const data = await res.json();
            if (data.status === 'success') {
                if (action === 'login') location.reload();
                else { box.style.color = 'var(--ok)'; box.textContent = data.msg; }
            } else {
                box.style.color = 'var(--seal)'; box.textContent = data.msg;
            }
        } catch { box.style.color = 'var(--seal)'; box.textContent = 'Bağlantı hatası.'; }
    }

    async function logoutApp() {
        try {
            await fetch('?api=logout', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: csrfToken })
            });
            location.reload();
        } catch(e) {}
    }

    function selectUser(id, name, globe) {
        currentChatUserId = id;
        lastMessageId = 0;
        document.getElementById('chat-title').textContent = name;
        document.getElementById('chat-meta').textContent = globe ? 'Global · Herkes okuyabilir' : 'Özel mesaj · Şifreli';
        document.getElementById('chat-messages').innerHTML = '';
        document.querySelectorAll('.user-item').forEach(p => p.classList.remove('active'));
        const pill = document.getElementById('pill-' + id);
        if (pill) pill.classList.add('active');

        if (window.innerWidth <= 768 && sidebar && sidebar.classList.contains('open')) {
            toggleMenu();
        }
        syncData();
    }

    async function syncData() {
        if (!csrfToken || typeof MY_USER_ID === 'undefined') return;
        try {
            const res = await fetch('?api=sync', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: csrfToken, chat_user_id: currentChatUserId, last_msg_id: lastMessageId })
            });
            const data = await res.json();

            if (data.status === 'blocked') return location.reload();

            if (data.status === 'success') {
                const rail = document.getElementById('contacts-rail');
                if (rail) {
                    let html = `<div class="user-item ${currentChatUserId === 0 ? 'active' : ''}" id="pill-0" onclick="selectUser(0,'Herkese Açık Oda',true)">
                        <div class="user-item-info">
                            <span class="status-dot on"></span>
                            <span class="username">Herkese Açık Oda</span>
                        </div>
                        <span class="status-text on-text">Genel</span>
                    </div>`;
                    data.users.forEach(u => {
                        const active = u.id == currentChatUserId ? 'active' : '';
                        const dc = u.is_online == 1 ? 'on' : 'off';
                        const stText = u.is_online == 1 ? 'Çevrimiçi' : 'Çevrimdışı';
                        const stClass = u.is_online == 1 ? 'on-text' : 'off-text';

                        html += `<div class="user-item ${active}" id="pill-${u.id}" onclick="selectUser(${u.id},'${u.username}',false)">
                            <div class="user-item-info">
                                <span class="status-dot ${dc}"></span>
                                <span class="username">${u.username}</span>
                            </div>
                            <span class="status-text ${stClass}">${stText}</span>
                        </div>`;
                    });
                    rail.innerHTML = html;
                    if (window.__pendingDmId && !window.__pendingDmApplied) {
                        const targetUser = data.users.find(u => Number(u.id) === Number(window.__pendingDmId));
                        if (targetUser) {
                            window.__pendingDmApplied = true;
                            selectUser(targetUser.id, targetUser.username, false);
                            return;
                        }
                    }
                }

                if (data.messages && data.messages.length > 0) {
                    const box = document.getElementById('chat-messages');
                    const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;

                    function escapeHtmlChat(str) {
                        return String(str ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
                    }

                    function formatChatMessage(safeText) {
                        // 1. Rich in-app file share card: [SHARE_FILE|<id>|<name>]
                        const shareMatch = safeText.match(/^\[SHARE_FILE\|([a-km-z2-9]{7}dsy)\|([^\]]+)\]$/i);
                        if (shareMatch) {
                            const code = shareMatch[1];
                            const fname = shareMatch[2];
                            return `<div class="ns-share-card" style="display:flex;align-items:center;gap:10px;padding:10px 12px;margin:2px 0;border-radius:12px;border:1px solid var(--brass);background:var(--surface);color:var(--text);min-width:220px;max-width:320px;">
                                <div style="width:36px;height:36px;border-radius:10px;background:color-mix(in srgb,var(--brass) 16%,transparent);color:var(--brass);display:flex;align-items:center;justify-content:center;flex-shrink:0;"><i class="fas fa-file-arrow-down"></i></div>
                                <div style="min-width:0;flex:1;">
                                    <div style="font-size:12.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${fname}">${fname}</div>
                                    <div style="font-size:11px;color:var(--text-dim);font-family:var(--font-mono);">NiceShare · ${code}</div>
                                </div>
                                <div style="display:flex;gap:6px;flex-shrink:0;">
                                    <a href="/${code}?from=chat&dm=${currentChatUserId}" style="padding:5px 10px;border-radius:999px;background:var(--brass);color:#1a1206;font-size:11px;font-weight:800;text-decoration:none;">Aç</a>
                                    <a href="/view.php?f=${code}&download=1" style="padding:5px 9px;border-radius:999px;border:1px solid var(--line-strong);color:var(--text);font-size:11px;font-weight:700;text-decoration:none;" title="İndir"><i class="fas fa-download"></i></a>
                                </div>
                            </div>`;
                        }
                        // 2. Auto-card for pasted NiceShare share links
                        return safeText.replace(/(https?:\/\/[^\s<]+)?\/([a-km-z2-9]{7}(?:dsy|mtn))\b/gi, function(match, origin, code) {
                            const isFile = code.toLowerCase().endsWith('dsy');
                            const url = (origin || '') + '/' + code + '?from=chat&dm=' + currentChatUserId;
                            const label = isFile ? 'Dosya Paylaşımı' : 'Metin Paylaşımı';
                            const icon = isFile ? 'fa-file-download' : 'fa-file-alt';
                            return `<a href="${url}" style="display:inline-flex;align-items:center;gap:8px;padding:8px 12px;margin:4px 0;border-radius:10px;border:1px solid var(--brass);background:var(--surface-2);color:var(--text);text-decoration:none;font-size:12.5px;font-weight:700;"><i class="fas ${icon}" style="color:var(--brass);"></i><span>${label} · <code>${code}</code></span><i class="fas fa-arrow-right" style="font-size:10px;color:var(--text-dim);"></i></a>`;
                        });
                    }

                    const shouldAnimate = lastMessageId > 0;
                    data.messages.forEach(msg => {
                        const isMe = msg.sender_id == MY_USER_ID;
                        const row = document.createElement('div');
                        row.className = 'msg-row ' + (isMe ? 'me' : 'them') + (shouldAnimate ? ' is-new' : '');
                        let html = '';
                        if (!isMe && currentChatUserId === 0 && msg.sender_name) {
                            html += `<div class="msg-who">${escapeHtmlChat(msg.sender_name)}</div>`;
                        } else if (isMe) {
                            html += `<div class="msg-who">Sen</div>`;
                        }
                        html += `<div class="msg-bubble">${formatChatMessage(msg.message)}</div>`;
                        row.innerHTML = html;
                        box.appendChild(row);
                        lastMessageId = Math.max(lastMessageId, msg.id);
                    });

                    if (atBottom) box.scrollTop = box.scrollHeight;
                }
            }
        } catch(e) {}
    }

    async function sendMessage() {
        const input = document.getElementById('msg-input');
        const sendBtn = document.querySelector('.send-btn');
        const inputBar = document.querySelector('.input-bar');
        const message = input.value.trim();
        if (!message) return;
        input.value = '';
        if (inputBar) {
            inputBar.classList.remove('is-squeezing');
            void inputBar.offsetWidth;
            inputBar.classList.add('is-squeezing');
        }
        if (sendBtn) sendBtn.classList.add('is-sending');

        try {
            const res = await fetch('?api=send', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: csrfToken, receiver_id: currentChatUserId, message: message })
            });
            const data = await res.json();
            if (data.status === 'error') {
                showToast(data.msg);
            }
            syncData();
        } catch(e) {}
        finally {
            if (sendBtn) sendBtn.classList.remove('is-sending');
        }
    }

    async function uploadChatFile(fileInput) {
        const file = fileInput && fileInput.files && fileInput.files[0];
        if (!file) return;
        const attachBtn = document.getElementById('chat-attach-btn');
        if (attachBtn) { attachBtn.disabled = true; attachBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>'; }
        const fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('receiver_id', String(currentChatUserId));
        fd.append('file', file);
        try {
            const res = await fetch('?api=upload_share', { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await res.json();
            if (data.status === 'success') {
                showToast('Dosya sohbette paylaşıldı: ' + data.name);
                syncData();
            } else {
                showToast(data.msg || 'Dosya paylaşılamadı.');
            }
        } catch (e) {
            showToast('Yükleme sırasında bağlantı hatası.');
        } finally {
            fileInput.value = '';
            if (attachBtn) { attachBtn.disabled = false; attachBtn.innerHTML = '<i class="fas fa-paperclip"></i>'; }
        }
    }

    const inp = document.getElementById('msg-input');
    window.addEventListener('load', () => {
        const preloader = document.getElementById('preloader');
        if(preloader) {
            preloader.classList.add('hidden');
        }
    });

    // Yükleme takılırsa devreye giren 4 saniyelik güvenlik zaman aşımı
    setTimeout(() => {
        const preloader = document.getElementById('preloader');
        if(preloader && !preloader.classList.contains('hidden')) {
            preloader.classList.add('hidden');
        }
    }, 4000);

    if (inp) {
        const urlDm = parseInt(new URLSearchParams(window.location.search).get('dm') || '0', 10);
        if (urlDm > 0) { window.__pendingDmId = urlDm; window.__pendingDmApplied = false; }
        inp.addEventListener('keypress', e => { if (e.key === 'Enter') { e.preventDefault(); sendMessage(); } });
        syncData();
        setInterval(syncData, 2500);
    }
    </script>
<?php endif; ?>
</body>
</html>
