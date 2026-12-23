<?php
session_start();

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
    header("Location: index.php");
    exit();
}

require_once __DIR__ . '/app/users.php';
require_once __DIR__ . '/app/database.php';

if (!isLoggedIn()) {
    $_SESSION["error"] = "Bu sayfaya erişmek için giriş yapmalısınız.";
    header("Location: index.php");
    exit();
}

$conn = connectToDatabase();
$userId = $_SESSION["user_id"];
$username = $_SESSION["username"];

try {
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        if (isset($_POST["action"])) {
            $action = $_POST["action"];

            if ($action === "delete_file" && isset($_POST["file_id"])) {
                if (deleteUserFile($_POST["file_id"], $userId)) {
                    $_SESSION["message"] = "Dosya başarıyla silindi.";
                } else {
                    $_SESSION["error"] = "Dosya silinirken bir hata oluştu.";
                }
            } elseif ($action === "delete_text" && isset($_POST["text_id"])) {
                if (deleteUserText($_POST["text_id"], $userId)) {
                    $_SESSION["message"] = "Metin başarıyla silindi.";
                } else {
                    $_SESSION["error"] = "Metin silinirken bir hata oluştu.";
                }
            } elseif (
                $action === "edit_text" &&
                isset($_POST["text_id"]) &&
                isset($_POST["content"])
            ) {
                if (
                    updateUserText(
                        $_POST["text_id"],
                        $userId,
                        $_POST["content"],
                    )
                ) {
                    $_SESSION["message"] = "Metin başarıyla güncellendi.";
                } else {
                    $_SESSION["error"] =
                        "Metin güncellenirken bir hata oluştu.";
                }
            }
            // YENİ EKLENEN KISIM: Mesaj gönderme işlemi
            elseif (
                $action === "send_message" &&
                !empty($_POST["subject"]) &&
                !empty($_POST["message"])
            ) {
                $subject = trim($_POST["subject"]);
                $message = trim($_POST["message"]);

                $stmt = $conn->prepare(
                    "INSERT INTO gelen_mesajlar (kullanici_id, kullanici_adi, konu, mesaj) VALUES (?, ?, ?, ?)",
                );
                $stmt->bind_param(
                    "isss",
                    $userId,
                    $username,
                    $subject,
                    $message,
                );

                if ($stmt->execute()) {
                    $_SESSION["message"] =
                        "Mesajınız başarıyla gönderildi. En kısa sürede yanıtlayacağız.";
                } else {
                    $_SESSION["error"] =
                        "Mesaj gönderilirken bir hata oluştu: " . $stmt->error;
                }
                $stmt->close();
                // Mesaj gönderildikten sonra mesajlar sekmesine yönlendir
                header("Location: user_settings.php?tab=messages-panel");
                exit();
            }

            // Diğer işlemler için mevcut sekmeye geri yönlendir
            $redirectTab = isset($_GET["tab"]) ? "?tab=" . $_GET["tab"] : "";
            header("Location: user_settings.php" . $redirectTab);
            exit();
        }
    }

    $userFiles = getUserFiles($userId);
    $userTexts = getUserTexts($userId);

    $contactMessagesStmt = $conn->prepare(
        "SELECT id, konu, mesaj, admin_yaniti, kullanici_okudu, cozuldu, guncelleme_tarihi FROM gelen_mesajlar WHERE kullanici_id = ? ORDER BY guncelleme_tarihi DESC",
    );
    $contactMessagesStmt->bind_param("i", $userId);
    $contactMessagesStmt->execute();
    $userContactMessages = $contactMessagesStmt
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);
    $contactMessagesStmt->close();

    $unreadMessagesCount = 0;
    foreach ($userContactMessages as $msg) {
        if ($msg["kullanici_okudu"] == 0 && !empty($msg["admin_yaniti"])) {
            $unreadMessagesCount++;
        }
    }

    if (
        isset($_GET["tab"]) &&
        $_GET["tab"] === "messages-panel" &&
        $unreadMessagesCount > 0
    ) {
        $updateStmt = $conn->prepare(
            "UPDATE gelen_mesajlar SET kullanici_okudu = 1 WHERE kullanici_id = ? AND kullanici_okudu = 0 AND admin_yaniti IS NOT NULL",
        );
        $updateStmt->bind_param("i", $userId);
        $updateStmt->execute();
        $updateStmt->close();
        $unreadMessagesCount = 0;
    }
} catch (Exception $e) {
    $_SESSION["error"] = "Bir hata oluştu: " . $e->getMessage();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Kullanıcı Paneli - NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="fotolar/logo.webp">
    <style>
        .panel-header{ padding:44px 0 26px; display:flex; flex-wrap:wrap; gap:16px; align-items:flex-end; justify-content:space-between; }
        .panel-header h1{ font-size:clamp(30px,5vw,44px); font-weight:600; margin-top:10px; }
        .panel-header p{ color:var(--text-dim); font-size:14px; margin-top:8px; }
        .panel-header p b{ color:var(--brass); }

        .alert{ display:flex; align-items:center; gap:10px; padding:13px 16px; border-radius:12px; font-size:13px; font-weight:600; transition:opacity .5s ease, transform .5s ease; }
        .alert.ok{ background:color-mix(in srgb, var(--ok) 14%, transparent); color:#4b7a52; }
        html.dark .alert.ok{ color:#a3d3a9; }
        .alert.err{ background:color-mix(in srgb, var(--seal) 12%, transparent); color:var(--seal); }

        .settings-tabs{ display:flex; flex-wrap:wrap; border-bottom:1px solid var(--line); }
        .tab{ flex:1; min-width:130px; padding:16px 10px; font-family:var(--font-body); font-weight:700; font-size:13px; text-align:center; color:var(--text-dim); background:transparent; border:none; border-bottom:2px solid transparent; cursor:pointer; position:relative; display:flex; align-items:center; justify-content:center; gap:8px; transition:all .15s ease; }
        .tab:hover{ color:var(--text); }
        .tab.active{ color:var(--brass); border-bottom-color:var(--brass); background:color-mix(in srgb, var(--brass) 6%, transparent); }
        .tab .badge{ position:absolute; top:8px; right:14px; display:flex; align-items:center; justify-content:center; width:18px; height:18px; border-radius:50%; background:var(--seal); color:#fff; font-size:10px; font-weight:800; }

        .tab-panel{ display:none; padding:26px; }
        .tab-panel.active{ display:block; }

        .empty-state{ text-align:center; padding:60px 20px; color:var(--text-dim); }
        .empty-state i{ font-size:36px; margin-bottom:12px; display:block; color:var(--brass); opacity:.6; }

        .item-grid {
          display: grid;
          grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
          gap: 16px;
        }

        .item-ticket {
          position: relative;
          background: var(--surface-2);
          border: 1px solid var(--line);
          border-radius: var(--radius-sm);
          padding: 16px;
          display: flex;
          flex-direction: column;
          gap: 10px;
          min-width: 0; /* İçeriğin grid alanına sığması için esnemesini sağlar */
          overflow: hidden; /* Dışa taşan metin veya ögeleri sınırlar */
        }.item-top{ display:flex; align-items:flex-start; gap:12px; }
        .item-top i{ color:var(--brass); font-size:18px; margin-top:2px; }
        .item-top h3{ font-family:var(--font-body); font-weight:800; font-size:14px; word-break:break-all; }
        .item-top a{ font-size:12.5px; color:var(--brass); font-weight:700; }
        .item-preview{ font-family:var(--font-mono); font-size:12px; color:var(--text-dim); background:var(--surface); border:1px solid var(--line); border-radius:8px; padding:10px; max-height:96px; overflow:auto; white-space:pre-wrap; word-break:break-word; }
        .item-meta{ display:flex; flex-wrap:wrap; gap:12px; font-family:var(--font-mono); font-size:11px; color:var(--text-dim); border-top:1px dashed var(--line-strong); padding-top:10px; }
        .item-actions{ display:flex; justify-content:flex-end; gap:6px; }
        .item-actions button{ font-family:var(--font-body); font-size:11.5px; font-weight:700; padding:7px 12px; border-radius:8px; border:1px solid var(--line-strong); background:transparent; color:var(--text-dim); cursor:pointer; transition:all .15s ease; }
        .item-actions button:hover{ color:var(--text); border-color:var(--text-dim); }
        .item-actions button.danger:hover{ color:var(--seal); border-color:var(--seal); }
        .edit-form{ display:none; }

        .support-ticket{ background:var(--surface-2); border:1px solid var(--line); border-radius:var(--radius-sm); padding:16px; display:flex; flex-direction:column; gap:10px; }
        .support-top{ display:flex; justify-content:space-between; align-items:flex-start; gap:12px; }
        .support-top h3{ font-family:var(--font-body); font-weight:800; font-size:14.5px; }
        .status-pill{ font-family:var(--font-mono); font-size:10px; font-weight:700; padding:4px 10px; border-radius:999px; white-space:nowrap; text-transform:uppercase; letter-spacing:.05em; }
        .status-pill.solved{ background:color-mix(in srgb, var(--ok) 18%, transparent); color:#4b7a52; }
        .status-pill.pending{ background:color-mix(in srgb, var(--brass) 18%, transparent); color:var(--brass); }
        .support-date{ font-family:var(--font-mono); font-size:11px; color:var(--text-dim); }
        .support-msg{ padding:12px; border-radius:10px; border:1px solid var(--line); background:var(--surface); font-size:13px; line-height:1.6; }
        .support-msg p.label{ font-weight:700; font-size:12px; margin-bottom:6px; color:var(--text-dim); }
        .support-msg.reply{ border-color:color-mix(in srgb, var(--ok) 40%, var(--line)); }
        .support-msg.reply p.label{ color:#4b7a52; }

        .contact-form{ max-width:560px; margin:0 auto; display:flex; flex-direction:column; gap:16px; }
        .contact-form h2{ font-size:20px; font-weight:800; font-family:var(--font-body); }
        .contact-form > p{ color:var(--text-dim); font-size:13.5px; margin-top:-8px; }
    </style>
</head>
<body>
    <header class="dispatch-nav">
        <div class="container row">
            <a href="index.php" class="brandmark">
                <img src="fotolar/logo.webp" alt="NiceShare" style="width:30px;height:30px;object-fit:contain;">
                <span class="word">NiceShare</span>
              
            </a>
            <nav class="nav-links">
                <a href="index.php"><i class="fas fa-house"></i> Anasayfa</a>
                 <button onclick="toggleTheme()" id="theme-toggle"><i class="fas fa-moon" id="theme-icon"></i> <span id="theme-label">Koyu</span></button>
            </nav>
            <div class="nav-auth">
                <a href="?logout=1" class="btn btn-outline-seal"><i class="fas fa-sign-out-alt"></i> Çıkış Yap</a>
            </div>
            <button id="hamburger-button" aria-label="Menü" class="hamburger-menu">
                <div class="hamburger-line"></div>
                <div class="hamburger-line"></div>
                <div class="hamburger-line"></div>
            </button>
        </div>
        <div id="dropdown-menu" class="container" style="display:none; margin-bottom:14px;">
            <a href="index.php"><i class="fas fa-house" style="color:var(--brass)"></i>Anasayfa</a>
            <a href="?logout=1" style="color:var(--seal)"><i class="fas fa-sign-out-alt"></i>Çıkış Yap</a>
        </div>
    </header>

    <main class="container">
        <div class="panel-header">
            <div>
                <span class="eyebrow">Emanet Defteri</span>
                <h1>Kullanıcı Paneli</h1>
                <p>Hoş geldin, <b><?php echo htmlspecialchars(
                    $username,
                ); ?></b> — paylaşımlarını buradan yönetebilirsin.</p>
            </div>
        </div>

        <div id="alert-container" style="display:flex; flex-direction:column; gap:10px; margin-bottom:22px;">
            <?php if (isset($_SESSION["message"])): ?>
                <div class="alert ok" role="alert">
                    <i class="fa-solid fa-circle-check"></i>
                    <span><?php
                    echo $_SESSION["message"];
                    unset($_SESSION["message"]);
                    ?></span>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION["error"])): ?>
                <div class="alert err" role="alert">
                    <i class="fa-solid fa-circle-xmark"></i>
                    <span><?php
                    echo $_SESSION["error"];
                    unset($_SESSION["error"]);
                    ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="ticket" style="margin-bottom:60px;">
            <div class="settings-tabs">
                <button class="tab" onclick="openTab(event, 'files-panel')"><i class="fas fa-folder"></i>Dosyalarım</button>
                <button class="tab" onclick="openTab(event, 'texts-panel')"><i class="fas fa-file-lines"></i>Metinlerim</button>
                <button class="tab" onclick="openTab(event, 'messages-panel')">
                    <i class="fas fa-envelope"></i>Destek Geçmişi
                    <?php if ($unreadMessagesCount > 0): ?>
                        <span class="badge"><?php echo $unreadMessagesCount; ?></span>
                    <?php endif; ?>
                </button>
                <!-- YENİ SEKME BUTONU -->
                <button class="tab" onclick="openTab(event, 'contact-panel')"><i class="fas fa-paper-plane"></i>Bize Ulaşın</button>
            </div>

            <!-- Dosyalarım Sekmesi (Değişiklik yok) -->
            <div id="files-panel" class="tab-panel">
                <?php if (empty($userFiles)): ?>
                    <div class="empty-state"><i class="fas fa-box-open"></i><p>Henüz hiç dosya paylaşmadınız.</p></div>
                <?php else: ?>
                    <div class="item-grid">
                        <?php foreach ($userFiles as $file): ?>
                        <div class="item-ticket">
                            <div class="item-top">
                                <i class="fas fa-file-archive"></i>
                                <div style="flex:1;">
                                    <h3><?php echo htmlspecialchars(
                                        $file["original_name"],
                                    ); ?></h3>
                                    <a href="view.php?f=<?php echo $file[
                                        "file_id"
                                    ]; ?>" target="_blank">Görüntüle / İndir <i class="fas fa-external-link-alt" style="font-size:10px;"></i></a>
                                </div>
                            </div>
                            <div class="item-meta">
                                <span><i class="fas fa-calendar-alt"></i> <?php echo date(
                                    "d.m.Y",
                                    strtotime($file["upload_time"]),
                                ); ?></span>
                                <span><i class="fas fa-clock"></i> <?php echo date(
                                    "d.m.Y",
                                    strtotime($file["expire_time"]),
                                ); ?></span>
                                <span><i class="fas fa-download"></i> <?php echo $file[
                                    "download_count"
                                ]; ?></span>
                            </div>
                            <div class="item-actions">
                                <form action="user_settings.php?tab=files-panel" method="post" onsubmit="return confirm('Bu dosyayı kalıcı olarak silmek istediğinizden emin misiniz?');">
                                    <input type="hidden" name="action" value="delete_file">
                                    <input type="hidden" name="file_id" value="<?php echo $file[
                                        "file_id"
                                    ]; ?>">
                                    <button type="submit" class="danger"><i class="fas fa-trash"></i> Sil</button>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Metinlerim Sekmesi (Değişiklik yok) -->
            <div id="texts-panel" class="tab-panel">
                <?php if (empty($userTexts)): ?>
                    <div class="empty-state"><i class="fas fa-file-alt"></i><p>Henüz hiç metin paylaşmadınız.</p></div>
                <?php else: ?>
                     <div class="item-grid">
                        <?php foreach ($userTexts as $text): ?>
                        <div class="item-ticket">
                            <div class="item-top">
                                <i class="fas fa-quote-left"></i>
                                <div style="flex:1;">
                                    <h3>Metin #<?php echo $text[
                                        "text_id"
                                    ]; ?></h3>
                                    <a href="view.php?t=<?php echo $text[
                                        "text_id"
                                    ]; ?>" target="_blank">Görüntüle <i class="fas fa-external-link-alt" style="font-size:10px;"></i></a>
                                </div>
                            </div>
                            <p class="item-preview"><?php echo htmlspecialchars(
                                $text["content"],
                            ); ?></p>
                            <div class="item-meta">
                                <span><i class="fas fa-calendar-alt"></i> <?php echo date(
                                    "d.m.Y",
                                    strtotime($text["upload_time"]),
                                ); ?></span>
                                <span><i class="fas fa-clock"></i> <?php echo date(
                                    "d.m.Y",
                                    strtotime($text["expire_time"]),
                                ); ?></span>
                                <span><i class="fas fa-eye"></i> <?php echo $text[
                                    "view_count"
                                ]; ?></span>
                            </div>
                            <div class="item-actions">
                                <button type="button" onclick="toggleEditForm('edit-form-<?php echo $text[
                                    "text_id"
                                ]; ?>')"><i class="fas fa-edit"></i> Düzenle</button>
                                <form action="user_settings.php?tab=texts-panel" method="post" onsubmit="return confirm('Bu metni kalıcı olarak silmek istediğinizden emin misiniz?');">
                                    <input type="hidden" name="action" value="delete_text">
                                    <input type="hidden" name="text_id" value="<?php echo $text[
                                        "text_id"
                                    ]; ?>">
                                    <button type="submit" class="danger"><i class="fas fa-trash"></i> Sil</button>
                                </form>
                            </div>
                            <div class="edit-form" id="edit-form-<?php echo $text[
                                "text_id"
                            ]; ?>">
                                <form action="user_settings.php?tab=texts-panel" method="post" style="display:flex; flex-direction:column; gap:8px;">
                                    <input type="hidden" name="action" value="edit_text">
                                    <input type="hidden" name="text_id" value="<?php echo $text[
                                        "text_id"
                                    ]; ?>">
                                    <textarea name="content" class="input" style="height:120px; font-family:var(--font-mono); font-size:12.5px;"><?php echo htmlspecialchars(
                                        $text["content"],
                                    ); ?></textarea>
                                    <button type="submit" class="btn btn-brass" style="align-self:flex-start;"><i class="fas fa-save"></i> Kaydet</button>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Destek Geçmişi Sekmesi -->
            <div id="messages-panel" class="tab-panel">
                 <?php if (empty($userContactMessages)): ?>
                    <div class="empty-state">
                        <i class="fas fa-envelope-open-text"></i>
                        <p>Henüz hiç destek mesajınız yok.</p>
                        <p style="font-size:13px; margin-top:6px;">Bir sorunuz veya talebiniz varsa <a href="#" onclick="document.querySelector('.tab[onclick*=\'contact-panel\']').click(); return false;" style="color:var(--brass); font-weight:700;">Bize Ulaşın</a> sekmesini kullanabilirsiniz.</p>
                    </div>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:16px;">
                    <?php foreach ($userContactMessages as $msg): ?>
                        <div class="support-ticket">
                            <div class="support-top">
                                <h3><?php echo htmlspecialchars(
                                    $msg["konu"],
                                ); ?></h3>
                                <span class="status-pill <?php echo $msg[
                                    "cozuldu"
                                ]
                                    ? "solved"
                                    : "pending"; ?>">
                                    <?php echo $msg["cozuldu"]
                                        ? "Çözüldü"
                                        : "Beklemede"; ?>
                                </span>
                            </div>
                            <p class="support-date">Son Güncelleme: <?php echo date(
                                "d.m.Y H:i",
                                strtotime($msg["guncelleme_tarihi"]),
                            ); ?></p>

                            <div class="support-msg">
                                <p class="label"><i class="fas fa-user"></i> Sizin Mesajınız</p>
                                <p style="white-space:pre-wrap; word-break:break-word;"><?php echo htmlspecialchars(
                                    $msg["mesaj"],
                                ); ?></p>
                            </div>
                            <?php if (!empty($msg["admin_yaniti"])): ?>
                            <div class="support-msg reply">
                                <p class="label"><i class="fas fa-user-shield"></i> Yönetici Yanıtı</p>
                                <p style="white-space:pre-wrap; word-break:break-word;"><?php echo htmlspecialchars(
                                    $msg["admin_yaniti"],
                                ); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- YENİ EKLENEN SEKME İÇERİĞİ: Bize Ulaşın Formu -->
            <div id="contact-panel" class="tab-panel">
                <div class="contact-form">
                    <div>
                        <h2>Yeni Destek Talebi Oluştur</h2>
                        <p>Sorularınızı, önerilerinizi veya karşılaştığınız sorunları bize iletebilirsiniz.</p>
                    </div>
                    <form action="user_settings.php" method="post" style="display:flex; flex-direction:column; gap:16px;">
                        <input type="hidden" name="action" value="send_message">
                        <label class="field">Konu
                            <input type="text" id="subject" name="subject" class="input" placeholder="Örn: Dosya yükleme hatası" required>
                        </label>
                        <label class="field">Mesajınız
                            <textarea id="message" name="message" rows="6" class="input" style="height:140px;" placeholder="Lütfen sorununuzu detaylı bir şekilde açıklayın..." required></textarea>
                        </label>
                        <button type="submit" class="btn btn-brass" style="height:48px;">
                            <i class="fas fa-paper-plane"></i> Gönder
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© <?php echo date("Y"); ?> NiceShare. Tüm hakları saklıdır.</p>
            <div class="links">
                <a href="privacy.php">Gizlilik Politikası</a>
                <a href="terms.php">Hizmet Şartları</a>
            </div>
        </div>
    </footer>

<script>
    const hamburgerButton = document.getElementById('hamburger-button');
    const dropdownMenu = document.getElementById('dropdown-menu');
    hamburgerButton.addEventListener('click', (e) => {
        e.stopPropagation();
        const isActive = hamburgerButton.classList.toggle('active');
        dropdownMenu.style.display = isActive ? 'flex' : 'none';
        dropdownMenu.style.flexDirection = 'column';
    });
    document.addEventListener('click', () => {
        if (hamburgerButton.classList.contains('active')) {
            hamburgerButton.classList.remove('active');
            dropdownMenu.style.display = 'none';
        }
    });

  

    function openTab(event, tabName) {
        document.querySelectorAll('.tab-panel').forEach(el => el.classList.remove('active'));
        document.querySelectorAll('.tab').forEach(el => el.classList.remove('active'));
        document.getElementById(tabName).classList.add('active');
        event.currentTarget.classList.add('active');

        const url = new URL(window.location);
        url.searchParams.set('tab', tabName);
        window.history.replaceState({}, '', url);

        if (tabName === 'messages-panel') {
            const notificationDot = document.querySelector(`.tab[onclick*="'messages-panel'"] span`);
            if (notificationDot) {
                notificationDot.style.display = 'none';
            }
        }
    }

    function toggleEditForm(formId) {
        const form = document.getElementById(formId);
        const isVisible = form.style.display === 'block';
        form.style.display = isVisible ? 'none' : 'block';
    }

    document.addEventListener('DOMContentLoaded', () => {
        const html = document.documentElement;
        const saved = localStorage.getItem('theme');
        html.classList.add(saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
        window.toggleTheme = function() {
    
            const currentTheme = html.classList.contains('dark') ? 'dark' : 'light';
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    
            html.classList.remove(currentTheme);
            html.classList.add(newTheme);
            localStorage.setItem('theme', newTheme);
            updateThemeLabel();
        };
    
        function updateThemeLabel() {
            const isDark = html.classList.contains('dark');
            const label = isDark ? 'Açık' : 'Koyu';
            const icon = isDark ? 'fa-sun' : 'fa-moon';
            const themeIcon = document.getElementById('theme-icon');
            if (themeIcon) themeIcon.className = 'fas ' + icon;
            const l1 = document.getElementById('theme-label'); if (l1) l1.textContent = label;
            const l2 = document.getElementById('theme-label-m'); if (l2) l2.textContent = label + ' Tema';
        }
        updateThemeLabel();

        const urlParams = new URLSearchParams(window.location.search);
        let activeTab = urlParams.get('tab') || 'files-panel';
        if (!document.getElementById(activeTab)) {
            activeTab = 'files-panel';
        }

        const tabButton = document.querySelector(`.tab[onclick*="'${activeTab}'"]`);
        if (tabButton) {
            openTab({ currentTarget: tabButton }, activeTab);
        } else {
            const defaultTab = document.querySelector('.tab');
            if (defaultTab) defaultTab.click();
        }

        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            setTimeout(() => {
                alert.style.opacity = '0';
                alert.style.transform = 'scale(0.95)';
                setTimeout(() => alert.remove(), 500);
            }, 4000);
        });
    });
</script>
</body>
</html>
