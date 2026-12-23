<?php
session_start();
header("Content-Type: text/html; charset=utf-8");

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["admin", "god"]);


    

// POST İŞLEMLERİ (Şifre Değiştirme ve Silme)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    $conn_action = connectToDatabase();
    $action = $_POST["action"];
    $user_id = isset($_POST["user_id"])
        ? filter_var($_POST["user_id"], FILTER_VALIDATE_INT)
        : 0;

    // SİLME İŞLEMİ (can_delete_record yetkisi aranır)
    if ($action === "delete_user" && $user_id > 0) {
        if (!$can_delete) {
            $_SESSION["toast_message"] = "Kayıtları silme yetkiniz bulunmuyor!";
            $_SESSION["toast_type"] = "danger";
        } else {
            $deleteStmt = $conn_action->prepare(
                "DELETE FROM users WHERE id = ?",
            );
            $deleteStmt->bind_param("i", $user_id);
            if ($deleteStmt->execute()) {
                $_SESSION["toast_message"] = "Kullanıcı başarıyla silindi.";
                $_SESSION["toast_type"] = "success";
            } else {
                $_SESSION["toast_message"] =
                    "Hata: Kullanıcı silinemedi. " . $deleteStmt->error;
                $_SESSION["toast_type"] = "danger";
            }
            $deleteStmt->close();
        }
    }
    // ŞİFRE DEĞİŞTİRME / DÜZENLEME İŞLEMİ (can_edit_record yetkisi aranır)
    elseif (
        $action === "change_password" &&
        $user_id > 0 &&
        !empty($_POST["new_password"])
    ) {
        if (!$can_edit) {
            $_SESSION["toast_message"] =
                "Kayıtları düzenleme yetkiniz bulunmuyor!";
            $_SESSION["toast_type"] = "danger";
        } else {
            $new_password = $_POST["new_password"];
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);

            $updateStmt = $conn_action->prepare(
                "UPDATE users SET password = ? WHERE id = ?",
            );
            $updateStmt->bind_param("si", $hashedPassword, $user_id);
            if ($updateStmt->execute()) {
                $_SESSION["toast_message"] =
                    "Kullanıcının şifresi başarıyla güncellendi.";
                $_SESSION["toast_type"] = "success";
            } else {
                $_SESSION["toast_message"] =
                    "Hata: Şifre güncellenemedi. " . $updateStmt->error;
                $_SESSION["toast_type"] = "danger";
            }
            $updateStmt->close();
        }
    }
    $conn_action->close();
    header("Location: kullanicilariyonet.php");
    exit();
}

$conn_page = connectToDatabase();
$users_data = [];

$sql = "SELECT id, username, email, created_at FROM users ORDER BY id ASC";
$stmt = $conn_page->prepare($sql);

if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $users_data[] = $row;
        }
    }
    $stmt->close();
}

$toast_message = "";
if (isset($_SESSION["toast_message"])) {
    $toast_message = $_SESSION["toast_message"];
    $toast_type = $_SESSION["toast_type"] ?? "success";
    unset($_SESSION["toast_message"], $_SESSION["toast_type"]);
}

$conn_page->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kullanıcı Yönetimi - Yönetim Paneli</title>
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
        body {
            font-family: var(--font-body); background-color: var(--bg);
            color: var(--text); line-height: 1.5;
            -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale;
            transition: background-color 0.3s, color 0.3s;
        }
        .app-container { display: flex; min-height: 100vh; }
        .sidebar {
            width: 260px; background-color: var(--surface);
            border-right: 1px solid var(--line);
            display: flex; flex-direction: column; flex-shrink: 0;
            transition: transform 0.3s ease, background-color 0.3s; position: relative;
        }
        .sidebar-header { padding: 1.5rem; border-bottom: 1px solid var(--line); text-align: center; }
        .sidebar .logo {
            font-family: var(--font-display); font-size: 2rem;
            font-weight: 600; color: var(--brass);
            text-decoration: none;
        }
        .sidebar-nav { flex-grow: 1; overflow-y: auto; padding: 1rem; }
        .nav-section-title {
            padding: 0.5rem 0.75rem; margin-top: 1rem;
            font-size: 0.75rem; font-weight: 600;
            color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.05em;
            font-family: var(--font-mono);
        }
        .sidebar-menu { list-style: none; }
        .sidebar-menu li a {
            display: flex; align-items: center; gap: 0.8rem;
            padding: 0.7rem 0.9rem; border-radius: 999px;
            color: var(--text-dim); text-decoration: none;
            font-weight: 500; margin: 0.25rem 0;
            transition: background-color 0.2s ease, color 0.2s ease;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .sidebar-menu li a:hover { background-color: var(--surface-2); color: var(--brass); }
        .sidebar-menu li a.active { background-color: var(--brass); color: #1a1206; font-weight: 600; }
        .sidebar-menu li a i { width: 20px; text-align: center; font-size: 1.1rem; }

        .main-wrapper { display: flex; flex-direction: column; flex-grow: 1; width: calc(100% - 260px); min-width: 0; }
        .main-header {
            background-color: var(--surface); border-bottom: 1px solid var(--line);
            padding: 0.8rem 1.5rem; display: flex; justify-content: space-between; align-items: center;
            position: sticky; top: 0; z-index: 50; height: 65px; flex-shrink: 0;
            transition: background-color 0.3s;
        }
        .header-left { display: flex; align-items: center; gap: 1rem; }
        .menu-toggle { display: none; background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text); }
        .header-title { font-family: var(--font-display); font-size: 1.5rem; font-weight: 600; color: var(--text); }

        .header-right { display: flex; align-items: center; gap: 1rem; }
        .theme-toggle-btn {
            background: none; border: 1px solid var(--line);
            color: var(--text-dim); cursor: pointer; width: 40px; height: 40px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; font-size: 1.1rem; transition: all 0.2s ease;
        }
        .theme-toggle-btn:hover { color: var(--brass); border-color: var(--brass); background-color: var(--surface-2);}
        .theme-toggle-btn .fa-sun { display: none; }
        .theme-toggle-btn .fa-moon { display: block; }
        html.dark .theme-toggle-btn .fa-sun { display: block; }
        html.dark .theme-toggle-btn .fa-moon { display: none; }

        .user-profile-badge {
            display: inline-flex; align-items: center; background-color: var(--surface-2);
            padding: 0.3rem 0.4rem 0.3rem 1rem; border-radius: 50px; border: 1px solid var(--line);
        }

        .logout-btn {
            background: none; border: none; color: var(--text-dim); cursor: pointer;
            font-size: 0.9rem; font-weight: 500; display: flex; align-items: center; gap: 0.5rem;
            padding: 0.5rem; border-radius: 999px; transition: all 0.2s ease;
        }
        .logout-btn:hover { color: var(--seal); background-color: var(--surface-2); }
        .main-content { padding: 2rem; overflow-y: auto; flex-grow: 1; min-width: 0; }
        .card { background-color: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--line); margin-bottom: 2rem; overflow: hidden; }
        .card-header { padding: 1rem 1.5rem; border-bottom: 1px solid var(--line); display: flex; justify-content: space-between; align-items: center; }
        .card-title { font-family: var(--font-display); font-size: 1.25rem; font-weight: 600; display: flex; align-items: center; gap: 0.75rem; }
        .card-title i { color: var(--brass); }
        .card-body { padding: 1.5rem; }

        .input-field { width: 100%; padding: 0.75rem 1rem; font-size: 1rem; background-color: var(--surface-2); border: 1px solid var(--line-strong); border-radius: var(--radius-sm); color: var(--text); font-family: var(--font-body); }
        .input-field:focus { outline: none; border-color: var(--brass); box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent); }
        .table-controls { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem; }
        .table-search { flex-grow: 1; max-width: 400px; }

        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.6rem 1.2rem; font-size: 0.9rem; font-weight: 700; border-radius: 999px; cursor: pointer; text-decoration: none; border: 1px solid transparent; font-family: var(--font-body); transition: transform .12s ease, filter .15s ease; }
        .btn:hover { filter: brightness(1.08); }
        .btn:active { transform: scale(.97); }
        .btn-primary { background-color: var(--brass); color: #1a1206; }
        .btn-danger { background-color: var(--seal); color: white; }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.8rem; }

        .info-box { background-color: var(--surface-2); border-left: 4px solid var(--brass); padding: 1rem; margin-bottom: 1.5rem; border-radius: var(--radius-sm); font-size: 0.9rem; color: var(--text); }

        .table-wrapper { overflow-x: auto; border: 1px solid var(--line); border-radius: var(--radius); }
        .data-table { border-collapse: collapse; width: 100%; }
        .data-table th, .data-table td { padding: 1rem 1.25rem; text-align: left; vertical-align: middle; white-space: nowrap; }
        .data-table th { background-color: var(--surface-2); font-weight: 600; color: var(--text-dim); text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.05em; border-bottom: 2px solid var(--line); font-family: var(--font-mono); }
        .data-table tbody tr:hover { background-color: var(--surface-2); }
        .data-table td { border-bottom: 1px solid var(--line); }
        .data-table td.action-buttons { text-align: right; }

        .actions-container { display: flex; gap: 0.5rem; align-items: center; justify-content: flex-end; }
        .password-form { display: flex; gap: 0.5rem; align-items: center; }
        .password-form .input-field { max-width: 180px; padding: 0.4rem 0.8rem; font-size: 0.8rem; }
        .delete-form { display: inline-flex; }

        .no-data { text-align: center; padding: 4rem 2rem; color: var(--text-dim); }
        .no-data i { font-size: 3rem; margin-bottom: 1rem; display: block; color: var(--line); }

        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 999; display: flex; flex-direction: column; gap: 1rem; max-width: 400px; pointer-events: none; margin: 0; padding: 0; }
        .toast { display: flex; align-items: center; gap: 1rem; padding: 1rem 1.5rem; border-radius: var(--radius); background: var(--ok); color: white; font-weight: 500; pointer-events: auto; transform: translateX(120%); opacity: 0; animation: slideInFromRight 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55) forwards, slideOutToRight 0.3s ease-in 4.5s forwards; }
        .toast-danger { background: var(--seal); }
        @keyframes slideInFromRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes slideOutToRight { from { transform: translateX(0); opacity: 1; } to { transform: translateX(120%); opacity: 0; } }

        .sidebar-overlay { display: none; }
        .sidebar-close-btn { display: none; }
        @media (max-width: 1024px) { .sidebar { position: fixed; top: 0; left: 0; bottom: 0; transform: translateX(-100%); z-index: 1000; } .sidebar.open { transform: translateX(0); } .sidebar-overlay { display: block; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999; opacity: 0; visibility: hidden; } .sidebar-overlay.open { opacity: 1; visibility: visible; } .menu-toggle { display: block; } .main-wrapper { width: 100%; } .sidebar-close-btn { display: block; position: absolute; top: 1.25rem; right: 1.25rem; background: none; border: none; font-size: 1.5rem; color: var(--text-dim); cursor: pointer; } }
        @media (max-width: 768px) { .main-content { padding: 1rem; } .header-title { display: none; } .header-right { gap: 0.5rem; } .desktop-only { display: none !important; } .actions-container { flex-direction: row; gap: 0.5rem; } .password-form { flex-grow: 1; } .password-form .input-field { min-width: 100px; } }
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
<div class="app-container">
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
                ): ?><li><a href="kullanicilariyonet.php" class="active"><i class="fas fa-users-cog"></i> Kullanıcı Yönetimi</a></li><?php endif; ?>
                <?php if (
                    can_access_page("mesajlari_yonet.php")
                ): ?><li style="background-color:var(--seal); border-radius:999px;"><a style="color:white;" href="mesajlari_yonet.php"><i class="fas fa-times-circle"></i> Gelen Kutusu</a></li><?php endif; ?>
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
            <div class="nav-section-title">Veritabanı Paneli</div>
            <ul class="sidebar-menu"><li><a href="adminpaneli.php"><i class="fas fa-tachometer-alt"></i> Veri Paneli</a></li></ul>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="main-header">
            <div class="header-left">
                <button class="menu-toggle" id="menu-toggle"><i class="fas fa-bars"></i></button>
                <h1 class="header-title">Kullanıcı Yönetimi</h1>
            </div>
            <div class="header-right">
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir"><i class="fas fa-moon"></i><i class="fas fa-sun"></i></button>
                <div class="user-profile-badge desktop-only">
                    <div style="display: flex; flex-direction: column; line-height: 1.2; margin-right: 0.8rem; text-align: right;">
                        <span style="font-size: 0.85rem; font-weight: 700; color: var(--text);"><?php echo htmlspecialchars(
                            strtoupper($username),
                        ); ?></span>
                        <span style="font-size: 0.7rem; font-weight: 600; color: var(--brass);"><?php echo $is_god
                            ? "GOD"
                            : "Yetkili"; ?></span>
                    </div>
                    <div style="width: 34px; height: 34px; border-radius: 50%; background: var(--brass); color: #1a1206; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.1rem; box-shadow: 0 2px 5px rgba(0,0,0,0.2);">
                        <?php echo strtoupper(
                            mb_substr($username, 0, 1, "UTF-8"),
                        ); ?>
                    </div>
                </div>
                <a href="adminpaneli.php?logout=1" class="logout-btn" title="Çıkış Yap"><i class="fas fa-sign-out-alt"></i> <span class="desktop-only">Çıkış</span></a>
            </div>
        </header>

        <main class="main-content">
            <div class="card">
                <div class="card-header"><h2 class="card-title"><i class="fas fa-users"></i> Kayıtlı Kullanıcılar</h2></div>
                <div class="card-body">
                    <div class="table-controls">
                        <div class="table-search"><input type="search" id="userSearchInput" class="input-field" placeholder="Kullanıcı adı veya e-postada ara..."></div>
                    </div>
                    <div class="info-box"><p><strong>Toplam Kullanıcı:</strong> <span id="user-count"><?php echo count(
                        $users_data,
                    ); ?></span></p></div>
                    <?php if (!empty($users_data)): ?>
                        <div class="table-wrapper">
                            <table class="data-table" id="usersTable">
                                <thead>
                                    <tr>
                                        <th>ID</th><th>Kullanıcı Adı</th><th>E-posta</th><th>Kayıt Tarihi</th>
                                        <?php if (
                                            $can_edit ||
                                            $can_delete
                                        ): ?><th style="text-align:right;">İşlemler</th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users_data as $user): ?>
                                        <tr>
                                            <td data-label="ID"><?php echo $user[
                                                "id"
                                            ]; ?></td>
                                            <td data-label="Kullanıcı Adı"><?php echo htmlspecialchars(
                                                $user["username"],
                                            ); ?></td>
                                            <td data-label="E-posta"><?php echo htmlspecialchars(
                                                $user["email"],
                                            ); ?></td>
                                            <td data-label="Kayıt Tarihi"><?php echo date(
                                                "d.m.Y H:i",
                                                strtotime($user["created_at"]),
                                            ); ?></td>

                                            <?php if (
                                                $can_edit ||
                                                $can_delete
                                            ): ?>
                                            <td class="action-buttons" data-label="İşlemler">
                                                <div class="actions-container">
                                                    <?php if (
                                                        $can_edit
                                                    ): ?>
                                                    <form method="post" action="" class="password-form" onsubmit="return confirm('Şifreyi değiştirmek istediğinizden emin misiniz?');">
                                                        <input type="hidden" name="action" value="change_password">
                                                        <input type="hidden" name="user_id" value="<?php echo $user[
                                                            "id"
                                                        ]; ?>">
                                                        <input type="password" name="new_password" class="input-field" placeholder="Yeni Şifre" required>
                                                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-key"></i> Değiştir</button>
                                                    </form>
                                                    <?php endif; ?>

                                                    <?php if (
                                                        $can_delete
                                                    ): ?>
                                                    <form method="post" action="" class="delete-form" onsubmit="return confirm('Bu kullanıcıyı silmek istediğinizden emin misiniz?');">
                                                        <input type="hidden" name="action" value="delete_user">
                                                        <input type="hidden" name="user_id" value="<?php echo $user[
                                                            "id"
                                                        ]; ?>">
                                                        <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Sil</button>
                                                    </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="no-data"><i class="fas fa-user-slash"></i><p>Sistemde kayıtlı kullanıcı bulunamadı.</p></div>
                    <?php endif; ?>
                    <div class="no-data" id="no-results-message" style="display: none;"><i class="fas fa-search"></i><p>Uygun kullanıcı bulunamadı.</p></div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const toastMessage = '<?php echo $toast_message; ?>';
    if (toastMessage) { showToast(toastMessage, '<?php echo $toast_type; ?>'); }

    const menuToggle = document.getElementById('menu-toggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebar-overlay');
    const sidebarCloseBtn = document.getElementById('sidebar-close-btn');
    const closeSidebar = () => { sidebar.classList.remove('open'); sidebarOverlay.classList.remove('open'); };
    if(menuToggle) { menuToggle.addEventListener('click', () => { sidebar.classList.add('open'); sidebarOverlay.classList.add('open'); }); sidebarOverlay.addEventListener('click', closeSidebar); sidebarCloseBtn.addEventListener('click', closeSidebar); }

    document.getElementById('theme-toggle').addEventListener('click', () => { const html = document.documentElement; if (html.classList.contains('dark')) { html.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); } else { html.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); } });

    const searchInput = document.getElementById('userSearchInput');
    if (searchInput) { searchInput.addEventListener('keyup', filterUsers); }
});

function filterUsers() {
    const filter = document.getElementById("userSearchInput").value.toUpperCase();
    const rows = document.getElementById("usersTable").querySelector("tbody").querySelectorAll("tr");
    const noResultsMessage = document.getElementById("no-results-message");
    let visibleCount = 0;
    for (const tr of rows) {
        if (tr.cells[1] && tr.cells[2]) {
            if ((tr.cells[1].textContent || tr.cells[1].innerText).toUpperCase().includes(filter) || (tr.cells[2].textContent || tr.cells[2].innerText).toUpperCase().includes(filter)) {
                tr.style.display = ""; visibleCount++;
            } else { tr.style.display = "none"; }
        }
    }
    document.getElementById('user-count').textContent = visibleCount;
    noResultsMessage.style.display = (visibleCount === 0 && rows.length > 0) ? "" : "none";
}

function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) { container = document.createElement('div'); container.id = 'toast-container'; container.className = 'toast-container'; document.body.appendChild(container); }
    const toast = document.createElement('div'); toast.className = `toast toast-${type}`; toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-times-circle'}"></i><span>${message}</span>`;
    container.appendChild(toast); setTimeout(() => toast.remove(), 5000);
}
</script>
</body>
</html>
