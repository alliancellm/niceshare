<?php
session_start();
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../app/database.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: /admin.php");
    exit;
}

// ==========================================
// YENİ YETKİ (RBAC) KONTROLÜ BAŞLANGICI
// ==========================================
$user_role = isset($_SESSION["user_role"]) ? $_SESSION["user_role"] : "admin";
$username = isset($_SESSION["username"]) ? $_SESSION["username"] : "Yetkili";
$is_god = ($user_role === "developer"); 

$allowed_pages = $_SESSION["allowed_pages"] ?? [];
$allowed_tables = $_SESSION["allowed_tables"] ?? [];

function can_access_table($table_name) {
    global $is_god, $allowed_tables;
    return $is_god || in_array('ALL', $allowed_tables) || in_array($table_name, $allowed_tables);
}

// DÜZENLEME YETKİSİ KONTROLÜ
$can_edit = $is_god || (isset($_SESSION["can_edit"]) && $_SESSION["can_edit"] == 1);
if (!$can_edit) {
    header("Location: adminpaneli.php");
    $_SESSION['toast_message'] = "Kayıt düzenleme yetkiniz yok.";
    $_SESSION['toast_type'] = "danger";
    exit;
}
// ==========================================

$table = isset($_GET['table']) ? filter_var($_GET['table'], FILTER_SANITIZE_STRING) : '';
$id = isset($_GET['id']) ? $_GET['id'] : '';
$id_field = isset($_GET['id_field']) ? filter_var($_GET['id_field'], FILTER_SANITIZE_STRING) : '';

if (empty($table) || empty($id) || empty($id_field)) {
    header("Location: adminpaneli.php");
    $_SESSION['toast_message'] = "Gerekli parametreler eksik.";
    $_SESSION['toast_type'] = "danger";
    exit;
}

// TABLOYA GİRİŞ İZNİ VAR MI?
if (!can_access_table($table)) {
    header("Location: adminpaneli.php");
    $_SESSION['toast_message'] = "Bu tabloyu düzenleme yetkiniz yok.";
    $_SESSION['toast_type'] = "danger";
    exit;
}

$conn = connectToDatabase();

$structure_query = "DESCRIBE `" . $conn->real_escape_string($table) . "`";
$structure_result = $conn->query($structure_query);
$columns = [];

if ($structure_result && $structure_result->num_rows > 0) {
    while ($column = $structure_result->fetch_assoc()) {
        $columns[] = $column;
    }
} else {
    header("Location: adminpaneli.php");
    $_SESSION['toast_message'] = "Tablo bulunamadı: " . htmlspecialchars($table);
    $_SESSION['toast_type'] = "danger";
    exit;
}

$record = [];
$success_message = '';
$error_message = '';

$query = "SELECT * FROM `" . $conn->real_escape_string($table) . "` WHERE `" . $conn->real_escape_string($id_field) . "` = ?";
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $record = $result->fetch_assoc();
    } else {
        header("Location: adminpaneli.php?table=".urlencode($table));
        $_SESSION['toast_message'] = "Kayıt bulunamadı!";
        $_SESSION['toast_type'] = "danger";
        exit;
    }
    $stmt->close();
} else {
    $error_message = "Sorgu hazırlanamadı: " . $conn->error;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['_csrf_token']) || !isset($_SESSION['_csrf_token']) || !hash_equals($_SESSION['_csrf_token'], $_POST['_csrf_token'])) {
        $error_message = "Geçersiz veya süresi dolmuş form isteği. Lütfen tekrar deneyin.";
    } else {
        unset($_SESSION['_csrf_token']);

        $param_types_update = ""; 
        $param_values_update = [];
        $set_clause_update = "";

        foreach ($columns as $column) {
            $field_name = $column['Field'];
            if ($field_name === $id_field) continue;

            if (isset($_POST[$field_name]) || $column['Type'] === 'tinyint(1)') {
                $value = isset($_POST[$field_name]) ? $_POST[$field_name] : '0';

                if ($value === '' && strtoupper($column['Null']) === 'YES') {
                    $value = null;
                }
                
                if (strpos($column['Type'], 'datetime') !== false || strpos($column['Type'], 'timestamp') !== false) {
                    if (!empty($value)) {
                        try {
                           $date = new DateTime($value);
                           $value = $date->format('Y-m-d H:i:s');
                        } catch (Exception $e) { 
                            $value = null; 
                        }
                    }
                }

                $set_clause_update .= "`$field_name` = ?, ";
                $param_values_update[] = $value;
                $param_types_update .= "s";
            }
        }
        
        if (!empty($set_clause_update)) {
            $set_clause_update = rtrim($set_clause_update, ", ");
            $query = "UPDATE `" . $conn->real_escape_string($table) . "` SET $set_clause_update WHERE `" . $conn->real_escape_string($id_field) . "` = ?";
            $param_values_update[] = $id; 
            $param_types_update .= "s"; 
            
            $stmt = $conn->prepare($query);
            if ($stmt) {
                $stmt->bind_param($param_types_update, ...$param_values_update);
                if ($stmt->execute()) {
                    $success_message = "Kayıt başarıyla güncellendi!";
                    
                    $reload_query = "SELECT * FROM `" . $conn->real_escape_string($table) . "` WHERE `" . $conn->real_escape_string($id_field) . "` = ?";
                    $stmt_reload = $conn->prepare($reload_query);
                    if($stmt_reload) {
                        $stmt_reload->bind_param("s", $id);
                        $stmt_reload->execute();
                        $result_reload = $stmt_reload->get_result();
                        if ($result_reload->num_rows > 0) $record = $result_reload->fetch_assoc();
                        $stmt_reload->close();
                    }
                } else {
                    $error_message = "Kayıt güncellenirken hata: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $error_message = "Sorgu hazırlanamadı (UPDATE): " . $conn->error;
            }
        }
    }
}

$_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

$tables_query = "SHOW TABLES";
$tables_result = $conn->query($tables_query);
$all_tables = [];
if ($tables_result && $tables_result->num_rows > 0) {
    while ($table_row = $tables_result->fetch_row()) {
        $all_tables[] = $table_row[0];
    }
}
$is_god = ($user_role === 'god');
$tables = [];
foreach ($all_tables as $table_name) {
    if (can_access_table($table_name)) {
        $tables[] = $table_name;
    }
}

$translations_php = ["files" => "Yüklenen Dosyalar", "texts" => "Metin İçerikleri", "users" => "Kullanıcılar", "ayarlar" => "Site Ayarları", "security_logs" => "Güvenlik Kayıtları"];
function translate_column_name($column_name, $translations) {
    return $translations[strtolower($column_name)] ?? ucwords(str_replace('_', ' ', $column_name));
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kaydı Düzenle - <?php echo htmlspecialchars($table); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Exo+2:wght@800&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: #4f46e5; --primary-hover: #4338ca; --primary-light: #eef2ff; --secondary-color: #10b981; --danger-color: #ef4444; --text-color: #1f2937; --text-muted: #6b7280; --bg-color: #f9fafb; --sidebar-bg: #ffffff; --card-bg: #ffffff; --border-color: #e5e7eb; --shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); --border-radius: 0.75rem; }
        html.dark { --text-color: #f9fafb; --text-muted: #9ca3af; --bg-color: #111827; --sidebar-bg: #1f2937; --card-bg: #1f2937; --border-color: #374151; --primary-light: #312e81; }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; background-color: var(--bg-color); color: var(--text-color); }
        .app-container { display: flex; min-height: 100vh; }
        .sidebar { width: 260px; background-color: var(--sidebar-bg); border-right: 1px solid var(--border-color); display: flex; flex-direction: column; flex-shrink: 0; }
        .sidebar-header { padding: 1.5rem; border-bottom: 1px solid var(--border-color); text-align: center; }
        .sidebar .logo { font-family: 'Exo 2', sans-serif; font-size: 2rem; font-weight: 800; color: var(--primary-color); text-decoration: none; }
        .sidebar-nav { flex-grow: 1; overflow-y: auto; padding: 1rem; }
        .nav-section-title { padding: 0.5rem 0.75rem; margin-top: 1rem; font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; }
        .sidebar-menu { list-style: none; }
        .sidebar-menu li a { display: flex; align-items: center; gap: 0.8rem; padding: 0.7rem 0.9rem; border-radius: 0.5rem; color: var(--text-muted); text-decoration: none; font-weight: 500; margin: 0.25rem 0; }
        .sidebar-menu li a:hover { color: #fff; background-color: var(--primary-color); }
        .sidebar-menu li a.active { background-color: var(--primary-light); color: var(--primary-color); font-weight: 600; }
        .main-wrapper { display: flex; flex-direction: column; flex-grow: 1; width: calc(100% - 260px); }
        .main-header { background-color: var(--card-bg); border-bottom: 1px solid var(--border-color); padding: 0.8rem 1.5rem; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 100; height: 65px; }
        .header-title { font-size: 1.5rem; font-weight: 600; }
        .header-right { display: flex; align-items: center; gap: 1rem; }
        .theme-toggle-btn { background: none; border: 1px solid var(--border-color); color: var(--text-muted); cursor: pointer; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
        .theme-toggle-btn .fa-sun { display: none; }
        html.dark .theme-toggle-btn .fa-sun { display: block; }
        html.dark .theme-toggle-btn .fa-moon { display: none; }
        .user-profile-badge { display: inline-flex; align-items: center; background-color: var(--primary-light); padding: 0.3rem 0.4rem 0.3rem 1rem; border-radius: 50px; }
        .logout-btn { background: none; border: none; color: var(--text-muted); cursor: pointer; display: flex; align-items: center; gap: 0.5rem; }
        .main-content { padding: 2rem; }
        .card { background-color: var(--card-bg); border-radius: var(--border-radius); box-shadow: var(--shadow); border: 1px solid var(--border-color); margin-bottom: 2rem; }
        .card-header { padding: 1rem 1.5rem; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; }
        .card-title { font-size: 1.25rem; font-weight: 600; display: flex; align-items: center; gap: 0.75rem; }
        .card-body { padding: 1.5rem; }
        .form-group { margin-bottom: 1.5rem; }
        .form-label { display: block; margin-bottom: 0.5rem; font-weight: 500; color: var(--text-muted); font-size: 0.9rem; }
        .input-field, textarea.input-field, .select-field { width: 100%; padding: 0.75rem 1rem; background-color: var(--bg-color); border: 1px solid var(--border-color); border-radius: 0.5rem; color: var(--text-color); }
        .input-field:focus, textarea.input-field:focus, .select-field:focus { outline: none; border-color: var(--primary-color); box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-color) 20%, transparent); }
        .input-field[readonly] { cursor: not-allowed; }
        textarea.input-field { min-height: 120px; }
        .form-actions { display: flex; gap: 1rem; margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--border-color); }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.6rem 1.2rem; font-size: 0.9rem; font-weight: 600; border-radius: 0.5rem; cursor: pointer; text-decoration: none; border: 1px solid transparent; }
        .btn-primary { background-color: var(--primary-color); color: white; }
        .btn-danger-outline { color: var(--danger-color); border-color: var(--danger-color); }
        .badge { display: inline-flex; align-items:center; gap:0.25rem; padding: 0.25rem 0.6rem; font-size: 0.75rem; font-weight: 600; border-radius: 50px; }
        .badge-primary { background-color: #e0e7ff; color: #3730a3; }
        .badge-warning { background-color: #fef3c7; color: #92400e; }
        .alert { padding: 1rem; margin-bottom: 1.5rem; border-radius: 0.5rem; display: flex; align-items: center; gap: 0.75rem; border: 1px solid; }
        .alert-success { background-color: #dcfce7; border-color: #86efac; color: #166534; }
        .alert-danger { background-color: #fee2e2; border-color: #fca5a5; color: #991b1b; }
    </style>
    <script>
        (function() {
            if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');
        })();
    </script>
</head>
<body>
<div class="app-container">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="adminpaneli.php" class="logo">NiceShare</a>
        </div>
        <div class="sidebar-nav">
            <div class="nav-section-title">Veritabanı Tabloları</div>
            <ul class="sidebar-menu">
                <?php foreach ($tables as $table_item): ?>
                    <li>
                        <a href="adminpaneli.php?table=<?php echo htmlspecialchars($table_item); ?>" class="<?php echo ($table === $table_item) ? "active" : ""; ?>">
                            <i class="fas fa-table"></i>
                            <?php echo htmlspecialchars(translate_column_name($table_item, $translations_php)); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </aside>
    
    <div class="main-wrapper">
        <header class="main-header">
            <h1 class="header-title">Kaydı Düzenle</h1>
            <div class="header-right">
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir"><i class="fas fa-moon"></i><i class="fas fa-sun"></i></button>
                <div class="user-profile-badge">
                    <div style="display: flex; flex-direction: column; line-height: 1.2; margin-right: 0.8rem; text-align: right;">
                        <span style="font-size: 0.85rem; font-weight: 700; color: var(--text-color);"><?php echo htmlspecialchars(strtoupper($username)); ?></span>
                        <span style="font-size: 0.7rem; font-weight: 600; color: var(--primary-color);"><?php echo $is_god ? 'GELİŞTİRİCİ' : 'YETKİLİ'; ?></span>
                    </div>
                    <div style="width: 34px; height: 34px; border-radius: 50%; background: var(--primary-color); color: white; display: flex; align-items: center; justify-content: center; font-weight: bold;">
                        <?php echo strtoupper(mb_substr($username, 0, 1, 'UTF-8')); ?>
                    </div>
                </div>
                <a href="adminpaneli.php?logout=1" class="logout-btn" title="Çıkış Yap"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </header>

        <main class="main-content">
            <?php if (!empty($success_message)): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <span><?php echo htmlspecialchars($success_message); ?></span></div><?php endif; ?>
            <?php if (!empty($error_message)): ?><div class="alert alert-danger"><i class="fas fa-exclamation-triangle"></i> <span><?php echo htmlspecialchars($error_message); ?></span></div><?php endif; ?>

            <div class="card">
                <div class="card-header"><h2 class="card-title"><i class="fas fa-edit"></i> <?php echo htmlspecialchars(translate_column_name($table, $translations_php)); ?> Formu</h2></div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="_csrf_token" value="<?php echo htmlspecialchars($_SESSION['_csrf_token']); ?>">
                        
                        <?php foreach ($columns as $column): 
                            $field_name = $column['Field'];
                            $is_readonly = ($field_name === $id_field || $column['Extra'] === 'auto_increment');
                            $value = $record[$field_name] ?? '';
                        ?>
                            <div class="form-group">
                                <label class="form-label" for="<?php echo $field_name; ?>">
                                    <?php echo htmlspecialchars(translate_column_name($field_name, [])); ?>
                                    <?php if ($column['Key'] === 'PRI'): ?><span class="badge badge-primary"><i class="fas fa-key"></i> PK</span><?php endif; ?>
                                    <?php if ($column['Extra'] === 'auto_increment'): ?><span class="badge badge-warning"><i class="fas fa-cogs"></i> A.I.</span><?php endif; ?>
                                </label>
                                
                                <?php if (strpos($column['Type'], 'text') !== false): ?>
                                    <textarea name="<?php echo $field_name; ?>" class="input-field" <?php if($is_readonly) echo 'readonly'; ?>><?php echo htmlspecialchars($value); ?></textarea>
                                <?php elseif (strpos($column['Type'], 'datetime') !== false || strpos($column['Type'], 'timestamp') !== false): ?>
                                    <input type="datetime-local" name="<?php echo $field_name; ?>" class="input-field" value="<?php echo !empty($value) ? (new DateTime($value))->format('Y-m-d\TH:i:s') : ''; ?>" <?php if($is_readonly) echo 'readonly'; ?>>
                                <?php elseif (strpos($column['Type'], 'tinyint(1)') !== false): ?>
                                    <select name="<?php echo $field_name; ?>" class="select-field" <?php if($is_readonly) echo 'disabled'; ?>>
                                        <option value="1" <?php if ($value == 1) echo 'selected'; ?>>Evet (1)</option>
                                        <option value="0" <?php if ($value == 0 && $value !== null) echo 'selected'; ?>>Hayır (0)</option>
                                    </select>
                                <?php else: ?>
                                    <input type="text" name="<?php echo $field_name; ?>" class="input-field" value="<?php echo htmlspecialchars($value); ?>" <?php if($is_readonly) echo 'readonly'; ?>>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Kaydet</button>
                            <a href="adminpaneli.php?table=<?php echo urlencode($table); ?>" class="btn btn-danger-outline"><i class="fas fa-times"></i> İptal</a>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", () => {
    document.getElementById('theme-toggle').addEventListener('click', () => {
        const html = document.documentElement;
        if (html.classList.contains('dark')) {
            html.classList.remove('dark');
            localStorage.setItem('theme', 'light');
        } else {
            html.classList.add('dark');
            localStorage.setItem('theme', 'dark');
        }
    });
});
</script>
</body>
</html>