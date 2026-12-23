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

$all_tables_query = "SHOW TABLES";
$all_tables_result = $conn->query($all_tables_query);
$all_tables_list = [];
if ($all_tables_result) {
    while ($table_row = $all_tables_result->fetch_row()) {
        $all_tables_list[] = $table_row[0];
    }
}
$tables_for_menu = [];
if ($is_god) {
    $tables_for_menu = $all_tables_list;
} else {
    foreach ($all_tables_list as $table_name) {
        if (
            strtolower($table_name) !== "security_logs" &&
            strtolower($table_name) !== "gizlimetinler" &&
            strtolower($table_name) !== "yanlis_girisler"
        ) {
            $tables_for_menu[] = $table_name;
        }
    }
}

$tables_with_columns = [];
$date_columns = [];
$pk_columns = [];
foreach ($all_tables_list as $table) {
    $columns_result = $conn->query(
        "DESCRIBE `" . $conn->real_escape_string($table) . "`",
    );
    if ($columns_result) {
        $tables_with_columns[$table] = [];
        while ($column = $columns_result->fetch_assoc()) {
            $tables_with_columns[$table][] = $column["Field"];
            if (
                in_array(strtolower($column["Type"]), [
                    "date",
                    "datetime",
                    "timestamp",
                ])
            ) {
                $date_columns[$table][] = $column["Field"];
            }
            if ($column["Key"] === "PRI") {
                $pk_columns[$table] = $column["Field"];
            }
        }
    }
}

$translations_php = [
    "id" => "ID",
    "file_id" => "Dosya ID",
    "original_name" => "Orijinal İsim",
    "file_path" => "Dosya Yolu",
    "file_type" => "Dosya Tipi",
    "upload_time" => "Yükleme Zamanı",
    "expire_time" => "Bitiş Zamanı",
    "download_count" => "İndirme Sayısı",
    "text_id" => "Metin ID",
    "content" => "İçerik",
    "view_count" => "Görülme",
    "is_protected" => "Korumalı",
    "password" => "Şifre",
    "name" => "İsim",
    "email" => "E-posta",
    "phone" => "Telefon",
    "address" => "Adres",
    "date" => "Tarih",
    "status" => "Durum",
    "description" => "Açıklama",
    "price" => "Fiyat",
    "quantity" => "Miktar",
    "created_at" => "Oluşturulma",
    "updated_at" => "Güncellenme",
    "user_id" => "Kullanıcı ID",
    "username" => "Kullanıcı Adı",
    "field" => "Alan Adı",
    "type" => "Veri Tipi",
    "null" => "Boş Olabilir",
    "key" => "Anahtar",
    "default" => "Varsayılan",
    "extra" => "Ekstra",
    "gelen_mesajlar" => "Gelen Mesajlar",
    "kullanici_id" => "Kullanıcı ID",
    "kullanici_adi" => "Kullanıcı Adı",
    "konu" => "Konu",
    "mesaj" => "Mesaj",
    "admin_yaniti" => "Admin Yanıtı",
    "kullanici_okudu" => "Kullanıcı Okudu",
    "cozuldu" => "Çözüldü",
    "olusturma_tarihi" => "Gönderim",
    "guncelleme_tarihi" => "Güncellenme",
    "files" => "Yüklenen Dosyalar",
    "texts" => "Metin İçerikleri",
    "users" => "Kullanıcılar",
    "ayarlar" => "Site Ayarları",
    "security_logs" => "Güvenlik Kayıtları",
];
function translate_column_name($column_name, $translations)
{
    $key_underscore = strtolower($column_name);
    if (isset($translations[$key_underscore])) {
        return $translations[$key_underscore];
    }
    $readable_name = str_replace("_", " ", $column_name);
    return ucwords($readable_name);
}

$toast_message = "";
$toast_type = "success";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    $table = $_POST["table_name"] ?? null;
    $affected_rows = 0;
    $error = null;

    if (!$table || !in_array($table, array_keys($tables_with_columns))) {
        $toast_message = "Geçersiz tablo seçimi.";
        $toast_type = "danger";
    } else {
        try {
            switch ($_POST["action"]) {
                case "delete_by_id_range":
                    $start_id = filter_input(
                        INPUT_POST,
                        "start_id",
                        FILTER_VALIDATE_INT,
                    );
                    $end_id = filter_input(
                        INPUT_POST,
                        "end_id",
                        FILTER_VALIDATE_INT,
                    );
                    $pk = $pk_columns[$table] ?? null;
                    if ($pk && $start_id !== false && $end_id !== false) {
                        if ($start_id > $end_id) {
                            $error =
                                'Başlangıç ID, Bitiş ID\'sinden büyük olamaz.';
                            break;
                        }
                        $stmt = $conn->prepare(
                            "DELETE FROM `{$table}` WHERE `{$pk}` BETWEEN ? AND ?",
                        );
                        $stmt->bind_param("ii", $start_id, $end_id);
                        $stmt->execute();
                        $affected_rows = $stmt->affected_rows;
                    } else {
                        $error =
                            'Bu tabloda sayısal PK yok veya ID\'ler geçersiz.';
                    }
                    break;
                case "delete_by_content":
                    $column = $_POST["match_column"] ?? null;
                    $match_text = $_POST["match_text"] ?? "";
                    $match_type = $_POST["match_type"] ?? "exact";
                    if (
                        $column &&
                        in_array($column, $tables_with_columns[$table]) &&
                        $match_text !== ""
                    ) {
                        $sql = "DELETE FROM `{$table}` WHERE `{$column}` ";
                        if ($match_type === "exact") {
                            $sql .= "= ?";
                            $param = $match_text;
                        } else {
                            $sql .= "LIKE ?";
                            $param = "%{$match_text}%";
                        }
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param("s", $param);
                        $stmt->execute();
                        $affected_rows = $stmt->affected_rows;
                    } else {
                        $error = "Sütun seçimi veya arama metni geçersiz.";
                    }
                    break;
                case "delete_by_date":
                    $date_column = $_POST["date_column"] ?? null;
                    $before_date = $_POST["before_date"] ?? null;
                    if (
                        $date_column &&
                        in_array($date_column, $date_columns[$table]) &&
                        $before_date
                    ) {
                        $stmt = $conn->prepare(
                            "DELETE FROM `{$table}` WHERE `{$date_column}` < ?",
                        );
                        $stmt->bind_param("s", $before_date);
                        $stmt->execute();
                        $affected_rows = $stmt->affected_rows;
                    } else {
                        $error = "Tarih alanı veya tarih seçimi geçersiz.";
                    }
                    break;
                case "truncate_table":
                    if (
                        isset($_POST["confirm_truncate"]) &&
                        $_POST["confirm_truncate"] === $table
                    ) {
                        $conn->query("TRUNCATE TABLE `{$table}`");
                        $affected_rows = "Tüm";
                    } else {
                        $error = "Tablo adı onayı eşleşmiyor.";
                    }
                    break;
            }
            if ($error) {
                $toast_message = $error;
                $toast_type = "danger";
            } else {
                $toast_message = "`{$table}` tablosundan {$affected_rows} kayıt başarıyla silindi.";
                $toast_type = "success";
            }
        } catch (Exception $e) {
            $toast_message =
                "Bir veritabanı hatası oluştu: " . $e->getMessage();
            $toast_type = "danger";
        }
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veri Temizleme</title>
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

    *,::before,::after{box-sizing:border-box;margin:0;padding:0}
    html{scroll-behavior:smooth}
    body{font-family:var(--font-body);background-color:var(--bg);color:var(--text);line-height:1.5;-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;transition:background-color .3s,color .3s}
    .app-container{display:flex;min-height:100vh}
    .sidebar{width:260px;background-color:var(--surface);border-right:1px solid var(--line);display:flex;flex-direction:column;flex-shrink:0;transition:transform .3s ease,background-color .3s;position:relative}
    .sidebar-header{padding:1.5rem;border-bottom:1px solid var(--line);text-align:center}
    .sidebar .logo{font-family:var(--font-display);font-size:2rem;font-weight:600;color:var(--brass);text-decoration:none}
    .sidebar-nav{flex-grow:1;overflow-y:auto;padding:1rem}
    .nav-section-title{padding:.5rem .75rem;margin-top:1rem;font-size:.75rem;font-weight:600;color:var(--text-dim);text-transform:uppercase;letter-spacing:.05em;font-family:var(--font-mono)}
    .sidebar-menu{list-style:none}
    .sidebar-menu li a{display:flex;align-items:center;gap:.8rem;padding:.7rem .9rem;border-radius:999px;color:var(--text-dim);text-decoration:none;font-weight:500;margin:.25rem 0;transition:background-color .2s ease,color .2s ease;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .sidebar-menu li a:hover{background-color:var(--surface-2);color:var(--brass)}
    .sidebar-menu li a.active{background-color:var(--brass);color:#1a1206;font-weight:600}
    .sidebar-menu li a i{width:20px;text-align:center;font-size:1.1rem}
    .main-wrapper{display:flex;flex-direction:column;flex-grow:1;width:calc(100% - 260px);min-width:0}
    .main-header{background-color:var(--surface);border-bottom:1px solid var(--line);padding:.8rem 1.5rem;display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:50;height:65px;flex-shrink:0;transition:background-color .3s}
    .header-left{display:flex;align-items:center;gap:1rem}
    .menu-toggle{display:none;background:0 0;border:none;font-size:1.5rem;cursor:pointer;color:var(--text)}
    .header-title{font-family:var(--font-display);font-size:1.5rem;font-weight:600;color:var(--text)}
    .header-right{display:flex;align-items:center;gap:1rem}
    .theme-toggle-btn{background:0 0;border:1px solid var(--line);color:var(--text-dim);cursor:pointer;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.1rem;transition:all .2s ease}
    .theme-toggle-btn:hover{color:var(--brass);border-color:var(--brass);background-color:var(--surface-2);-webkit-tap-highlight-color:transparent}
    .theme-toggle-btn .fa-sun{display:none;-webkit-tap-highlight-color:transparent}
    .theme-toggle-btn .fa-moon{display:block;-webkit-tap-highlight-color:transparent}
    html.dark .theme-toggle-btn .fa-sun{display:block;-webkit-tap-highlight-color:transparent}
    html.dark .theme-toggle-btn .fa-moon{display:none;-webkit-tap-highlight-color:transparent}
    .user-role-badge{display:inline-flex;align-items:center;gap:.5rem;padding:.3rem .8rem;background-color:var(--surface-2);border-radius:50px;font-size:.8rem;font-weight:600;color:var(--brass)}
    html.dark .user-role-badge{color:#fff}
    .logout-btn{background:0 0;border:none;color:var(--text-dim);cursor:pointer;font-size:.9rem;font-weight:500;display:flex;align-items:center;gap:.5rem;padding:.5rem;border-radius:999px;transition:all .2s ease;-webkit-tap-highlight-color:transparent}
    .logout-btn:hover{color:var(--seal);background-color:var(--surface-2)}
    .main-content{padding:2rem;overflow-y:auto;flex-grow:1;min-width:0}
    .card{background-color:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--line);margin-bottom:2rem;overflow:hidden;transition:background-color .3s}
    .card-header{padding:1rem 1.5rem;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center}
    .card-title{font-family:var(--font-display);font-size:1.25rem;font-weight:600;display:flex;align-items:center;gap:.75rem}
    .card-title i{color:var(--brass)}
    .card-body{padding:1.5rem}
    .input-field,.select-field{width:100%;padding:.75rem 1rem;font-size:1rem;background-color:var(--surface-2);border:1px solid var(--line-strong);border-radius:var(--radius-sm);color:var(--text);transition:border-color .2s ease,box-shadow .2s ease,background-color .3s;font-family:var(--font-body)}
    .input-field:focus,.select-field:focus{outline:0;border-color:var(--brass);box-shadow:0 0 0 2px color-mix(in srgb,var(--brass) 45%,transparent)}
    .form-group{margin-bottom:1rem}
    .form-group label{display:block;font-weight:600;margin-bottom:.5rem;color:var(--text)}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;align-items:end}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;padding:.6rem 1.2rem;font-size:.9rem;font-weight:700;border-radius:999px;cursor:pointer;text-decoration:none;transition:transform .12s ease,filter .15s ease;white-space:nowrap;-webkit-user-select:none;user-select:none;border:1px solid transparent;font-family:var(--font-body)}
    .btn:disabled{cursor:not-allowed;background-color:#ccc;border-color:#ccc;box-shadow:none;transform:none}
    .btn:hover{filter:brightness(1.08)}
    .btn:active{transform:scale(.97)}
    .btn-danger{background-color:var(--seal);color:#fff;border-color:var(--seal)}
    .info-box{background-color:var(--surface-2);border-left:4px solid var(--brass);padding:1rem;margin-bottom:1.5rem;border-radius:var(--radius-sm);font-size:.9rem;color:var(--text)}
    .toast-container{position:fixed;top:20px;right:20px;z-index:999;display:flex;flex-direction:column;gap:1rem;max-width:400px;pointer-events:none;margin:0!important;padding:0!important}
    .toast{display:flex;align-items:center;gap:1rem;padding:1rem 1.5rem;border-radius:var(--radius);box-shadow:var(--shadow);color:#fff;font-weight:500;min-width:320px;max-width:400px;word-wrap:break-word;pointer-events:auto;backdrop-filter:blur(8px);border:1px solid var(--line);transform:translateX(120%);opacity:0;animation:slideInFromRight .4s cubic-bezier(.68,-.55,.265,1.55) forwards,slideOutToRight .3s ease-in 4.5s forwards}
    @keyframes slideInFromRight{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
    @keyframes slideOutToRight{from{transform:translateX(0);opacity:1}to{transform:translateX(120%);opacity:0}}
    .toast-success{background:var(--ok);color:white}
    .toast-danger{background:var(--seal);color:white}
    .toast-icon{font-size:1.25rem}
    .sidebar-overlay{display:none}
    .sidebar-close-btn{display:none;-webkit-tap-highlight-color:transparent}
    .nav-tabs{display:flex;border-bottom:1px solid var(--line);margin-bottom:1.5rem}
    .nav-tab{padding:.75rem 1.25rem;cursor:pointer;border-bottom:3px solid transparent;margin-bottom:-1px;font-weight:600;color:var(--text-dim);transition:all .2s;white-space:nowrap;font-family:var(--font-mono);text-transform:uppercase;font-size:0.75rem;letter-spacing:0.05em}
    .nav-tab:hover{color:var(--brass)}
    .nav-tab.active{color:var(--brass);border-bottom-color:var(--brass)}
    .tab-content{display:none}
    .tab-content.active{display:block}
    .small-text{font-size:.8rem;color:var(--text-dim);margin-top:.5rem}
    @media (max-width:1024px){.sidebar{position:fixed;top:0;left:0;bottom:0;transform:translateX(-100%);z-index:1000}.sidebar.open{transform:translateX(0)}.sidebar-overlay{display:block;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.5);z-index:999;opacity:0;visibility:hidden;transition:opacity .3s ease,visibility .3s}.sidebar-overlay.open{opacity:1;visibility:visible}.menu-toggle{display:block;-webkit-tap-highlight-color:transparent}.main-wrapper{width:100%}.sidebar-close-btn{display:block;position:absolute;top:1.25rem;right:1.25rem;background:0 0;border:none;color:var(--text-dim);font-size:1.5rem;cursor:pointer;transition:color .2s}}
    @media (max-width:768px){.main-content{padding:1rem}.header-title{display:none}.header-right{gap:.5rem}.toast-container{top:10px;right:10px;left:10px;max-width:none}.toast{min-width:auto;max-width:none;margin:0}.form-grid{grid-template-columns:1fr}.nav-tabs{overflow-x:auto;scrollbar-width:none;-ms-overflow-style:none}.nav-tabs::-webkit-scrollbar{display:none}}
    ::-webkit-scrollbar{width:10px;height:10px}::-webkit-scrollbar-track{background:0 0}::-webkit-scrollbar-thumb{background-color:rgba(120,120,120,.4);border-radius:10px;border:2px solid transparent;background-clip:content-box;transition:background-color .2s ease-out}::-webkit-scrollbar-thumb:hover{background-color:rgba(100,100,100,.7)}html.dark ::-webkit-scrollbar-thumb{background-color:rgba(255,255,255,.2)}html.dark ::-webkit-scrollbar-thumb:hover{background-color:rgba(255,255,255,.4)}*{scrollbar-width:thin;scrollbar-color:rgba(120,120,120,.7) transparent}html.dark *{scrollbar-color:rgba(255,255,255,.4) transparent}
</style>
    <script>
        (function(){const e=localStorage.getItem("theme");e==="dark"?(document.documentElement.classList.add("dark"),document.documentElement.classList.remove("light")):(document.documentElement.classList.add("light"),document.documentElement.classList.remove("dark"))})()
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
                <?php if ($can_edit): ?>
                    <li><a href="kullanicilariyonet.php"><i class="fas fa-users-cog"></i> Kullanıcı Yönetimi</a></li>
                    <li><a href="mesajlari_yonet.php"><i class="fas fa-envelope"></i> Gelen Kutusu</a></li>

                <?php endif; ?>
				<?php if ($is_god): ?>

					<li><a href="toplusil.php" class="active"><i class="fas fa-trash"></i> Toplu Silici</a></li>
				 	<li><a href="cmd.php"><i class="fas fa-terminal"></i> CMD</a></li>
                <?php endif; ?>
                <li><a href="dosya.php"><i class="fas fa-folder-open"></i> Dosyalar</a></li>
                 <?php if ($can_edit): ?>
                    <li><a href="sql_sorgu.php"><i class="fas fa-terminal"></i> SQL Sorgusu</a></li>

                <?php endif; ?>
            </ul>
            <div class="nav-section-title">Veritabanı Paneli</div>
            <ul class="sidebar-menu"><li><a href="adminpaneli.php"><i class="fas fa-tachometer-alt"></i> Veri Paneli</a></li></ul>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="main-header">
            <div class="header-left">
                <button class="menu-toggle" id="menu-toggle"><i class="fas fa-bars"></i></button>
                <h1 class="header-title">Veri Temizleme</h1>
            </div>
            <div class="header-right">
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir"><i class="fas fa-moon"></i><i class="fas fa-sun"></i></button>
                <span class="user-role-badge">
                <?php switch ($user_role) {
                    case "admin":
                        echo '<i class="fas fa-user-shield"></i> Yönetici';
                        break;
                    case "readonly":
                        echo '<i class="fas fa-eye"></i> Salt Okunur';
                        break;
                    case "god":
                        echo '<i class="fas fa-code"></i> Geliştirici';
                        break;
                } ?>
                </span>
                <a href="?logout=1" class="logout-btn" title="Çıkış Yap"><i class="fas fa-sign-out-alt"></i> Çıkış</a>
            </div>
        </header>

        <main class="main-content">
            <div class="card">
                <div class="card-header"><h2 class="card-title"><i class="fas fa-broom"></i> Veri Temizleme</h2></div>
                <div class="card-body">
                    <div class="form-group">
                        <label for="table_name">İşlem Yapılacak Tabloyu Seçin</label>
                        <select id="table_name_master" class="select-field" required>
                            <option value="" disabled selected>Lütfen bir tablo seçin...</option>
                            <?php foreach (
                                $tables_with_columns
                                as $table => $columns
                            ): ?>
                                <option value="<?php echo htmlspecialchars(
                                    $table,
                                ); ?>"><?php echo htmlspecialchars(
    $table,
); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="nav-tabs">
                        <div class="nav-tab active" data-tab="idRange"><i class="fas fa-sort-numeric-down"></i> ID Aralığı</div>
                        <div class="nav-tab" data-tab="contentMatch"><i class="fas fa-file-alt"></i> İçeriğe Göre</div>
                        <div class="nav-tab" data-tab="date"><i class="fas fa-calendar-times"></i> Tarihe Göre</div>
                        <div class="nav-tab" data-tab="truncate"><i class="fas fa-exclamation-triangle"></i> Tabloyu Boşalt</div>
                    </div>

                    <div id="idRange" class="tab-content active">
                        <form method="POST" class="delete-form">
                            <input type="hidden" name="action" value="delete_by_id_range">
                            <input type="hidden" name="table_name" class="table-name-input">
                            <h4>ID Aralığına Göre Sil</h4>
                            <p class="small-text">Belirtilen ID aralığındaki (başlangıç ve bitiş dahil) tüm kayıtları siler. Sadece sayısal birincil anahtarı olan tablolarda çalışır.</p>
                            <div class="form-grid" style="margin-top:1rem;">
                                <div class="form-group"><label for="start_id">Başlangıç ID</label><input type="number" name="start_id" class="input-field" required></div>
                                <div class="form-group"><label for="end_id">Bitiş ID</label><input type="number" name="end_id" class="input-field" required></div>
                            </div>
                            <button type="submit" class="btn btn-danger" disabled><i class="fas fa-trash"></i> Aralığı Sil</button>
                        </form>
                    </div>
                    <div id="contentMatch" class="tab-content">
                        <form method="POST" class="delete-form">
                            <input type="hidden" name="action" value="delete_by_content">
                            <input type="hidden" name="table_name" class="table-name-input">
                            <h4>İçerik Eşleşmesine Göre Sil</h4>
                            <p class="small-text">Spam veya tekrar eden verileri temizlemek için idealdir. Seçilen sütunda belirtilen metinle eşleşen tüm kayıtları siler.</p>
                            <div class="form-grid" style="margin-top:1rem;">
                                <div class="form-group"><label for="match_column">Hangi Sütun?</label><select name="match_column" class="select-field" required></select></div>
                                <div class="form-group"><label for="match_type">Eşleşme Türü</label><select name="match_type" class="select-field"><option value="exact">Tam Eşleşme</option><option value="contains">İçeriyorsa</option></select></div>
                            </div>
                            <div class="form-group"><label for="match_text">Aranacak Metin</label><input type="text" name="match_text" class="input-field" required></div>
                            <button type="submit" class="btn btn-danger" disabled><i class="fas fa-trash"></i> Eşleşenleri Sil</button>
                        </form>
                    </div>
                    <div id="date" class="tab-content">
                        <form method="POST" class="delete-form">
                             <input type="hidden" name="action" value="delete_by_date">
                            <input type="hidden" name="table_name" class="table-name-input">
                            <h4>Tarihe Göre Eski Kayıtları Sil</h4>
                            <p class="small-text">Eski logları veya zamanı geçmiş kayıtları temizlemek için kullanılır. Belirtilen tarihten önceki tüm kayıtları siler.</p>
                            <div class="form-grid" style="margin-top:1rem;">
                                <div class="form-group"><label for="date_column">Tarih Sütunu</label><select name="date_column" class="select-field" required></select></div>
                                <div class="form-group"><label for="before_date">Bu Tarihten Öncekiler</label><input type="date" name="before_date" class="input-field" required></div>
                            </div>
                            <button type="submit" class="btn btn-danger" disabled><i class="fas fa-trash"></i> Eskileri Sil</button>
                        </form>
                    </div>
                    <div id="truncate" class="tab-content">
                        <form method="POST" class="delete-form">
                            <input type="hidden" name="action" value="truncate_table">
                            <input type="hidden" name="table_name" class="table-name-input">
                            <h4 style="color:var(--seal)">Tabloyu Tamamen Boşalt (TRUNCATE)</h4>
                            <p class="small-text">Bu işlem tablodaki <strong>TÜM VERİLERİ</strong> kalıcı olarak siler ve ID sayacını sıfırlar. En tehlikeli işlemdir, son derece dikkatli kullanın.</p>
                            <div class="form-group" style="margin-top:1rem;"><label for="confirm_truncate">Onaylamak için tablo adını yazın: <span class="table-name-span" style="font-weight:bold;color:var(--seal)"></span></label><input type="text" name="confirm_truncate" class="input-field" required></div>
                            <button type="submit" class="btn btn-danger" disabled><i class="fas fa-bomb"></i> Tabloyu Boşalt</button>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>
<script>
document.addEventListener("DOMContentLoaded",function(){
    const tablesData = <?php echo json_encode($tables_with_columns); ?>;
    const dateColumnsData = <?php echo json_encode($date_columns); ?>;
    const masterTableSelect = document.getElementById('table_name_master');
    const deleteForms = document.querySelectorAll('.delete-form');
    const allButtons = document.querySelectorAll('.delete-form button[type="submit"]');

    masterTableSelect.addEventListener('change', function() {
        const selectedTable = this.value;
        document.querySelectorAll('.table-name-input').forEach(input => input.value = selectedTable);
        document.querySelectorAll('.table-name-span').forEach(span => span.textContent = selectedTable);

        const columns = tablesData[selectedTable] || [];
        const matchColumnSelect = document.querySelector('select[name="match_column"]');
        matchColumnSelect.innerHTML = '';
        columns.forEach(col => {
            const option = document.createElement('option');
            option.value = col;
            option.textContent = col;
            matchColumnSelect.appendChild(option);
        });

        const dateColumns = dateColumnsData[selectedTable] || [];
        const dateColumnSelect = document.querySelector('select[name="date_column"]');
        dateColumnSelect.innerHTML = '';
        if (dateColumns.length > 0) {
            dateColumns.forEach(col => {
                const option = document.createElement('option');
                option.value = col;
                option.textContent = col;
                dateColumnSelect.appendChild(option);
            });
            document.querySelector('#date button').disabled = false;
        } else {
            const option = document.createElement('option');
            option.textContent = 'Tarih alanı yok';
            dateColumnSelect.appendChild(option);
            document.querySelector('#date button').disabled = true;
        }

        allButtons.forEach(btn => btn.disabled = false);
    });

    document.querySelectorAll('.nav-tab').forEach(tab => {
        tab.addEventListener('click', function() {
            document.querySelectorAll('.nav-tab, .tab-content').forEach(el => el.classList.remove('active'));
            this.classList.add('active');
            document.getElementById(this.dataset.tab).classList.add('active');
        });
    });

    deleteForms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const tableName = this.querySelector('.table-name-input').value;
            if (!tableName) {
                showToast('Lütfen önce bir tablo seçin!', 'danger');
                e.preventDefault();
                return;
            }
            if (!confirm(`'${tableName}' tablosunda bu işlemi yapmak istediğinizden emin misiniz?\n\nBU İŞLEM GERİ ALINAMAZ!`)) {
                e.preventDefault();
            }
        });
    });

    const toastMessage = '<?php echo $toast_message; ?>';
    if(toastMessage) { showToast(toastMessage, '<?php echo $toast_type; ?>'); }

    const menuToggle=document.getElementById("menu-toggle"),sidebar=document.getElementById("sidebar"),sidebarOverlay=document.getElementById("sidebar-overlay"),sidebarCloseBtn=document.getElementById("sidebar-close-btn");
    const openSidebar=()=>{sidebar.classList.add("open");sidebarOverlay.classList.add("open")};
    const closeSidebar=()=>{sidebar.classList.remove("open");sidebarOverlay.classList.remove("open")};
    if(menuToggle&&sidebar&&sidebarOverlay&&sidebarCloseBtn){menuToggle.addEventListener("click",openSidebar);sidebarOverlay.addEventListener("click",closeSidebar);sidebarCloseBtn.addEventListener("click",closeSidebar)}
    document.getElementById("theme-toggle").addEventListener("click",()=>{const e=document.documentElement;e.classList.contains("dark")?(e.classList.remove("dark"),e.classList.add("light"),localStorage.setItem("theme","light")):(e.classList.remove("light"),e.classList.add("dark"),localStorage.setItem("theme","dark"))});
});
function showToast(message, type = 'success'){
    let container = document.getElementById('toast-container');
    if(!container){container=document.createElement('div');container.id='toast-container';document.body.appendChild(container);}
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-times-circle';
    toast.innerHTML = `<i class="fas ${iconClass} toast-icon"></i><span>${message}</span>`;
    container.appendChild(toast);
    setTimeout(() => { toast.remove(); }, 5000);
}
</script>
</body>
</html>
