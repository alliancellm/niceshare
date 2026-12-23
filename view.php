<?php
// view.php
header("Content-Type: text/html; charset=utf-8");
session_start();
date_default_timezone_set("Europe/Istanbul");
require_once __DIR__ . '/app/database.php';

function archiveContent($db, $type, $id, $info) {
    if (!file_exists('archives')) mkdir('archives', 0777, true);
    if ($type === 'file') {
        $db->query("CREATE TABLE IF NOT EXISTS archived_files LIKE files");
        $stmt = $db->prepare("INSERT INTO archived_files SELECT * FROM files WHERE file_id = ?");
        $stmt->bind_param("s", $id); $stmt->execute();
        $stmt = $db->prepare("DELETE FROM files WHERE file_id = ?");
        $stmt->bind_param("s", $id); $stmt->execute();
        if(isset($info['file_path']) && file_exists($info['file_path'])) {
            rename($info['file_path'], 'archives/' . basename($info['file_path']));
        }
    } else {
        $db->query("CREATE TABLE IF NOT EXISTS archived_texts LIKE texts");
        $stmt = $db->prepare("INSERT INTO archived_texts SELECT * FROM texts WHERE text_id = ?");
        $stmt->bind_param("s", $id); $stmt->execute();
        $stmt = $db->prepare("DELETE FROM texts WHERE text_id = ?");
        $stmt->bind_param("s", $id); $stmt->execute();
    }
}

if (isset($_GET['ajax_count']) && isset($_GET['type']) && isset($_GET['id'])) {
    $type = (string)$_GET['type'];
    $id = (string)$_GET['id'];
    if (!preg_match('/^[a-zA-Z0-9]+$/', $id)) {
        http_response_code(400);
        exit;
    }
    $db = connectToDatabase();
    if ($type === 'text') {
        $upd = $db->prepare("UPDATE texts SET view_count = view_count + 1 WHERE text_id = ?");
        $upd->bind_param("s", $id);
        $upd->execute();
        $upd->close();

        $sel = $db->prepare("SELECT * FROM texts WHERE text_id = ?");
        $sel->bind_param("s", $id);
        $sel->execute();
        $res = $sel->get_result();
        if ($info = $res->fetch_assoc()) {
            if ($info['view_limit'] > 0 && $info['view_count'] >= $info['view_limit']) archiveContent($db, 'text', $id, $info);
        }
        $sel->close();
    } elseif ($type === 'file') {
        $upd = $db->prepare("UPDATE files SET download_count = download_count + 1 WHERE file_id = ?");
        $upd->bind_param("s", $id);
        $upd->execute();
        $upd->close();

        $sel = $db->prepare("SELECT * FROM files WHERE file_id = ?");
        $sel->bind_param("s", $id);
        $sel->execute();
        $res = $sel->get_result();
        if ($info = $res->fetch_assoc()) {
            if ($info['view_limit'] > 0 && $info['download_count'] >= $info['view_limit']) archiveContent($db, 'file', $id, $info);
        }
        $sel->close();
    }
    $db->close();
    exit;
}

$contentInfo = null;
$passwordVerified = false;
$contentType = null;
$contentID = null;
$errorMessage = null;

if (isset($_GET["f"])) {
    $contentType = "file";
    $contentID = $_GET["f"];
} elseif (isset($_GET["t"])) {
    $contentType = "text";
    $contentID = $_GET["t"];
}

if (!$contentType || !preg_match("/^[a-zA-Z0-9]+$/", $contentID)) {
    header("Location: error.php?msg=Geçersiz URL.");
    exit;
}

$dbConnection = connectToDatabase();
if ($contentType === "file") {
    $stmt = $dbConnection->prepare("SELECT original_name, file_path, file_type, expire_time, download_count, is_protected, password, view_limit FROM files WHERE file_id = ?");
} else {
    $stmt = $dbConnection->prepare("SELECT content, expire_time, view_count, is_protected, password, view_limit FROM texts WHERE text_id = ?");
}
$stmt->bind_param("s", $contentID);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    $contentInfo = $result->fetch_assoc();
}
$stmt->close();

if (!$contentInfo) {
    $dbConnection->close();
    header("Location: error.php?msg=İçerik bulunamadı veya süresi dolmuş.");
    exit;
}

$expireTime = strtotime($contentInfo["expire_time"]);
$remainingSeconds = $expireTime - time();

if ($remainingSeconds <= 0) {
    $dbConnection->close();
    header("Location: error.php?msg=Bu içeriğin süresi dolmuş.");
    exit;
}

$hours = floor($remainingSeconds / 3600);
$minutes = floor(($remainingSeconds % 3600) / 60);
$seconds = $remainingSeconds % 60;
$remainingTime = sprintf("%02d:%02d:%02d", $hours, $minutes, $seconds);

$protectionLevel = (int)$contentInfo["is_protected"];
$isProtected = ($protectionLevel > 0);

if ($protectionLevel == 1) {
    if (isset($_POST["passwordSubmit"])) {
        if (password_verify($_POST["password"], $contentInfo["password"])) {
            $passwordVerified = true;
            $_SESSION["password_verified_" . $contentID] = true;
        } else {
            $errorMessage = "Girilen şifre yanlış.";
        }
    } elseif (isset($_SESSION["password_verified_" . $contentID]) && $_SESSION["password_verified_" . $contentID] === true) {
        $passwordVerified = true;
    }
} elseif ($protectionLevel == 2) {
    $passwordVerified = false; 
}

if ($contentType === 'file' && isset($_GET['raw']) && $protectionLevel == 2) {
    $filePath = $contentInfo["file_path"];
    if (file_exists($filePath)) {
        header("Content-Type: text/plain; charset=utf-8"); 
        readfile($filePath);
        $dbConnection->close();
        exit;
    } else {
        http_response_code(404);
        echo "Dosya bulunamadı";
        $dbConnection->close();
        exit;
    }
}

if ($contentType === 'file' && isset($_GET['download']) && (!$isProtected || $passwordVerified)) {
    $stmt = $dbConnection->prepare("UPDATE files SET download_count = download_count + 1 WHERE file_id = ?");
    $stmt->bind_param("s", $contentID);
    $stmt->execute();
    $contentInfo['download_count']++;
    
    $filePath = $contentInfo["file_path"];
    if (file_exists($filePath)) {
        header("Content-Description: File Transfer");
        header("Content-Type: application/octet-stream"); 
        $safeDownloadName = basename(str_replace(["\r", "\n", '"'], '', (string)$contentInfo["original_name"]));
        if ($safeDownloadName === '') {
            $safeDownloadName = $contentID;
        }
        header('Content-Disposition: attachment; filename="' . $safeDownloadName . '"');
        header("Expires: 0");
        header("Cache-Control: must-revalidate");
        header("Pragma: public");
        header("Content-Length: " . filesize($filePath));
        readfile($filePath);

        if ($contentInfo['view_limit'] > 0 && $contentInfo['download_count'] >= $contentInfo['view_limit']) {
            archiveContent($dbConnection, 'file', $contentID, $contentInfo);
        }
        $dbConnection->close();
        exit;
    } else {
        $dbConnection->close();
        header("Location: error.php?msg=Dosya sunucuda bulunamadı.");
        exit;
    }
}

$showPasswordScreen = ($isProtected && !$passwordVerified);

if (!$showPasswordScreen) {
    if ($contentType === 'text' && !isset($_SESSION['view_counted_' . $contentID]) && $protectionLevel != 2) {
        $stmt = $dbConnection->prepare("UPDATE texts SET view_count = view_count + 1 WHERE text_id = ?");
        $stmt->bind_param("s", $contentID);
        $stmt->execute();
        $contentInfo["view_count"]++;
        $_SESSION['view_counted_' . $contentID] = true;
        
        if ($contentInfo['view_limit'] > 0 && $contentInfo['view_count'] >= $contentInfo['view_limit']) {
            archiveContent($dbConnection, 'text', $contentID, $contentInfo);
        }
    }
}

$fileType = isset($contentInfo["file_type"]) ? $contentInfo["file_type"] : '';
$canPreview = $protectionLevel != 2 && (str_starts_with($fileType, "image/") || str_starts_with($fileType, "video/") || str_starts_with($fileType, "audio/") || $fileType === "application/pdf");

$fromChat = (($_GET['from'] ?? '') === 'chat') || str_contains((string)($_SERVER['HTTP_REFERER'] ?? ''), '/chat');
$chatDm = isset($_GET['dm']) ? max(0, (int)$_GET['dm']) : 0;
$backHref = $fromChat ? ('/chat/index.php' . ($chatDm > 0 ? '?dm=' . $chatDm : '')) : '/index.php';
$backLabel = $fromChat ? 'Sohbete Dön' : 'Ana Sayfa';
$backIcon = $fromChat ? 'fa-comments' : 'fa-home';

$dbConnection->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>İçerik Görüntüleme - NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css?v=3">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/crypto-js/4.1.1/crypto-js.min.js"></script>
    <link rel="icon" type="image/png" href="fotolar/logo.webp">
    <style>
        .view-panel { width:100%; max-width:800px; margin: 40px auto; }
        .view-header { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom: 24px; flex-wrap:wrap; gap:16px; }
        .view-header-left { display:flex; gap:12px; align-items:center; }
        .view-header-left .ico { width:48px; height:48px; border-radius:12px; background:var(--surface-2); display:flex; align-items:center; justify-content:center; color:var(--brass); font-size:20px; }
        .view-header-left h2 { font-size:20px; font-family:var(--font-body); font-weight:800; display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
        .view-header-left p { color:var(--text-dim); font-size:13.5px; margin-top:4px; max-width: 400px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .view-header-right { text-align:right; }
        .view-header-right span { font-size:12px; color:var(--seal); font-weight:700; display:block; text-transform:uppercase; letter-spacing:0.05em; }
        .view-header-right strong { font-family:var(--font-mono); font-size:24px; }
        
        .badge { font-size:11px; padding:4px 8px; border-radius:999px; font-weight:700; background:var(--surface-2); display:inline-flex; align-items:center; gap:4px; }
        .badge.e2ee { color:var(--ok); background:color-mix(in srgb, var(--ok) 15%, transparent); }
        .badge.protected { color:var(--brass); background:color-mix(in srgb, var(--brass) 15%, transparent); }

        .preview-box { background:var(--surface-2); border:1px solid var(--line); border-radius:var(--radius-sm); padding:16px; min-height:240px; display:flex; align-items:center; justify-content:center; flex-direction:column; }
        .preview-box img, .preview-box video { max-width:100%; max-height:60vh; border-radius:8px; }
        .preview-box iframe { width:100%; height:70vh; border:none; border-radius:8px; }

        .lock-screen { text-align:center; padding:40px 20px; }
        .lock-screen i.fa-lock { font-size:48px; color:var(--line-strong); margin-bottom:16px; }
        .lock-screen h3 { font-size:20px; font-family:var(--font-body); margin-bottom:8px; }
        .lock-screen p { color:var(--text-dim); font-size:14px; margin-bottom:24px; }
        .lock-form { max-width:320px; margin:0 auto; }
        
        pre.text-content { font-family:var(--font-mono); font-size:14px; white-space:pre-wrap; word-break:break-word; background:var(--surface-2); border:1px solid var(--line); border-radius:var(--radius-sm); padding:20px; max-height:65vh; overflow-y:auto; color:var(--text); margin-top:10px; }
    </style>
</head>
<body>
    <header class="dispatch-nav">
        <div class="container row">
            <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="brandmark">
                <img src="/fotolar/logo.webp" alt="NiceShare">
                <span class="word">NiceShare</span>
              
            </a>
            <nav class="nav-links" style="display:flex;">
                <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-ghost"><i class="fas fa-arrow-left"></i> <?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?></a>
            </nav>
        </div>
    </header>

    <main class="container">
        <section class="panel view-panel">
            <div class="view-header">
                <div class="view-header-left">
                    <span class="ico"><i class="fas <?php echo ($contentType === 'file') ? 'fa-file-alt' : 'fa-font'; ?>"></i></span>
                    <div>
                        <h2>
                            <?php echo ($contentType === 'file') ? 'Dosya Paylaşımı' : 'Metin Paylaşımı'; ?>
                            <?php if($protectionLevel == 2): ?><span class="badge e2ee"><i class="fas fa-shield-alt"></i> E2EE</span><?php endif; ?>
                            <?php if($protectionLevel == 1): ?><span class="badge protected"><i class="fas fa-lock"></i> Korumalı</span><?php endif; ?>
                        </h2>
                        <p title="<?php echo ($contentType === 'file') ? htmlspecialchars($contentInfo["original_name"], ENT_QUOTES, 'UTF-8') : 'Gizli Metin'; ?>">
                            <?php 
                                if ($contentType === 'file') {
                                    echo htmlspecialchars($contentInfo["original_name"], ENT_QUOTES, 'UTF-8');
                                    echo " &middot; İndirilme: " . $contentInfo["download_count"];
                                } else {
                                    echo "Görüntülenme: " . $contentInfo["view_count"];
                                }
                            ?>
                        </p>
                    </div>
                </div>
                <div class="view-header-right">
                    <span>Kalan Süre</span>
                    <strong id="countdown-timer"><?php echo $remainingTime; ?></strong>
                </div>
            </div>

            <!-- Lock Screen -->
            <div id="password-section" class="lock-screen <?php echo $showPasswordScreen ? '' : 'hidden'; ?>">
                <i class="fas fa-lock"></i>
                <h3>İçerik Kilitli</h3>
                <p>
                    <?php echo ($protectionLevel == 2) 
                        ? 'Bu içerik uçtan uca şifrelenmiştir. Şifreyi girince tarayıcınızda çözülecektir.' 
                        : 'Bu içeriği görüntülemek için parolayı girin.'; ?>
                </p>
                <form method="post" action="" onsubmit="<?php echo ($protectionLevel == 2) ? 'handleE2EE(event)' : ''; ?>" class="lock-form">
                    <label class="field" style="text-align:left;">
                        <input type="password" id="e2ee-password" name="password" required placeholder="Şifrenizi girin" class="input" style="text-align:center;">
                    </label>
                    <p id="e2ee-error" class="error-text <?php echo $errorMessage ? 'flex' : 'hidden'; ?>" style="justify-content:center; margin-bottom:12px;">
                        <i class="fas fa-circle-exclamation"></i> <span><?php echo $errorMessage ? $errorMessage : 'Şifre yanlış'; ?></span>
                    </p>
                    <?php if ($protectionLevel == 2): ?>
                        <button type="submit" id="e2ee-btn" class="btn btn-brass btn-block" style="height:48px;"><i class="fas fa-unlock-alt"></i> Şifreyi Çöz</button>
                    <?php else: ?>
                        <button type="submit" name="passwordSubmit" class="btn btn-brass btn-block" style="height:48px;"><i class="fas fa-unlock"></i> Erişimi Aç</button>
                    <?php endif; ?>
                </form>
            </div>

            <?php if ($protectionLevel == 2): ?>
                <textarea id="e2ee-ciphertext" class="hidden"><?php echo ($contentType === 'text') ? htmlspecialchars($contentInfo["content"], ENT_QUOTES, 'UTF-8') : ''; ?></textarea>
                <div id="e2ee-success-msg" class="hidden lock-screen">
                    <i class="fas fa-check-circle" style="color:var(--ok);"></i>
                    <h3>İşlem Başarılı</h3>
                    <p>Dosya şifresi çözüldü ve cihazınıza indiriliyor.</p>
                </div>
            <?php endif; ?>

            <!-- Content Area -->
            <div id="content-wrapper" class="<?php echo $showPasswordScreen ? 'hidden' : ''; ?>">
                <?php if ($contentType === 'file'): ?>
                    <div class="preview-box">
                        <?php if ($canPreview): ?>
                            <?php if (str_starts_with($fileType, "image/")): ?><img src="serve_preview.php?f=<?php echo htmlspecialchars($contentID, ENT_QUOTES, 'UTF-8'); ?>" alt="Önizleme"><?php endif; ?>
                            <?php if (str_starts_with($fileType, "video/")): ?><video controls><source src="serve_preview.php?f=<?php echo htmlspecialchars($contentID, ENT_QUOTES, 'UTF-8'); ?>" type="<?php echo $fileType; ?>"></video><?php endif; ?>
                            <?php if (str_starts_with($fileType, "audio/")): ?><audio controls style="width:100%;"><source src="serve_preview.php?f=<?php echo htmlspecialchars($contentID, ENT_QUOTES, 'UTF-8'); ?>" type="<?php echo $fileType; ?>"></audio><?php endif; ?>
                            <?php if ($fileType === "application/pdf"): ?><iframe src="serve_preview.php?f=<?php echo htmlspecialchars($contentID, ENT_QUOTES, 'UTF-8'); ?>"></iframe><?php endif; ?>
                        <?php else: ?>
                            <div style="width:72px; height:72px; border-radius:50%; background:var(--surface-1); display:flex; align-items:center; justify-content:center; color:var(--text-dim); margin-bottom:16px;">
                                <i class="fas fa-file-download" style="font-size:32px;"></i>
                            </div>
                            <h3 style="font-family:var(--font-body); font-size:18px;">Dosya İndirilmeye Hazır</h3>
                            <p style="color:var(--text-dim); font-size:14px; margin-top:4px; font-family:var(--font-mono);"><?php echo htmlspecialchars($contentInfo["original_name"], ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                            <span class="eyebrow" style="margin:0;">Metin İçeriği</span>
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                <a href="data:text/plain;charset=utf-8,<?php echo rawurlencode($contentInfo["content"]); ?>" download="metin_<?php echo htmlspecialchars($contentID, ENT_QUOTES, 'UTF-8'); ?>.txt" class="btn btn-ghost btn-sm"><i class="fas fa-download"></i> İndir</a>
                                <button id="copy-button" type="button" onclick="copyTextToClipboard()" class="btn btn-brass btn-sm"><i class="fas fa-copy"></i> Kopyala</button>
                            </div>
                        </div>
                        <pre id="text-content" class="text-content"><?php echo htmlspecialchars($contentInfo["content"], ENT_QUOTES, 'UTF-8'); ?></pre>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Footer Actions -->
            <div class="tear" style="display:flex; justify-content:center; align-items:center; gap:12px; flex-wrap:wrap; border-top:1px dashed var(--line); padding-top:24px; margin-top:24px;">
                <?php if ($contentType === 'file' && !$showPasswordScreen): ?>
                    <a id="download-btn" href="?f=<?php echo htmlspecialchars($contentID, ENT_QUOTES, 'UTF-8'); ?>&download=1" class="btn btn-brass" style="height:48px; padding:0 28px;"><i class="fas fa-download"></i> İndir (<?php echo (int)$contentInfo["download_count"]; ?>)</a>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-seal" style="height:48px; padding:0 28px;"><i class="fas <?= $backIcon ?>"></i> <?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?></a>
            </div>
        </section>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© <?= date("Y") ?> NiceShare</p>
            <div class="links">
                <a href="privacy.php">Gizlilik Politikası</a>
                <a href="terms.php">Hizmet Şartları</a>
            </div>
        </div>
    </footer>

    <script>
        const html = document.documentElement;
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme) { html.classList.add(savedTheme); }
        else { html.classList.add(window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); }

        const countdownElement = document.getElementById('countdown-timer');
        if (countdownElement) {
            let totalSeconds = <?php echo isset($remainingSeconds) ? $remainingSeconds : 0; ?>;
            const updateTimer = () => {
                if (totalSeconds <= 0) { countdownElement.textContent = "Süre Doldu"; return; }
                const hours = Math.floor(totalSeconds / 3600);
                const minutes = Math.floor((totalSeconds % 3600) / 60);
                const seconds = totalSeconds % 60;
                countdownElement.textContent = `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                totalSeconds--;
            };
            updateTimer();
            setInterval(updateTimer, 1000);
        }
        
        function copyTextToClipboard() {
            const textContent = document.getElementById('text-content');
            const copyButton = document.getElementById('copy-button');
            if (!textContent || !copyButton) return;
            
            navigator.clipboard.writeText(textContent.innerText).then(() => {
                const originalHtml = copyButton.innerHTML;
                const originalBg = copyButton.style.background;
                const originalColor = copyButton.style.color;

                copyButton.innerHTML = '<i class="fas fa-check"></i> Kopyalandı';
                copyButton.style.background = 'var(--ok)';
                copyButton.style.color = '#fff';
                copyButton.style.borderColor = 'var(--ok)';
                
                setTimeout(() => { 
                    copyButton.innerHTML = originalHtml;
                    copyButton.style.background = originalBg;
                    copyButton.style.color = originalColor;
                    copyButton.style.borderColor = '';
                }, 2000);
            });
        }

        async function handleE2EE(event) {
            if(event) event.preventDefault();
            
            const pass = document.getElementById('e2ee-password').value;
            const err = document.getElementById('e2ee-error');
            const errSpan = err.querySelector('span');
            const btn = document.getElementById('e2ee-btn');
            const passwordSection = document.getElementById('password-section');
            const contentWrapper = document.getElementById('content-wrapper');
            const successMsg = document.getElementById('e2ee-success-msg');
            const downloadBtn = document.getElementById('download-btn');
            
            err.classList.remove('flex');
            err.classList.add('hidden');

            if (!pass) { 
                errSpan.innerText = 'Lütfen şifre girin'; 
                err.classList.remove('hidden'); err.classList.add('flex');
                return; 
            }

            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Çözülüyor...';
            btn.disabled = true;

            const type = '<?php echo $contentType; ?>';

            if (type === 'text') {
                try {
                    const encrypted = document.getElementById('e2ee-ciphertext').value.trim();
                    const decrypted = CryptoJS.AES.decrypt(encrypted, pass).toString(CryptoJS.enc.Utf8);
                    if (!decrypted) throw new Error();
                    
                    document.getElementById('text-content').innerText = decrypted;
                    
                    passwordSection.classList.add('hidden'); 
                    contentWrapper.classList.remove('hidden');
                    
                    fetch('?ajax_count=1&type=text&id=<?php echo $contentID; ?>');
                    
                } catch (e) {
                    errSpan.innerText = 'Şifre yanlış';
                    err.classList.remove('hidden'); err.classList.add('flex');
                    btn.innerHTML = '<i class="fas fa-unlock-alt"></i> Şifreyi Çöz';
                    btn.disabled = false;
                }
            } else {
                try {
                    const res = await fetch('?f=<?php echo $contentID; ?>&raw=1');
                    if(!res.ok) throw new Error();
                    const encrypted = await res.text();
                    if(!encrypted) throw new Error();

                    const decrypted = CryptoJS.AES.decrypt(encrypted, pass).toString(CryptoJS.enc.Utf8);
                    if (!decrypted) throw new Error();

                    const a = document.createElement('a');
                    a.href = decrypted;
                    a.download = '<?php echo isset($contentInfo["original_name"]) ? htmlspecialchars($contentInfo["original_name"], ENT_QUOTES, 'UTF-8') : ""; ?>'.replace('.enc', '');
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    
                    fetch('?ajax_count=1&type=file&id=<?php echo $contentID; ?>');
                    
                    passwordSection.classList.add('hidden');
                    successMsg.classList.remove('hidden');
                    if(downloadBtn) { downloadBtn.style.display = 'inline-flex'; }
                    
                } catch (e) {
                    errSpan.innerText = 'Şifre yanlış veya dosya bozuk';
                    err.classList.remove('hidden'); err.classList.add('flex');
                    btn.innerHTML = '<i class="fas fa-unlock-alt"></i> Şifreyi Çöz';
                    btn.disabled = false;
                }
            }
        }
    </script>
</body>
</html>