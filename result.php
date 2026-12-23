<?php
header("Content-Type: text/html; charset=utf-8");
session_start();
date_default_timezone_set("Europe/Istanbul");
require_once __DIR__ . '/app/database.php';
cleanExpiredItems();

if (isset($_GET["type"]) && isset($_GET["id"])) {
    $type = $_GET["type"];
    $id = $_GET["id"];

    if ($type !== "file" && $type !== "text") {
        header("Location: error.php?msg=Geçersiz içerik türü.");
        exit();
    }

    if (!preg_match('/^[a-zA-Z0-9]+$/', $id)) {
        header("Location: error.php?msg=Geçersiz ID formatı.");
        exit();
    }

    $conn = connectToDatabase();
    $linkInfo = null;

    if ($type === "file") {
        $stmt = $conn->prepare(
            "SELECT original_name, expire_time FROM files WHERE file_id = ?",
        );
    } else {
        $stmt = $conn->prepare(
            "SELECT expire_time FROM texts WHERE text_id = ?",
        );
    }

    if ($stmt) {
        $stmt->bind_param("s", $id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $linkInfo = $result->fetch_assoc();
        }
        $stmt->close();
    }
    $conn->close();

    if (!$linkInfo) {
        header("Location: error.php?msg=İçerik bulunamadı veya süresi dolmuş.");
        exit();
    }

    $expireTime = strtotime($linkInfo["expire_time"]);
    $currentTime = time();
    $remainingSeconds = $expireTime - $currentTime;

    if ($remainingSeconds <= 0) {
        header("Location: error.php?msg=Bu içeriğin süresi dolmuş.");
        exit();
    }

    $hours = floor($remainingSeconds / 3600);
    $minutes = floor(($remainingSeconds % 3600) / 60);
    $seconds = $remainingSeconds % 60;
    $remainingTimeFormatted = sprintf(
        "%02d:%02d:%02d",
        $hours,
        $minutes,
        $seconds,
    );

    $protocol =
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ||
        $_SERVER["SERVER_PORT"] == 443
            ? "https://"
            : "http://";
    $shareURL = $protocol . $_SERVER["HTTP_HOST"] . "/" . $id;

    $originalName = isset($linkInfo["original_name"])
        ? htmlspecialchars($linkInfo["original_name"], ENT_QUOTES, "UTF-8")
        : "";
} else {
    header("Location: error.php?msg=Eksik parametreler.");
    exit();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Paylaşım Başarılı - NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css?v=3">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        .receipt-wrap{ max-width:560px; margin:0 auto; padding:56px 0 80px; }
        .receipt-seal{ display:flex; flex-direction:column; align-items:center; gap:16px; text-align:center; margin-bottom:30px; }
        .seal-icon{ width:74px; height:74px; border-radius:50%; background:color-mix(in srgb, var(--ok) 16%, transparent); color:var(--ok); display:flex; align-items:center; justify-content:center; font-size:34px; border:1px solid color-mix(in srgb, var(--ok) 35%, transparent); }
        .receipt-seal h1{ font-size:clamp(30px,6vw,44px); font-weight:600; }
        .receipt-seal p{ color:var(--text-dim); font-size:14.5px; max-width:40ch; }

        .receipt-body{ padding:28px; display:flex; flex-direction:column; gap:22px; }
        .file-chip{ display:flex; align-items:center; gap:10px; padding:12px 14px; border-radius:10px; background:var(--surface-2); border:1px solid var(--line); font-size:13px; }
        .file-chip i{ color:var(--brass); }
        .file-chip b{ font-weight:800; word-break:break-all; }

        .link-row{ position:relative; display:flex; align-items:center; }
        .link-row input{ padding-right:52px; font-family:var(--font-mono); font-size:13px; }
        #copy-button{ position:absolute; right:6px; width:34px; height:34px; border-radius:8px; border:1px solid var(--line-strong); background:var(--surface-2); color:var(--text-dim); display:flex; align-items:center; justify-content:center; cursor:pointer; transition:all .15s ease; }
        #copy-button:hover{ color:var(--brass); border-color:var(--brass); }

        .countdown-box{ text-align:center; padding:18px; border-radius:12px; border:1px dashed var(--line-strong); background:var(--surface-2); }
        .countdown-label{ display:flex; align-items:center; justify-content:center; gap:8px; color:var(--seal); font-weight:700; font-size:13px; }
        #countdown-timer{ font-family:var(--font-mono); font-size:28px; font-weight:700; letter-spacing:.08em; margin-top:8px; }
        .countdown-box p.note{ font-size:11.5px; color:var(--text-dim); margin-top:8px; }

        .qr-wrap{ text-align:center; }
        #qr-container{ margin-top:16px; justify-content:center; }
        #qr-kutu{ padding:12px; background:#fff; border-radius:14px; display:inline-block; box-shadow:var(--shadow); }
    </style>
</head>
<body>
    <header class="dispatch-nav">
        <div class="container row">
            <a href="index.php" class="brandmark">
                <img src="/fotolar/logo.webp" alt="NiceShare" style="width:30px;height:30px;object-fit:contain;">
                <span class="word">NiceShare</span>
              
            </a>
        </div>
    </header>

    <main class="container">
        <div class="receipt-wrap">
            <div class="receipt-seal">
                <div class="seal-icon"><i class="fas fa-check"></i></div>
                <h1>Paylaşım Başarılı!</h1>
                <p>İçeriğiniz başarıyla yüklendi. Aşağıdaki bağlantıyı kullanarak paylaşabilirsiniz.</p>
            </div>

            <div class="ticket receipt-body">
                <?php if ($type === "file" && !empty($originalName)): ?>
                <div class="file-chip">
                    <i class="fas fa-file-alt"></i>
                    <span>Dosya Adı:</span>
                    <b><?php echo $originalName; ?></b>
                </div>
                <?php endif; ?>

                <label class="field">Paylaşım Bağlantınız
                    <div class="link-row">
                        <input id="share-link-input" class="input" type="text" readonly value="<?php echo htmlspecialchars(
                            $shareURL,
                            ENT_QUOTES,
                            "UTF-8",
                        ); ?>" />
                        <button id="copy-button" onclick="copyLinkToClipboard()"><i class="fas fa-copy"></i></button>
                    </div>
                </label>

                <div class="countdown-box">
                    <div class="countdown-label"><i class="fas fa-clock"></i><span>Bu bağlantının süresi dolacak:</span></div>
                    <div id="countdown-timer"><?php echo $remainingTimeFormatted; ?></div>
                    <p class="note">İçeriğiniz bu süre sonunda sunucularımızdan kalıcı olarak silinecektir.</p>
                </div>

                <div class="qr-wrap">
                    <div style="display:flex; justify-content:center; gap:10px; flex-wrap:wrap;">
                        <button id="toggle-qr-btn" type="button" onclick="toggleQRCode()" class="btn btn-ghost">
                            <i class="fas fa-qrcode"></i> <span>QR Kodu Gizle</span>
                        </button>
                        <a href="chat/index.php" class="btn btn-ghost">
                            <i class="fas fa-comments"></i> <span>Sohbette Paylaş</span>
                        </a>
                    </div>
                    <div id="qr-container" style="display:flex;">
                        <div id="qr-kutu" style="padding:14px; background:#ffffff; border-radius:14px; display:inline-flex; align-items:center; justify-content:center; box-shadow:var(--shadow);"></div>
                    </div>
                </div>

                <a href="index.php" class="btn btn-brass btn-block" style="height:50px;">
                   <i class="fas fa-plus"></i> Yeni Paylaşım Yap
                </a>
            </div>
        </div>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© 2025 NiceShare. Tüm hakları saklıdır.</p>
            <div class="links">
                <a href="privacy.php">Gizlilik Politikası</a>
                <a href="terms.php">Hizmet Şartları</a>
            </div>
        </div>
    </footer>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const html = document.documentElement;
        const saved = localStorage.getItem('theme');
        html.classList.add(saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
    });

    function copyLinkToClipboard() {
        const linkInput = document.getElementById('share-link-input');
        const copyButton = document.getElementById('copy-button');
        const originalIcon = copyButton.innerHTML;

        navigator.clipboard.writeText(linkInput.value).then(() => {
            copyButton.innerHTML = '<i class="fas fa-check" style="color:var(--ok);"></i>';
            setTimeout(() => {
                copyButton.innerHTML = originalIcon;
            }, 2000);
        });
    }

    const countdownElement = document.getElementById('countdown-timer');
    let totalSeconds = <?php echo $remainingSeconds; ?>;

    const countdownInterval = setInterval(() => {
        if (totalSeconds <= 0) {
            clearInterval(countdownInterval);
            countdownElement.textContent = "Süre Doldu";
            return;
        }

        totalSeconds--;

        const hours = Math.floor(totalSeconds / 3600);
        const minutes = Math.floor((totalSeconds % 3600) / 60);
        const seconds = totalSeconds % 60;

        countdownElement.textContent =
            `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    }, 1000);

    function renderShareQR() {
        const box = document.getElementById("qr-kutu");
        if (!box) return;
        box.innerHTML = "";
        const shareText = <?php echo json_encode($shareURL, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
        if (typeof QRCode === "function") {
            new QRCode(box, {
                text: shareText,
                width: 176,
                height: 176,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.M
            });
            // Ensure visible crisp canvas even if qrcodejs's async img swap fails in hidden/offscreen paints
            setTimeout(() => {
                const canvas = box.querySelector("canvas");
                const img = box.querySelector("img");
                if (canvas) {
                    canvas.style.display = "block";
                    canvas.style.width = "176px";
                    canvas.style.height = "176px";
                    if (img) img.style.display = "none";
                }
            }, 50);
        }
    }

    document.addEventListener('DOMContentLoaded', renderShareQR);

    function toggleQRCode() {
        const qrContainer = document.getElementById('qr-container');
        const btnSpan = document.querySelector('#toggle-qr-btn span');

        if (qrContainer.style.display === 'none') {
            qrContainer.style.display = 'flex';
            btnSpan.textContent = 'QR Kodu Gizle';
            if (!document.querySelector('#qr-kutu canvas, #qr-kutu img')) {
                renderShareQR();
            }
        } else {
            qrContainer.style.display = 'none';
            btnSpan.textContent = 'QR Kodu Göster';
        }
    }
</script>
</body>
</html>
