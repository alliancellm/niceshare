<?php
session_start();
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["admin", "god"]);

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["command"])) {
    header("Content-Type: application/json");
    $input = trim($_POST["command"]);
    $parts = preg_split("/\s+/", $input);
    $command = strtolower(array_shift($parts));
    $args = $parts;

    $output = "";
    $conn = connectToDatabase();

    if (!$conn) {
        echo json_encode([
            "output" => "[FATAL ERROR] Veritabani baglantisi kurulamadi.",
        ]);
        exit();
    }

    try {
        switch ($command) {
            case "show":
                if (isset($args[0]) && strtolower($args[0]) === "tables") {
                    $result = $conn->query("SHOW TABLES");
                    if ($result && $result->num_rows > 0) {
                        $output =
                            "Veritabanindaki Tablolar:\n--------------------------\n";
                        while ($row = $result->fetch_row()) {
                            $output .= "- " . $row[0] . "\n";
                        }
                    } else {
                        $output = "Veritabaninda hic tablo bulunamadi.";
                    }
                } else {
                    $output =
                        "[SYNTAX ERROR] Anlasilmadi. 'show tables' mi demek istediniz?";
                }
                break;

            case "describe":
                if (!empty($args[0])) {
                    $tableName = $args[0];
                    $stmt = $conn->prepare(
                        "DESCRIBE `" .
                            $conn->real_escape_string($tableName) .
                            "`",
                    );
                    if ($stmt) {
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $output = "'$tableName' Tablo Yapisi:\n------------------------------------------------\n";
                        $output .= sprintf(
                            "%-25s | %-20s\n",
                            "Alan Adi",
                            "Veri Tipi",
                        );
                        $output .= str_repeat("-", 48) . "\n";
                        while ($row = $result->fetch_assoc()) {
                            $output .= sprintf(
                                "%-25s | %-20s\n",
                                $row["Field"],
                                $row["Type"],
                            );
                        }
                        $stmt->close();
                    } else {
                        $output =
                            "[ERROR] Tablo yapisi sorgulanamadi. Tablo adi dogru mu?";
                    }
                } else {
                    $output =
                        "[SYNTAX ERROR] Lutfen bir tablo adi belirtin. Ornek: describe users";
                }
                break;

            case "ls":
                $dirPath = empty($args[0]) ? "." : $args[0];
                $realPath = realpath($dirPath);
                if (
                    $realPath === false ||
                    strpos($realPath, realpath(".")) !== 0
                ) {
                    $output =
                        "[ERROR] Gecersiz veya erisim izni olmayan dizin.";
                } else {
                    $files = scandir($realPath);
                    $output =
                        "Icerik: " .
                        $realPath .
                        "\n--------------------------\n";
                    foreach ($files as $file) {
                        $isDir = is_dir($realPath . "/" . $file);
                        $output .= ($isDir ? "d" : "-") . " " . $file . "\n";
                    }
                }
                break;

            case "cat":
                if (empty($args[0])) {
                    $output =
                        "[SYNTAX ERROR] Lutfen bir dosya adi belirtin. Ornek: cat config.php";
                } else {
                    $filePath = $args[0];
                    $realPath = realpath($filePath);
                    if (
                        $realPath &&
                        is_readable($realPath) &&
                        strpos($realPath, realpath(".")) === 0 &&
                        !is_dir($realPath)
                    ) {
                        $content = file_get_contents($realPath);
                        $output =
                            $content !== false
                                ? $content
                                : "[ERROR] Dosya okunamadi.";
                    } else {
                        $output =
                            "[ERROR] Dosya bulunamadi veya okuma izni yok.";
                    }
                }
                break;

            case "diskspace":
                $free = disk_free_space(".");
                $total = disk_total_space(".");
                $used = $total - $free;
                $percent = sprintf("%.2f", ($used / $total) * 100);
                $output = "Disk Kullanim Durumu:\n--------------------------\n";
                $output .= sprintf(
                    "Toplam Alan: %.2f GB\n",
                    $total / 1024 ** 3,
                );
                $output .= sprintf("Kullanilan : %.2f GB\n", $used / 1024 ** 3);
                $output .= sprintf("Bos Alan   : %.2f GB\n", $free / 1024 ** 3);
                $output .= "Kullanim   : " . $percent . "%";
                break;

            case "maintenance":
                if (empty($args[0]) || !in_array($args[0], ["on", "off"])) {
                    $output =
                        "[SYNTAX ERROR] Komut anlasilmadi. Kullanim: maintenance on|off";
                } else {
                    $status = $args[0] === "on" ? "1" : "0";
                    $stmt = $conn->prepare(
                        "UPDATE ayarlar SET ayar_degeri = ? WHERE ayar_anahtari = 'bakim_modu_aktif'",
                    );
                    if ($stmt) {
                        $stmt->bind_param("s", $status);
                        if ($stmt->execute()) {
                            $output =
                                "Bakim Modu basariyla " .
                                ($status === "1" ? "ACILDI" : "KAPATILDI") .
                                ".";
                        } else {
                            $output =
                                "[ERROR] Ayar guncellenirken bir hata olustu.";
                        }
                        $stmt->close();
                    } else {
                        $output = "[ERROR] Veritabani sorgusu hazirlanamadi.";
                    }
                }
                break;

            case "captcha":
                if (empty($args[0]) || !in_array($args[0], ["on", "off"])) {
                    $output =
                        "[SYNTAX ERROR] Komut anlasilmadi. Kullanim: captcha on|off";
                } else {
                    $status = $args[0] === "on" ? "1" : "0";
                    $stmt = $conn->prepare(
                        "UPDATE ayarlar SET ayar_degeri = ? WHERE ayar_anahtari = 'cloudflare_turnstile_enabled'",
                    );
                    if ($stmt) {
                        $stmt->bind_param("s", $status);
                        if ($stmt->execute()) {
                            $output =
                                "Captcha (Turnstile) korumasi basariyla " .
                                ($status === "1" ? "ACILDI" : "KAPATILDI") .
                                ".";
                        } else {
                            $output =
                                "[ERROR] Ayar guncellenirken bir hata olustu.";
                        }
                        $stmt->close();
                    } else {
                        $output = "[ERROR] Veritabani sorgusu hazirlanamadi.";
                    }
                }
                break;

            case "log":
                $limit =
                    isset($args[1]) && is_numeric($args[1])
                        ? intval($args[1])
                        : 5;
                if (
                    empty($args[0]) ||
                    !in_array($args[0], ["security", "login_fails"])
                ) {
                    $output =
                        "[SYNTAX ERROR] Gecersiz log tipi. Kullanim: log security|login_fails [limit]";
                    break;
                }
                if ($args[0] === "security") {
                    $query =
                        "SELECT ip_address, timestamp, reason, target_script FROM security_logs ORDER BY timestamp DESC LIMIT " .
                        $limit;
                    $output =
                        "Guvenlik Loglari (Son " .
                        $limit .
                        " kayit):\n" .
                        str_repeat("-", 50) .
                        "\n";
                    $result = $conn->query($query);
                    while ($row = $result->fetch_assoc()) {
                        $output .= sprintf(
                            "[%s] %-15s | %-15s | %s\n",
                            $row["timestamp"],
                            $row["ip_address"],
                            $row["target_script"],
                            $row["reason"],
                        );
                    }
                } elseif ($args[0] === "login_fails") {
                    $query =
                        "SELECT ip_adresi, giris_zamani, girilen_username FROM yanlis_girisler ORDER BY giris_zamani DESC LIMIT " .
                        $limit;
                    $output =
                        "Hatali Giris Denemeleri (Son " .
                        $limit .
                        " kayit):\n" .
                        str_repeat("-", 50) .
                        "\n";
                    $result = $conn->query($query);
                    while ($row = $result->fetch_assoc()) {
                        $output .= sprintf(
                            "[%s] %-15s | Kullanici: %s\n",
                            $row["giris_zamani"],
                            $row["ip_adresi"],
                            $row["girilen_username"],
                        );
                    }
                }
                break;

            default:
                $output = "[ERROR] '$command' adinda bir komut bulunamadi. Yardim icin 'help' yazin.";
                break;
        }
    } catch (Throwable $e) {
        $output = "[FATAL PHP ERROR] " . $e->getMessage();
    }

    $conn->close();
    echo json_encode(["output" => htmlspecialchars($output)]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NiceShare Komut Satırı</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600&family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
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

        /* Desktop-specific overrides */
        :root {
            --bg-void: var(--bg);
            --bg-glow-1: rgba(198, 138, 61, 0.10);
            --bg-glow-2: rgba(111, 156, 118, 0.08);
            --window-bg: var(--surface);
            --window-bg-2: var(--surface-2);
            --window-border: var(--line);
            --titlebar-grad: linear-gradient(180deg, var(--surface-2) 0%, var(--surface) 100%);
            --accent-green: var(--ok);
            --accent-green-dim: var(--ok);
            --accent-blue: var(--brass);
            --text-primary: var(--text);
            --text-dim: var(--text-dim);
            --text-faint: var(--text-dim);
            --radius-window: var(--radius);
            --shadow-window: var(--shadow);
            --shadow-window-active: 0 30px 90px -14px rgba(0, 0, 0, 0.75), 0 12px 32px -8px rgba(0, 0, 0, 0.6), 0 0 0 1px rgba(198, 138, 61, 0.14);
            --ease-out-expo: cubic-bezier(0.16, 1, 0.3, 1);
            --ease-out-soft: cubic-bezier(0.22, 0.61, 0.36, 1);
        }

        * { box-sizing: border-box; }

        html, body {
            height: 100%;
            margin: 0;
            overflow: hidden;
        }

        body {
            font-family: var(--font-body);
            background-color: var(--bg-void);
            color: var(--text-primary);
        }

        /* ---------- Desktop / wallpaper ---------- */
        .desktop {
            position: relative;
            width: 100vw;
            height: 100vh;
            overflow: hidden;
            background:
                radial-gradient(circle at 18% 12%, var(--bg-glow-1) 0%, transparent 42%),
                radial-gradient(circle at 82% 78%, var(--bg-glow-2) 0%, transparent 45%),
                linear-gradient(160deg, #060809 0%, #0a0c0f 45%, #07090b 100%);
        }

        .desktop::before {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            opacity: 0.05;
            background-image:
                repeating-linear-gradient(0deg, #fff 0px, #fff 1px, transparent 1px, transparent 3px);
            mix-blend-mode: overlay;
        }

        .desktop-brand {
            position: absolute;
            top: 22px;
            left: 26px;
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--text-faint);
            font-size: 12.5px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            user-select: none;
            pointer-events: none;
        }
        .desktop-brand i { color: var(--accent-green-dim); font-size: 14px; }

        /* ---------- Window shell ---------- */
        .window {
            position: absolute;
            top: 0;
            left: 0;
            display: flex;
            flex-direction: column;
            background-color: var(--window-bg);
            background-image: linear-gradient(180deg, var(--window-bg) 0%, var(--window-bg-2) 100%);
            backdrop-filter: blur(14px);
            border-radius: var(--radius-window);
            border: 1px solid var(--window-border);
            box-shadow: var(--shadow-window);
            overflow: hidden;
            transition: box-shadow 0.25s var(--ease-out-soft), border-radius 0.3s var(--ease-out-expo);
        }

        .window.is-active { box-shadow: var(--shadow-window-active); }

        .window.is-dragging,
        .window.is-resizing {
            transition: none !important;
            will-change: transform, width, height;
        }

        .window.is-animating {
            transition: transform 0.32s var(--ease-out-expo), width 0.32s var(--ease-out-expo),
                        height 0.32s var(--ease-out-expo), opacity 0.22s var(--ease-out-expo);
        }

        .window.is-minimized {
            opacity: 0;
            pointer-events: none;
            transform: translate3d(var(--wx), var(--wy), 0) scale(0.85);
        }

        .window.is-hidden { display: none; }

        .window.is-maximized { border-radius: 0; }

        /* ---------- Titlebar ---------- */
        .window-titlebar {
            flex: none;
            background: var(--titlebar-grad);
            padding: 0 12px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            user-select: none;
            border-bottom: 1px solid #000;
            cursor: grab;
        }
        .window-titlebar:active { cursor: grabbing; }

        .traffic-lights { display: flex; align-items: center; gap: 8px; }
        .dot {
            width: 12px; height: 12px; border-radius: 50%;
            border: none; padding: 0; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            position: relative;
            transition: filter 0.15s var(--ease-out-soft), transform 0.15s var(--ease-out-soft);
        }
        .dot:hover { filter: brightness(1.15); transform: scale(1.08); }
        .dot:active { transform: scale(0.94); }
        .dot i { font-size: 7px; opacity: 0; color: rgba(0,0,0,0.55); transition: opacity 0.12s; }
        .traffic-lights:hover .dot i { opacity: 1; }
        .dot.red { background-color: #ff5f56; }
        .dot.yellow { background-color: #ffbd2e; }
        .dot.green { background-color: #27c93f; }

        .window-title {
            color: #cfd2d6;
            font-size: 13px;
            font-weight: 500;
            letter-spacing: 0.01em;
            display: flex;
            align-items: center;
            gap: 7px;
            pointer-events: none;
        }
        .window-title .status-dot {
            width: 6px; height: 6px; border-radius: 50%;
            background: var(--accent-green);
            box-shadow: 0 0 6px 1px var(--accent-green);
            animation: pulse-dot 2.4s ease-in-out infinite;
        }
        @keyframes pulse-dot { 0%, 100% { opacity: 1; } 50% { opacity: 0.35; } }

        .window-controls { display: flex; align-items: center; gap: 4px; }
        .header-btn {
            background: none; border: none; color: #a8adb2; cursor: pointer;
            font-size: 14px; width: 28px; height: 28px; border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            transition: color 0.15s, background-color 0.15s;
        }
        .header-btn:hover { color: #fff; background-color: rgba(255,255,255,0.08); }
        .header-btn.link { text-decoration: none; }
        .theme-toggle-btn { background: none; border: none; color: #a8adb2; cursor: pointer; font-size: 14px; width: 28px; height: 28px; border-radius: 6px; display: flex; align-items: center; justify-content: center; transition: color 0.15s, background-color 0.15s; }
        .theme-toggle-btn:hover { color: #fff; background-color: rgba(255,255,255,0.08); }
        .theme-toggle-btn .fa-sun { display: none; }
        .theme-toggle-btn .fa-moon { display: block; }
        html.dark .theme-toggle-btn .fa-sun { display: block; }
        html.dark .theme-toggle-btn .fa-moon { display: none; }

        /* ---------- Terminal body ---------- */
        .terminal-body {
            flex-grow: 1;
            padding: 14px 14px 10px;
            overflow-y: auto;
            color: #dcdfe2;
            font-family: var(--font-mono);
            font-size: 13.5px;
            line-height: 1.65;
        }
        .terminal-body::-webkit-scrollbar { width: 9px; }
        .terminal-body::-webkit-scrollbar-track { background: transparent; }
        .terminal-body::-webkit-scrollbar-thumb { background-color: #3a3d41; border-radius: 5px; border: 2px solid transparent; background-clip: padding-box; }
        .terminal-body::-webkit-scrollbar-thumb:hover { background-color: #4b4f54; }

        .terminal-line { display: flex; align-items: flex-start; }
        .prompt { color: var(--accent-green); margin-right: 8px; user-select: none; white-space: nowrap; font-weight: 500; }
        .input-line { display: flex; width: 100%; align-items: center; }
        #command-input {
            flex-grow: 1; background: none; border: none; color: #e7e8ea;
            font-family: var(--font-mono); font-size: 13.5px;
            padding: 0; line-height: 1.65; caret-color: var(--accent-green);
        }
        #command-input:focus { outline: none; }
        .output { white-space: pre-wrap; word-break: break-all; color: #c9ccd1; }
        .hint { color: var(--text-faint); font-size: 12.5px; padding-left: 24px; }
        .hint .match { color: var(--accent-blue); margin-right: 12px; }

        /* ---------- Resize handles ---------- */
        .resize-handle { position: absolute; z-index: 5; }
        .resize-handle.n  { top: -4px; left: 8px; right: 8px; height: 8px; cursor: ns-resize; }
        .resize-handle.s  { bottom: -4px; left: 8px; right: 8px; height: 8px; cursor: ns-resize; }
        .resize-handle.e  { right: -4px; top: 8px; bottom: 8px; width: 8px; cursor: ew-resize; }
        .resize-handle.w  { left: -4px; top: 8px; bottom: 8px; width: 8px; cursor: ew-resize; }
        .resize-handle.ne { top: -5px; right: -5px; width: 14px; height: 14px; cursor: nesw-resize; }
        .resize-handle.nw { top: -5px; left: -5px; width: 14px; height: 14px; cursor: nwse-resize; }
        .resize-handle.se { bottom: -5px; right: -5px; width: 14px; height: 14px; cursor: nwse-resize; }
        .resize-handle.sw { bottom: -5px; left: -5px; width: 14px; height: 14px; cursor: nesw-resize; }
        .window.is-maximized .resize-handle,
        .window.is-fullscreen .resize-handle { display: none; }

        /* ---------- Help window content ---------- */
        .help-body {
            flex-grow: 1;
            padding: 1.25rem 1.5rem;
            overflow-y: auto;
            font-family: var(--font-body);
        }
        .command-group { margin-bottom: 1.5rem; }
        .command-group:last-child { margin-bottom: 0.25rem; }
        .command-group h4 {
            color: var(--accent-green); font-size: 0.95rem;
            font-weight: 700; margin: 0 0 0.75rem;
            border-bottom: 1px solid var(--window-border); padding-bottom: 0.5rem;
            display: flex; align-items: center; gap: 8px;
        }
        .command-item { display: flex; flex-direction: column; margin-bottom: 0.9rem; }
        .command-item:last-child { margin-bottom: 0; }
        .command-syntax {
            font-family: 'Fira Code', monospace; font-size: 12.5px; color: var(--accent-blue);
            background: rgba(0,0,0,0.35); padding: 0.5rem 0.75rem; border-radius: 6px;
            margin-bottom: 0.3rem; border: 1px solid var(--window-border);
        }
        .command-desc { font-size: 0.86rem; color: var(--text-dim); padding-left: 0.25rem; }

        /* ---------- Taskbar ---------- */
        .taskbar {
            position: absolute;
            bottom: 16px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 7px 10px;
            background: rgba(18, 20, 23, 0.72);
            backdrop-filter: blur(16px);
            border: 1px solid var(--window-border);
            border-radius: 14px;
            box-shadow: var(--shadow-window);
            z-index: 999999;
        }
        .taskbar-status {
            display: flex; align-items: center; gap: 7px;
            font-family: 'Fira Code', monospace; font-size: 11.5px;
            color: var(--text-dim); padding: 0 10px 0 6px;
            border-right: 1px solid var(--window-border);
        }
        .taskbar-status .status-dot {
            width: 7px; height: 7px; border-radius: 50%; background: var(--accent-green);
            box-shadow: 0 0 6px 1px var(--accent-green); animation: pulse-dot 2.4s ease-in-out infinite;
        }
        .taskbar-items { display: flex; align-items: center; gap: 6px; min-width: 0; }
        .taskbar-item {
            display: flex; align-items: center; gap: 7px;
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--window-border);
            color: var(--text-primary);
            font-size: 12px; font-family: 'Roboto', sans-serif;
            padding: 6px 12px; border-radius: 8px; cursor: pointer;
            transition: background-color 0.15s, transform 0.15s var(--ease-out-soft);
            animation: taskbar-in 0.25s var(--ease-out-expo);
        }
        .taskbar-item:hover { background: rgba(255,255,255,0.11); transform: translateY(-1px); }
        .taskbar-item i { font-size: 11px; color: var(--accent-green-dim); }
        @keyframes taskbar-in { from { opacity: 0; transform: translateY(6px) scale(0.9); } to { opacity: 1; transform: translateY(0) scale(1); } }

        .taskbar-clock {
            font-family: 'Fira Code', monospace; font-size: 12px; color: var(--text-dim);
            padding: 0 6px 0 10px; border-left: 1px solid var(--window-border);
            white-space: nowrap;
        }

        @media (max-width: 640px) {
            .taskbar-status span.label { display: none; }
        }
    </style>
</head>
<body>
    <div class="desktop" id="desktop">
        <div class="desktop-brand"><i class="fas fa-server"></i> NiceShare · Yönetim Ortamı</div>

        <!-- Terminal window -->
        <div class="window terminal-window" id="win-terminal">
            <div class="window-titlebar" data-drag-handle data-dblclick-maximize>
                <div class="traffic-lights">
                    <button class="dot red" data-action="close" title="Kapat ve panele dön" type="button"><i class="fas fa-times"></i></button>
                    <button class="dot yellow" data-action="minimize" title="Küçült" type="button"><i class="fas fa-minus"></i></button>
                    <button class="dot green" data-action="maximize" title="Büyüt / Eski boyuta dön" type="button"><i class="fas fa-expand-alt"></i></button>
                </div>
                <div class="window-title"><span class="status-dot"></span>NiceShare PHP Shell</div>
                <div class="window-controls">
                    <button class="header-btn" id="fullscreen-btn" title="Tam Ekran" type="button"><i class="fas fa-expand"></i></button>
                    <button class="header-btn" id="info-btn" title="Komut Yardımı" type="button"><i class="fas fa-question-circle"></i></button>
                    <button class="header-btn theme-toggle-btn" id="theme-toggle" title="Temayı Değiştir" type="button"><i class="fas fa-moon"></i><i class="fas fa-sun"></i></button>
                    <a href="adminpaneli.php" class="header-btn link" title="Ana Panele Dön"><i class="fas fa-arrow-left"></i></a>
                </div>
            </div>
            <div class="terminal-body" id="terminal-body" tabindex="-1">
                <div class="terminal-line"><span class="output">NiceShare PHP Komut Satiri [v1.3.0 — Desktop Environment]</span></div>
                <div class="terminal-line"><span class="output">Kullanilabilir komutlari gormek icin 'help' yazin. Otomatik tamamlama icin 'Tab' kullanin.</span></div>
                <div id="history-container"></div>
                <div class="terminal-line">
                    <div class="input-line">
                        <span class="prompt">php&gt;</span>
                        <input type="text" id="command-input" autocomplete="off" spellcheck="false" autofocus>
                    </div>
                </div>
            </div>
            <div class="resize-handle n" data-dir="n"></div>
            <div class="resize-handle s" data-dir="s"></div>
            <div class="resize-handle e" data-dir="e"></div>
            <div class="resize-handle w" data-dir="w"></div>
            <div class="resize-handle ne" data-dir="ne"></div>
            <div class="resize-handle nw" data-dir="nw"></div>
            <div class="resize-handle se" data-dir="se"></div>
            <div class="resize-handle sw" data-dir="sw"></div>
        </div>

        <!-- Help window (formerly a modal) -->
        <div class="window help-window is-hidden" id="win-help">
            <div class="window-titlebar" data-drag-handle data-dblclick-maximize>
                <div class="traffic-lights">
                    <button class="dot red" data-action="close" title="Kapat" type="button"><i class="fas fa-times"></i></button>
                    <button class="dot yellow" data-action="minimize" title="Küçült" type="button"><i class="fas fa-minus"></i></button>
                    <button class="dot green" data-action="maximize" title="Büyüt / Eski boyuta dön" type="button"><i class="fas fa-expand-alt"></i></button>
                </div>
                <div class="window-title"><i class="fas fa-book"></i>&nbsp;&nbsp;Komut Referansı</div>
                <div class="window-controls">
                    <button class="header-btn" id="fullscreen-btn-help" title="Tam Ekran" type="button"><i class="fas fa-expand"></i></button>
                </div>
            </div>
            <div class="help-body">
                <div class="command-group">
                    <h4><i class="fas fa-cogs"></i> Site Yönetimi</h4>
                    <div class="command-item">
                        <div class="command-syntax">maintenance on|off</div>
                        <div class="command-desc">Site bakım modunu açar veya kapatır.</div>
                    </div>
                    <div class="command-item">
                        <div class="command-syntax">captcha on|off</div>
                        <div class="command-desc">Site girişindeki Captcha korumasını açar veya kapatır.</div>
                    </div>
                    <div class="command-item">
                        <div class="command-syntax">log security|login_fails [limit]</div>
                        <div class="command-desc">Güvenlik veya hatalı giriş loglarını gösterir. (Varsayılan limit: 5)</div>
                    </div>
                </div>
                <div class="command-group">
                    <h4><i class="far fa-folder-open"></i> Dosya Sistemi</h4>
                    <div class="command-item">
                        <div class="command-syntax">ls [dizin]</div>
                        <div class="command-desc">Dizin içeriğini listeler. (Boş bırakılırsa ana dizin)</div>
                    </div>
                    <div class="command-item">
                        <div class="command-syntax">cat [dosya_yolu]</div>
                        <div class="command-desc">Bir metin dosyasının içeriğini gösterir.</div>
                    </div>
                    <div class="command-item">
                        <div class="command-syntax">diskspace</div>
                        <div class="command-desc">Sunucunun disk kullanım durumunu gösterir.</div>
                    </div>
                </div>
                <div class="command-group">
                    <h4><i class="fas fa-database"></i> Veritabanı</h4>
                    <div class="command-item">
                        <div class="command-syntax">show tables</div>
                        <div class="command-desc">Veritabanındaki tüm tabloları listeler.</div>
                    </div>
                    <div class="command-item">
                        <div class="command-syntax">describe [tablo_adi]</div>
                        <div class="command-desc">Belirtilen tablonun yapısını gösterir.</div>
                    </div>
                </div>
                <div class="command-group">
                    <h4><i class="fas fa-terminal"></i> Kabuk</h4>
                    <div class="command-item">
                        <div class="command-syntax">clear · history · exit</div>
                        <div class="command-desc">Ekranı temizler, komut geçmişini gösterir veya panele döner.</div>
                    </div>
                </div>
            </div>
            <div class="resize-handle n" data-dir="n"></div>
            <div class="resize-handle s" data-dir="s"></div>
            <div class="resize-handle e" data-dir="e"></div>
            <div class="resize-handle w" data-dir="w"></div>
            <div class="resize-handle ne" data-dir="ne"></div>
            <div class="resize-handle nw" data-dir="nw"></div>
            <div class="resize-handle se" data-dir="se"></div>
            <div class="resize-handle sw" data-dir="sw"></div>
        </div>

        <!-- Taskbar -->
        <div class="taskbar" id="taskbar">
            <div class="taskbar-status"><span class="status-dot"></span><span class="label">Oturum Aktif</span></div>
            <div class="taskbar-items" id="taskbar-items"></div>
            <div class="taskbar-clock" id="taskbar-clock">--:--:--</div>
        </div>
    </div>

    <script>
    (function () {
        'use strict';

        /* =========================================================
         *  Desktop Window Manager
         *  Handles drag, resize, minimize/maximize/fullscreen/restore
         *  and z-index focus for any .window element.
         * ========================================================= */
        let topZ = 10;

        class DesktopWindow {
            constructor(el, opts) {
                this.el = el;
                this.opts = Object.assign({
                    minWidth: 380,
                    minHeight: 260,
                    startWidth: 800,
                    startHeight: 500,
                    startX: 80,
                    startY: 60,
                    title: 'Pencere',
                    icon: 'fa-window-maximize',
                    onClose: null,
                }, opts || {});

                this.x = this.opts.startX;
                this.y = this.opts.startY;
                this.w = this.opts.startWidth;
                this.h = this.opts.startHeight;

                this.state = 'normal'; // normal | minimized | maximized | fullscreen
                this.restoreRect = null;

                this.titlebar = el.querySelector('[data-drag-handle]');
                this.taskbarBtn = null;

                this._applyRect();
                this.focus();
                this._bindEvents();
            }

            /* ---------- geometry ---------- */
            _applyRect(animate) {
                if (animate) this.el.classList.add('is-animating');
                this.el.style.setProperty('--wx', this.x + 'px');
                this.el.style.setProperty('--wy', this.y + 'px');
                this.el.style.transform = `translate3d(${this.x}px, ${this.y}px, 0)`;
                this.el.style.width = this.w + 'px';
                this.el.style.height = this.h + 'px';
                if (animate) {
                    window.setTimeout(() => this.el.classList.remove('is-animating'), 340);
                }
            }

            _clampToDesktop() {
                const desktop = document.getElementById('desktop');
                const maxX = Math.max(8, desktop.clientWidth - 120);
                const maxY = Math.max(8, desktop.clientHeight - 80);
                this.x = Math.min(Math.max(this.x, -this.w + 160), maxX);
                this.y = Math.min(Math.max(this.y, 0), maxY);
            }

            /* ---------- focus / z-index ---------- */
            focus() {
                topZ += 1;
                this.el.style.zIndex = topZ;
                document.querySelectorAll('.window').forEach(w => w.classList.remove('is-active'));
                this.el.classList.add('is-active');
            }

            /* ---------- drag ---------- */
            _bindEvents() {
                this.titlebar.addEventListener('pointerdown', (e) => {
                    if (e.target.closest('.header-btn, .dot')) return;
                    this.focus();
                    this._startDrag(e);
                });

                if (this.titlebar.hasAttribute('data-dblclick-maximize')) {
                    this.titlebar.addEventListener('dblclick', (e) => {
                        if (e.target.closest('.header-btn, .dot')) return;
                        this.toggleMaximize();
                    });
                }

                this.el.addEventListener('pointerdown', () => this.focus());

                this.el.querySelectorAll('.resize-handle').forEach((handle) => {
                    handle.addEventListener('pointerdown', (e) => {
                        this.focus();
                        this._startResize(e, handle.dataset.dir);
                    });
                });

                this.el.querySelectorAll('[data-action]').forEach((btn) => {
                    btn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        const action = btn.dataset.action;
                        if (action === 'minimize') this.minimize();
                        else if (action === 'maximize') this.toggleMaximize();
                        else if (action === 'close') this.close();
                    });
                });
            }

            _startDrag(e) {
                if (this.state === 'maximized' || this.state === 'fullscreen') return;
                const startPX = e.clientX, startPY = e.clientY;
                const startX = this.x, startY = this.y;
                this.el.classList.add('is-dragging');
                this.titlebar.setPointerCapture(e.pointerId);

                let raf = null;
                const onMove = (ev) => {
                    if (raf) return;
                    raf = requestAnimationFrame(() => {
                        raf = null;
                        this.x = startX + (ev.clientX - startPX);
                        this.y = Math.max(0, startY + (ev.clientY - startPY));
                        this._applyRect();
                    });
                };
                const onUp = (ev) => {
                    this.titlebar.releasePointerCapture(e.pointerId);
                    this.titlebar.removeEventListener('pointermove', onMove);
                    this.titlebar.removeEventListener('pointerup', onUp);
                    this.el.classList.remove('is-dragging');
                    this._clampToDesktop();
                    this._applyRect();
                };
                this.titlebar.addEventListener('pointermove', onMove);
                this.titlebar.addEventListener('pointerup', onUp);
            }

            _startResize(e, dir) {
                if (this.state === 'maximized' || this.state === 'fullscreen') return;
                e.stopPropagation();
                const startPX = e.clientX, startPY = e.clientY;
                const startX = this.x, startY = this.y, startW = this.w, startH = this.h;
                const handle = e.target;
                this.el.classList.add('is-resizing');
                handle.setPointerCapture(e.pointerId);

                let raf = null;
                const onMove = (ev) => {
                    if (raf) return;
                    raf = requestAnimationFrame(() => {
                        raf = null;
                        const dx = ev.clientX - startPX;
                        const dy = ev.clientY - startPY;
                        let { x, y, w, h } = { x: startX, y: startY, w: startW, h: startH };

                        if (dir.includes('e')) w = Math.max(this.opts.minWidth, startW + dx);
                        if (dir.includes('s')) h = Math.max(this.opts.minHeight, startH + dy);
                        if (dir.includes('w')) {
                            w = Math.max(this.opts.minWidth, startW - dx);
                            x = startX + (startW - w);
                        }
                        if (dir.includes('n')) {
                            h = Math.max(this.opts.minHeight, startH - dy);
                            y = Math.max(0, startY + (startH - h));
                        }
                        this.x = x; this.y = y; this.w = w; this.h = h;
                        this._applyRect();
                    });
                };
                const onUp = () => {
                    handle.releasePointerCapture(e.pointerId);
                    handle.removeEventListener('pointermove', onMove);
                    handle.removeEventListener('pointerup', onUp);
                    this.el.classList.remove('is-resizing');
                };
                handle.addEventListener('pointermove', onMove);
                handle.addEventListener('pointerup', onUp);
            }

            /* ---------- states ---------- */
            minimize() {
                if (this.state === 'minimized') return;
                this.state = 'minimized';
                this.el.classList.add('is-animating', 'is-minimized');
                this._addTaskbarEntry();
            }

            restoreFromMinimize() {
                this.state = 'normal';
                this.el.classList.add('is-animating');
                this.el.classList.remove('is-minimized');
                this.focus();
                this._removeTaskbarEntry();
                window.setTimeout(() => this.el.classList.remove('is-animating'), 340);
            }

            toggleMaximize() {
                const desktop = document.getElementById('desktop');
                if (this.state === 'maximized') {
                    this.state = 'normal';
                    this.el.classList.remove('is-maximized');
                    this.el.classList.add('is-animating');
                    if (this.restoreRect) {
                        this.x = this.restoreRect.x;
                        this.y = this.restoreRect.y;
                        this.w = this.restoreRect.w;
                        this.h = this.restoreRect.h;
                    }
                    this._applyRect();
                    window.setTimeout(() => this.el.classList.remove('is-animating'), 340);
                } else {
                    this.restoreRect = { x: this.x, y: this.y, w: this.w, h: this.h };
                    this.state = 'maximized';
                    this.el.classList.add('is-maximized', 'is-animating');
                    this.x = 6; this.y = 6;
                    this.w = desktop.clientWidth - 12;
                    this.h = desktop.clientHeight - 12;
                    this._applyRect();
                    window.setTimeout(() => this.el.classList.remove('is-animating'), 340);
                }
                this.focus();
            }

            async toggleFullscreen() {
                if (!document.fullscreenElement) {
                    try {
                        await this.el.requestFullscreen();
                    } catch (err) {
                        // Fallback: emulate fullscreen with CSS if the API is blocked
                        this.el.classList.add('is-fullscreen');
                        this._preFsRect = { x: this.x, y: this.y, w: this.w, h: this.h };
                        this.x = 0; this.y = 0;
                        this.w = window.innerWidth; this.h = window.innerHeight;
                        this._applyRect(true);
                    }
                } else {
                    await document.exitFullscreen();
                }
            }

            _onFullscreenChange() {
                const isFs = document.fullscreenElement === this.el;
                this.state = isFs ? 'fullscreen' : 'normal';
                this.el.classList.toggle('is-fullscreen', isFs);
                if (!isFs && this._preFsRect) {
                    this.x = this._preFsRect.x; this.y = this._preFsRect.y;
                    this.w = this._preFsRect.w; this.h = this._preFsRect.h;
                    this._applyRect(true);
                    this._preFsRect = null;
                }
            }

            close() {
                if (typeof this.opts.onClose === 'function') {
                    this.opts.onClose();
                } else {
                    this.el.classList.add('is-hidden');
                }
            }

            open() {
                this.el.classList.remove('is-hidden');
                this.focus();
            }

            /* ---------- taskbar ---------- */
            _addTaskbarEntry() {
                const container = document.getElementById('taskbar-items');
                const btn = document.createElement('button');
                btn.className = 'taskbar-item';
                btn.type = 'button';
                btn.innerHTML = `<i class="fas ${this.opts.icon}"></i><span>${this.opts.title}</span>`;
                btn.addEventListener('click', () => this.restoreFromMinimize());
                container.appendChild(btn);
                this.taskbarBtn = btn;
            }

            _removeTaskbarEntry() {
                if (this.taskbarBtn) {
                    this.taskbarBtn.remove();
                    this.taskbarBtn = null;
                }
            }
        }

        /* =========================================================
         *  Instantiate windows
         * ========================================================= */
        const desktop = document.getElementById('desktop');
        const centerX = (w) => Math.max(20, Math.round((desktop.clientWidth - w) / 2));
        const centerY = (h) => Math.max(20, Math.round((desktop.clientHeight - h) / 2.6));

        const terminalEl = document.getElementById('win-terminal');
        const terminalWin = new DesktopWindow(terminalEl, {
            title: 'NiceShare PHP Shell',
            icon: 'fa-terminal',
            startWidth: Math.min(860, desktop.clientWidth - 60),
            startHeight: Math.min(540, desktop.clientHeight - 120),
            minWidth: 420,
            minHeight: 300,
            onClose: () => { window.location.href = 'adminpaneli.php'; },
        });
        terminalWin.x = centerX(terminalWin.w) - 60;
        terminalWin.y = centerY(terminalWin.h);
        terminalWin._applyRect();

        const helpEl = document.getElementById('win-help');
        const helpWin = new DesktopWindow(helpEl, {
            title: 'Komut Referansı',
            icon: 'fa-book',
            startWidth: 560,
            startHeight: 520,
            minWidth: 380,
            minHeight: 320,
        });
        helpWin.x = centerX(helpWin.w) + 70;
        helpWin.y = centerY(helpWin.h) - 10;
        helpWin._applyRect();
        helpEl.classList.add('is-hidden');

        document.addEventListener('fullscreenchange', () => {
            [terminalWin, helpWin].forEach(w => w._onFullscreenChange());
        });

        document.getElementById('fullscreen-btn').addEventListener('click', () => terminalWin.toggleFullscreen());
        document.getElementById('fullscreen-btn-help').addEventListener('click', () => helpWin.toggleFullscreen());
        document.getElementById('info-btn').addEventListener('click', () => helpWin.open());

        window.addEventListener('resize', () => {
            [terminalWin, helpWin].forEach((w) => {
                w._clampToDesktop();
                w._applyRect();
            });
        });

        /* =========================================================
         *  Taskbar clock
         * ========================================================= */
        function tickClock() {
            const now = new Date();
            const hh = String(now.getHours()).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');
            const ss = String(now.getSeconds()).padStart(2, '0');
            document.getElementById('taskbar-clock').textContent = `${hh}:${mm}:${ss}`;
        }
        tickClock();
        setInterval(tickClock, 1000);

        /* =========================================================
         *  Terminal logic: history, tab completion, command exec
         * ========================================================= */
        const terminalBody = document.getElementById('terminal-body');
        const input = document.getElementById('command-input');
        const historyContainer = document.getElementById('history-container');

        let commandHistory = [];
        let historyIndex = -1;
        let tabState = null; // { matches, index }

        const COMMANDS = {
            show: ['tables'],
            describe: [],
            ls: [],
            cat: [],
            diskspace: [],
            maintenance: ['on', 'off'],
            captcha: ['on', 'off'],
            log: ['security', 'login_fails'],
            clear: [],
            exit: [],
            help: [],
            history: [],
        };
        const TOP_LEVEL = Object.keys(COMMANDS);

        function escapeHtml(str) {
            return str.replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

        function appendHistory(command) {
            historyContainer.insertAdjacentHTML('beforeend',
                `<div class="terminal-line"><span class="prompt">php&gt;</span><span class="output">${escapeHtml(command)}</span></div>`);
        }

        function appendResponse(responseText) {
            historyContainer.insertAdjacentHTML('beforeend',
                `<div class="terminal-line"><span class="output">${escapeHtml(responseText)}</span></div>`);
            terminalBody.scrollTop = terminalBody.scrollHeight;
        }

        function appendHint(matches) {
            const html = matches.map(m => `<span class="match">${escapeHtml(m)}</span>`).join('');
            historyContainer.insertAdjacentHTML('beforeend', `<div class="terminal-line hint">${html}</div>`);
            terminalBody.scrollTop = terminalBody.scrollHeight;
        }

        function resetTabState() { tabState = null; }

        function handleTabCompletion() {
            const value = input.value;
            const endsWithSpace = /\s$/.test(value);
            const trimmed = value.trim();
            const tokens = trimmed.length ? trimmed.split(/\s+/) : [];

            let matches, applyMatch;

            if (tokens.length === 0 || (tokens.length === 1 && !endsWithSpace)) {
                const partial = (tokens[0] || '').toLowerCase();
                matches = TOP_LEVEL.filter(c => c.startsWith(partial));
                applyMatch = (m) => { input.value = m + ' '; };
            } else {
                const cmd = tokens[0].toLowerCase();
                const subOptions = COMMANDS[cmd] || [];
                if (!subOptions.length) return;
                const partial = endsWithSpace ? '' : tokens[tokens.length - 1].toLowerCase();
                matches = subOptions.filter(o => o.startsWith(partial));
                applyMatch = (m) => {
                    const base = endsWithSpace ? tokens : tokens.slice(0, -1);
                    input.value = base.concat([m]).join(' ') + ' ';
                };
            }

            if (matches.length === 0) {
                resetTabState();
                return;
            }
            if (matches.length === 1) {
                applyMatch(matches[0]);
                resetTabState();
                return;
            }

            // Multiple matches: cycle through them on repeated Tab presses
            const sameSet = tabState && tabState.matches.length === matches.length &&
                tabState.matches.every((m, i) => m === matches[i]);
            if (sameSet) {
                tabState.index = (tabState.index + 1) % matches.length;
            } else {
                tabState = { matches, index: 0 };
                appendHint(matches);
            }
            applyMatch(matches[tabState.index]);
        }

        input.addEventListener('keydown', async function (e) {
            if (e.key === 'Tab') {
                e.preventDefault();
                handleTabCompletion();
                return;
            }

            if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') resetTabState();

            if (e.key === 'Enter' && input.value.trim() !== '') {
                const command = input.value.trim();

                if (commandHistory.length === 0 || commandHistory[commandHistory.length - 1] !== command) {
                    commandHistory.push(command);
                }
                historyIndex = commandHistory.length;

                appendHistory(command);
                input.value = '';

                if (command.toLowerCase() === 'clear') {
                    historyContainer.innerHTML = '';
                    return;
                }
                if (command.toLowerCase() === 'exit') {
                    window.location.href = 'adminpaneli.php';
                    return;
                }
                if (command.toLowerCase() === 'help') {
                    helpWin.open();
                    return;
                }
                if (command.toLowerCase() === 'history') {
                    appendResponse(commandHistory.join('\n'));
                    return;
                }

                try {
                    const formData = new FormData();
                    formData.append('command', command);

                    const response = await fetch('', { method: 'POST', body: formData });
                    if (!response.ok) { throw new Error('HTTP error, status = ' + response.status); }
                    const data = await response.json();
                    appendResponse(data.output);
                } catch (error) {
                    console.error('Fetch Error:', error);
                    appendResponse('İstek gönderilirken bir hata oluştu. Lütfen konsolu kontrol edin.');
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (historyIndex > 0) {
                    historyIndex--;
                    input.value = commandHistory[historyIndex];
                    input.setSelectionRange(input.value.length, input.value.length);
                }
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (historyIndex < commandHistory.length - 1) {
                    historyIndex++;
                    input.value = commandHistory[historyIndex];
                    input.setSelectionRange(input.value.length, input.value.length);
                } else {
                    historyIndex = commandHistory.length;
                    input.value = '';
                }
            }
        });

        terminalBody.addEventListener('click', () => input.focus());

        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark') { document.documentElement.classList.add('dark'); document.documentElement.classList.remove('light'); }
            else { document.documentElement.classList.add('light'); document.documentElement.classList.remove('dark'); }
        })();

        document.getElementById('theme-toggle').addEventListener('click', () => { const html = document.documentElement; if (html.classList.contains('dark')) { html.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); } else { html.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); } });
    })();
    </script>
</body>
</html>