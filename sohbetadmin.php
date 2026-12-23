<?php
session_start();


require_once "config.php";
require_once "auth.php";
check_access(["admin", "god"]);
require_once "database.php";
$pdo = connectToDatabase();

// AES Şifreleme Fonksiyonları (Adminin kendi mesaj atması için)
function encrypt_msg($text) {
    $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));
    $encrypted = openssl_encrypt($text, 'aes-256-cbc', SECRET_KEY, 0, $iv);
    return base64_encode($encrypted . '::' . $iv);
}

// --- POST İŞLEMLERİ (AJAX/FORM) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    try {
        if ($action === 'change_password') {
            $user_id = (int)$_POST['user_id'];
            $new_pass = $_POST['new_password'];
            $hash = password_hash($new_pass, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("UPDATE chat_users SET password = ? WHERE id = ?");
            $stmt->execute([$hash, $user_id]);
            exit(json_encode(['status' => 'success', 'msg' => 'Şifre başarıyla güncellendi.']));
        }

        if ($action === 'unban_user') {
            $user_id = (int)$_POST['user_id'];
            $pdo->prepare("UPDATE chat_users SET banned_until = NULL WHERE id = ?")->execute([$user_id]);
            exit(json_encode(['status' => 'success', 'msg' => 'Kullanıcının banı kaldırıldı.']));
        }

        if ($action === 'delete_user') {
            $user_id = (int)$_POST['user_id'];
            $pdo->prepare("DELETE FROM chat_users WHERE id = ?")->execute([$user_id]);
            $pdo->prepare("DELETE FROM chat_public_messages WHERE sender_id = ?")->execute([$user_id]);
            $pdo->prepare("DELETE FROM chat_private_messages WHERE sender_id = ? OR receiver_id = ?")->execute([$user_id, $user_id]);
            exit(json_encode(['status' => 'success', 'msg' => 'Kullanıcı ve tüm verileri silindi.']));
        }

        if ($action === 'delete_message') {
            $msg_id = (int)$_POST['msg_id'];
            $type = $_POST['msg_type']; // 'public' or 'private'
            $table = $type === 'public' ? 'chat_public_messages' : 'chat_private_messages';
            $pdo->prepare("DELETE FROM {$table} WHERE id = ?")->execute([$msg_id]);
            exit(json_encode(['status' => 'success', 'msg' => 'Mesaj silindi.']));
        }

        if ($action === 'send_as_user') {
            $sender_id = (int)$_POST['sender_id'];
            $receiver_id = (int)$_POST['receiver_id']; // 0 is public
            $message = trim($_POST['message']);
            
            $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
            $encrypted_message = encrypt_msg($message);

            if ($receiver_id === 0) {
                $pdo->prepare("INSERT INTO chat_public_messages (sender_id, message) VALUES (?, ?)")->execute([$sender_id, $encrypted_message]);
            } else {
                $pdo->prepare("INSERT INTO chat_private_messages (sender_id, receiver_id, message) VALUES (?, ?, ?)")->execute([$sender_id, $receiver_id, $encrypted_message]);
            }
            exit(json_encode(['status' => 'success', 'msg' => 'Mesaj belirtilen kullanıcının ağzından gönderildi.']));
        }

        if ($action === 'wipe_chat') {
            $pdo->query("TRUNCATE TABLE chat_public_messages");
            $pdo->query("TRUNCATE TABLE chat_private_messages");
            exit(json_encode(['status' => 'success', 'msg' => 'Tüm sohbet geçmişi tamamen silindi!']));
        }

    } catch (Exception $e) {
        exit(json_encode(['status' => 'error', 'msg' => 'Hata: ' . $e->getMessage()]));
    }
}

// --- VERİLERİ ÇEKME ---
$users = $pdo->query("SELECT *, IF(banned_until > NOW(), 1, 0) as is_banned FROM chat_users ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
$public_msgs = $pdo->query("SELECT m.id, m.sender_id, u.username, m.message, m.created_at FROM chat_public_messages m LEFT JOIN chat_users u ON m.sender_id = u.id ORDER BY m.id DESC LIMIT 100")->fetch_all(MYSQLI_ASSOC);
$ip_logs = $pdo->query("SELECT * FROM chat_ip_logs ORDER BY id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NiceShare - Gelişmiş Yönetim Paneli</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Bebas+Neue&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    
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
        body {
            font-family: var(--font-body); background-color: var(--bg);
            color: var(--text); line-height: 1.5; overflow: hidden; height: 100vh; display: flex;
        }

        /* Menü Animasyon ve Buton (120fps hedeflenen transitionlar) */
        .menu-btn {
            background: transparent; border: none; cursor: pointer; padding: 0;
            display: none; justify-content: center; align-items: center; width: 40px; height: 40px; z-index: 1000;
        }
        .line {
            fill: none; stroke: var(--text); stroke-width: 6; stroke-linecap: round;
            transition: stroke-dasharray 400ms cubic-bezier(0.16, 1, 0.3, 1), stroke-dashoffset 400ms cubic-bezier(0.16, 1, 0.3, 1);
        }
        .line-top { stroke-dasharray: 60 207; }
        .line-middle { stroke-dasharray: 60 60; }
        .line-bottom { stroke-dasharray: 60 207; }
        .menu-btn.active .line-top { stroke-dasharray: 90 207; stroke-dashoffset: -134; }
        .menu-btn.active .line-middle { stroke-dasharray: 1 60; stroke-dashoffset: -30; opacity: 0; }
        .menu-btn.active .line-bottom { stroke-dasharray: 90 207; stroke-dashoffset: -134; }

        /* Sidebar */
        .sidebar {
            width: 280px; background-color: var(--surface); border-right: 1px solid var(--line);
            display: flex; flex-direction: column; flex-shrink: 0; transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            z-index: 999;
        }
        .sidebar-brand { padding: 24px; border-bottom: 1px solid var(--line); text-align: center; }
        .sidebar-brand h1 { font-family: var(--font-display); font-size: 38px; letter-spacing: 4px; color: var(--brass); font-weight: 600; }
        .sidebar-menu { list-style: none; padding: 15px; flex: 1; overflow-y: auto; }
        .sidebar-menu li a {
            display: flex; align-items: center; gap: 12px; padding: 12px 15px; border-radius: 999px;
            color: var(--text-dim); text-decoration: none; font-weight: 500; margin-bottom: 8px;
            transition: all 0.2s ease;
        }
        .sidebar-menu li a:hover { background-color: var(--surface-2); color: var(--brass); }
        .sidebar-menu li a.active { background-color: var(--brass); color: #1a1206; }

        /* Main Content */
        .main-wrapper { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .header {
            height: 70px; background: var(--surface); border-bottom: 1px solid var(--line);
            display: flex; align-items: center; padding: 0 24px; gap: 15px;
        }
        .header h2 { font-family: var(--font-display); font-size: 1.5rem; font-weight: 600; color: var(--text); }
        .content { flex: 1; padding: 24px; overflow-y: auto; }

        /* Cards & Tables */
        .tab-content { display: none; animation: fadeIn 0.3s ease; }
        .tab-content.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        .card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 20px; margin-bottom: 24px; box-shadow: var(--shadow); }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .card-title { font-family: var(--font-display); font-size: 1.25rem; font-weight: 600; display: flex; align-items: center; gap: 10px; color: var(--text); }
        .card-title i { color: var(--brass); }

        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid var(--line); font-size: 0.9rem; }
        th { color: var(--text-dim); text-transform: uppercase; font-size: 0.75rem; letter-spacing: 1px; font-family: var(--font-mono); }
        tbody tr:hover { background: var(--surface-2); }

        .badge { padding: 4px 8px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; font-family: var(--font-mono); }
        .badge-danger { background: var(--seal); color: #fff; }
        .badge-success { background: var(--ok); color: #fff; }
        .badge-warning { background: var(--brass); color: #1a1206; }

        /* Forms & Buttons */
        .btn {
            display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 999px;
            font-size: 0.85rem; font-weight: 700; cursor: pointer; border: none; transition: transform 0.12s ease, filter 0.15s ease; color: #fff; text-decoration: none; font-family: var(--font-body);
        }
        .btn:hover { filter: brightness(1.08); }
        .btn:active { transform: scale(0.97); }
        .btn-primary { background: var(--brass); color: #1a1206; }
        .btn-danger { background: var(--seal); }
        .btn-success { background: var(--ok); }
        .btn-sm { padding: 5px 10px; font-size: 0.75rem; }

        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; color: var(--text-dim); font-size: 0.85rem; font-family: var(--font-mono); }
        .form-control {
            width: 100%; padding: 10px 15px; background: var(--surface-2); border: 1px solid var(--line-strong);
            color: var(--text); border-radius: var(--radius-sm); font-family: var(--font-body);
        }
        .form-control:focus { outline: none; border-color: var(--brass); }

        .form-row { display: flex; gap: 15px; }
        .form-row > div { flex: 1; }

        /* Toast */
        .toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 999; display: flex; flex-direction: column; gap: 10px; }
        .toast {
            background: var(--surface); border-left: 4px solid var(--brass); padding: 15px 20px;
            border-radius: var(--radius); box-shadow: var(--shadow); color: var(--text);
            animation: slideIn 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

        .top-bar {
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .back-link {
            color: var(--brass);
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: var(--font-body);
        }

        .back-link:hover { text-decoration: underline; }

        .theme-toggle-btn { background: none; border: 1px solid var(--line); color: var(--text-dim); cursor: pointer; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; transition: all 0.2s ease; }
        .theme-toggle-btn:hover { color: var(--brass); border-color: var(--brass); background-color: var(--surface-2); }
        .theme-toggle-btn .fa-sun { display: none; }
        .theme-toggle-btn .fa-moon { display: block; }
        html.dark .theme-toggle-btn .fa-sun { display: block; }
        html.dark .theme-toggle-btn .fa-moon { display: none; }

        /* Mobile */
        .overlay {
            position: fixed; top:0; left:0; right:0; bottom:0; background: rgba(0,0,0,0.6); backdrop-filter: blur(2px);
            z-index: 998; opacity: 0; pointer-events: none; transition: opacity 0.4s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .overlay.open { opacity: 1; pointer-events: auto; }

        @media (max-width: 768px) {
            .menu-btn { display: flex; }
            .sidebar { position: fixed; left: 0; transform: translateX(-100%); height: 100%; box-shadow: 5px 0 25px rgba(0,0,0,0.5); }
            .sidebar.open { transform: translateX(0); }
            .header { padding: 0 15px; }
            .content { padding: 15px; }
            .form-row { flex-direction: column; }
            table { display: block; overflow-x: auto; white-space: nowrap; }
        }
    </style>
</head>
<body>

    <!-- Mobile Overlay -->
    <div class="overlay" id="mobile-overlay" onclick="toggleMenu()"></div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <h1>NiceShare Admin</h1>
        </div>
        <ul class="sidebar-menu">
            <li><a href="#" class="tab-link active" data-target="tab-users"><i class="fas fa-users"></i> Kullanıcı Yönetimi</a></li>
            <li><a href="#" class="tab-link" data-target="tab-messages"><i class="fas fa-comments"></i> Mesaj Yönetimi</a></li>
            <li><a href="#" class="tab-link" data-target="tab-impersonate"><i class="fas fa-user-secret"></i> Admin Mesaj Gönderimi</a></li>
            <li><a href="#" class="tab-link" data-target="tab-logs"><i class="fas fa-shield-alt"></i> Güvenlik Logları</a></li>
            <li><a href="#" class="tab-link" data-target="tab-danger"><i class="fas fa-exclamation-triangle"></i> Tehlikeli Bölge</a></li>
        </ul>
    </aside>

    <!-- Main Content -->
    <div class="main-wrapper">
        <header class="header">
            <button class="menu-btn" id="menuBtn" onclick="toggleMenu()">
                <svg width="40" height="40" viewBox="0 0 100 100">
                    <path class="line line-top" d="M 20,29.000046 H 80.000231 C 80.000231,29.000046 94.498839,28.817352 94.532987,66.711331 94.543142,77.980673 90.966081,81.670246 85.259173,81.668997 79.552261,81.667751 75.000211,74.999942 75.000211,74.999942 L 25.000021,25.000058" />
                    <path class="line line-middle" d="M 20,50 H 80" />
                    <path class="line line-bottom" d="M 20,70.999954 H 80.000231 C 80.000231,70.999954 94.498839,71.182648 94.532987,33.288669 94.543142,22.019327 90.966081,18.329754 85.259173,18.331003 79.552261,18.332249 75.000211,25.000058 75.000211,25.000058 L 25.000021,74.999942" />
                </svg>
            </button>
            <h2 id="page-title">Kullanıcı Yönetimi</h2>
            <div style="display: flex; align-items: center; gap: 1rem;">
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir">
                    <i class="fas fa-moon"></i><i class="fas fa-sun"></i>
                </button>
                <a href="adminpaneli.php" class="back-link"><i class="fas fa-arrow-left"></i> Panele Dön</a>
            </div>
        </header>

        <div class="content">
            
            <!-- SEKMELER -->

            <!-- KULLANICI YÖNETİMİ -->
            <div id="tab-users" class="tab-content active">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title"><i class="fas fa-users"></i> Tüm Kayıtlı Kullanıcılar</div>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Kullanıcı Adı</th>
                                <th>Son Görülme</th>
                                <th>Durum</th>
                                <th style="text-align: right;">İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($users as $u): ?>
                            <tr>
                                <td><?= $u['id'] ?></td>
                                <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                                <td><?= $u['last_seen'] ?></td>
                                <td>
                                    <?php if($u['is_banned']): ?>
                                        <span class="badge badge-danger">Banlı (<?= $u['banned_until'] ?>)</span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Aktif</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; gap: 5px; display: flex; justify-content: flex-end;">
                                    <button class="btn btn-primary btn-sm" onclick="openPasswordModal(<?= $u['id'] ?>, '<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>')"><i class="fas fa-key"></i> Şifre Değiştir</button>
                                    <?php if($u['is_banned']): ?>
                                        <button class="btn btn-success btn-sm" onclick="doAction('unban_user', {user_id: <?= $u['id'] ?>})"><i class="fas fa-unlock"></i> Ban Kaldır</button>
                                    <?php endif; ?>
                                    <button class="btn btn-danger btn-sm" onclick="confirmDeleteUser(<?= $u['id'] ?>)"><i class="fas fa-trash"></i> Sil</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Şifre Değiştirme Modülü (Form) -->
                <div class="card" id="password-card" style="display:none; border-color: var(--primary);">
                    <div class="card-header">
                        <div class="card-title"><i class="fas fa-key"></i> <span id="pwd-username-display"></span> Şifresini Değiştir</div>
                        <button class="btn btn-danger btn-sm" onclick="document.getElementById('password-card').style.display='none'"><i class="fas fa-times"></i></button>
                    </div>
                    <form id="form-change-password" onsubmit="submitPassword(event)">
                        <input type="hidden" id="pwd_user_id" name="user_id">
                        <input type="hidden" name="action" value="change_password">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Yeni Şifre</label>
                                <input type="text" name="new_password" class="form-control" placeholder="Yeni şifreyi girin" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Şifreyi Güncelle</button>
                    </form>
                </div>
            </div>

            <!-- MESAJ YÖNETİMİ -->
            <div id="tab-messages" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title"><i class="fas fa-comment-dots"></i> Genel Sohbet Mesajları</div>
                        <button class="btn btn-primary" onclick="decryptAllMessages()"><i class="fas fa-unlock-alt"></i> Tüm Şifreleri Çöz</button>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Gönderen</th>
                                <th>Şifreli Mesaj (Base64)</th>
                                <th>Tarih</th>
                                <th style="text-align: right;">Sil</th>
                            </tr>
                        </thead>
                        <tbody id="messages-tbody">
                            <?php foreach($public_msgs as $m): ?>
                            <tr>
                                <td><?= $m['id'] ?></td>
                                <td><span class="badge badge-warning"><?= htmlspecialchars($m['username'] ?? 'Silinmiş') ?></span></td>
                                <td class="encrypted-msg" data-raw="<?= htmlspecialchars($m['message']) ?>">
                                    <div style="max-width:300px; overflow:hidden; text-overflow:ellipsis; font-family:'IBM Plex Mono', monospace; font-size:11px; color:var(--text-muted);">
                                        <?= htmlspecialchars($m['message']) ?>
                                    </div>
                                </td>
                                <td><small><?= $m['created_at'] ?></small></td>
                                <td style="text-align: right;">
                                    <button class="btn btn-danger btn-sm" onclick="doAction('delete_message', {msg_id: <?= $m['id'] ?>, msg_type: 'public'})"><i class="fas fa-trash"></i></button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ADMIN MESAJ GÖNDERİMİ (IMPERSONATION) -->
            <div id="tab-impersonate" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title"><i class="fas fa-user-secret"></i> Başkası Adına Mesaj Gönder</div>
                    </div>
                    <form onsubmit="submitImpersonate(event)">
                        <input type="hidden" name="action" value="send_as_user">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Gönderen Kullanıcı (Kimmiş gibi davranılacak?)</label>
                                <select name="sender_id" class="form-control" required>
                                    <option value="" disabled selected>-- Gönderen Seçin --</option>
                                    <?php foreach($users as $u): ?>
                                        <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['username']) ?> (ID: <?= $u['id'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Alıcı (Genel Oda veya Özel Kullanıcı)</label>
                                <select name="receiver_id" class="form-control" required>
                                    <option value="0" style="font-weight:bold; color:var(--success);">🌍 Herkese Açık Oda (Genel Sohbet)</option>
                                    <?php foreach($users as $u): ?>
                                        <option value="<?= $u['id'] ?>">👤 Özel Mesaj -> <?= htmlspecialchars($u['username']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Mesaj İçeriği (Yazılan metin arka planda AES-256 ile şifrelenip veritabanına kaydedilir)</label>
                            <input type="text" name="message" class="form-control" placeholder="Gönderilecek mesajı yazın..." required autocomplete="off">
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Gizlice Gönder</button>
                    </form>
                </div>
            </div>

            <!-- GÜVENLİK LOGLARI -->
            <div id="tab-logs" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title"><i class="fas fa-list-alt"></i> Kayıt & Hatalı Giriş Logları (Son 50)</div>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>IP Adresi</th>
                                <th>İşlem Tipi</th>
                                <th>Tarih</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($ip_logs as $l): ?>
                            <tr>
                                <td><?= $l['id'] ?></td>
                                <td style="font-family:'IBM Plex Mono', monospace;"><?= htmlspecialchars($l['ip_address']) ?></td>
                                <td>
                                    <?php 
                                        if($l['action_type'] == 'register') echo '<span class="badge badge-success">Kayıt Olma</span>';
                                        else if($l['action_type'] == 'failed_login') echo '<span class="badge badge-danger">Hatalı Şifre</span>';
                                        else echo htmlspecialchars($l['action_type']);
                                    ?>
                                </td>
                                <td><?= $l['created_at'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TEHLİKELİ BÖLGE -->
            <div id="tab-danger" class="tab-content">
                <div class="card" style="border-color: var(--danger);">
                    <div class="card-header">
                        <div class="card-title" style="color: var(--danger);"><i class="fas fa-skull-crossbones"></i> Tehlikeli Bölge</div>
                    </div>
                    <p style="margin-bottom: 20px; color: var(--text-muted);">Buradaki işlemler kalıcıdır ve geri alınamaz. Veritabanında kalıcı değişiklikler yapar.</p>
                    
                    <div style="padding: 20px; border: 1px dashed var(--danger); border-radius: 8px; display:flex; justify-content: space-between; align-items: center; background: rgba(239, 68, 68, 0.05);">
                        <div>
                            <strong style="display:block; font-size: 1.1rem; margin-bottom: 5px;">Sohbet Geçmişini Temizle</strong>
                            <small style="color:var(--text-muted);">Public ve Private tüm mesajları veritabanından tamamen siler (TRUNCATE).</small>
                        </div>
                        <button class="btn btn-danger" onclick="if(confirm('EMİN MİSİNİZ? Tüm sohbetler tamamen silinecek!')) { doAction('wipe_chat'); }"><i class="fas fa-bomb"></i> SOHBETİ SIFIRLA</button>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toast-container"></div>

    <script>
        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark') { document.documentElement.classList.add('dark'); document.documentElement.classList.remove('light'); }
            else { document.documentElement.classList.add('light'); document.documentElement.classList.remove('dark'); }
        })();

        // SEKMELER ARASI GEÇİŞ
        document.querySelectorAll('.tab-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                // Link aktiflik ayarı
                document.querySelectorAll('.tab-link').forEach(l => l.classList.remove('active'));
                this.classList.add('active');
                
                // Başlık güncelleme
                document.getElementById('page-title').innerText = this.innerText;

                // İçerik gösterme
                const target = this.getAttribute('data-target');
                document.querySelectorAll('.tab-content').forEach(tc => tc.classList.remove('active'));
                document.getElementById(target).classList.add('active');

                // Mobilde menüyü kapat
                if(window.innerWidth <= 768) { toggleMenu(); }
            });
        });

        // MOBİL MENÜ TOGGLE
        const menuBtn = document.getElementById('menuBtn');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('mobile-overlay');

        function toggleMenu() {
            menuBtn.classList.toggle('active');
            sidebar.classList.toggle('open');
            overlay.classList.toggle('open');
        }

        // THEME TOGGLE
        document.getElementById('theme-toggle').addEventListener('click', () => { const html = document.documentElement; if (html.classList.contains('dark')) { html.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); } else { html.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); } });

        // TOAST BİLDİRİM SİSTEMİ
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = 'toast';
            toast.style.borderLeftColor = type === 'success' ? 'var(--success)' : 'var(--danger)';
            toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i> ${message}`;
            container.appendChild(toast);
            setTimeout(() => { toast.style.opacity = '0'; setTimeout(() => toast.remove(), 300); }, 4000);
        }

        // GENEL AJAX İŞLEYİCİ
        async function doAction(action, dataObj = {}) {
            const fd = new FormData();
            fd.append('action', action);
            for(let key in dataObj) { fd.append(key, dataObj[key]); }

            try {
                const res = await fetch('', { method: 'POST', body: fd });
                const data = await res.json();
                showToast(data.msg, data.status);
                if(data.status === 'success') {
                    setTimeout(() => location.reload(), 1500); // Yenile
                }
            } catch (err) {
                showToast('Bağlantı hatası!', 'error');
            }
        }

        // ŞİFRE DEĞİŞTİRME UI
        function openPasswordModal(userId, username) {
            document.getElementById('pwd_user_id').value = userId;
            document.getElementById('pwd-username-display').innerText = username;
            const card = document.getElementById('password-card');
            card.style.display = 'block';
            card.scrollIntoView({behavior: "smooth"});
        }

        async function submitPassword(e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            try {
                const res = await fetch('', { method: 'POST', body: fd });
                const data = await res.json();
                showToast(data.msg, data.status);
                if(data.status === 'success') { e.target.reset(); document.getElementById('password-card').style.display='none'; }
            } catch(err) { showToast('Bağlantı hatası', 'error'); }
        }

        // KULLANICI SİLME
        function confirmDeleteUser(id) {
            if(confirm("Kullanıcıyı ve gönderdiği tüm özel/genel mesajları SİLMEK istediğinize emin misiniz?")) {
                doAction('delete_user', {user_id: id});
            }
        }

        // IMPERSONATE GÖNDERİM
        async function submitImpersonate(e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            try {
                const res = await fetch('', { method: 'POST', body: fd });
                const data = await res.json();
                showToast(data.msg, data.status);
                if(data.status === 'success') { e.target.reset(); }
            } catch(err) { showToast('Hata oluştu.', 'error'); }
        }

        // BROWSER SIDE DECRYPT (Mesajları Çöz)
        const SECRET_KEY = "<?= SECRET_KEY ?>";
        async function decryptAllMessages() {
            const cells = document.querySelectorAll('.encrypted-msg');
            let successCount = 0;

            const encoder = new TextEncoder();
            let keyBytes = new Uint8Array(32);
            keyBytes.set(encoder.encode(SECRET_KEY).slice(0, 32));
            const cryptoKey = await crypto.subtle.importKey("raw", keyBytes, "AES-CBC", false, ["decrypt"]);

            for (let cell of cells) {
                let rawData = cell.getAttribute('data-raw');
                try {
                    let outerDecoded = atob(rawData);
                    if (outerDecoded.includes("::")) {
                        const parts = outerDecoded.split("::");
                        const ciphertext = Uint8Array.from(atob(parts[0]), c => c.charCodeAt(0));
                        const iv = Uint8Array.from(parts[1], c => c.charCodeAt(0));
                        
                        const decryptedBuffer = await crypto.subtle.decrypt({ name: "AES-CBC", iv: iv }, cryptoKey, ciphertext);
                        const resultText = new TextDecoder().decode(decryptedBuffer);
                        
                        cell.innerHTML = `<span style="color:#6ee7b7; font-weight:bold; font-size: 14px;"><i class="fas fa-lock-open"></i> ${resultText}</span>`;
                        successCount++;
                    }
                } catch(e) { /* Hatalı şifreleri atla */ }
            }
            if(successCount > 0) showToast(`${successCount} şifreli mesaj çözüldü!`, 'success');
            else showToast('Çözülecek geçerli mesaj bulunamadı.', 'error');
        }
    </script>
</body>
</html>