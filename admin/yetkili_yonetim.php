<?php
session_start();
header("Content-Type: text/html; charset=utf-8");

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../app/database.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["superadmin"]);

function aes_encrypt($plaintext)
{
    $key = hash("sha256", SECRET_KEY, true);
    $iv = openssl_random_pseudo_bytes(16);
    $ciphertext = openssl_encrypt(
        $plaintext,
        "AES-256-CBC",
        $key,
        OPENSSL_RAW_DATA,
        $iv,
    );
    return base64_encode($iv . $ciphertext);
}

function aes_decrypt($base64_ciphertext)
{
    $key = hash("sha256", SECRET_KEY, true);
    $data = base64_decode($base64_ciphertext);
    if (!$data || strlen($data) < 16) {
        return false;
    }
    $iv = substr($data, 0, 16);
    $ciphertext = substr($data, 16);
    return openssl_decrypt(
        $ciphertext,
        "AES-256-CBC",
        $key,
        OPENSSL_RAW_DATA,
        $iv,
    );
}

// Veritabanı bağlantısı (MySQL veya SQLite)
$conn = connectToDatabase();
$conn->set_charset("utf8mb4");

$mesaj = "";

// Yeni Yetkili Ekleme veya Güncelleme İşlemi
if (
    $_SERVER["REQUEST_METHOD"] == "POST" &&
    isset($_POST["action"]) &&
    $_POST["action"] == "save_admin"
) {
    $user = trim($_POST["username"]);
    $pass = $_POST["password"];
    $role = "admin";
    $pages = isset($_POST["pages"]) ? json_encode($_POST["pages"]) : "[]";
    $tables = isset($_POST["tables"]) ? json_encode($_POST["tables"]) : "[]";

    $can_edit_perm = isset($_POST["can_edit"]) ? 1 : 0;
    $can_delete_perm = isset($_POST["can_delete"]) ? 1 : 0;

    $hashAlgo = defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $hashed_pass = password_hash($pass, $hashAlgo);

    $chk = $conn->prepare("SELECT id FROM admin_hesaplari WHERE username = ?");
    $chk->bind_param("s", $user);
    $chk->execute();
    $exists = $chk->get_result()->num_rows > 0;
    $chk->close();

    if ($exists) {
        $stmt = $conn->prepare(
            "UPDATE admin_hesaplari SET password_aes = ?, allowed_pages = ?, allowed_tables = ?, can_edit = ?, can_delete = ? WHERE username = ?",
        );
        $stmt->bind_param(
            "sssiis",
            $hashed_pass,
            $pages,
            $tables,
            $can_edit_perm,
            $can_delete_perm,
            $user,
        );
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO admin_hesaplari (username, password_aes, role, allowed_pages, allowed_tables, can_edit, can_delete) VALUES (?, ?, ?, ?, ?, ?, ?)",
        );
        $stmt->bind_param(
            "sssssii",
            $user,
            $hashed_pass,
            $role,
            $pages,
            $tables,
            $can_edit_perm,
            $can_delete_perm,
        );
    }

    if ($stmt && $stmt->execute()) {
        $mesaj =
            "<div class='alert alert-success'><i class='fas fa-check-circle'></i> Kullanıcı başarıyla kaydedildi!</div>";
    }
    if ($stmt) {
        $stmt->close();
    }
}

// Yetkili Silme İşlemi
if (isset($_GET["delete"])) {
    $del_user = trim((string)$_GET["delete"]);
    $delStmt = $conn->prepare("DELETE FROM admin_hesaplari WHERE username = ?");
    if ($delStmt) {
        $delStmt->bind_param("s", $del_user);
        $delStmt->execute();
        $delStmt->close();
    }
    header("Location: yetkili_yonetim.php");
    exit();
}

// Tüm Sayfa Linkleri
$all_pages = [
    "kullanicilariyonet.php" => "Kullanıcı Yönetimi",
    "mesajlari_yonet.php" => "Gelen Kutusu",
    "toplusil.php" => "Toplu Silici",
    "cmd.php" => "CMD Terminali",
    "dosya.php" => "Dosya Yöneticisi",
    "sql_sorgu.php" => "SQL Sorgu Aracı",
    "slmmm.php" => "Ban Sayfası",
    "ai_yonetim.php" => "AI Yönetimi",
    "sohbetadmin.php" => "Sohbet Kontrol",
];

// DB1'deki tüm tabloları çek
$all_tables = [];
$t_res = $conn->query("SHOW TABLES");
while ($t_row = $t_res->fetch_row()) {
    $all_tables[] = $t_row[0];
}

// Mevcut Yetkilileri Çek
$admins = [];
$res = $conn->query("SELECT * FROM admin_hesaplari");
while ($r = $res->fetch_assoc()) {
    $admins[] = $r;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yetkilileri Yönet - Geliştirici Paneli</title>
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

        body {
            font-family: var(--font-body);
            background: var(--bg);
            padding: 24px;
            color: var(--text);
            margin: 0;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 24px;
        }

        @media (max-width: 1024px) {
            .container { grid-template-columns: 1fr; }
        }

        .card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            border: 1px solid var(--line);
        }

        h2 {
            font-family: var(--font-display);
            border-bottom: 2px solid var(--brass);
            padding-bottom: 12px;
            color: var(--text);
            margin-top: 0;
            font-size: 1.25rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        h2 i { color: var(--brass); }

        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem; }

        input[type="text"] {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--line-strong);
            border-radius: var(--radius-sm);
            box-sizing: border-box;
            font-size: 0.95rem;
            transition: border-color 0.2s, box-shadow 0.2s;
            background: var(--surface-2);
            color: var(--text);
            font-family: var(--font-body);
        }

        input[type="text"]:focus {
            outline: none;
            border-color: var(--brass);
            box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent);
        }

        /* YETKİ KUTULARI VE UX İYİLEŞTİRMELERİ */
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 24px;
            margin-bottom: 12px;
        }

        .section-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 8px;
            font-family: var(--font-mono);
        }

        .btn-group-sm {
            display: flex;
            gap: 6px;
        }

        .btn-action {
            background: var(--surface-2);
            color: var(--brass);
            border: 1px solid var(--line);
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
            font-family: var(--font-body);
        }

        .btn-action:hover {
            background: var(--brass);
            color: #1a1206;
            filter: brightness(1.08);
        }

        .checkbox-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 8px;
            max-height: 280px;
            overflow-y: auto;
            padding: 8px;
            background: var(--surface-2);
            border-radius: var(--radius-sm);
            border: 1px solid var(--line);
        }

        /* Tıklanabilir Geniş Kart Yapısı */
        .check-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: var(--radius-sm);
            cursor: pointer;
            user-select: none;
            transition: all 0.15s ease;
            font-size: 0.85rem;
        }

        .check-item:hover {
            border-color: var(--brass);
            background: var(--surface-2);
        }

        .check-item input[type="checkbox"] {
            width: 16px;
            height: 16px;
            accent-color: var(--brass);
            cursor: pointer;
        }

        .check-item.selected {
            background: var(--brass);
            border-color: var(--brass);
            font-weight: 600;
            color: #1a1206;
        }

        .search-box {
            width: 100%;
            padding: 6px 10px;
            margin-bottom: 8px;
            border: 1px solid var(--line);
            border-radius: var(--radius-sm);
            font-size: 0.85rem;
            box-sizing: border-box;
            background: var(--surface-2);
            color: var(--text);
            font-family: var(--font-body);
        }

        /* DÜĞMELER VE BİLEŞENLER */
        .btn {
            padding: 12px 20px;
            background: var(--brass);
            color: #1a1206;
            border: none;
            border-radius: 999px;
            cursor: pointer;
            font-weight: 700;
            width: 100%;
            font-size: 1rem;
            transition: transform .12s ease, filter .15s ease;
            font-family: var(--font-body);
        }

        .btn:hover { filter: brightness(1.08); }
        .btn:active { transform: scale(.97); }

        .btn-danger {
            background: var(--surface-2);
            color: var(--seal);
            text-decoration: none;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            border: 1px solid var(--line);
            transition: all 0.2s;
            font-family: var(--font-body);
        }

        .btn-danger:hover {
            background: var(--seal);
            color: white;
        }

        .alert-success {
            padding: 12px 16px;
            background: var(--ok);
            color: white;
            border: 1px solid var(--line);
            border-radius: var(--radius);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 10px 12px; text-align: left; border-bottom: 1px solid var(--line); font-size: 0.875rem; }
        th { background: var(--surface-2); font-weight: 600; color: var(--text-dim); font-family: var(--font-mono); text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.05em; }

        .badge { padding: 3px 8px; border-radius: 50px; font-size: 0.75rem; font-weight: 600; font-family: var(--font-mono); }
        .badge-success { background: var(--ok); color: white; }
        .badge-danger { background: var(--seal); color: white; }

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
    </style>
</head>
<body>

    <div class="top-bar">
        <a href="adminpaneli.php" class="back-link"><i class="fas fa-arrow-left"></i> Panele Dön</a>
        <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir">
            <i class="fas fa-moon"></i><i class="fas fa-sun"></i>
        </button>
    </div>

    <?= $mesaj ?>

    <div class="container">
        <!-- FORM KISMI -->
        <div class="card">
            <h2><i class="fas fa-user-plus"></i> Yetkili Ekle / Düzenle</h2>
            <form method="POST" id="adminForm">
                <input type="hidden" name="action" value="save_admin">

                <div class="form-group">
                    <label>Kullanıcı Adı:</label>
                    <input type="text" name="username" placeholder="Örn: moderatör_ahmet" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label>Şifre:</label>
                    <input type="text" name="password" placeholder="Şifreyi buraya yazın..." required autocomplete="off">
                </div>

                <!-- KRİTİK İZİNLER -->
                <div class="section-header">
                    <span class="section-title" style="color:var(--seal);">
                        <i class="fas fa-exclamation-triangle"></i> Kritik İşlem İzinleri
                    </span>
                </div>
                <div class="checkbox-grid" style="background:var(--surface-2); border-color:var(--line); max-height:none;">
                    <label class="check-item">
                        <input type="checkbox" name="can_edit" value="1" onchange="updateCardState(this)">
                        <span><i class="fas fa-edit" style="color:var(--brass);"></i> Düzenleme Yetkisi</span>
                    </label>
                    <label class="check-item">
                        <input type="checkbox" name="can_delete" value="1" onchange="updateCardState(this)">
                        <span><i class="fas fa-trash" style="color:var(--seal);"></i> Silme Yetkisi</span>
                    </label>
                </div>

                <!-- SAYFA İZİNLERİ -->
                <div class="section-header">
                    <span class="section-title"><i class="fas fa-file-code"></i> Sayfa İzinleri</span>
                    <div class="btn-group-sm">
                        <button type="button" class="btn-action" onclick="selectAll('page-check', true)">Tümünü Seç</button>
                        <button type="button" class="btn-action" onclick="selectAll('page-check', false)">Temizle</button>
                    </div>
                </div>
                <div class="checkbox-grid" id="pages-container">
                    <?php foreach ($all_pages as $file => $isim): ?>
                        <label class="check-item">
                            <input type="checkbox" class="page-check" name="pages[]" value="<?= $file ?>" onchange="updateCardState(this)">
                            <span><?= $isim ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <!-- TABLO İZİNLERİ -->
                <div class="section-header">
                    <span class="section-title"><i class="fas fa-database"></i> Tablo İzinleri (DB1)</span>
                    <div class="btn-group-sm">
                        <button type="button" class="btn-action" onclick="selectAll('table-check', true)">Tümünü Seç</button>
                        <button type="button" class="btn-action" onclick="selectAll('table-check', false)">Temizle</button>
                    </div>
                </div>
                <input type="text" class="search-box" placeholder="Tablo ara..." onkeyup="filterCheckboxes(this.value, 'tables-container')">
                <div class="checkbox-grid" id="tables-container">
                    <?php foreach ($all_tables as $tbl): ?>
                        <label class="check-item" data-search="<?= strtolower(
                            $tbl,
                        ) ?>">
                            <input type="checkbox" class="table-check" name="tables[]" value="<?= $tbl ?>" onchange="updateCardState(this)">
                            <span><?= $tbl ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <button type="submit" class="btn" style="margin-top:24px;"><i class="fas fa-save"></i> Kaydet / Güncelle</button>
            </form>
        </div>

        <!-- LİSTE KISMI -->
        <div class="card">
            <h2><i class="fas fa-users"></i> Mevcut Yetkililer</h2>
            <table>
                <thead>
                    <tr>
                        <th>Kullanıcı</th>
                        <th>Şifre</th>
                        <th>Kritik Yetki</th>
                        <th>Erişim</th>
                        <th>İşlem</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($admins as $adm):

                        $rawStoredPass = (string)($adm["password_aes"] ?? "");
                        if (str_starts_with($rawStoredPass, '$2y$') || str_starts_with($rawStoredPass, '$argon2')) {
                            $cozulmus_sifre = "🔒 Şifrelendi (Hash)";
                        } else {
                            $cozulmus_sifre = aes_decrypt($rawStoredPass) ?: "🔒 Şifrelendi";
                        }
                        $yetkili_sayfalar = json_decode(
                            $adm["allowed_pages"],
                            true,
                        );
                        $yetkili_tablolar = json_decode(
                            $adm["allowed_tables"],
                            true,
                        );
                        ?>
                    <tr>
                        <td><strong><?= htmlspecialchars(
                            $adm["username"],
                        ) ?></strong></td>
                        <td><code style="background:var(--surface-2); padding:2px 6px; border-radius:4px; font-size:0.8rem; color:var(--text); font-family:var(--font-mono);"><?= htmlspecialchars(
                            $cozulmus_sifre,
                        ) ?></code></td>
                        <td>
                            <?= $adm["can_edit"]
                                ? '<span class="badge badge-success">Düzenler</span>'
                                : '<span class="badge badge-danger">Düzenleyemez</span>' ?>
                            <?= $adm["can_delete"]
                                ? '<span class="badge badge-success">Siler</span>'
                                : '<span class="badge badge-danger">Silemez</span>' ?>
                        </td>
                        <td style="font-size:0.8rem; color:var(--text-dim);">
                            <strong>Sayfa:</strong> <?= empty($yetkili_sayfalar)
                                ? "0"
                                : count($yetkili_sayfalar) ?><br>
                            <strong>Tablo:</strong> <?= empty($yetkili_tablolar)
                                ? "0"
                                : count($yetkili_tablolar) ?>
                        </td>
                        <td>
                            <a href="?delete=<?= urlencode(
                                $adm["username"],
                            ) ?>" class="btn-danger" onclick="return confirm('Bu yetkiliyi silmek istiyor musunuz?');"><i class="fas fa-trash"></i> Sil</a>
                        </td>
                    </tr>
                    <?php
                    endforeach; ?>
                </tbody>
            </table>
            <p style="font-size:0.8rem; color:var(--text-dim); margin-top:20px;">
                <i class="fas fa-info-circle"></i> Düzenleme yapmak için ilgili kullanıcının adını forma girerek yetkilerini güncelleyebilirsiniz.
            </p>
        </div>
    </div>

    <script>
        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark') { document.documentElement.classList.add('dark'); document.documentElement.classList.remove('light'); }
            else { document.documentElement.classList.add('light'); document.documentElement.classList.remove('dark'); }
        })();

        // Checkbox seçildiğinde kart rengini değiştir
        function updateCardState(checkbox) {
            const label = checkbox.closest('.check-item');
            if (checkbox.checked) {
                label.classList.add('selected');
            } else {
                label.classList.remove('selected');
            }
        }

        // Toplu Seç / Temizle Mantığı
        function selectAll(className, state) {
            const checkboxes = document.querySelectorAll('.' + className);
            checkboxes.forEach(cb => {
                // Eğer filtreleme yapılmışsa sadece görünenleri seç/kaldır
                if (cb.closest('.check-item').style.display !== 'none') {
                    cb.checked = state;
                    updateCardState(cb);
                }
            });
        }

        // Tablo Arama / Filtreleme
        function filterCheckboxes(query, containerId) {
            const filter = query.toLowerCase().trim();
            const items = document.querySelectorAll('#' + containerId + ' .check-item');

            items.forEach(item => {
                const text = item.getAttribute('data-search') || item.innerText.toLowerCase();
                if (text.includes(filter)) {
                    item.style.display = 'flex';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // THEME TOGGLE
        document.getElementById('theme-toggle').addEventListener('click', () => { const html = document.documentElement; if (html.classList.contains('dark')) { html.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); } else { html.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); } });
    </script>
</body>
</html>
