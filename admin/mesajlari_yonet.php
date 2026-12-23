<?php
session_start();
header("Content-Type: text/html; charset=utf-8");

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["admin", "god"]);

if (isset($_GET["logout"])) {
    session_unset();
    session_destroy();
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"],
        );
    }
    header("Location: /admin.php");
    exit();
}

$conn = connectToDatabase();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    header("Content-Type: application/json");
    $response = ["status" => "error", "message" => "Geçersiz istek."];

    if (
        $_POST["action"] === "respond" &&
        isset($_POST["message_id"], $_POST["response"])
    ) {
        if (!$can_edit) {
            $response["message"] = "Mesaj yanıtlama yetkiniz bulunmuyor.";
        } else {
            $messageId = $_POST["message_id"];
            $responseText = $_POST["response"];
            $isResolved = isset($_POST["mark_resolved"]) ? 1 : 0;

            $stmt = $conn->prepare(
                "UPDATE gelen_mesajlar SET admin_yaniti = ?, cozuldu = ?, kullanici_okudu = 0 WHERE id = ?",
            );
            $stmt->bind_param("sii", $responseText, $isResolved, $messageId);
            if ($stmt->execute()) {
                $_SESSION["toast_message"] = "Yanıt başarıyla kaydedildi.";
                $_SESSION["toast_type"] = "success";
                $response = ["status" => "success"];
            } else {
                $response["message"] = "Veritabanı hatası: " . $stmt->error;
            }
            $stmt->close();
        }
    } elseif (
        $_POST["action"] === "delete_message" &&
        isset($_POST["message_id"])
    ) {
        if (!$can_delete) {
            $response["message"] = "Mesaj silme yetkiniz bulunmuyor.";
        } else {
            $messageId = $_POST["message_id"];
            $stmt = $conn->prepare("DELETE FROM gelen_mesajlar WHERE id = ?");
            $stmt->bind_param("i", $messageId);
            if ($stmt->execute()) {
                $_SESSION["toast_message"] = "Mesaj başarıyla silindi.";
                $_SESSION["toast_type"] = "success";
                $response = ["status" => "success"];
            } else {
                $response["message"] =
                    "Mesaj silinirken hata oluştu: " . $stmt->error;
            }
            $stmt->close();
        }
    } elseif (
        $_POST["action"] === "delete_conversation" &&
        isset($_POST["user_id"])
    ) {
        if (!$can_delete) {
            $response["message"] = "Sohbet silme yetkiniz bulunmuyor.";
        } else {
            $userId = $_POST["user_id"];
            $stmt = $conn->prepare(
                "DELETE FROM gelen_mesajlar WHERE kullanici_id = ?",
            );
            $stmt->bind_param("i", $userId);
            if ($stmt->execute()) {
                $_SESSION["toast_message"] =
                    "Kullanıcının tüm sohbet geçmişi başarıyla silindi.";
                $_SESSION["toast_type"] = "success";
                $response = ["status" => "success"];
            } else {
                $response["message"] =
                    "Sohbet silinirken hata oluştu: " . $stmt->error;
            }
            $stmt->close();
        }
    } elseif (
        $_POST["action"] === "send_new" &&
        isset($_POST["user_id"], $_POST["subject"], $_POST["message"])
    ) {
        if (!$can_edit) {
            $response["message"] = "Mesaj gönderme yetkiniz bulunmuyor.";
        } else {
            $userId = $_POST["user_id"];
            $subject = $_POST["subject"];
            $message = $_POST["message"];

            $userStmt = $conn->prepare(
                "SELECT username FROM users WHERE id = ?",
            );
            $userStmt->bind_param("i", $userId);
            $userStmt->execute();
            $userResult = $userStmt->get_result();

            if ($userResult->num_rows > 0) {
                $user = $userResult->fetch_assoc();
                $username = $user["username"];

                $insertStmt = $conn->prepare(
                    "INSERT INTO gelen_mesajlar (kullanici_id, kullanici_adi, konu, admin_yaniti, cozuldu, kullanici_okudu) VALUES (?, ?, ?, ?, 1, 0)",
                );
                $insertStmt->bind_param(
                    "isss",
                    $userId,
                    $username,
                    $subject,
                    $message,
                );

                if ($insertStmt->execute()) {
                    $_SESSION["toast_message"] =
                        htmlspecialchars($username) .
                        " adlı kullanıcıya mesaj gönderildi.";
                    $_SESSION["toast_type"] = "success";
                    $response = ["status" => "success"];
                } else {
                    $response["message"] =
                        "Mesaj gönderilirken hata oluştu: " .
                        $insertStmt->error;
                }
                $insertStmt->close();
            } else {
                $response["message"] = "Geçersiz kullanıcı seçildi.";
            }
            $userStmt->close();
        }
    } elseif (
        $_POST["action"] === "send_announcement" &&
        isset($_POST["subject"], $_POST["message"])
    ) {
        if (!$can_edit) {
            $response["message"] = "Duyuru gönderme yetkiniz bulunmuyor.";
        } else {
            $subject = $_POST["subject"];
            $message = $_POST["message"];

            $usersQuery = "SELECT id, username FROM users";
            $allUsersResult = $conn->query($usersQuery);

            if ($allUsersResult->num_rows > 0) {
                $conn->begin_transaction();
                try {
                    $insertStmt = $conn->prepare(
                        "INSERT INTO gelen_mesajlar (kullanici_id, kullanici_adi, konu, admin_yaniti, cozuldu, kullanici_okudu) VALUES (?, ?, ?, ?, 1, 0)",
                    );
                    while ($user = $allUsersResult->fetch_assoc()) {
                        $userId = $user["id"];
                        $username = $user["username"];
                        $insertStmt->bind_param(
                            "isss",
                            $userId,
                            $username,
                            $subject,
                            $message,
                        );
                        $insertStmt->execute();
                    }
                    $conn->commit();
                    $_SESSION["toast_message"] =
                        "Duyuru tüm kullanıcılara başarıyla gönderildi.";
                    $_SESSION["toast_type"] = "success";
                    $response = ["status" => "success"];
                    $insertStmt->close();
                } catch (mysqli_sql_exception $exception) {
                    $conn->rollback();
                    $response["message"] =
                        "Duyuru gönderilirken bir hata oluştu: " .
                        $exception->getMessage();
                }
            } else {
                $response["message"] = "Sistemde kayıtlı kullanıcı bulunamadı.";
            }
        }
    }

    echo json_encode($response);
    $conn->close();
    exit();
}

$conversations_query =
    "SELECT kullanici_id, kullanici_adi, MAX(guncelleme_tarihi) as son_mesaj_tarihi, SUM(CASE WHEN cozuldu = 0 THEN 1 ELSE 0 END) as beklemede_sayisi FROM gelen_mesajlar GROUP BY kullanici_id, kullanici_adi ORDER BY son_mesaj_tarihi DESC";
$conversations_result = $conn->query($conversations_query);
$conversations = [];
if ($conversations_result) {
    $conversations = $conversations_result->fetch_all(MYSQLI_ASSOC);
}

$all_messages_query =
    "SELECT id, kullanici_id, kullanici_adi, konu, mesaj, admin_yaniti, cozuldu, guncelleme_tarihi FROM gelen_mesajlar ORDER BY guncelleme_tarihi ASC";
$all_messages_result = $conn->query($all_messages_query);
$messages_by_user = [];
if ($all_messages_result) {
    while ($row = $all_messages_result->fetch_assoc()) {
        $messages_by_user[$row["kullanici_id"]][] = $row;
    }
}

$users_query = "SELECT id, username FROM users ORDER BY username ASC";
$users_result = $conn->query($users_query);
$users = [];
if ($users_result) {
    $users = $users_result->fetch_all(MYSQLI_ASSOC);
}

$toast_message = "";
if (isset($_SESSION["toast_message"])) {
    $toast_message = $_SESSION["toast_message"];
    $toast_type = $_SESSION["toast_type"] ?? "success";
    unset($_SESSION["toast_message"], $_SESSION["toast_type"]);
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mesaj Yönetim Merkezi</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Exo+2:wght@800&display=swap" rel="stylesheet">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Public+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap');

        :root{
          /* Marka / vurgu — tema bağımsız */
          --brass:#c68a3d;
          --brass-hi:#e7ab5f;
          --seal:#a13f34;
          --seal-hi:#c65648;
          --ok:#6f9c76;

          /* Radius */
          --radius:16px;
          --radius-sm:10px;

          /* Tipografi */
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

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-body); background-color: var(--bg); color: var(--text); line-height: 1.5; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; transition: background-color 0.3s, color 0.3s; }
        .app-container { display: flex; min-height: 100vh; }
        .sidebar { width: 260px; background-color: var(--surface); border-right: 1px solid var(--line); display: flex; flex-direction: column; flex-shrink: 0; transition: transform 0.3s ease, background-color 0.3s; position: relative; }
        .sidebar-header { padding: 1.5rem; border-bottom: 1px solid var(--line); text-align: center; }
        .sidebar .logo { font-family: var(--font-display); font-size: 2rem; font-weight: 600; color: var(--brass); text-decoration: none; }
        .sidebar-nav { flex-grow: 1; overflow-y: auto; padding: 1rem; }
        .nav-section-title { padding: 0.5rem 0.75rem; margin-top: 1rem; font-size: 0.75rem; font-weight: 600; color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.05em; font-family: var(--font-mono); }
        .sidebar-menu { list-style: none; }
        .sidebar-menu li a { display: flex; align-items: center; gap: 0.8rem; padding: 0.7rem 0.9rem; border-radius: 999px; color: var(--text-dim); text-decoration: none; font-weight: 500; margin: 0.25rem 0; transition: background-color 0.2s ease, color 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidebar-menu li a:hover { background-color: var(--surface-2); color: var(--brass); }
        .sidebar-menu li a.active { background-color: var(--brass); color: #1a1206; font-weight: 600; }
        .sidebar-menu li a i { width: 20px; text-align: center; font-size: 1.1rem; }
        .main-wrapper { display: flex; flex-direction: column; flex-grow: 1; width: calc(100% - 260px); min-width: 0; }
        .main-header { background-color: var(--surface); border-bottom: 1px solid var(--line); padding: 0.8rem 1.5rem; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 50; height: 65px; flex-shrink: 0; transition: background-color 0.3s; }
        .header-left { display: flex; align-items: center; gap: 1rem; }
        .menu-toggle { display: none; background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text); }
        .header-title { font-family: var(--font-display); font-size: 1.5rem; font-weight: 600; color: var(--text); }
        .header-right { display: flex; align-items: center; gap: 1rem; }
        .theme-toggle-btn { background: none; border: 1px solid var(--line); color: var(--text-dim); cursor: pointer; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; transition: all 0.2s ease; }
        .theme-toggle-btn:hover { color: var(--brass); border-color: var(--brass); background-color: var(--surface-2); }
        .theme-toggle-btn .fa-sun { display: none; }
        .theme-toggle-btn .fa-moon { display: block; }
        html.dark .theme-toggle-btn .fa-sun { display: block; }
        html.dark .theme-toggle-btn .fa-moon { display: none; }
        .user-profile-badge { display: inline-flex; align-items: center; background-color: var(--surface-2); padding: 0.3rem 0.4rem 0.3rem 1rem; border-radius: 50px; border: 1px solid var(--line); }
        .logout-btn { background: none; border: none; color: var(--text-dim); cursor: pointer; font-size: 0.9rem; font-weight: 500; display: flex; align-items: center; gap: 0.5rem; padding: 0.5rem; border-radius: 999px; transition: all 0.2s ease; }
        .logout-btn:hover { color: var(--seal); background-color: var(--surface-2); }
        .main-content { padding: 2rem; overflow-y: auto; flex-grow: 1; min-width: 0; }
        .card { background-color: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--line); margin-bottom: 2rem; overflow: hidden; transition: background-color 0.3s; }
        .card-header { padding: 1rem 1.5rem; border-bottom: 1px solid var(--line); display: flex; justify-content: space-between; align-items: center; }
        .card-title { font-family: var(--font-display); font-size: 1.25rem; font-weight: 600; display: flex; align-items: center; gap: 0.75rem; }
        .card-title i { color: var(--brass); }
        .card-body { padding: 1.5rem; }
        .input-field, .form-control { width: 100%; padding: 0.75rem 1rem; font-size: 1rem; background-color: var(--surface-2); border: 1px solid var(--line-strong); border-radius: var(--radius-sm); color: var(--text); transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.3s; font-family: var(--font-body); }
        .input-field:focus, .form-control:focus { outline: none; border-color: var(--brass); box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent); }
        .form-control { margin-bottom: 1rem; }
        textarea.form-control { min-height: 120px; resize: vertical; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.6rem 1.2rem; font-size: 0.9rem; font-weight: 700; border-radius: 999px; cursor: pointer; text-decoration: none; transition: transform .12s ease, filter .15s ease; white-space: nowrap; user-select: none; border: 1px solid transparent; font-family: var(--font-body); }
        .btn:hover { filter: brightness(1.08); }
        .btn:active { transform: scale(.97); }
        .btn-primary { background-color: var(--brass); color: #1a1206; border-color: var(--brass); }
        .btn-danger { background-color: var(--seal); color: white; border-color: var(--seal); }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.8rem; }
        .badge { display: inline-flex; align-items:center; gap:0.25rem; padding: 0.25rem 0.6rem; font-size: 0.75rem; font-weight: 600; border-radius: 50px; line-height: 1; font-family: var(--font-mono); }
        .badge-warning { background-color: var(--brass); color: #1a1206; }
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 999; display: flex; flex-direction: column; gap: 1rem; max-width: 400px; pointer-events: none; margin: 0 !important; padding: 0 !important; }
        .toast { display: flex; align-items: center; gap: 1rem; padding: 1rem 1.5rem; border-radius: var(--radius); box-shadow: var(--shadow); color: white; font-weight: 500; min-width: 320px; max-width: 400px; word-wrap: break-word; pointer-events: auto; backdrop-filter: blur(8px); border: 1px solid var(--line); transform: translateX(120%); opacity: 0; animation: slideInFromRight 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55) forwards, slideOutToRight 0.3s ease-in 4.5s forwards; }
        @keyframes slideInFromRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes slideOutToRight { from { transform: translateX(0); opacity: 1; } to { transform: translateX(120%); opacity: 0; } }
        .toast-success { background: var(--ok); color: white; }
        .toast-danger { background: var(--seal); color: white; }
        .toast-icon { font-size: 1.25rem; }
        .sidebar-overlay { display: none; }
        .sidebar-close-btn { display: none; }
        .page-grid { display: grid; grid-template-columns: 380px 1fr; gap: 2rem; align-items: flex-start; }
        .conversation-list { display: flex; flex-direction: column; gap: 0.75rem; }
        .conversation-item { padding: 1rem; border: 1px solid var(--line); border-radius: var(--radius); cursor: pointer; transition: all 0.2s ease; }
        .conversation-item:hover { border-color: var(--brass); background-color: var(--surface-2); }
        .conversation-item.active { border-color: var(--brass); background-color: var(--brass); color: #1a1206; box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent); }
        .conv-header { display: flex; justify-content: space-between; align-items: center; }
        .conv-username { font-weight: 600; display: flex; align-items: center; gap: 0.5rem; }
        .conv-actions .btn-delete { background: none; border: none; color: var(--text-dim); cursor: pointer; width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; transition: all 0.2s ease; }
        .conv-actions .btn-delete:hover { color: var(--seal); background-color: var(--surface-2); }
        .message-box { padding: 1rem; border-radius: var(--radius); margin-bottom: 1.5rem; }
        .message-box h4 { margin: 0 0 0.5rem 0; font-size: 0.9rem; font-weight: 600; display: flex; align-items: center; gap: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-dim); font-family: var(--font-mono); }
        .message-box p { white-space: pre-wrap; margin: 0; line-height: 1.6; }
        .message-user { background-color: var(--surface-2); border: 1px solid var(--line); }
        .message-admin { background-color: color-mix(in srgb, var(--ok) 8%, transparent); border: 1px solid color-mix(in srgb, var(--ok) 30%, transparent); }
        .form-check { display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1rem; }
        .label { font-weight: 500; margin-bottom: 0.5rem; display: block; }
        @media (max-width: 1024px) { .sidebar { position: fixed; top: 0; left: 0; bottom: 0; transform: translateX(-100%); z-index: 1000; } .sidebar.open { transform: translateX(0); } .sidebar-overlay { display: block; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999; opacity: 0; visibility: hidden; } .sidebar-overlay.open { opacity: 1; visibility: visible; } .menu-toggle { display: block; } .main-wrapper { width: 100%; } .sidebar-close-btn { display: block; position: absolute; top: 1.25rem; right: 1.25rem; background: none; border: none; color: var(--text-dim); font-size: 1.5rem; cursor: pointer; } .page-grid { grid-template-columns: 1fr; } }
        @media (max-width: 768px) { .main-content { padding: 1rem; } .header-title { display: none; } .header-right { gap: 0.5rem; } .toast-container { top: 10px; right: 10px; left: 10px; max-width: none; } .toast { min-width: auto; max-width: none; margin: 0; } }
        ::-webkit-scrollbar{width:10px;height:10px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background-color:rgba(120,120,120,0.4);border-radius:10px;border:2px solid transparent;background-clip:content-box}::-webkit-scrollbar-thumb:hover{background-color:rgba(100,100,100,0.7)}html.dark ::-webkit-scrollbar-thumb{background-color:rgba(255,255,255,0.2)}html.dark ::-webkit-scrollbar-thumb:hover{background-color:rgba(255,255,255,0.4)}*{scrollbar-width:thin;scrollbar-color:rgba(120,120,120,0.7) transparent}html.dark *{scrollbar-color:rgba(255,255,255,0.4) transparent}
    </style>
    <script>
        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark') { document.documentElement.classList.add('dark'); document.documentElement.classList.remove('light'); }
            else { document.documentElement.classList.add('light'); document.documentElement.classList.remove('dark'); }
        })();
    </script>
</head>
<body class="light">

<div id="app-container" class="app-container">
    <div class="sidebar-overlay" id="sidebar-overlay"></div>
    <aside class="sidebar" id="sidebar">
        <button class="sidebar-close-btn" id="sidebar-close-btn"><i class="fas fa-times"></i></button>
        <div class="sidebar-header"><a href="adminpaneli.php" class="logo">NiceShare</a></div>
        <div class="sidebar-nav">
            <div class="nav-section-title">Menü</div>
            <ul class="sidebar-menu">
                <?php if ($is_god): ?>
                    <li style="background-color:var(--brass); border-radius:999px;"><a style="color:#1a1206;" href="yetkili_yonetim.php"><i class="fas fa-crown"></i> Yetkili Yönetimi</a></li>
                <?php endif; ?>
                <?php if (
                    can_access_page("kullanicilariyonet.php")
                ): ?><li><a href="kullanicilariyonet.php"><i class="fas fa-users-cog"></i> Kullanıcı Yönetimi</a></li><?php endif; ?>
                <?php if (
                    can_access_page("mesajlari_yonet.php")
                ): ?><li><a href="mesajlari_yonet.php" class="active"><i class="fas fa-envelope"></i> Gelen Kutusu</a></li><?php endif; ?>
                <?php if (
                    can_access_page("toplusil.php")
                ): ?><li><a href="toplusil.php"><i class="fas fa-trash"></i> Toplu Silici</a></li><?php endif; ?>
                <?php if (
                    can_access_page("cmd.php")
                ): ?><li><a href="cmd.php"><i class="fas fa-terminal"></i> CMD</a></li><?php endif; ?>
                <?php if (
                    can_access_page("dosya.php")
                ): ?><li><a href="dosya.php"><i class="fas fa-folder-open"></i> Dosyalar</a></li><?php endif; ?>
                <?php if (
                    can_access_page("sql_sorgu.php")
                ): ?><li><a href="sql_sorgu.php"><i class="fas fa-terminal"></i> SQL Sorgusu</a></li><?php endif; ?>
 <?php if (
                    can_access_page("slmmm.php")
                ): ?><li><a href="slmmm.php"><i class="fas fa-user-slash"></i> Ban Sayfası</a></li><?php endif; ?>
                <?php if (
                    can_access_page("ai_yonetim.php")
                ): ?><li><a href="ai_yonetim.php"><i class="fas fa-microchip"></i> AI Yönetim</a></li><?php endif; ?>
                <?php if (
                    can_access_page("sohbetadmin.php")
                ): ?><li><a href="sohbetadmin.php"><i class="fas fa-user-shield"></i> Sohbet Kontrol</a></li><?php endif; ?>
            </ul>
             <div class="nav-section-title">Veritabanı</div>
            <ul class="sidebar-menu"><li><a href="adminpaneli.php"><i class="fas fa-tachometer-alt"></i> Veri Paneli</a></li></ul>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="main-header">
            <div class="header-left">
                <button class="menu-toggle" id="menu-toggle"><i class="fas fa-bars"></i></button>
                <h1 class="header-title">Mesaj Yönetim Merkezi</h1>
            </div>
            <div class="header-right">
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir"><i class="fas fa-moon"></i><i class="fas fa-sun"></i></button>
                <div class="user-profile-badge desktop-only">
                    <div style="display: flex; flex-direction: column; line-height: 1.2; margin-right: 0.8rem; text-align: right;">
                        <span style="font-size: 0.85rem; font-weight: 700; color: var(--text);"><?php echo htmlspecialchars(
                            strtoupper($username),
                        ); ?></span>
                        <span style="font-size: 0.7rem; font-weight: 600; color: var(--brass);"><?php echo $is_god
                            ? "GELİŞTİRİCİ"
                            : "YETKİLİ"; ?></span>
                    </div>
                    <div style="width: 34px; height: 34px; border-radius: 50%; background: var(--brass); color: #1a1206; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.1rem; box-shadow: 0 2px 5px rgba(0,0,0,0.2);">
                        <?php echo strtoupper(
                            mb_substr($username, 0, 1, "UTF-8"),
                        ); ?>
                    </div>
                </div>
                <a href="?logout=1" class="logout-btn" title="Çıkış Yap"><i class="fas fa-sign-out-alt"></i> <span class="desktop-only">Çıkış</span></a>
            </div>
        </header>

        <main class="main-content">
            <div class="page-grid">
                <div class="left-column">
                    <div class="card">
                        <div class="card-header"><h2 class="card-title"><i class="fas fa-inbox"></i> Gelen Kutusu</h2></div>
                        <div class="card-body">
                           <div id="inbox-list" class="conversation-list">
                                <?php if (empty($conversations)): ?>
                                    <p style="text-align:center; padding: 1rem; color:var(--text-muted);">Hiç mesaj bulunmuyor.</p>
                                <?php else: ?>
                                    <?php foreach ($conversations as $conv): ?>
                                        <div class="conversation-item" data-user-id="<?php echo $conv[
                                            "kullanici_id"
                                        ]; ?>" onclick="showConversation(this)">
                                            <div class="conv-header">
                                                <span class="conv-username"><i class="fas fa-user"></i> <?php echo htmlspecialchars(
                                                    $conv["kullanici_adi"],
                                                ); ?></span>
                                                <div class="conv-actions">
                                                    <?php if (
                                                        $conv[
                                                            "beklemede_sayisi"
                                                        ] > 0
                                                    ): ?><span class="badge badge-warning"><?php echo $conv[
    "beklemede_sayisi"
]; ?> Beklemede</span><?php endif; ?>
                                                    <?php if (
                                                        $can_delete
                                                    ): ?>
                                                    <button class="btn-delete" title="Sohbeti sil" onclick="deleteConversation(event, <?php echo $conv[
                                                        "kullanici_id"
                                                    ]; ?>)"><i class="fas fa-trash"></i></button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h2 class="card-title"><i class="fas fa-paper-plane"></i> Yeni Mesaj Gönder</h2></div>
                        <div class="card-body">
                             <form onsubmit="submitForm(event, this);">
                                <input type="hidden" name="action" value="send_new">
                                <label for="user_select" class="label">Kullanıcı Seç:</label>
                                <select id="user_select" name="user_id" class="form-control" required>
                                    <option value="" disabled selected>Bir kullanıcı seçin...</option>
                                    <?php foreach ($users as $user): ?>
                                        <option value="<?php echo $user[
                                            "id"
                                        ]; ?>"><?php echo htmlspecialchars(
    $user["username"],
); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label for="subject_input" class="label">Konu:</label>
                                <input type="text" id="subject_input" name="subject" class="form-control" required>
                                <label for="message_input" class="label">Mesaj:</label>
                                <textarea id="message_input" name="message" class="form-control" placeholder="Bu mesaj yönetici tarafından gönderilecektir." required></textarea>
                                <?php if ($can_edit): ?>
                                <button type="submit" class="btn btn-primary" style="width:100%;"><i class="fas fa-paper-plane"></i> Mesajı Gönder</button>
                                <?php else: ?>
                                <button type="button" class="btn btn-primary" style="width:100%; opacity:0.5;" disabled><i class="fas fa-ban"></i> Yetki Yok</button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="right-column">
                    <div id="detail-placeholder">
                        <div class="card">
                            <div class="card-header"><h2 class="card-title"><i class="fas fa-bullhorn"></i> Toplu Duyuru Gönder</h2></div>
                            <div class="card-body">
                                <form onsubmit="submitForm(event, this);">
                                    <input type="hidden" name="action" value="send_announcement">
                                    <label for="announcement_subject" class="label">Duyuru Konusu:</label>
                                    <input type="text" id="announcement_subject" name="subject" class="form-control" required>
                                    <label for="announcement_message" class="label">Duyuru Mesajı:</label>
                                    <textarea id="announcement_message" name="message" class="form-control" style="min-height:160px;" required></textarea>
                                    <?php if ($can_edit): ?>
                                    <button type="submit" class="btn btn-primary" style="width:100%;"><i class="fas fa-broadcast-tower"></i> Tüm Kullanıcılara Gönder</button>
                                    <?php else: ?>
                                    <button type="button" class="btn btn-primary" style="width:100%; opacity:0.5;" disabled><i class="fas fa-ban"></i> Yetki Yok</button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div id="detail-content" style="display:none;"></div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const messagesDataByUser = <?php echo json_encode($messages_by_user); ?>;
    const canDeleteRecord = <?php echo $can_delete
        ? "true"
        : "false"; ?>;
    const canEditRecord = <?php echo $can_edit ? "true" : "false"; ?>;

    window.showConversation = function(element) {
        document.querySelectorAll('.conversation-item').forEach(el => el.classList.remove('active'));
        element.classList.add('active');

        const userId = element.dataset.userId;
        const userMessages = messagesDataByUser[userId] || [];

        if (userMessages.length === 0) return;

        const detailPlaceholder = document.getElementById('detail-placeholder');
        const detailContent = document.getElementById('detail-content');

        let conversationHtml = '';
        userMessages.forEach(message => {
            let userMessageHtml = '';
            if (message.mesaj && message.mesaj.trim() !== '') {
                userMessageHtml = `<div class="message-box message-user"><h4><i class="fas fa-user"></i> Kullanıcı Mesajı</h4><p>${escapeHtml(message.mesaj)}</p></div>`;
            }

            let adminResponseHtml = `<div class="message-box message-admin"><h4><i class="fas fa-reply"></i> Yanıtınız</h4><p>${message.admin_yaniti ? escapeHtml(message.admin_yaniti) : '<i>Henüz yanıtlanmadı...</i>'}</p></div>`;

            let deleteBtn = canDeleteRecord ? `<button class="btn btn-danger btn-sm" onclick="deleteMessage(event, ${message.id})" title="Bu Konuyu Sil"><i class="fas fa-trash"></i> Sil</button>` : '';

            let formHtml = canEditRecord ? `
                <hr style="border:0; border-top: 1px solid var(--border-color); margin: 1.5rem 0;">
                <form onsubmit="submitForm(event, this);">
                    <input type="hidden" name="action" value="respond">
                    <input type="hidden" name="message_id" value="${message.id}">
                    <textarea name="response" class="form-control" style="min-height:100px;" placeholder="Yanıtınızı buraya yazın..." required>${message.admin_yaniti || ''}</textarea>
                    <div class="form-check">
                        <input type="checkbox" name="mark_resolved" id="resolved_${message.id}" value="1" ${message.cozuldu ? 'checked' : ''}>
                        <label for="resolved_${message.id}">Bu konuyu çözüldü olarak işaretle</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Yanıtı Gönder / Güncelle</button>
                </form>
            ` : '<div class="info-box"><i class="fas fa-ban"></i> Mesajları yanıtlama yetkiniz bulunmuyor.</div>';

            conversationHtml += `
                <div class="card">
                    <div class="card-header"><h3 class="card-title">${escapeHtml(message.konu)}</h3>${deleteBtn}</div>
                    <div class="card-body">${userMessageHtml}${adminResponseHtml}${formHtml}</div>
                </div>
            `;
        });

        detailPlaceholder.style.display = 'none';
        detailContent.style.display = 'block';
        detailContent.innerHTML = conversationHtml;
    }

    window.deleteMessage = function(event, messageId) {
        event.stopPropagation();
        if (!confirm('Bu mesaj konusunu silmek istediğinizden emin misiniz? Bu işlem geri alınamaz.')) return;
        submitAction({ action: 'delete_message', message_id: messageId });
    }

    window.deleteConversation = function(event, userId) {
        event.stopPropagation();
        if (!confirm('Bu kullanıcıya ait TÜM mesajları kalıcı olarak silmek istediğinizden emin misiniz? Bu işlem geri alınamaz.')) return;
        submitAction({ action: 'delete_conversation', user_id: userId });
    }

    window.submitForm = function(event, form) {
        event.preventDefault();
        submitAction(new FormData(form));
    }

    function submitAction(formData) {
        const body = formData instanceof FormData ? formData : new URLSearchParams(Object.entries(formData));
        fetch(window.location.href, { method: 'POST', body: body })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message || 'İşlem başarılı.', 'success');
                setTimeout(() => window.location.reload(), 1500);
            } else {
                showToast(data.message || 'Bir hata oluştu.', 'danger');
            }
        })
        .catch(() => showToast('Bir ağ hatası oluştu. Lütfen tekrar deneyin.', 'danger'));
    }

    function escapeHtml(text) {
        if (text === null || typeof text === 'undefined') return '';
        const div = document.createElement('div');
        div.innerText = text;
        return div.innerHTML.replace(/\n/g, '<br>');
    }

    const toastMessage = '<?php echo $toast_message; ?>';
    if (toastMessage) showToast(toastMessage, '<?php echo $toast_type; ?>');

    const menuToggle = document.getElementById('menu-toggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebar-overlay');
    const sidebarCloseBtn = document.getElementById('sidebar-close-btn');

    const closeSidebar = () => { sidebar.classList.remove('open'); sidebarOverlay.classList.remove('open'); };
    if(menuToggle) { menuToggle.addEventListener('click', () => { sidebar.classList.add('open'); sidebarOverlay.classList.add('open'); }); sidebarOverlay.addEventListener('click', closeSidebar); sidebarCloseBtn.addEventListener('click', closeSidebar); }

    document.getElementById('theme-toggle').addEventListener('click', () => {
        const htmlElement = document.documentElement;
        if (htmlElement.classList.contains('dark')) { htmlElement.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); }
        else { htmlElement.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); }
    });
});

function showToast(message, type = 'success') {
    let container = document.querySelector('.toast-container');
    if (!container) { container = document.createElement('div'); container.className = 'toast-container'; document.body.appendChild(container); }
    const toast = document.createElement('div'); toast.className = `toast toast-${type}`;
    toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-times-circle'} toast-icon"></i><span>${message}</span>`;
    container.appendChild(toast); setTimeout(() => toast.remove(), 5000);
}
</script>
</body>
</html>
