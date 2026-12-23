<?php
// admin_user_detail.php - NiceShare SENTINEL - USER INSPECTOR

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["superadmin"]);

$mysqli = connectToDatabase();
// --- BAN / UNBAN İŞLEMİ ---
$toast = "";
if (isset($_SESSION["toast"])) {
    $toast = $_SESSION["toast"];
    unset($_SESSION["toast"]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    $ban_value = $mysqli->real_escape_string($_POST["ban_value"] ?? "");
    $ban_type = $mysqli->real_escape_string($_POST["ban_type"] ?? "");
    $return_id = intval($_POST["return_id"] ?? 0);

    if ($action === "ban" && !empty($ban_value)) {
        $mysqli->query(
            "INSERT IGNORE INTO banned_users (type, fingerprint_hash, reason) VALUES ('$ban_type','$ban_value','Devs Manuel Ban')",
        );
        $_SESSION["toast"] = "success|Yasaklandı|$ban_type değeri yasaklandı.";
    }
    if ($action === "unban" && !empty($ban_value)) {
        $mysqli->query(
            "DELETE FROM banned_users WHERE fingerprint_hash='$ban_value' AND type='$ban_type'",
        );
        $_SESSION["toast"] = "info|Kaldırıldı|$ban_type yasağı silindi.";
    }
    header("Location: " . $_SERVER["PHP_SELF"] . "?id=" . $return_id);
    exit();
}

// --- KAYIT LİSTESİ ---
$isSqlite = defined('DB_DRIVER') && DB_DRIVER === 'sqlite';
$pkDef = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
$mysqli->query("CREATE TABLE IF NOT EXISTS non_tr_logs (id {$pkDef}, ip_text VARCHAR(45) DEFAULT NULL, detected_country VARCHAR(100) DEFAULT NULL, user_agent TEXT DEFAULT NULL, note TEXT DEFAULT NULL, js_fingerprint VARCHAR(255) DEFAULT NULL, js_raw TEXT DEFAULT NULL, headers TEXT DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");

$logs = [];
$res = $mysqli->query(
    "SELECT id, ip_text, detected_country, user_agent, note, created_at, js_fingerprint FROM non_tr_logs ORDER BY id DESC LIMIT 200",
);
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $logs[] = $r;
    }
}

// --- SEÇİLİ KAYIT ---
$selected_id = intval($_GET["id"] ?? ($logs[0]["id"] ?? 0));
$detail = null;
if ($selected_id) {
    $s = $mysqli->prepare("SELECT * FROM non_tr_logs WHERE id = ?");
    if ($s) {
        $s->bind_param("i", $selected_id);
        $s->execute();
        $detail = $s->get_result()->fetch_assoc();
        $s->close();
    }
}

// --- BAN LİSTESİ ---
$banned = [];
$br = $mysqli->query("SELECT fingerprint_hash, type FROM banned_users");
if ($br) {
    while ($b = $br->fetch_assoc()) {
        $banned[$b["type"]][] = $b["fingerprint_hash"];
    }
}

function isBanned($type, $value, $list)
{
    return isset($list[$type]) && in_array($value, $list[$type]);
}

// Detail verilerini parse et
$raw = $detail ? json_decode($detail["js_raw"] ?? "{}", true) ?? [] : [];
$headers_data = $detail
    ? json_decode($detail["headers"] ?? "{}", true) ?? []
    : [];

// Toast parse
$toast_parts = $toast ? explode("|", $toast, 3) : [];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NiceShare // USER INSPECTOR</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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

* { box-sizing: border-box; margin: 0; padding: 0; }

body {
    background: var(--bg);
    color: var(--text);
    font-family: var(--font-body);
    height: 100vh;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

/* TOP BAR */
.topbar {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 24px;
    height: 56px;
    background: var(--surface);
    border-bottom: 1px solid var(--line);
    z-index: 50;
}
.topbar-brand {
    font-family: var(--font-display);
    font-size: 1rem;
    font-weight: 600;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: var(--brass);
    display: flex; align-items: center; gap: 10px;
}
.topbar-brand .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ok); animation: blink 1.5s infinite; }
@keyframes blink { 0%,100%{opacity:1} 50%{opacity:0.2} }

.topbar-links { display: flex; gap: 12px; align-items: center; }
.tb-btn {
    font-family: var(--font-mono);
    font-size: 0.75rem;
    color: var(--text-dim);
    text-decoration: none;
    padding: 6px 14px;
    border: 1px solid var(--line);
    border-radius: 999px;
    transition: 0.2s;
    background: transparent;
    cursor: pointer;
    letter-spacing: 1px;
}
.tb-btn:hover { color: var(--brass); border-color: var(--brass); }
.tb-btn.active { color: var(--brass); border-color: var(--brass); background: var(--surface-2); }

/* MAIN LAYOUT */
.main {
    display: flex;
    flex: 1;
    overflow: hidden;
}

/* LEFT SIDEBAR - LOG LIST */
.sidebar {
    width: 300px;
    flex-shrink: 0;
    background: var(--surface);
    border-right: 1px solid var(--line);
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

.sidebar-header {
    padding: 16px 20px 12px;
    border-bottom: 1px solid var(--line);
    flex-shrink: 0;
}
.sidebar-header h3 {
    font-size: 0.7rem;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: var(--text-dim);
    font-weight: 600;
    margin-bottom: 10px;
    font-family: var(--font-mono);
}
.search-box {
    width: 100%;
    background: var(--surface-2);
    border: 1px solid var(--line-strong);
    border-radius: var(--radius-sm);
    padding: 8px 12px;
    color: var(--text);
    font-family: var(--font-mono);
    font-size: 0.75rem;
    outline: none;
}
.search-box:focus { border-color: var(--brass); }
.search-box::placeholder { color: var(--text-dim); }

.log-list {
    overflow-y: auto;
    flex: 1;
    padding: 8px;
}
.log-list::-webkit-scrollbar { width: 4px; }
.log-list::-webkit-scrollbar-track { background: transparent; }
.log-list::-webkit-scrollbar-thumb { background: var(--line); border-radius: 2px; }

.log-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    border-radius: var(--radius-sm);
    cursor: pointer;
    border: 1px solid transparent;
    transition: 0.15s;
    margin-bottom: 3px;
    text-decoration: none;
}
.log-item:hover { background: var(--surface-2); border-color: var(--line); }
.log-item.active { background: var(--brass); border-color: var(--brass); color: #1a1206; }
.log-item.active .log-item-ip, .log-item.active .log-item-meta, .log-item.active .log-item-id { color: #1a1206; }

.log-item-dot {
    width: 8px; height: 8px; border-radius: 50%;
    flex-shrink: 0;
    background: var(--text-dim);
}
.log-item-dot.tr { background: var(--ok); }
.log-item-dot.vpn { background: var(--brass); }
.log-item-dot.bot { background: var(--seal); }
.log-item-dot.banned { background: var(--seal); box-shadow: 0 0 6px var(--seal); }

.log-item-info { flex: 1; min-width: 0; }
.log-item-ip {
    font-family: var(--font-mono);
    font-size: 0.78rem;
    color: var(--text);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.log-item-meta {
    font-size: 0.65rem;
    color: var(--text-dim);
    margin-top: 2px;
    display: flex; gap: 8px;
}
.log-item-id {
    font-family: var(--font-mono);
    font-size: 0.65rem;
    color: var(--text-dim);
    flex-shrink: 0;
}

/* RIGHT DETAIL PANEL */
.detail-panel {
    flex: 1;
    overflow-y: auto;
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 20px;
}
.detail-panel::-webkit-scrollbar { width: 6px; }
.detail-panel::-webkit-scrollbar-track { background: transparent; }
.detail-panel::-webkit-scrollbar-thumb { background: var(--line); border-radius: 3px; }

/* DETAIL HEADER */
.detail-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.detail-title {
    display: flex; flex-direction: column; gap: 6px;
}
.detail-id {
    font-family: var(--font-mono);
    font-size: 0.7rem;
    color: var(--text-dim);
    letter-spacing: 2px;
}
.detail-ip {
    font-family: var(--font-mono);
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--text);
    letter-spacing: -1px;
}
.detail-badges {
    display: flex; gap: 8px; flex-wrap: wrap; margin-top: 4px;
}
.badge {
    font-family: var(--font-mono);
    font-size: 0.65rem;
    padding: 3px 10px;
    border-radius: 999px;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    font-weight: 700;
    border: 1px solid;
}
.badge-country { color: var(--text); border-color: var(--line); background: var(--surface-2); }
.badge-vpn     { color: var(--brass); border-color: var(--brass); background: var(--surface-2); }
.badge-bot     { color: var(--seal);  border-color: var(--seal);  background: var(--surface-2); }
.badge-ok      { color: var(--ok); border-color: var(--ok); background: var(--surface-2); }
.badge-banned  { color: #fff; border-color: var(--seal); background: var(--seal); }

.detail-time {
    font-family: var(--font-mono);
    font-size: 0.75rem;
    color: var(--text-dim);
    text-align: right;
    line-height: 1.8;
}

/* ANOMALY ALERT */
.anomaly-box {
    background: var(--surface-2);
    border: 1px solid var(--line-strong);
    border-left: 3px solid var(--seal);
    border-radius: var(--radius);
    padding: 14px 18px;
}
.anomaly-box h4 {
    font-size: 0.7rem;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: var(--seal);
    margin-bottom: 10px;
    display: flex; align-items: center; gap: 8px;
    font-family: var(--font-mono);
}
.anomaly-list {
    display: flex; flex-wrap: wrap; gap: 8px;
}
.anomaly-tag {
    font-family: var(--font-mono);
    font-size: 0.7rem;
    color: var(--seal);
    background: var(--surface);
    padding: 4px 10px;
    border-radius: var(--radius-sm);
    border: 1px solid var(--line);
}

/* SECTION GRID */
.sections-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
    gap: 16px;
}

.section {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    overflow: hidden;
}
.section-title {
    padding: 12px 18px;
    font-size: 0.65rem;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: var(--text-dim);
    font-weight: 600;
    border-bottom: 1px solid var(--line);
    display: flex; align-items: center; gap: 8px;
    background: var(--surface-2);
    font-family: var(--font-mono);
}
.section-title i { font-size: 0.75rem; color: var(--brass); }

.data-table { width: 100%; border-collapse: collapse; }
.data-table tr { border-bottom: 1px solid var(--line); }
.data-table tr:last-child { border-bottom: none; }
.data-table td {
    padding: 10px 18px;
    font-size: 0.82rem;
    vertical-align: top;
}
.data-table td:first-child {
    width: 38%;
    color: var(--text-dim);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.5px;
    white-space: nowrap;
}
.data-table td:last-child {
    font-family: var(--font-mono);
    color: var(--text);
    font-size: 0.78rem;
    word-break: break-all;
}

/* Value highlights */
.val-ok      { color: var(--ok) !important; }
.val-warn    { color: var(--brass) !important; }
.val-danger  { color: var(--seal) !important; }
.val-muted   { color: var(--text-dim) !important; }
.val-accent  { color: var(--brass) !important; }

/* Full width section */
.section-full {
    grid-column: 1 / -1;
}

/* UA section */
.ua-block {
    padding: 14px 18px;
    font-family: var(--font-mono);
    font-size: 0.78rem;
    color: var(--text);
    line-height: 1.6;
    word-break: break-all;
    border-bottom: 1px solid var(--line);
}

/* BAN ACTIONS */
.ban-section {
    padding: 16px 18px;
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 8px;
}
.ban-btn {
    display: flex; align-items: center; justify-content: space-between;
    padding: 10px 14px;
    border-radius: var(--radius-sm);
    border: 1px solid var(--line);
    background: var(--surface-2);
    cursor: pointer;
    transition: 0.2s;
    font-family: var(--font-mono);
    font-size: 0.72rem;
    color: var(--text-dim);
    letter-spacing: 1px;
}
.ban-btn:hover { border-color: var(--seal); color: var(--seal); background: var(--surface); }
.ban-btn.is-banned {
    border-color: var(--seal);
    color: var(--seal);
    background: var(--surface);
}
.ban-btn.is-banned .ban-action { color: var(--ok); }
.ban-btn-label { display: flex; align-items: center; gap: 6px; }
.ban-action { font-size: 0.65rem; color: var(--text-dim); }

/* WebRTC IPs */
.ip-chips { display: flex; flex-wrap: wrap; gap: 6px; padding: 12px 18px; }
.ip-chip {
    font-family: var(--font-mono);
    font-size: 0.72rem;
    padding: 4px 10px;
    border-radius: var(--radius-sm);
    border: 1px solid var(--line);
    background: var(--surface-2);
    color: var(--text);
}
.ip-chip.public { border-color: var(--brass); color: var(--brass); background: var(--surface-2); }
.ip-chip.local  { border-color: var(--text-dim); color: var(--text-dim); }

/* EMPTY STATE */
.empty-state {
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    height: 100%; color: var(--text-dim); gap: 16px;
    font-family: var(--font-mono); font-size: 0.85rem; letter-spacing: 2px;
}
.empty-state i { font-size: 3rem; opacity: 0.2; }

/* THEME TOGGLE */
.theme-toggle-btn {
    background: none; border: 1px solid var(--line);
    color: var(--text-dim); cursor: pointer;
    width: 36px; height: 36px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; transition: all 0.2s ease;
}
.theme-toggle-btn:hover { color: var(--brass); border-color: var(--brass); background: var(--surface-2); }
.theme-toggle-btn .fa-sun { display: none; }
.theme-toggle-btn .fa-moon { display: block; }
html.dark .theme-toggle-btn .fa-sun { display: block; }
html.dark .theme-toggle-btn .fa-moon { display: none; }

/* TOAST */
.toast-wrap {
    position: fixed; top: 70px; right: 20px; z-index: 999;
    display: flex; flex-direction: column; gap: 8px;
    pointer-events: none;
}
.toast {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 14px 18px;
    min-width: 260px;
    font-family: var(--font-mono);
    font-size: 0.78rem;
    animation: toastIn 0.3s ease forwards;
    pointer-events: all;
}
.toast.t-success { border-left: 3px solid var(--ok); }
.toast.t-info    { border-left: 3px solid var(--brass); }
.toast h5 { color: var(--text); margin-bottom: 3px; font-size: 0.8rem; }
.toast p  { color: var(--text-dim); font-size: 0.72rem; }
.toast.hiding { animation: toastOut 0.3s ease forwards; }
@keyframes toastIn  { from { transform: translateX(30px); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
@keyframes toastOut { from { transform: translateX(0); opacity: 1; } to { transform: translateX(30px); opacity: 0; } }

/* SCROLLBAR GLOBAL */
html { scrollbar-width: thin; scrollbar-color: var(--line) transparent; }

@media (max-width: 768px) {
    .sidebar { width: 100%; height: 220px; }
    .main { flex-direction: column; }
    .detail-ip { font-size: 1.2rem; }
}
</style>
</head>
<body>

<!-- TOP BAR -->
<div class="topbar">
    <div class="topbar-brand">
        <div class="dot"></div>
        NiceShare <span style="color:var(--muted); font-weight:400; margin-left:4px;">INSPECTOR</span>
    </div>
    <div class="topbar-links">
        <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir"><i class="fas fa-moon"></i><i class="fas fa-sun"></i></button>
        <a href="adminpaneli.php" class="tb-btn"><i class="fas fa-table" style="margin-right:5px;"></i> Panel</a>
        <a href="/admin.php" class="tb-btn"><i class="fas fa-sign-out-alt" style="margin-right:5px;"></i> Çıkış</a>
    </div>
</div>

<!-- TOAST -->
<?php if (!empty($toast_parts)): ?>
<div class="toast-wrap" id="toastWrap">
    <div class="toast t-<?php echo htmlspecialchars(
        $toast_parts[0],
    ); ?>" id="toast">
        <h5><?php echo htmlspecialchars($toast_parts[1]); ?></h5>
        <p><?php echo htmlspecialchars($toast_parts[2]); ?></p>
    </div>
</div>
<?php endif; ?>

<!-- MAIN -->
<div class="main">

    <!-- SIDEBAR -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3><i class="fas fa-list-ul" style="margin-right:6px;"></i> LOG KAYITLARI</h3>
            <input type="text" class="search-box" id="searchInput" placeholder="IP veya ülke ara..." oninput="filterLogs()">
        </div>
        <div class="log-list" id="logList">
        <?php foreach ($logs as $log):

            $note_lc = strtolower($log["note"] ?? "");
            $is_banned_ip = isBanned("ip", $log["ip_text"], $banned);

            $dot_class = "tr";
            if ($is_banned_ip) {
                $dot_class = "banned";
            } elseif (strpos($note_lc, "js-anomaly") !== false) {
                $dot_class = "bot";
            } elseif (strpos($note_lc, "vpn: yes") !== false) {
                $dot_class = "vpn";
            }

            $is_active = $log["id"] == $selected_id ? "active" : "";
            $country = htmlspecialchars($log["detected_country"] ?? "XX");
            $time = date("d.m H:i", strtotime($log["created_at"]));
            ?>
        <a class="log-item <?php echo $is_active; ?>" href="?id=<?php echo $log[
    "id"
]; ?>" data-ip="<?php echo htmlspecialchars(
    $log["ip_text"],
); ?>" data-country="<?php echo $country; ?>">
            <div class="log-item-dot <?php echo $dot_class; ?>"></div>
            <div class="log-item-info">
                <div class="log-item-ip"><?php echo htmlspecialchars(
                    $log["ip_text"],
                ); ?></div>
                <div class="log-item-meta">
                    <span><?php echo $country; ?></span>
                    <span><?php echo $time; ?></span>
                </div>
            </div>
            <div class="log-item-id">#<?php echo $log["id"]; ?></div>
        </a>
        <?php
        endforeach; ?>
        </div>
    </div>

    <!-- DETAIL PANEL -->
    <div class="detail-panel">
    <?php if ($detail):

        $ip = $detail["ip_text"];
        $note = $detail["note"] ?? "";
        $note_lc = strtolower($note);
        $country = $detail["detected_country"] ?? "XX";
        $fp = $detail["js_fingerprint"] ?? "";
        $canvas = $raw["canvasHash"] ?? "";
        $gpu = $raw["gpuModel"] ?? "";

        $is_vpn = strpos($note_lc, "vpn: yes") !== false;
        $is_bot = strpos($note_lc, "js-anomaly") !== false;
        $is_ban_ip = isBanned("ip", $ip, $banned);
        $is_ban_fp = isBanned("fp", $fp, $banned);
        $is_ban_gpu = isBanned("gpu", $gpu, $banned);
        $is_ban_cv = isBanned("canvas", $canvas, $banned);

        // Parse anomalies
        $anomalies = [];
        if (preg_match('/JS-ANOMALY:\s*(.+)$/i', $note, $m)) {
            $anomaly_raw = $m[1];
            $anomalies = array_map("trim", explode(",", $anomaly_raw));
            // Deduplicate
            $anomalies = array_unique($anomalies);
        }

        // WebRTC
        $wrtc_public = $raw["webrtcPublicIPs"] ?? [];
        $wrtc_local = $raw["webrtcLocalIPs"] ?? [];
        $wrtc_status = $raw["webrtcStatus"] ?? "N/A";

        // Screen
        $screen = $raw["screen"] ?? [];

        // Battery
        $battery = $raw["battery"] ?? [];
        $bat_level = is_array($battery) ? $battery["level"] ?? "N/A" : $battery;
        $bat_charging = is_array($battery)
            ? $battery["charging"] ?? "N/A"
            : "—";

        // ISP
        $isp_match = [];
        preg_match("/ISP:\s*([^|]+)/i", $note, $isp_match);
        $isp = trim($isp_match[1] ?? "Unknown");
        ?>

    <!-- HEADER -->
    <div class="detail-header">
        <div class="detail-title">
            <div class="detail-id">LOG #<?php echo $detail["id"]; ?></div>
            <div class="detail-ip"><?php echo htmlspecialchars($ip); ?></div>
            <div class="detail-badges">
                <span class="badge badge-country"><i class="fas fa-flag" style="margin-right:4px;"></i><?php echo $country; ?></span>
                <?php if ($is_ban_ip): ?>
                    <span class="badge badge-banned"><i class="fas fa-ban" style="margin-right:4px;"></i>BANNED</span>
                <?php endif; ?>
                <?php if ($is_vpn): ?>
                    <span class="badge badge-vpn"><i class="fas fa-mask" style="margin-right:4px;"></i>VPN/PROXY</span>
                <?php endif; ?>
                <?php if ($is_bot): ?>
                    <span class="badge badge-bot"><i class="fas fa-robot" style="margin-right:4px;"></i>BOT/SPOOF</span>
                <?php endif; ?>
                <?php if (!$is_vpn && !$is_bot && !$is_ban_ip): ?>
                    <span class="badge badge-ok"><i class="fas fa-check" style="margin-right:4px;"></i>TEMİZ</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="detail-time">
            <div style="color:var(--muted); font-size:0.65rem; letter-spacing:1px;">KAYIT ZAMANI</div>
            <div><?php echo date(
                "d.m.Y",
                strtotime($detail["created_at"]),
            ); ?></div>
            <div style="color:var(--accent); font-size:1.1rem;"><?php echo date(
                "H:i:s",
                strtotime($detail["created_at"]),
            ); ?></div>
        </div>
    </div>

    <!-- ANOMALY BOX -->
    <?php if (!empty($anomalies)): ?>
    <div class="anomaly-box">
        <h4><i class="fas fa-exclamation-triangle"></i> TESPİT EDİLEN ANOMALİLER</h4>
        <div class="anomaly-list">
            <?php foreach ($anomalies as $a): ?>
                <span class="anomaly-tag"><i class="fas fa-times-circle" style="margin-right:4px;"></i><?php echo htmlspecialchars(
                    trim($a),
                ); ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- DATA SECTIONS GRID -->
    <div class="sections-grid">

        <!-- AĞ BİLGİLERİ -->
        <div class="section">
            <div class="section-title"><i class="fas fa-network-wired"></i> AĞ & KİMLİK</div>
            <table class="data-table">
                <tr><td>IP Adresi</td><td class="val-accent"><?php echo htmlspecialchars(
                    $ip,
                ); ?></td></tr>
                <tr><td>Ülke</td><td><?php echo $country === "TR"
                    ? '<span class="val-ok">' . $country . " ✓</span>"
                    : '<span class="val-danger">' .
                        $country .
                        "</span>"; ?></td></tr>
                <tr><td>ISP</td><td><?php echo htmlspecialchars(
                    $isp,
                ); ?></td></tr>
                <tr><td>VPN/Proxy</td><td><?php echo $is_vpn
                    ? '<span class="val-warn">EVET ⚠</span>'
                    : '<span class="val-ok">HAYIR</span>'; ?></td></tr>
                <tr><td>Zaman Dilimi</td><td><?php echo htmlspecialchars(
                    $raw["timezone"] ?? "N/A",
                ); ?></td></tr>
                <tr><td>Dil</td><td><?php echo htmlspecialchars(
                    implode(", ", (array) ($raw["languages"] ?? [])),
                ); ?></td></tr>
            </table>
        </div>

        <!-- DONANIM -->
        <div class="section">
            <div class="section-title"><i class="fas fa-microchip"></i> DONANIM</div>
            <table class="data-table">
                <tr><td>GPU</td><td><?php echo htmlspecialchars(
                    $gpu ?: "N/A",
                ); ?></td></tr>
                <tr><td>CPU Çekirdek</td><td><?php echo htmlspecialchars(
                    $raw["hardwareConcurrency"] ?? "N/A",
                ); ?></td></tr>
                <tr><td>RAM</td><td><?php echo htmlspecialchars(
                    $raw["deviceMemory"] ?? "N/A",
                ); ?>GB</td></tr>
                <tr><td>Dokunma Noktası</td><td><?php echo htmlspecialchars(
                    $raw["touchPoints"] ?? "0",
                ); ?></td></tr>
                <tr><td>Batarya</td><td><?php echo htmlspecialchars(
                    $bat_level,
                ); ?> / <?php echo $bat_charging === "Yes"
     ? '<span class="val-ok">Şarjda</span>'
     : htmlspecialchars($bat_charging); ?></td></tr>
                <tr><td>Platform</td><td><?php echo htmlspecialchars(
                    $raw["platform"] ?? "N/A",
                ); ?></td></tr>
            </table>
        </div>

        <!-- EKRAN -->
        <div class="section">
            <div class="section-title"><i class="fas fa-desktop"></i> EKRAN & GÖRÜNÜM</div>
            <table class="data-table">
                <tr><td>Çözünürlük</td><td><?php echo ($screen["w"] ?? "?") .
                    " × " .
                    ($screen["h"] ?? "?"); ?></td></tr>
                <tr><td>Kullanılabilir</td><td><?php echo ($screen["availW"] ??
                    "?") .
                    " × " .
                    ($screen["availH"] ?? "?"); ?></td></tr>
                <tr><td>Renk Derinliği</td><td><?php echo htmlspecialchars(
                    $screen["colorDepth"] ?? "N/A",
                ); ?> bit</td></tr>
                <tr><td>Pixel Oranı</td><td><?php echo htmlspecialchars(
                    $raw["devicePixelRatio"] ?? "N/A",
                ); ?>x</td></tr>
                <tr><td>Pencere Dış</td><td><?php echo htmlspecialchars(
                    $raw["windowOuterWidth"] ?? "?",
                ); ?> × <?php echo htmlspecialchars(
     $raw["windowOuterHeight"] ?? "?",
 ); ?></td></tr>
            </table>
        </div>

        <!-- TARAYICI BAYRAKLARI -->
        <div class="section">
            <div class="section-title"><i class="fas fa-flag-checkered"></i> TARAYICI BAYRAKLARI</div>
            <table class="data-table">
                <?php
                $flags = [
                    "Webdriver" => $raw["webdriver"] ?? false,
                    "Chrome Obj" => $raw["chrome"] ?? false,
                    "Firefox Obj" => $raw["firefox"] ?? false,
                    "Safari Obj" => $raw["safari"] ?? false,
                    "Edge Obj" => $raw["edge"] ?? false,
                    "Ad Blocker" => $raw["hasAdBlocker"] ?? false,
                    "MathML" => $raw["mathMLSupported"] ?? false,
                    "LocalStorage" => $raw["storageSupported"] ?? false,
                    "IndexedDB" => $raw["indexedDBSupported"] ?? false,
                ];
                foreach ($flags as $label => $val):

                    $danger_flags = ["Webdriver", "Ad Blocker"];
                    $good_flags = [
                        "Chrome Obj",
                        "Firefox Obj",
                        "Safari Obj",
                        "Edge Obj",
                        "MathML",
                        "LocalStorage",
                        "IndexedDB",
                    ];
                    if (in_array($label, $danger_flags)) {
                        $cls = $val ? "val-danger" : "val-ok";
                        $txt = $val ? "EVET ⚠" : "HAYIR ✓";
                    } else {
                        $cls = $val ? "val-ok" : "val-warn";
                        $txt = $val ? "EVET ✓" : "HAYIR ⚠";
                    }
                    ?>
                <tr><td><?php echo $label; ?></td><td class="<?php echo $cls; ?>"><?php echo $txt; ?></td></tr>
                <?php
                endforeach;
                ?>
                <tr><td>Plugin Sayısı</td><td class="<?php echo ($raw[
                    "pluginsLength"
                ] ??
                    0) <
                2
                    ? "val-warn"
                    : "val-ok"; ?>"><?php echo $raw["pluginsLength"] ??
    0; ?></td></tr>
            </table>
        </div>

        <!-- PARMAK İZLERİ -->
        <div class="section">
            <div class="section-title"><i class="fas fa-fingerprint"></i> DİJİTAL PARMAK İZLERİ</div>
            <table class="data-table">
                <tr>
                    <td>JS Fingerprint</td>
                    <td style="word-break:break-all;"><?php echo htmlspecialchars(
                        $fp ?: "—",
                    ); ?></td>
                </tr>
                <tr>
                    <td>Canvas Hash</td>
                    <td><?php if ($canvas === "error" || empty($canvas)) {
                        echo '<span class="val-danger">HATA/ENGELLENDİ</span>';
                    } else {
                        echo htmlspecialchars($canvas);
                    } ?></td>
                </tr>
                <tr>
                    <td>Client Rects</td>
                    <td><?php echo htmlspecialchars(
                        $raw["clientRects"] ?? "N/A",
                    ); ?></td>
                </tr>
                <tr>
                    <td>WebGL GPU</td>
                    <td><?php if (
                        strpos($gpu, "no_webgl") !== false ||
                        strpos($gpu, "unknown") !== false ||
                        empty($gpu)
                    ) {
                        echo '<span class="val-danger">ENGELLENDİ</span>';
                    } else {
                        echo '<span style="font-size:0.7rem;">' .
                            htmlspecialchars(substr($gpu, 0, 60)) .
                            "</span>";
                    } ?></td>
                </tr>
            </table>
        </div>

        <!-- UA DATA -->
        <?php $uaData = $raw["uaData"] ?? "not_supported"; ?>
        <div class="section">
            <div class="section-title"><i class="fas fa-id-card"></i> UA CLIENT HINTS</div>
            <?php if (is_array($uaData)): ?>
            <table class="data-table">
                <tr><td>Platform</td><td><?php echo htmlspecialchars(
                    $uaData["platform"] ?? "N/A",
                ); ?></td></tr>
                <tr><td>Mobile</td><td><?php echo $uaData["mobile"] ?? false
                    ? '<span class="val-warn">EVET</span>'
                    : "HAYIR"; ?></td></tr>
                <tr><td>Brands</td><td><?php echo htmlspecialchars(
                    $uaData["brands"] ?? "N/A",
                ); ?></td></tr>
            </table>
            <?php else: ?>
            <table class="data-table">
                <tr><td>Durum</td><td class="val-warn">DESTEKLENM / ENGELLENMİŞ</td></tr>
            </table>
            <?php endif; ?>
        </div>

        <!-- WebRTC -->
        <div class="section section-full">
            <div class="section-title"><i class="fas fa-broadcast-tower"></i> WebRTC DURUMU</div>
            <table class="data-table">
                <tr>
                    <td>Durum</td>
                    <td class="<?php echo strpos($wrtc_status, "Sızıntı") !==
                    false
                        ? "val-danger"
                        : "val-ok"; ?>">
                        <?php echo htmlspecialchars($wrtc_status); ?>
                    </td>
                </tr>
            </table>
            <?php if (!empty($wrtc_public) || !empty($wrtc_local)): ?>
            <div class="ip-chips">
                <?php foreach ($wrtc_public as $wip): ?>
                    <span class="ip-chip public"><i class="fas fa-exclamation-triangle" style="margin-right:5px;font-size:0.65rem;"></i><?php echo htmlspecialchars(
                        $wip,
                    ); ?> PUBLIC</span>
                <?php endforeach; ?>
                <?php foreach ($wrtc_local as $wip): ?>
                    <span class="ip-chip local"><?php echo htmlspecialchars(
                        $wip,
                    ); ?> LOCAL</span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- USER AGENT -->
        <div class="section section-full">
            <div class="section-title"><i class="fab fa-chrome"></i> USER AGENT</div>
            <div class="ua-block"><?php echo htmlspecialchars(
                $detail["user_agent"] ?? "N/A",
            ); ?></div>
            <?php if ($headers_data): ?>
            <table class="data-table">
                <tr><td>Accept</td><td><?php echo htmlspecialchars(
                    $headers_data["accept"] ?? "N/A",
                ); ?></td></tr>
                <tr><td>Dil</td><td><?php echo htmlspecialchars(
                    $headers_data["lang"] ?? "N/A",
                ); ?></td></tr>
                <tr><td>Referer</td><td><?php echo htmlspecialchars(
                    $headers_data["referer"] ?? "—",
                ); ?></td></tr>
            </table>
            <?php endif; ?>
        </div>

        <!-- BAN ACTIONS -->
        <div class="section section-full">
            <div class="section-title"><i class="fas fa-gavel"></i> BAN İŞLEMLERİ</div>
            <div class="ban-section">

                <!-- IP BAN -->
                <form method="POST">
                    <input type="hidden" name="action"    value="<?php echo $is_ban_ip
                        ? "unban"
                        : "ban"; ?>">
                    <input type="hidden" name="ban_type"  value="ip">
                    <input type="hidden" name="ban_value" value="<?php echo htmlspecialchars(
                        $ip,
                    ); ?>">
                    <input type="hidden" name="return_id" value="<?php echo $detail[
                        "id"
                    ]; ?>">
                    <button type="submit" class="ban-btn <?php echo $is_ban_ip
                        ? "is-banned"
                        : ""; ?>">
                        <div class="ban-btn-label">
                            <i class="fas fa-network-wired"></i>
                            <span>IP: <?php echo htmlspecialchars(
                                $ip,
                            ); ?></span>
                        </div>
                        <span class="ban-action"><?php echo $is_ban_ip
                            ? "UNBAN ✓"
                            : "BAN"; ?></span>
                    </button>
                </form>

                <!-- FP BAN -->
                <?php if ($fp): ?>
                <form method="POST">
                    <input type="hidden" name="action"    value="<?php echo $is_ban_fp
                        ? "unban"
                        : "ban"; ?>">
                    <input type="hidden" name="ban_type"  value="fp">
                    <input type="hidden" name="ban_value" value="<?php echo htmlspecialchars(
                        $fp,
                    ); ?>">
                    <input type="hidden" name="return_id" value="<?php echo $detail[
                        "id"
                    ]; ?>">
                    <button type="submit" class="ban-btn <?php echo $is_ban_fp
                        ? "is-banned"
                        : ""; ?>">
                        <div class="ban-btn-label">
                            <i class="fas fa-fingerprint"></i>
                            <span>FP: <?php echo htmlspecialchars(
                                substr($fp, 0, 12),
                            ); ?>…</span>
                        </div>
                        <span class="ban-action"><?php echo $is_ban_fp
                            ? "UNBAN ✓"
                            : "BAN"; ?></span>
                    </button>
                </form>
                <?php endif; ?>

                <!-- GPU BAN -->
                <?php if ($gpu && strpos($gpu, "no_webgl") === false): ?>
                <form method="POST">
                    <input type="hidden" name="action"    value="<?php echo $is_ban_gpu
                        ? "unban"
                        : "ban"; ?>">
                    <input type="hidden" name="ban_type"  value="gpu">
                    <input type="hidden" name="ban_value" value="<?php echo htmlspecialchars(
                        $gpu,
                    ); ?>">
                    <input type="hidden" name="return_id" value="<?php echo $detail[
                        "id"
                    ]; ?>">
                    <button type="submit" class="ban-btn <?php echo $is_ban_gpu
                        ? "is-banned"
                        : ""; ?>">
                        <div class="ban-btn-label">
                            <i class="fas fa-tv"></i>
                            <span>GPU: <?php echo htmlspecialchars(
                                substr($gpu, 0, 18),
                            ); ?>…</span>
                        </div>
                        <span class="ban-action"><?php echo $is_ban_gpu
                            ? "UNBAN ✓"
                            : "BAN"; ?></span>
                    </button>
                </form>
                <?php endif; ?>

                <!-- CANVAS BAN -->
                <?php if ($canvas && $canvas !== "error"): ?>
                <form method="POST">
                    <input type="hidden" name="action"    value="<?php echo $is_ban_cv
                        ? "unban"
                        : "ban"; ?>">
                    <input type="hidden" name="ban_type"  value="canvas">
                    <input type="hidden" name="ban_value" value="<?php echo htmlspecialchars(
                        $canvas,
                    ); ?>">
                    <input type="hidden" name="return_id" value="<?php echo $detail[
                        "id"
                    ]; ?>">
                    <button type="submit" class="ban-btn <?php echo $is_ban_cv
                        ? "is-banned"
                        : ""; ?>">
                        <div class="ban-btn-label">
                            <i class="fas fa-paint-brush"></i>
                            <span>CANVAS: <?php echo htmlspecialchars(
                                $canvas,
                            ); ?></span>
                        </div>
                        <span class="ban-action"><?php echo $is_ban_cv
                            ? "UNBAN ✓"
                            : "BAN"; ?></span>
                    </button>
                </form>
                <?php endif; ?>

            </div>
        </div>

    </div><!-- /sections-grid -->

    <?php
    else:
         ?>
    <div class="empty-state">
        <i class="fas fa-user-secret"></i>
        <span>BİR KAYIT SEÇİN</span>
    </div>
    <?php
    endif; ?>
    </div><!-- /detail-panel -->
</div><!-- /main -->

<script>
(function() {
    const theme = localStorage.getItem('theme');
    if (theme === 'dark') { document.documentElement.classList.add('dark'); document.documentElement.classList.remove('light'); }
    else { document.documentElement.classList.add('light'); document.documentElement.classList.remove('dark'); }
})();

// Theme toggle
document.getElementById('theme-toggle').addEventListener('click', () => { const html = document.documentElement; if (html.classList.contains('dark')) { html.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); } else { html.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); } });

// Sidebar arama
function filterLogs() {
    const q = document.getElementById('searchInput').value.toLowerCase();
    document.querySelectorAll('.log-item').forEach(item => {
        const ip = item.dataset.ip.toLowerCase();
        const country = item.dataset.country.toLowerCase();
        item.style.display = (ip.includes(q) || country.includes(q)) ? '' : 'none';
    });
}

// Toast auto-dismiss
const toast = document.getElementById('toast');
if (toast) {
    setTimeout(() => {
        toast.classList.add('hiding');
        setTimeout(() => toast.closest('.toast-wrap')?.remove(), 350);
    }, 3500);
}

// Sidebar aktif öğeye scroll
const activeItem = document.querySelector('.log-item.active');
if (activeItem) {
    activeItem.scrollIntoView({ block: 'center', behavior: 'smooth' });
}
</script>
</body>
</html>
<?php $mysqli->close(); ?>
