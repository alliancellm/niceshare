<?php
session_start();
header("Content-Type: text/html; charset=utf-8");

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/auth.php';
check_access(["admin", "god"]);

if (isset($_POST["sql_query_action"])) {
    header("Content-Type: application/json");
    $response = [
        "status" => "error",
        "message" => "Yetkisiz erişim veya geçersiz istek.",
    ];

    if ($can_edit) {
        if (isset($_POST["query"])) {
            $sql_query = $_POST["query"];
            $local_conn_for_sql = connectToDatabase();

            if (!$local_conn_for_sql) {
                $response["message"] = "Veritabanı bağlantısı kurulamadı.";
            } else {
                $trimmed_query_upper = trim(strtoupper($sql_query));
                $is_disallowed_action = false;
                $disallowed_message = "";

                if (
                    strpos($trimmed_query_upper, "DROP DATABASE") !== false &&
                    !$is_god
                ) {
                    $is_disallowed_action = true;
                    $disallowed_message =
                        "DROP DATABASE komutunu sadece Geliştirici rolü çalıştırabilir.";
                }

                if ($is_disallowed_action) {
                    $response["status"] = "error";
                    $response["message"] = $disallowed_message;
                } else {
                    $is_select_query = preg_match(
                        "/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\s+/i",
                        $sql_query,
                    );
                    $result_stmt = $local_conn_for_sql->query($sql_query);

                    if ($result_stmt) {
                        if (
                            $is_select_query &&
                            $result_stmt instanceof mysqli_result
                        ) {
                            $data_rows = [];
                            $fields_info = $result_stmt->fetch_fields();
                            $headers = array_map(function ($field) {
                                return htmlspecialchars($field->name);
                            }, $fields_info);

                            while ($row = $result_stmt->fetch_assoc()) {
                                $processed_row = [];
                                foreach ($row as $key => $value) {
                                    $processed_row[htmlspecialchars($key)] =
                                        $value === null
                                            ? null
                                            : htmlspecialchars(
                                                (string) $value,
                                                ENT_QUOTES,
                                                "UTF-8",
                                            );
                                }
                                $data_rows[] = $processed_row;
                            }
                            $response["status"] = "success";
                            $response["type"] = "select";
                            $response["headers"] = $headers;
                            $response["data"] = $data_rows;
                            $response["rows_affected"] = $result_stmt->num_rows;
                            $result_stmt->free();
                        } else {
                            $response["status"] = "success";
                            $response["type"] = "action";
                            $response["message"] =
                                "Sorgu başarıyla çalıştırıldı.";
                            $response["rows_affected"] =
                                $local_conn_for_sql->affected_rows;
                            if (
                                preg_match(
                                    "/^\s*(CREATE|DROP|ALTER)\s+TABLE/i",
                                    $sql_query,
                                )
                            ) {
                                $response["refresh_tables"] = true;
                            }
                        }
                    } else {
                        $response["status"] = "error";
                        $response["message"] =
                            "Sorgu hatası: " .
                            htmlspecialchars(
                                $local_conn_for_sql->error,
                                ENT_QUOTES,
                                "UTF-8",
                            );
                    }
                }
                $local_conn_for_sql->close();
            }
        } else {
            $response["message"] = "Sorgu parametresi eksik.";
        }
    }
    echo json_encode($response);
    exit();
}

$tables_list_for_examples = [];
$conn_for_tables = connectToDatabase();
if ($conn_for_tables) {
    $tables_query_sql = "SHOW TABLES";
    $tables_result_sql = $conn_for_tables->query($tables_query_sql);
    if ($tables_result_sql && $tables_result_sql->num_rows > 0) {
        while ($table_row_sql = $tables_result_sql->fetch_row()) {
            $tables_list_for_examples[] = $table_row_sql[0];
        }
    }
    $conn_for_tables->close();
}

$table_schemas_for_js = [
    "dosyalar" => [
        "id",
        "dosya_id",
        "orjinal_ad",
        "dosya_yolu",
        "dosya_tipi",
        "yuklenme_zamani",
        "son_kullanim_tarihi",
        "indirme_sayisi",
        "korumali_mi",
        "sifre",
    ],
    "metinler" => [
        "id",
        "metin_id",
        "icerik",
        "yuklenme_zamani",
        "son_kullanim_tarihi",
        "goruntulenme_sayisi",
        "korumali_mi",
        "sifre",
    ],
    "alintilar" => ["id", "icerik", "olusturulma_zamani"],
];

$translations_php = [
    "dosyalar" => "Yüklenen Dosyalar",
    "metinler" => "Metin İçerikleri",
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
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SQL Sorgu Arayüzü</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Exo+2:wght@800&family=Fira+Code:wght@400;500&display=swap" rel="stylesheet">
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
        .sidebar-menu li a:hover {
            background-color: var(--surface-2);
            color: var(--brass);
        }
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
        .menu-toggle {
            display: none; background: none; border: none; font-size: 1.5rem;
            cursor: pointer; color: var(--text);
        }
        .header-title { font-family: var(--font-display); font-size: 1.5rem; font-weight: 600; color: var(--text); }

        .header-right { display: flex; align-items: center; gap: 1rem; }
        .theme-toggle-btn {
            background: none; border: 1px solid var(--line);
            color: var(--text-dim); cursor: pointer;
            width: 40px; height: 40px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.1rem; transition: all 0.2s ease;
        }
        .theme-toggle-btn:hover { color: var(--brass); border-color: var(--brass); background-color: var(--surface-2); }
        .theme-toggle-btn .fa-sun { display: none; } .theme-toggle-btn .fa-moon { display: block; }
        html.dark .theme-toggle-btn .fa-sun { display: block; } html.dark .theme-toggle-btn .fa-moon { display: none; }

        .user-role-badge {
            display: inline-flex; align-items: center; gap: 0.5rem;
            padding: 0.3rem 0.8rem; background-color: var(--surface-2);
            border-radius: 50px; font-size: 0.8rem; font-weight: 600; color: var(--brass);
        }
        html.dark .user-role-badge { color: #ffffff; }
        .logout-btn {
            background: none; border: none; color: var(--text-dim); cursor: pointer;
            font-size: 0.9rem; font-weight: 500; display: flex; align-items: center; gap: 0.5rem;
            padding: 0.5rem; border-radius: 999px; transition: all 0.2s ease;
        }
        .logout-btn:hover { color: var(--seal); background-color: var(--surface-2); }
        .main-content { padding: 2rem; overflow-y: auto; flex-grow: 1; min-width: 0; }
        .card {
            background-color: var(--surface); border-radius: var(--radius);
            box-shadow: var(--shadow); border: 1px solid var(--line);
            margin-bottom: 2rem; overflow: hidden; transition: background-color 0.3s;
        }
        .card-header {
            padding: 1rem 1.5rem; border-bottom: 1px solid var(--line);
            display: flex; justify-content: space-between; align-items: center;
        }
        .card-title { font-family: var(--font-display); font-size: 1.25rem; font-weight: 600; display: flex; align-items: center; gap: 0.75rem; }
        .card-title i { color: var(--brass); }
        .card-body { padding: 1.5rem; }

        .query-examples-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; }
        .example-column h4 { margin-bottom: 0.75rem; font-size: 1rem; font-weight:600; color: var(--text); border-bottom: 2px solid var(--line); padding-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; }
        .example-column h4 i { color: var(--text-dim); }
        .example-list { list-style: none; max-height: 250px; overflow-y: auto; border: 1px solid var(--line); border-radius: var(--radius-sm); padding: 0.5rem; background-color: var(--surface-2); }
        .example-list li { margin-bottom: 0.25rem; }
        .example-list li a, .example-list li div {
            display: block; padding: 0.5rem 0.75rem; border-radius: var(--radius-sm); text-decoration: none;
            font-size: 0.85rem; color: var(--text-dim); transition: all 0.2s ease; cursor: pointer; font-family: var(--font-mono);
        }
        .example-list li a:hover, .example-list li div:hover { background-color: var(--surface); color: var(--brass); }
        .example-list li div.active-table { background-color: var(--brass); color: #1a1206; }
        .example-list .note {
            font-size: 0.8rem; color: var(--text-dim); margin-top: 0.5rem; padding: 0.6rem;
            background-color: var(--surface);
            border-radius: var(--radius-sm); line-height: 1.4; font-family: var(--font-body);
        }
        .example-list .note code { background-color: var(--bg); padding: 2px 5px; border-radius: 4px; font-family: var(--font-mono); }

        #sqlQueryInput {
            width: 100%; min-height: 160px; padding: 0.75rem 1rem; font-size: 0.95rem;
            background-color: var(--surface-2); border: 1px solid var(--line-strong); border-radius: var(--radius-sm);
            color: var(--text); transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.3s;
            font-family: var(--font-mono); resize: vertical; margin-bottom: 1rem;
        }
        #sqlQueryInput:focus { outline: none; border-color: var(--brass); box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent); }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;
            padding: 0.6rem 1.2rem; font-size: 0.9rem; font-weight: 700;
            border-radius: 999px; cursor: pointer; text-decoration: none;
            transition: transform 0.12s ease, filter 0.15s ease;
            white-space: nowrap; user-select: none; border: 1px solid transparent;
            font-family: var(--font-body);
        }
        .btn:hover { filter: brightness(1.08); }
        .btn:active { transform: scale(0.97); }
        .btn-primary { background-color: var(--brass); color: #1a1206; border-color: var(--brass); }
        .btn-warning { background-color: var(--text-dim); color: #fff; border-color: var(--text-dim); }

        #sqlQueryResult { border: 1px solid var(--line); padding: 0.75rem; border-radius: var(--radius-sm); background-color: var(--surface-2); min-height: 120px; max-height: 60vh; overflow: auto; font-size: 0.85rem; margin-top: 1.5rem; }
        .sql-message { padding: 0.75rem 1rem; border-radius: var(--radius-sm); font-weight: 500; margin-bottom: 1rem; border: 1px solid transparent; }
        .sql-message.success { background-color: var(--ok); color: white; border-color: var(--ok); }
        .sql-message.error { background-color: var(--seal); color: white; border-color: var(--seal); }
        .loader-container { display: flex; justify-content: center; align-items: center; padding: 2rem; }
        .loader { border: 4px solid var(--line); border-top: 4px solid var(--brass); border-radius: 50%; width: 36px; height: 36px; animation: spin 1s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }

        .table-wrapper { overflow: auto; border: 1px solid var(--line); border-radius: var(--radius); }
        .data-table { border-collapse: collapse; width: 100%; }
        .data-table th, .data-table td { padding: 0.75rem 1rem; text-align: left; vertical-align: middle; white-space: nowrap; }
        .data-table th {
            background-color: var(--surface-2); font-weight: 600; color: var(--text-dim); text-transform: uppercase;
            font-size: 0.75rem; letter-spacing: 0.05em; border-bottom: 2px solid var(--line);
            position: sticky; top: -1px; z-index: 1; transition: background-color 0.3s;
            font-family: var(--font-mono);
        }
        .data-table tbody tr:hover { background-color: var(--surface-2); }
        .data-table td { border-bottom: 1px solid var(--line); font-family: var(--font-mono); font-size: 0.85rem; word-break: break-all; }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .data-table td i { font-style: normal; color: var(--text-dim); }

        .sidebar-overlay { display: none; } .sidebar-close-btn { display: none; }
        @media (max-width: 1024px) {
            .sidebar { position: fixed; top: 0; left: 0; bottom: 0; transform: translateX(-100%); z-index: 1000; }
            .sidebar.open { transform: translateX(0); }
            .sidebar-overlay { display: block; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999; opacity: 0; visibility: hidden; transition: opacity 0.3s ease, visibility 0.3s; }
            .sidebar-overlay.open { opacity: 1; visibility: visible; }
            .menu-toggle { display: block; }
            .main-wrapper { width: 100%; }
            .sidebar-close-btn { display: block; position: absolute; top: 1.25rem; right: 1.25rem; background: none; border: none; color: var(--text-dim); font-size: 1.5rem; cursor: pointer; transition: color 0.2s; }
        }
        @media (max-width: 768px) {
            .main-content { padding: 1rem; }
            .header-title { display: none; }
            .header-right { gap: 0.5rem; }
            .card-body { padding: 1rem; }
            .query-examples-container { grid-template-columns: 1fr; }
        }
        ::-webkit-scrollbar{width:10px;height:10px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background-color:rgba(120,120,120,0.4);border-radius:10px;border:2px solid transparent;background-clip:content-box;transition:background-color .2s ease-out}::-webkit-scrollbar-thumb:hover{background-color:rgba(100,100,100,0.7)}html.dark ::-webkit-scrollbar-thumb{background-color:rgba(255,255,255,0.2)}html.dark ::-webkit-scrollbar-thumb:hover{background-color:rgba(255,255,255,0.4)}*{scrollbar-width:thin;scrollbar-color:rgba(120,120,120,0.7) transparent}html.dark *{scrollbar-color:rgba(255,255,255,0.4) transparent}
    </style>
    <script>
        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark') {
                document.documentElement.classList.add('dark');
                document.documentElement.classList.remove('light');
            } else {
                document.documentElement.classList.add('light');
                document.documentElement.classList.remove('dark');
            }
        })();
    </script>
</head>
<body class="light">

<div id="app-container" class="app-container">
    <div class="sidebar-overlay" id="sidebar-overlay"></div>
    <aside class="sidebar" id="sidebar">
        <button class="sidebar-close-btn" id="sidebar-close-btn"><i class="fas fa-times"></i></button>
        <div class="sidebar-header">
            <a href="adminpaneli.php" class="logo">NiceShare</a>
        </div>
        <div class="sidebar-nav">
            <div class="nav-section-title">Menü</div>
            <ul class="sidebar-menu">
                <?php if ($can_edit): ?>
                    <li><a href="kullanicilariyonet.php"><i class="fas fa-users-cog"></i> Kullanıcı Yönetimi</a></li>
                    <li><a href="mesajlari_yonet.php"><i class="fas fa-envelope"></i> Gelen Kutusu</a></li>
                <?php endif; ?>
                <?php if ($is_god): ?>
                    <li><a href="toplusil.php"><i class="fas fa-trash"></i> Toplu Silici</a></li>
				 	<li><a href="cmd.php"><i class="fas fa-terminal"></i> CMD</a></li>
                <?php endif; ?>
                <li><a href="dosya.php"><i class="fas fa-folder-open"></i> Dosyalar</a></li>
                 <?php if ($can_edit): ?>
                    <li><a href="sql_sorgu.php" class="active"><i class="fas fa-terminal"></i> SQL Sorgusu</a></li>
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
                <h1 class="header-title">SQL Sorgu Arayüzü</h1>
            </div>
            <div class="header-right">
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir">
                    <i class="fas fa-moon"></i><i class="fas fa-sun"></i>
                </button>
                <span class="user-role-badge">
                    <?php switch ($user_role) {
                        case "admin":
                            echo '<i class="fas fa-user-shield"></i> Yönetici';
                            break;
                        case "god":
                            echo '<i class="fas fa-code"></i> Geliştirici';
                            break;
                    } ?>
                </span>
                <a href="admin.php?logout=1" class="logout-btn" title="Çıkış Yap"><i class="fas fa-sign-out-alt"></i> Çıkış</a>
            </div>
        </header>

        <main class="main-content">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-info-circle"></i> Yardımcı Bilgiler ve Tablolar</h2>
                </div>
                <div class="card-body">
                   <div class="query-examples-container">
                        <div class="example-column">
                            <h4><i class="fas fa-table"></i> Veritabanı Tabloları</h4>
                            <?php if (!empty($tables_list_for_examples)): ?>
                                <ul class="example-list" id="tableListForQuery">
                                <?php foreach (
                                    $tables_list_for_examples
                                    as $tbl_name
                                ): ?>
                                    <li><div data-table="<?php echo htmlspecialchars(
                                        $tbl_name,
                                    ); ?>"><?php echo htmlspecialchars(
    $tbl_name,
); ?></div></li>
                                <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p style="padding: 1rem; text-align: center; color: var(--text-muted);">Veritabanında tablo bulunamadı.</p>
                            <?php endif; ?>
                        </div>
                        <div class="example-column">
                            <h4><i class="fas fa-bolt"></i> Hızlı Sorgu Örnekleri</h4>
                            <ul class="example-list" id="exampleQueries"></ul>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-keyboard"></i> SQL Sorgu Editörü</h2>
                </div>
                <div class="card-body">
                    <textarea id="sqlQueryInput" placeholder="SQL sorgunuzu buraya yazın...&#10;ÖRNEK: SELECT * FROM kullanicilar LIMIT 10;"></textarea>
                    <div>
                        <button type="button" id="executeSqlQueryBtn" class="btn btn-primary"><i class="fas fa-play"></i> Sorguyu Çalıştır</button>
                        <button type="button" id="clearSqlQueryBtn" class="btn btn-warning"><i class="fas fa-eraser"></i> Temizle</button>
                    </div>
                    <div id="sqlQueryResult">
                        <p style="text-align:center; color: var(--text-muted); padding: 2rem 0;">Sorgu sonuçları burada gösterilecektir.</p>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const phpTableSchemas = <?php echo json_encode($table_schemas_for_js); ?>;
    const TABLO_ADI_YERI = '`TABLO_ADI`';

    const executeBtn = document.getElementById('executeSqlQueryBtn');
    const clearBtn = document.getElementById('clearSqlQueryBtn');
    const queryInput = document.getElementById('sqlQueryInput');
    const queryResult = document.getElementById('sqlQueryResult');
    const tableListItems = document.querySelectorAll('#tableListForQuery li div');

    function createQueryLink(text, query) {
        const listItem = document.createElement('li');
        const link = document.createElement('a');
        link.href = '#';
        link.dataset.query = query;
        link.textContent = text;
        link.addEventListener('click', (e) => {
            e.preventDefault();
            queryInput.value = query;
            queryInput.focus();
            queryInput.scrollTop = 0;
        });
        listItem.appendChild(link);
        return listItem;
    }

    function updateExampleQueries(tableName) {
        const exampleList = document.getElementById('exampleQueries');
        exampleList.innerHTML = '';

        const pkValuePlaceholder = '1';
        const textValuePlaceholder = "'değer'";

        if (tableName) {
            exampleList.appendChild(createQueryLink(`SELECT * FROM \`${tableName}\` LIMIT 10`, `SELECT * FROM \`${tableName}\` LIMIT 10;`));
            exampleList.appendChild(createQueryLink(`DESCRIBE \`${tableName}\``, `DESCRIBE \`${tableName}\`;`));
            exampleList.appendChild(createQueryLink(`COUNT(*) FROM \`${tableName}\``, `SELECT COUNT(*) AS toplam_kayit FROM \`${tableName}\`;`));
            exampleList.appendChild(createQueryLink(`SELECT DISTINCT \`${tableName}\``, `SELECT DISTINCT * FROM \`${tableName}\` LIMIT 10;`));
            exampleList.appendChild(createQueryLink(`UPDATE \`${tableName}\``, `UPDATE \`${tableName}\` SET ayar_degeri = '0' WHERE ayar_anahtari = 'bakim_modu_aktif';`));
            exampleList.appendChild(createQueryLink(`INSERT INTO \`${tableName}\``, `INSERT INTO \`${tableName}\` (ayar_anahtari, ayar_degeri) VALUES ('yeni_anahtar', 'deger');`));
            exampleList.appendChild(createQueryLink(`DELETE FROM \`${tableName}\``, `DELETE FROM \`${tableName}\` WHERE ayar_anahtari = 'silinecek_anahtar';`));
            exampleList.appendChild(createQueryLink(`ORDER BY \`${tableName}\``, `SELECT * FROM \`${tableName}\` ORDER BY ayar_anahtari DESC LIMIT 10;`));
            exampleList.appendChild(createQueryLink(`LIKE (Arama) \`${tableName}\``, `SELECT * FROM \`${tableName}\` WHERE ayar_anahtari LIKE '%bakim%';`));
            exampleList.appendChild(createQueryLink(`TRUNCATE \`${tableName}\``, `TRUNCATE TABLE \`${tableName}\`;`));

            let pkColumn = 'id';
            if (phpTableSchemas[tableName] && phpTableSchemas[tableName].length > 0) {
                pkColumn = phpTableSchemas[tableName][0];
            }
            exampleList.appendChild(createQueryLink(`SELECT ... WHERE \`${pkColumn}\` = ?`, `SELECT * FROM \`${tableName}\` WHERE \`${pkColumn}\` = ${pkValuePlaceholder};`));

            if (tableName === 'dosyalar' && phpTableSchemas.dosyalar) {
                if (phpTableSchemas.dosyalar.includes('korumali_mi')) {
                    exampleList.appendChild(createQueryLink(`Korumalı dosyalar`, `SELECT dosya_id, orjinal_ad FROM \`dosyalar\` WHERE \`korumali_mi\` = 1 LIMIT 10;`));
                }
                if (phpTableSchemas.dosyalar.includes('yuklenme_zamani')) {
                    exampleList.appendChild(createQueryLink(`Son yüklenenler`, `SELECT dosya_id, orjinal_ad FROM \`dosyalar\` ORDER BY \`yuklenme_zamani\` DESC LIMIT 5;`));
                }
            } else if (tableName === 'metinler' && phpTableSchemas.metinler) {
                if (phpTableSchemas.metinler.includes('goruntulenme_sayisi')) {
                    exampleList.appendChild(createQueryLink(`En çok görüntülenenler`, `SELECT metin_id, goruntulenme_sayisi FROM \`metinler\` ORDER BY \`goruntulenme_sayisi\` DESC LIMIT 5;`));
                }
            } else if (tableName === 'alintilar' && phpTableSchemas.alintilar) {
                exampleList.appendChild(createQueryLink(`İçerikte arama`, `SELECT id, icerik FROM \`alintilar\` WHERE \`icerik\` LIKE '%aranan_kelime%' LIMIT 10;`));
            }

            const noteItem = document.createElement('li');
            noteItem.className = 'note';
            noteItem.innerHTML = `<strong>İpucu:</strong> Sorgulardaki <code>${pkValuePlaceholder}</code>, <code>'aranan_kelime'</code> gibi yer tutucuları kendi değerlerinizle değiştirmeyi unutmayın.`;
            exampleList.appendChild(noteItem);

        } else {
            exampleList.appendChild(createQueryLink('Tüm tabloları listele', 'SHOW TABLES;'));
            exampleList.appendChild(createQueryLink('Tablo yapısını göster', `DESCRIBE ${TABLO_ADI_YERI};`));
            exampleList.appendChild(createQueryLink('Tablodan veri çek', `SELECT * FROM ${TABLO_ADI_YERI} LIMIT 10;`));

            const infoItem = document.createElement('li');
            infoItem.className = 'note';
            infoItem.innerHTML = `Soldaki listeden bir tablo seçerek o tabloya özel sorgu örneklerini görebilirsiniz. <code>${TABLO_ADI_YERI}</code> yerine tablo adı yazın.`;
            exampleList.appendChild(infoItem);
        }
    }

    updateExampleQueries(null);

    if (executeBtn) {
        executeBtn.addEventListener('click', () => {
            const query = queryInput.value.trim();
            if (!query) {
                queryResult.innerHTML = '<div class="sql-message error">Lütfen bir SQL sorgusu girin.</div>';
                return;
            }
            queryResult.innerHTML = '<div class="loader-container"><div class="loader"></div></div>';
            const formData = new FormData();
            formData.append('sql_query_action', 'true');
            formData.append('query', query);

            fetch(window.location.href, { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                let html = '';
                if (data.status === 'success') {
                    if (data.type === 'select') {
                        html += '<div class="sql-message success">' + data.rows_affected + ' satır bulundu.</div>';
                        if (data.data && data.data.length > 0) {
                            html += '<div class="table-wrapper"><table class="data-table"><thead><tr>';
                            data.headers.forEach(header => { html += '<th>' + header + '</th>'; });
                            html += '</tr></thead><tbody>';
                            data.data.forEach(row => {
                                html += '<tr>';
                                data.headers.forEach(headerName => {
                                     html += '<td>' + (row[headerName] !== null ? row[headerName] : '<i>NULL</i>') + '</td>';
                                });
                                html += '</tr>';
                            });
                            html += '</tbody></table></div>';
                        } else {
                             html += '<p style="text-align:center; padding: 1rem;">Sorgu başarılı, ancak sonuç kümesi boş.</p>';
                        }
                    } else if (data.type === 'action') {
                        html += '<div class="sql-message success">' + (data.message || 'Sorgu başarıyla çalıştırıldı.') + '</div>';
                        if (typeof data.rows_affected !== 'undefined') {
                            html += '<p style="margin-left:5px; font-weight:500;">Etkilenen satır sayısı: ' + data.rows_affected + '</p>';
                        }
                         if (data.refresh_tables) {
                            html += '<p style="margin-top:0.5rem; font-weight:bold; color:var(--warning-color);">Tablo listesi değişmiş olabilir. Sayfayı yenileyerek güncel listeyi görebilirsiniz.</p>';
                        }
                    }
                } else {
                    html = '<div class="sql-message error">Hata: ' + (data.message || 'Bilinmeyen bir hata oluştu.') + '</div>';
                }
                queryResult.innerHTML = html;
            })
            .catch(error => {
                queryResult.innerHTML = '<div class="sql-message error">İstek sırasında bir ağ hatası oluştu: ' + error + '</div>';
            });
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            queryInput.value = '';
            queryResult.innerHTML = '<p style="text-align:center; color: var(--text-muted); padding: 2rem 0;">Sorgu sonuçları burada gösterilecektir.</p>';
            queryInput.focus();
        });
    }

    tableListItems.forEach(item => {
        item.addEventListener('click', () => {
            tableListItems.forEach(i => i.classList.remove('active-table'));
            item.classList.add('active-table');
            const tableName = item.dataset.table;
            updateExampleQueries(tableName);

            const currentQuery = queryInput.value.trim();
            if (currentQuery === '' || currentQuery.includes(TABLO_ADI_YERI)) {
                queryInput.value = `SELECT * FROM \`${tableName}\` LIMIT 10;`;
            }
            queryInput.focus();
        });
    });

    queryInput.addEventListener('keydown', function(e) {
        if (e.key === 'Tab' && !e.shiftKey && !e.ctrlKey && !e.altKey) {
            e.preventDefault();
            const start = this.selectionStart;
            const end = this.selectionEnd;
            this.value = this.value.substring(0, start) + "  " + this.value.substring(end);
            this.selectionStart = this.selectionEnd = start + 2;
        }
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
             e.preventDefault();
             executeBtn.click();
        }
    });

    const menuToggle = document.getElementById('menu-toggle'), sidebar = document.getElementById('sidebar'), overlay = document.getElementById('sidebar-overlay'), closeBtn = document.getElementById('sidebar-close-btn');
    const openSidebar = () => { sidebar.classList.add('open'); overlay.classList.add('open'); };
    const closeSidebar = () => { sidebar.classList.remove('open'); overlay.classList.remove('open'); };
    if(menuToggle && sidebar && overlay && closeBtn) {
        menuToggle.addEventListener('click', openSidebar);
        overlay.addEventListener('click', closeSidebar);
        closeBtn.addEventListener('click', closeSidebar);
    }

    document.getElementById('theme-toggle').addEventListener('click', () => {
        const htmlEl = document.documentElement;
        if (htmlEl.classList.contains('dark')) {
            htmlEl.classList.replace('dark', 'light');
            localStorage.setItem('theme', 'light');
        } else {
            htmlEl.classList.replace('light', 'dark');
            localStorage.setItem('theme', 'dark');
        }
    });
});
</script>
</body>
</html>
