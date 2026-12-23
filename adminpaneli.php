<?php
header("Content-Type: text/html; charset=utf-8");

require "prefix.php";

//1. yetki kontrolu
require "auth.php";
check_access(["admin", "god"]);

require_once "config.php";

$db_ayarlari = [
    "db1" => [
        "host" => DB_HOST,
        "user" => DB_USER,
        "pass" => DB_PASS,
        "name" => DB_NAME,
        "label" => "Ana Veritabanı",
    ],
];

// Veritabanı Seçimini İşle
if (isset($_GET["db_sec"])) {
    $secilen = $_GET["db_sec"];
    if (array_key_exists($secilen, $db_ayarlari)) {
        $_SESSION["secili_db"] = $secilen;
        unset($_SESSION["last_selected_table"]);
        header("Location: adminpaneli.php");
        exit();
    }
}

if (isset($_GET["db_temizle"])) {
    unset($_SESSION["secili_db"]);
    unset($_SESSION["last_selected_table"]);
    header("Location: adminpaneli.php");
    exit();
}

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
    header("Location: admin.php");
    exit();
}

$show_animation = false;
if (isset($_SESSION["show_welcome_animation"])) {
    $show_animation = true;
    unset($_SESSION["show_welcome_animation"]);
}

// ==========================================
// SEÇİLİ VERİTABANINA BAĞLANMA
// ==========================================
$conn = null;
$db_secildi_mi = isset($_SESSION["secili_db"]);

if ($db_secildi_mi) {
    $aktif_db = $db_ayarlari[$_SESSION["secili_db"]];
    $conn = new mysqli($aktif_db["host"], $aktif_db["user"], $aktif_db["pass"]);
    if ($conn->connect_error) {
        die("Sunucuya bağlanılamadı: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
    if (!$conn->select_db($aktif_db["name"])) {
        die("Veritabanı seçilemedi! Sunucu Hatası: " . $conn->error);
    }
}

// Ayarları Güncelleme (SADECE DÜZENLEME YETKİSİ OLANLAR YAPABİLİR)
if (
    $conn &&
    $can_edit &&
    isset($_POST["action"]) &&
    $_POST["action"] === "toggle_setting"
) {
    if (isset($_POST["setting_key"]) && isset($_POST["setting_status"])) {
        $ayar_anahtari = $_POST["setting_key"];
        $yeni_durum = $_POST["setting_status"] === "true" ? "1" : "0";

        if (
            $ayar_anahtari === "cloudflare_turnstile_enabled" ||
            $ayar_anahtari === "bakim_modu_aktif" ||
            $ayar_anahtari === "only_tr"
        ) {
            $guncelle_sorgusu = $conn->prepare(
                "UPDATE ayarlar SET ayar_degeri = ? WHERE ayar_anahtari = ?",
            );
            $guncelle_sorgusu->bind_param("ss", $yeni_durum, $ayar_anahtari);
            if ($guncelle_sorgusu->execute()) {
                echo json_encode(["success" => true]);
            } else {
                echo json_encode([
                    "success" => false,
                    "message" => "Ayar güncellenemedi.",
                ]);
            }
            $guncelle_sorgusu->close();
        } else {
            echo json_encode([
                "success" => false,
                "message" => "Geçersiz ayar anahtarı.",
            ]);
        }
        $conn->close();
        exit();
    }
}

// SOHBET YÖNETİMİ POST İŞLEMLERİ
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    header("Content-Type: application/json");
    $action = $_POST["action"];

    try {
        if ($action === "change_password") {
            $user_id = (int) $_POST["user_id"];
            $new_pass = $_POST["new_password"];
            $hash = password_hash($new_pass, PASSWORD_BCRYPT);
            $stmt = $conn->prepare(
                "UPDATE chat_users SET password = ? WHERE id = ?",
            );
            $stmt->execute([$hash, $user_id]);
            exit(
                json_encode([
                    "status" => "success",
                    "msg" => "Şifre başarıyla güncellendi.",
                ])
            );
        }

        if ($action === "unban_user") {
            $user_id = (int) $_POST["user_id"];
            $conn
                ->prepare(
                    "UPDATE chat_users SET banned_until = NULL WHERE id = ?",
                )
                ->execute([$user_id]);
            exit(
                json_encode([
                    "status" => "success",
                    "msg" => "Kullanıcının banı kaldırıldı.",
                ])
            );
        }

        if ($action === "delete_user") {
            $user_id = (int) $_POST["user_id"];
            $conn
                ->prepare("DELETE FROM chat_users WHERE id = ?")
                ->execute([$user_id]);
            $conn
                ->prepare(
                    "DELETE FROM chat_public_messages WHERE sender_id = ?",
                )
                ->execute([$user_id]);
            $conn
                ->prepare(
                    "DELETE FROM chat_private_messages WHERE sender_id = ? OR receiver_id = ?",
                )
                ->execute([$user_id, $user_id]);
            exit(
                json_encode([
                    "status" => "success",
                    "msg" => "Kullanıcı ve tüm verileri silindi.",
                ])
            );
        }

        if ($action === "delete_message") {
            $msg_id = (int) $_POST["msg_id"];
            $type = $_POST["msg_type"];
            $table =
                $type === "public"
                    ? "chat_public_messages"
                    : "chat_private_messages";
            $conn
                ->prepare("DELETE FROM {$table} WHERE id = ?")
                ->execute([$msg_id]);
            exit(
                json_encode(["status" => "success", "msg" => "Mesaj silindi."])
            );
        }

        if ($action === "send_as_user") {
            $sender_id = (int) $_POST["sender_id"];
            $receiver_id = (int) $_POST["receiver_id"];
            $message = trim($_POST["message"]);

            $message = htmlspecialchars($message, ENT_QUOTES, "UTF-8");
            $encrypted_message = encrypt_msg($message);

            if ($receiver_id === 0) {
                $conn
                    ->prepare(
                        "INSERT INTO chat_public_messages (sender_id, message) VALUES (?, ?)",
                    )
                    ->execute([$sender_id, $encrypted_message]);
            } else {
                $conn
                    ->prepare(
                        "INSERT INTO chat_private_messages (sender_id, receiver_id, message) VALUES (?, ?, ?)",
                    )
                    ->execute([$sender_id, $receiver_id, $encrypted_message]);
            }
            exit(
                json_encode([
                    "status" => "success",
                    "msg" =>
                        "Mesaj belirtilen kullanıcının ağzından gönderildi.",
                ])
            );
        }

        if ($action === "wipe_chat") {
            $conn->query("TRUNCATE TABLE chat_public_messages");
            $conn->query("TRUNCATE TABLE chat_private_messages");
            exit(
                json_encode([
                    "status" => "success",
                    "msg" => "Tüm sohbet geçmişi tamamen silindi!",
                ])
            );
        }
    } catch (Exception $e) {
        exit(
            json_encode([
                "status" => "error",
                "msg" => "Hata: " . $e->getMessage(),
            ])
        );
    }
}

// AES Şifreleme Fonksiyonları (Adminin kendi mesaj atması için)
function encrypt_msg($text)
{
    $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length("aes-256-cbc"));
    $encrypted = openssl_encrypt($text, "aes-256-cbc", SECRET_KEY, 0, $iv);
    return base64_encode($encrypted . "::" . $iv);
}

// Ayarları Çekme
$ayarlar = [];
$ayarlar_tablosu_var_mi = false;
if ($conn) {
    $check_table = $conn->query("SHOW TABLES LIKE 'ayarlar'");
    if ($check_table && $check_table->num_rows > 0) {
        $ayarlar_tablosu_var_mi = true;
        try {
            $ayar_sorgusu = $conn->query(
                "SELECT ayar_anahtari, ayar_degeri FROM ayarlar WHERE ayar_anahtari IN ('bakim_modu_aktif', 'cloudflare_turnstile_enabled', 'only_tr')",
            );
            if ($ayar_sorgusu) {
                while ($satir = $ayar_sorgusu->fetch_assoc()) {
                    $ayarlar[$satir["ayar_anahtari"]] = $satir["ayar_degeri"];
                }
            }
        } catch (Exception $e) {
        }
    }
}

$bakim_modu_mevcut_durum =
    isset($ayarlar["bakim_modu_aktif"]) && $ayarlar["bakim_modu_aktif"] == "1";
$cloudflare_mevcut_durum =
    isset($ayarlar["cloudflare_turnstile_enabled"]) &&
    $ayarlar["cloudflare_turnstile_enabled"] == "1";
$only_tr_mevcut_durum =
    isset($ayarlar["only_tr"]) && $ayarlar["only_tr"] == "1";

// SOHBET VERİLERİNİ ÇƏKME
$chat_users = [];
$chat_public_msgs = [];
$chat_ip_logs = [];

if ($conn) {
    // Tabloların var olup olmadığını kontrol et
    $check_chat_users = $conn->query("SHOW TABLES LIKE 'chat_users'");
    $check_chat_public = $conn->query(
        "SHOW TABLES LIKE 'chat_public_messages'",
    );
    $check_chat_logs = $conn->query("SHOW TABLES LIKE 'chat_ip_logs'");

    if ($check_chat_users && $check_chat_users->num_rows > 0) {
        $chat_users = $conn
            ->query(
                "SELECT *, IF(banned_until > NOW(), 1, 0) as is_banned FROM chat_users ORDER BY id DESC",
            )
            ->fetch_all(MYSQLI_ASSOC);
    }

    if ($check_chat_public && $check_chat_public->num_rows > 0) {
        $chat_public_msgs = $conn
            ->query(
                "SELECT m.id, m.sender_id, u.username, m.message, m.created_at FROM chat_public_messages m LEFT JOIN chat_users u ON m.sender_id = u.id ORDER BY m.id DESC LIMIT 100",
            )
            ->fetch_all(MYSQLI_ASSOC);
    }

    if ($check_chat_logs && $check_chat_logs->num_rows > 0) {
        $chat_ip_logs = $conn
            ->query("SELECT * FROM chat_ip_logs ORDER BY id DESC LIMIT 50")
            ->fetch_all(MYSQLI_ASSOC);
    }
}

// Tabloları Çekme
$all_tables = [];
$tables = [];
if ($conn) {
    $tables_result = $conn->query("SHOW TABLES");
    if ($tables_result && $tables_result->num_rows > 0) {
        while ($table_row = $tables_result->fetch_row()) {
            if (can_access_table($table_row[0])) {
                $tables[] = $table_row[0];
            }
        }
    }
}

$limit = 50;
$selected_table = isset($_GET["table"])
    ? filter_var($_GET["table"], FILTER_SANITIZE_STRING)
    : "";

if ($conn && empty($selected_table) && count($tables) > 0) {
    if (
        isset($_SESSION["last_selected_table"]) &&
        in_array($_SESSION["last_selected_table"], $tables)
    ) {
        $selected_table = $_SESSION["last_selected_table"];
    } else {
        $selected_table = $tables[0];
    }
}

if (!empty($selected_table)) {
    if (!can_access_table($selected_table)) {
        die("Bu tabloya erişim yetkiniz bulunmamaktadır.");
    }
    $_SESSION["last_selected_table"] = $selected_table;
}

$table_data = [];
$columns = [];
$primary_key_column = null;
$total_records = 0;
$page =
    isset($_GET["page"]) && is_numeric($_GET["page"]) ? (int) $_GET["page"] : 1;
$total_pages = 0;

if ($conn && !empty($selected_table) && in_array($selected_table, $tables)) {
    $structure_result = $conn->query(
        "DESCRIBE `" . $conn->real_escape_string($selected_table) . "`",
    );
    if ($structure_result) {
        while ($column = $structure_result->fetch_assoc()) {
            $columns[] = $column;
            if ($column["Key"] === "PRI" && $primary_key_column === null) {
                $primary_key_column = $column["Field"];
            }
        }
    }
    if ($primary_key_column === null && count($columns) > 0) {
        $primary_key_column = $columns[0]["Field"];
    }

    $count_result = $conn->query(
        "SELECT COUNT(*) as total FROM `" .
            $conn->real_escape_string($selected_table) .
            "`",
    );
    if ($count_result) {
        $total_records = $count_result->fetch_assoc()["total"];
    }

    $total_pages = ceil($total_records / $limit);
    if ($page > $total_pages && $total_pages > 0) {
        $page = $total_pages;
    }
    if ($page < 1) {
        $page = 1;
    }
    $offset = ($page - 1) * $limit;

    $sort_column_input = isset($_GET["sort"])
        ? filter_var($_GET["sort"], FILTER_SANITIZE_STRING)
        : null;
    $sort_order_input =
        isset($_GET["order"]) &&
        in_array(strtoupper($_GET["order"]), ["ASC", "DESC"])
            ? strtoupper($_GET["order"])
            : "ASC";

    $valid_column_names = array_map(function ($col) {
        return $col["Field"];
    }, $columns);

    $sort_column = $primary_key_column;
    if (
        $sort_column_input &&
        in_array($sort_column_input, $valid_column_names)
    ) {
        $sort_column = $sort_column_input;
    }
    $sort_order = $sort_order_input;

    $data_query =
        "SELECT * FROM `" . $conn->real_escape_string($selected_table) . "`";
    if ($sort_column) {
        $data_query .=
            " ORDER BY `" .
            $conn->real_escape_string($sort_column) .
            "` " .
            $conn->real_escape_string($sort_order);
    }
    $data_query .= " LIMIT " . $limit . " OFFSET " . $offset;

    $data_result = $conn->query($data_query);
    if ($data_result) {
        while ($row = $data_result->fetch_assoc()) {
            $table_data[] = $row;
        }
    }
}

// Silme İşlemi (SADECE SİLME YETKİSİ OLANLAR YAPABİLİR)
if (
    $conn &&
    $can_delete &&
    isset($_GET["delete"]) &&
    isset($_GET["id"]) &&
    isset($_GET["id_field"]) &&
    isset($_GET["table"])
) {
    $id_to_delete = $_GET["id"];
    $id_field_to_delete = filter_var($_GET["id_field"], FILTER_SANITIZE_STRING);
    $table_to_delete_from = filter_var($_GET["table"], FILTER_SANITIZE_STRING);

    if (
        in_array($table_to_delete_from, $tables) &&
        !empty($id_field_to_delete)
    ) {
        if ($table_to_delete_from === "files") {
            $stmtPath = $conn->prepare(
                "SELECT file_path FROM files WHERE `" .
                    $conn->real_escape_string($id_field_to_delete) .
                    "` = ?",
            );
            if ($stmtPath) {
                $stmtPath->bind_param("s", $id_to_delete);
                $stmtPath->execute();
                $pathResult = $stmtPath->get_result();
                if ($fileRow = $pathResult->fetch_assoc()) {
                    if (
                        !empty($fileRow["file_path"]) &&
                        file_exists($fileRow["file_path"]) &&
                        is_writable(dirname($fileRow["file_path"]))
                    ) {
                        @unlink($fileRow["file_path"]);
                    }
                }
                $stmtPath->close();
            }
        }

        $stmt = $conn->prepare(
            "DELETE FROM `" .
                $conn->real_escape_string($table_to_delete_from) .
                "` WHERE `" .
                $conn->real_escape_string($id_field_to_delete) .
                "` = ?",
        );
        if ($stmt) {
            $stmt->bind_param("s", $id_to_delete);
            if ($stmt->execute()) {
                $_SESSION["toast_message"] = "Kayıt başarıyla silindi.";
                $_SESSION["toast_type"] = "success";
            } else {
                $_SESSION["toast_message"] =
                    "Kayıt silinemedi: " . $stmt->error;
                $_SESSION["toast_type"] = "danger";
            }
            $stmt->close();
        }
    }
    header(
        "Location: adminpaneli.php?table=" . urlencode($table_to_delete_from),
    );
    exit();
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
    return ucwords(str_replace("_", " ", $column_name));
}

$toast_message = "";
if (isset($_SESSION["toast_message"])) {
    $toast_message = $_SESSION["toast_message"];
    $toast_type = $_SESSION["toast_type"] ?? "success";
    unset($_SESSION["toast_message"], $_SESSION["toast_type"]);
}

if ($conn) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yönetim Paneli</title>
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
        /* Ticket kart — sistemin imza bileşeni */
        .ticket{
          background: var(--surface);
          border: 1px solid var(--line);
          border-radius: var(--radius);
          box-shadow: var(--shadow);
        }

        /* Eyebrow etiket */
        .eyebrow{
          display:inline-flex; align-items:center; gap:8px;
          font-family:var(--font-mono); font-size:11px; letter-spacing:.14em;
          text-transform:uppercase; color:var(--brass); font-weight:600;
        }
        .eyebrow::before{ content:''; width:14px; height:1px; background:var(--brass); }

        /* Birincil buton */
        .btn-brass{
          font-family:var(--font-body); font-weight:700; font-size:13px;
          background:var(--brass); color:#1a1206;
          border-radius:999px; padding:10px 18px; border:none; cursor:pointer;
          transition:transform .12s ease, filter .15s ease;
        }
        .btn-brass:hover{ filter:brightness(1.08); }
        .btn-brass:active{ transform:scale(.97); }

        /* Input */
        .input{
          font-family:var(--font-body); font-size:15px; color:var(--text);
          background:var(--surface-2); border:1px solid var(--line-strong);
          border-radius:var(--radius-sm); padding:12px 14px; outline:none;
          transition:border-color .15s ease;
        }
        .input:focus{ border-color:var(--brass); }

        .db-selection-container { display: flex; gap: 2rem; justify-content: center; align-items: center; min-height: 60vh; flex-wrap: wrap; }
        .db-card { background: var(--surface); border: 2px solid var(--line); border-radius: var(--radius); padding: 3.5rem 2rem; text-align: center; cursor: pointer; transition: all 0.3s ease; box-shadow: var(--shadow); flex: 1; max-width: 350px; min-width: 280px; text-decoration: none; color: var(--text); position: relative; overflow: hidden; }
        .db-card::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 5px; background: linear-gradient(90deg, var(--brass), var(--seal)); opacity: 0; transition: opacity 0.3s ease; }
        .db-card:hover { transform: translateY(-8px); border-color: var(--brass); box-shadow: var(--shadow); }
        .db-card:hover::before { opacity: 1; }
        .db-card i { font-size: 4.5rem; color: var(--brass); margin-bottom: 1.5rem; transition: transform 0.3s ease; }
        .db-card:hover i { transform: scale(1.1); }
        .db-card h3 { font-family: var(--font-display); font-size: 1.5rem; margin-bottom: 0.5rem; font-weight: 600; }
        .db-card p { color: var(--text-dim); font-size: 0.95rem; }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-body); background-color: var(--bg); color: var(--text); line-height: 1.5; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; transition: background-color 0.3s, color 0.3s; }
        .loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: var(--surface); z-index: 10000; display: flex; justify-content: center; align-items: center; opacity: 1; transition: opacity 0.8s ease-in-out, visibility 0.8s; }
        .loading-overlay.hidden { opacity: 0; visibility: hidden; }
        .loader-wrapper { display: flex; flex-direction: column; align-items: center; }
        .loader-text { font-family: var(--font-display); font-weight: 700; font-size: 5rem; background: linear-gradient(120deg, var(--brass), var(--seal)); -webkit-background-clip: text; color: transparent; background-size: 200% 100%; animation: flowing-gradient 4s linear infinite; }
        .admin-text { margin-top: 1rem; font-family: var(--font-mono); font-size: 1.5rem; font-weight: 600; color: var(--text-dim); letter-spacing: 3px; text-transform: uppercase; }
        @keyframes flowing-gradient { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }
        .app-container { display: flex; min-height: 100vh; }
        .sidebar { width: 260px; background-color: var(--surface); border-right: 1px solid var(--line); display: flex; flex-direction: column; flex-shrink: 0; transition: transform 0.3s ease, background-color 0.3s; position: relative; }
        .sidebar-header { padding: 1.5rem; border-bottom: 1px solid var(--line); text-align: center; }
        .sidebar .logo { font-family: var(--font-display); font-size: 2rem; font-weight: 600; color: var(--brass); text-decoration: none; }
        .sidebar-nav { flex-grow: 1; overflow-y: auto; padding: 1rem; }
        .nav-section-title { padding: 0.5rem 0.75rem; margin-top: 1rem; font-size: 0.75rem; font-weight: 600; color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.05em; font-family: var(--font-mono); }
        .sidebar-menu { list-style: none; }
        .sidebar-menu li a { display: flex; align-items: center; gap: 0.8rem; padding: 0.7rem 0.9rem; border-radius: 999px; color: var(--text-dim); text-decoration: none; font-weight: 500; margin: 0.25rem 0; transition: background-color 0.2s ease, color 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidebar-menu li a:hover { background-color: var(--surface-2); color: var(--brass); }
        .sidebar-menu li a.active { background-color: var(--brass); color: #1a1206; font-weight: 600; }
        .sidebar-menu li a i { width: 20px; text-align: center; font-size: 1.1rem; }
        .main-wrapper { display: flex; flex-direction: column; flex-grow: 1; width: calc(100% - 260px); min-width: 0; }
        .main-header { background-color: var(--surface); border-bottom: 1px solid var(--line); padding: 0.8rem 1.5rem; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 50; height: 65px; flex-shrink: 0; transition: background-color 0.3s; }
        .header-left { display: flex; align-items: center; gap: 1rem; }
        .menu-toggle { display: none; background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--text); }
        .header-title { font-family: var(--font-display); font-size: 1.5rem; font-weight: 600; color: var(--text); }
        .header-right { display: flex; align-items: center; gap: 1rem; }
        .theme-toggle-btn { background: none; border: 1px solid var(--line); color: var(--text-dim); cursor: pointer; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; transition: all 0.2s ease; }
        .theme-toggle-btn:hover { color: var(--brass); border-color: var(--brass); background-color: var(--surface-2); }
        .theme-toggle-btn .fa-sun { display: none; }
        .theme-toggle-btn .fa-moon { display: block; }
        html.dark .theme-toggle-btn .fa-sun { display: block; }
        html.dark .theme-toggle-btn .fa-moon { display: none; }
        .user-profile-badge { display: inline-flex; align-items: center; background-color: var(--surface-2); padding: 0.3rem 0.4rem 0.3rem 1rem; border-radius: 50px; border: 1px solid var(--line); }
        .logout-btn { background: none; border: none; color: var(--text-dim); cursor: pointer; font-size: 0.9rem; font-weight: 500; display: flex; align-items: center; gap: 0.5rem; padding: 0.5rem; border-radius: 999px; transition: all 0.2s ease; }
        .logout-btn:hover { color: var(--seal); background-color: var(--surface-2); }
        .main-content { padding: 2rem; overflow-y: auto; flex-grow: 1; min-width: 0; }
        .card { background-color: var(--surface); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--line); margin-bottom: 2rem; overflow: hidden; transition: background-color 0.3s; }
        .card-header { padding: 1rem 1.5rem; border-bottom: 1px solid var(--line); display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none; }
        .card-title { font-family: var(--font-display); font-size: 1.25rem; font-weight: 600; display: flex; align-items: center; gap: 0.75rem; }
        .card-title i { color: var(--brass); }
        .collapse-icon { transition: transform 0.3s ease; color: var(--text-dim); }
        .card-header.collapsed .collapse-icon { transform: rotate(-90deg); }
        .card-body { padding: 1.5rem; max-height: 1000px; overflow: hidden; transition: max-height 0.4s ease-in-out, padding 0.4s ease-in-out; }
        .card-body.collapsed { max-height: 0; padding-top: 0; padding-bottom: 0; }
        .input-field { width: 100%; padding: 0.75rem 1rem; font-size: 1rem; background-color: var(--surface-2); border: 1px solid var(--line-strong); border-radius: var(--radius-sm); color: var(--text); transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.3s; font-family: var(--font-body); }
        .input-field:focus { outline: none; border-color: var(--brass); box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent); }
        .table-controls { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem; }
        .table-search { flex-grow: 1; max-width: 400px; }
        .table-actions .btn { margin-left: 0.5rem; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.6rem 1.2rem; font-size: 0.9rem; font-weight: 700; border-radius: 999px; cursor: pointer; text-decoration: none; transition: transform .12s ease, filter .15s ease; white-space: nowrap; user-select: none; border: 1px solid transparent; font-family: var(--font-body); }
        .btn:hover { filter: brightness(1.08); }
        .btn:active { transform: scale(.97); }
        .btn-primary { background-color: var(--brass); color: #1a1206; border-color: var(--brass); }
        .btn-success { background-color: var(--ok); color: white; border-color: var(--ok); }
        .btn-danger { background-color: var(--seal); color: white; border-color: var(--seal); }
        .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.8rem; }
        .info-box { background-color: var(--surface-2); border-left: 4px solid var(--brass); padding: 1rem; margin-bottom: 1.5rem; border-radius: var(--radius-sm); font-size: 0.9rem; color: var(--text); }
        .table-wrapper { overflow: auto; max-height: 65vh; border: 1px solid var(--line); border-radius: var(--radius); }
        .data-table { border-collapse: collapse; width: 100%; }
        .data-table th, .data-table td { padding: 1rem 1.25rem; text-align: left; vertical-align: middle; white-space: nowrap; }
        .data-table th { background-color: var(--surface-2); font-weight: 600; color: var(--text-dim); text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.05em; border-bottom: 2px solid var(--line); position: sticky; top: 0; z-index: 1; transition: background-color 0.3s; font-family: var(--font-mono); }
        .data-table th a { color: inherit; text-decoration: none; display: flex; align-items: center; gap: 0.5rem; }
        .data-table th a .sort-icon { opacity: 0.5; }
        .data-table th a:hover .sort-icon { opacity: 1; }
        .data-table tbody tr:hover { background-color: var(--surface-2); }
        .data-table td { border-bottom: 1px solid var(--line); }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .data-table td.has-tooltip { cursor: help; }
        .data-table td.action-buttons { text-align: right; }
        .data-table td.wrappable { white-space: normal; word-break: break-word; min-width: 300px; }
        .badge { display: inline-flex; align-items:center; gap:0.25rem; padding: 0.25rem 0.6rem; font-size: 0.75rem; font-weight: 600; border-radius: 50px; line-height: 1; font-family: var(--font-mono); }
        .badge-success { background-color: var(--ok); color: white; }
        .badge-danger { background-color: var(--seal); color: white; }
        .badge-warning { background-color: var(--brass); color: #1a1206; }
        .badge-primary { background-color: var(--brass); color: #1a1206; }
        .badge-key { background-color: var(--brass); color: #1a1206; }
        .no-data { text-align: center; padding: 4rem 2rem; color: var(--text-dim); }
        .no-data i { font-size: 3rem; margin-bottom: 1rem; display: block; color: var(--line); }
        .pagination { display: flex; justify-content: center; align-items: center; gap: 0.5rem; margin-top: 2rem; user-select: none; flex-wrap: wrap; }
        .pagination a, .pagination span { display: flex; align-items: center; justify-content: center; min-width: 40px; height: 40px; padding: 0 0.5rem; border: 1px solid var(--line); border-radius: 999px; color: var(--text-dim); text-decoration: none; font-weight: 500; transition: all 0.2s ease; }
        .pagination a:hover { border-color: var(--brass); color: var(--brass); background-color: var(--surface-2); }
        .pagination .active { background-color: var(--brass); color: #1a1206; border-color: var(--brass); }
        .pagination .disabled { color: var(--line); cursor: not-allowed; }
        .security-options-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; }
        .security-option { border: 1px solid var(--line); border-radius: var(--radius); padding: 1.25rem; display: flex; align-items: center; justify-content: space-between; }
        .option-label { display: flex; align-items: center; gap: 1rem; font-weight: 600; font-size: 1rem; }
        .option-label i { font-size: 1.2rem; width: 24px; text-align: center; }
        .icon-cloudflare { color: #f58220; }
        .icon-danger { color: var(--seal); }
        .switch { position: relative; display: inline-block; width: 48px; height: 26px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--text-dim); transition: .4s; border-radius: 26px; }
        .slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 3px; bottom: 3px; background-color: white; transition: .4s; border-radius: 50%; box-shadow: 0 1px 3px rgba(0,0,0,0.2); }
        .switch input:checked + .slider { background-color: var(--ok); }
        .switch input:checked + .slider:before { transform: translateX(22px); }
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 999; display: flex; flex-direction: column; gap: 1rem; max-width: 400px; pointer-events: none; margin: 0 !important; padding: 0 !important; }
        .toast { display: flex; align-items: center; gap: 1rem; padding: 1rem 1.5rem; border-radius: var(--radius); box-shadow: var(--shadow); color: white; font-weight: 500; min-width: 320px; max-width: 400px; word-wrap: break-word; pointer-events: auto; backdrop-filter: blur(8px); border: 1px solid var(--line); transform: translateX(120%); opacity: 0; animation: slideInFromRight 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55) forwards, slideOutToRight 0.3s ease-in 4.5s forwards; }
        @keyframes slideInFromRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes slideOutToRight { from { transform: translateX(0); opacity: 1; } to { transform: translateX(120%); opacity: 0; } }
        .toast-success { background: var(--brass); color: #1a1206; }
        .toast-danger { background: var(--seal); color: white; }
        .toast-icon { font-size: 1.25rem; }
        .sidebar-overlay { display: none; }
        .sidebar-close-btn { display: none; }
        @media (max-width: 1024px) { .sidebar { position: fixed; top: 0; left: 0; bottom: 0; transform: translateX(-100%); z-index: 1000; } .sidebar.open { transform: translateX(0); } .sidebar-overlay { display: block; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 999; opacity: 0; visibility: hidden; transition: opacity 0.3s ease, visibility 0.3s; } .sidebar-overlay.open { opacity: 1; visibility: visible; } .menu-toggle { display: block; } .main-wrapper { width: 100%; } .sidebar-close-btn { display: block; position: absolute; top: 1.25rem; right: 1.25rem; background: none; border: none; color: var(--text-dim); font-size: 1.5rem; cursor: pointer; transition: color 0.2s; } .sidebar-close-btn:hover { color: var(--text); } }
        @media (max-width: 768px) { .main-content { padding: 1rem; } .header-title { display: none; } .header-right { gap: 0.5rem; } .desktop-only { display: none !important; } .responsive-btn .btn-text { display: none; } .responsive-btn { padding: 0.5rem !important; min-width: 40px; justify-content: center; } .toast-container { top: 10px; right: 10px; left: 10px; max-width: none; } .toast { min-width: auto; max-width: none; margin: 0; }
        .btn-purple { background-color: var(--brass) !important; color: #1a1206 !important; border-color: var(--brass) !important; }
        .chat-tab-btn.active { background-color: var(--brass) !important; color: #1a1206 !important; border-color: var(--brass) !important; }
        ::-webkit-scrollbar{width:10px;height:10px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background-color:rgba(120,120,120,0.4);border-radius:10px;border:2px solid transparent;background-clip:content-box;transition:background-color .2s ease-out}::-webkit-scrollbar-thumb:hover{background-color:rgba(100,100,100,0.7)}html.dark ::-webkit-scrollbar-thumb{background-color:rgba(255,255,255,0.2)}html.dark ::-webkit-scrollbar-thumb:hover{background-color:rgba(255,255,255,0.4)}*{scrollbar-width:thin;scrollbar-color:rgba(120,120,120,0.7) transparent}html.dark *{scrollbar-color:rgba(255,255,255,0.4) transparent}
    </style>
    <script>
        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark') { document.documentElement.classList.add('dark'); document.documentElement.classList.remove('light'); }
            else { document.documentElement.classList.add('light'); document.documentElement.classList.remove('dark'); }
        })();
    </script>
</head>
<body class="light">
<?php if ($show_animation): ?>
<div id="loading-overlay" class="loading-overlay">
    <div class="loader-wrapper">
        <div class="loader-text">NiceShare</div>
		<div id="random-line"></div>
        <div class="admin-text"><?php echo htmlspecialchars(
            strtoupper($username),
        ); ?></div>
    </div>
</div>
<?php endif; ?>

<div id="app-container" class="app-container" <?php if ($show_animation) {
    echo 'style="visibility: hidden;"';
} ?>>
    <div class="sidebar-overlay" id="sidebar-overlay"></div>
    <aside class="sidebar" id="sidebar">
        <button class="sidebar-close-btn" id="sidebar-close-btn"><i class="fas fa-times"></i></button>
        <div class="sidebar-header"><a href="adminpaneli.php" class="logo">NiceShare</a></div>
        <div class="sidebar-nav">
            <div class="nav-section-title">Menü</div>
            <ul class="sidebar-menu">
                <?php if ($is_god): ?>
                    <li style="background-color:var(--brass); border-radius:999px;"><a style="color:#1a1206;" href="yetkili_yonetim.php"><i class="fas fa-crown"></i> Yetkili Yönetimi</a></li>
                <?php endif; ?>
                <?php if ($is_god): ?>
                    <li style="background-color:var(--brass); border-radius:999px;"><a style="color:#1a1206;" href="searchalltables.php"><i class="fas fa-crown"></i> Tablo Arayıcı</a></li>
                <?php endif; ?>
                <?php if (
                    can_access_page("kullanicilariyonet.php")
                ): ?><li><a href="kullanicilariyonet.php"><i class="fas fa-users-cog"></i> Kullanıcı Yönetimi</a></li><?php endif; ?>
                <?php if (
                    can_access_page("mesajlari_yonet.php")
                ): ?><li style="background-color:var(--seal); border-radius:999px;"><a style="color:white;" href="mesajlari_yonet.php"><i class="fas fa-times-circle"></i> Gelen Kutusu</a></li><?php endif; ?>
                <?php if (
                    can_access_page("toplusil.php")
                ): ?><li><a href="toplusil.php"><i class="fas fa-trash"></i> Toplu Silici</a></li><?php endif; ?>
                <?php if (
                    can_access_page("cmd.php")
                ): ?><li><a href="cmd.php"><i class="fas fa-terminal"></i> CMD</a></li><?php endif; ?>
                <?php if (
                    can_access_page("dosya.php")
                ): ?><li><a href="dosya.php"><i class="fas fa-folder-open"></i> Dosyalar</a></li><?php endif; ?>
                <?php if (
                    can_access_page("sql_sorgu.php")
                ): ?><li><a href="sql_sorgu.php"><i class="fas fa-terminal"></i> SQL Sorgusu</a></li><?php endif; ?>
              
                <?php if (
                    can_access_page("slmmm.php")
                ): ?><li><a href="slmmm.php"><i class="fas fa-user-slash"></i> Ban Sayfası</a></li><?php endif; ?>
                <?php if (
                    can_access_page("ai_yonetim.php")
                ): ?><li><a href="ai_yonetim.php"><i class="fas fa-microchip"></i> AI Yönetim</a></li><?php endif; ?>
                <?php if (
                    can_access_page("sohbetadmin.php")
                ): ?><li><a href="sohbetadmin.php"><i class="fas fa-user-shield"></i> Sohbet Kontrol</a></li><?php endif; ?>
            </ul>
            <div class="nav-section-title">Veritabanı Tabloları</div>
            <ul class="sidebar-menu">
                <?php if (!$db_secildi_mi): ?>
                    <li style="padding: 0.7rem 0.9rem; color: var(--text-muted); font-style: italic;"><i class="fas fa-info-circle"></i> Önce veritabanı seçin.</li>
                <?php elseif (!empty($tables)): ?>
                    <?php foreach ($tables as $table_item): ?>
                        <li>
                            <a href="?table=<?php echo htmlspecialchars(
                                $table_item,
                            ); ?>" class="<?php echo $selected_table ===
$table_item
    ? "active"
    : ""; ?>">
                                <i class="fas fa-table"></i>
                                <?php echo htmlspecialchars(
                                    translate_column_name(
                                        $table_item,
                                        $translations_php,
                                    ),
                                ); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <li style="padding: 0.7rem 0.9rem; color: var(--text-muted);">Erişilebilir tablo yok.</li>
                <?php endif; ?>
            </ul>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="main-header">
            <div class="header-left">
                <button class="menu-toggle" id="menu-toggle"><i class="fas fa-bars"></i></button>
                <h1 class="header-title">
                    <?php if (!$db_secildi_mi) {
                        echo "Veritabanı Seçimi";
                    } else {
                        echo htmlspecialchars(
                            translate_column_name(
                                $selected_table,
                                $translations_php,
                            ) ?:
                            "Yönetim Paneli",
                        );
                    } ?>
                </h1>
            </div>
            <div class="header-right">
                <?php if ($db_secildi_mi): ?>
                    <a href="?db_temizle=1" class="btn btn-sm btn-purple responsive-btn" title="Farklı Bir Veritabanı Seç">
                        <i class="fas fa-database"></i> <span class="btn-text">DB Değiştir</span>
                    </a>
                <?php endif; ?>
                <button id="theme-toggle" class="theme-toggle-btn" title="Temayı Değiştir">
                    <i class="fas fa-moon"></i><i class="fas fa-sun"></i>
                </button>

                <div class="user-profile-badge desktop-only">
                    <div style="display: flex; flex-direction: column; line-height: 1.2; margin-right: 0.8rem; text-align: right;">
                        <span style="font-size: 0.85rem; font-weight: 700; color: var(--text);"><?php echo htmlspecialchars(
                            strtoupper($username),
                        ); ?></span>
                        <span style="font-size: 0.7rem; font-weight: 600; color: var(--brass);"><?php echo $is_god
                            ? "Geliştirici"
                            : "Yetkili"; ?></span>
                    </div>
                    <div style="width: 34px; height: 34px; border-radius: 50%; background: var(--brass); color: #1a1206; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.1rem; box-shadow: 0 2px 5px rgba(0,0,0,0.2);">
                        <?php echo strtoupper(
                            mb_substr($username, 0, 1, "UTF-8"),
                        ); ?>
                    </div>
                </div>

                <a href="?logout=1" class="logout-btn responsive-btn" title="Çıkış Yap">
                    <i class="fas fa-sign-out-alt"></i> <span class="btn-text">Çıkış</span>
                </a>
            </div>
        </header>

        <main class="main-content">
            <?php if (!$db_secildi_mi): ?>
                <div class="db-selection-container">
                    <a href="?db_sec=db1" class="db-card"><i class="fas fa-database"></i><h3><?php echo $db_ayarlari[
                        "db1"
                    ]["label"]; ?></h3><p><?php echo $db_ayarlari["db1"][
    "name"
]; ?></p></a>
                    <a href="?db_sec=db2" class="db-card"><i class="fas fa-server"></i><h3><?php echo $db_ayarlari[
                        "db2"
                    ]["label"]; ?></h3><p><?php echo $db_ayarlari["db2"][
    "name"
]; ?></p></a>
                </div>
            <?php else: ?>
                <?php if ($can_edit && $ayarlar_tablosu_var_mi): ?>
                <div class="card">
                    <div class="card-header" data-target="#securityOptionsBody">
                        <h2 class="card-title"><i class="fas fa-shield-alt"></i> Güvenlik & Site Ayarları (<?php echo $db_ayarlari[
                            $_SESSION["secili_db"]
                        ]["label"]; ?>)</h2>
                        <i class="fas fa-chevron-down collapse-icon"></i>
                    </div>
                    <div class="card-body" id="securityOptionsBody">
                        <div class="security-options-grid">
                            <div class="security-option"><div class="option-label"><i class="fab fa-cloudflare icon-cloudflare"></i><span>CAPTCHA</span></div><label class="switch"><input type="checkbox" class="setting-switch" data-key="cloudflare_turnstile_enabled" <?php echo $cloudflare_mevcut_durum
                                ? "checked"
                                : ""; ?>><span class="slider"></span></label></div>
                            <div class="security-option"><div class="option-label"><i class="fas fa-tools icon-danger"></i><span>Bakım Modu</span></div><label class="switch"><input type="checkbox" class="setting-switch" data-key="bakim_modu_aktif" <?php echo $bakim_modu_mevcut_durum
                                ? "checked"
                                : ""; ?>><span class="slider"></span></label></div>
                            <div class="security-option"><div class="option-label"><i class="fas fa-globe-americas icon-danger"></i><span>Sadece TR Erişimi</span></div><label class="switch"><input type="checkbox" class="setting-switch" data-key="only_tr" <?php echo $only_tr_mevcut_durum
                                ? "checked"
                                : ""; ?>><span class="slider"></span></label></div>
                        </div>
                        <?php if (
                            $bakim_modu_mevcut_durum
                        ): ?><div class="info-box" style="margin-top: 1.5rem; background-color: var(--surface-2); border-color: var(--seal); color: var(--text);"><strong>Bakım Modu Aktif:</strong> Siteye şu anda sadece adminler ve geliştiriciler giriş yapabilir.</div><?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- SOHBET YÖNETİMİ -->
                <?php if (
                    !empty($chat_users) ||
                    !empty($chat_public_msgs) ||
                    !empty($chat_ip_logs)
                ): ?>
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title"><i class="fas fa-comments"></i> Sohbet Yönetimi</h2>
                    </div>
                    <div class="card-body">
                        <!-- Tab Butonları -->
                        <div style="display: flex; gap: 0.5rem; margin-bottom: 1.5rem; flex-wrap: wrap;">
                            <button class="btn btn-sm btn-primary chat-tab-btn active" data-target="chat-users-tab"><i class="fas fa-users"></i> Kullanıcılar</button>
                            <button class="btn btn-sm chat-tab-btn" data-target="chat-messages-tab"><i class="fas fa-comment-dots"></i> Mesajlar</button>
                            <button class="btn btn-sm chat-tab-btn" data-target="chat-impersonate-tab"><i class="fas fa-user-secret"></i> Admin Mesaj Gönderimi</button>
                            <button class="btn btn-sm chat-tab-btn" data-target="chat-logs-tab"><i class="fas fa-shield-alt"></i> Loglar</button>
                            <button class="btn btn-sm btn-danger chat-tab-btn" data-target="chat-danger-tab"><i class="fas fa-exclamation-triangle"></i> Tehlikeli Bölge</button>
                        </div>

                        <!-- Kullanıcılar Tab -->
                        <div id="chat-users-tab" class="chat-tab-content">
                            <div class="table-wrapper">
                                <table class="data-table">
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
                                        <?php foreach ($chat_users as $u): ?>
                                        <tr>
                                            <td><?= $u["id"] ?></td>
                                            <td><strong><?= htmlspecialchars(
                                                $u["username"],
                                            ) ?></strong></td>
                                            <td><?= $u["last_seen"] ?></td>
                                            <td>
                                                <?php if ($u["is_banned"]): ?>
                                                    <span class="badge badge-danger">Banlı (<?= $u[
                                                        "banned_until"
                                                    ] ?>)</span>
                                                <?php else: ?>
                                                    <span class="badge badge-success">Aktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: right;">
                                                <button class="btn btn-sm btn-primary" onclick="openChatPasswordModal(<?= $u[
                                                    "id"
                                                ] ?>, '<?= htmlspecialchars(
    $u["username"],
    ENT_QUOTES,
) ?>')"><i class="fas fa-key"></i></button>
                                                <?php if ($u["is_banned"]): ?>
                                                    <button class="btn btn-sm btn-success" onclick="doChatAction('unban_user', {user_id: <?= $u[
                                                        "id"
                                                    ] ?>})"><i class="fas fa-unlock"></i></button>
                                                <?php endif; ?>
                                                <button class="btn btn-sm btn-danger" onclick="if(confirm('Kullanıcıyı silmek istediğinize emin misiniz?')) { doChatAction('delete_user', {user_id: <?= $u[
                                                    "id"
                                                ] ?>}); }"><i class="fas fa-trash"></i></button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <!-- Şifre Değiştirme Formu -->
                            <div id="chat-password-form" style="display: none; margin-top: 1.5rem; padding: 1rem; background: var(--surface-2); border-radius: var(--radius-sm); border: 1px solid var(--line);">
                                <h4 style="margin-bottom: 1rem;"><i class="fas fa-key"></i> <span id="chat-pwd-username"></span> Şifresini Değiştir</h4>
                                <form onsubmit="submitChatPassword(event)">
                                    <input type="hidden" id="chat-pwd-user-id" name="user_id">
                                    <input type="hidden" name="action" value="change_password">
                                    <div style="display: flex; gap: 1rem; align-items: flex-end;">
                                        <div style="flex: 1;">
                                            <input type="text" name="new_password" class="input-field" placeholder="Yeni şifre" required>
                                        </div>
                                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Güncelle</button>
                                        <button type="button" class="btn btn-danger" onclick="document.getElementById('chat-password-form').style.display='none'"><i class="fas fa-times"></i></button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Mesajlar Tab -->
                        <div id="chat-messages-tab" class="chat-tab-content" style="display: none;">
                            <div style="margin-bottom: 1rem;">
                                <button class="btn btn-sm btn-primary" onclick="decryptChatMessages()"><i class="fas fa-unlock-alt"></i> Şifreleri Çöz</button>
                            </div>
                            <div class="table-wrapper">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Gönderen</th>
                                            <th>Mesaj</th>
                                            <th>Tarih</th>
                                            <th style="text-align: right;">Sil</th>
                                        </tr>
                                    </thead>
                                    <tbody id="chat-messages-tbody">
                                        <?php foreach (
                                            $chat_public_msgs
                                            as $m
                                        ): ?>
                                        <tr>
                                            <td><?= $m["id"] ?></td>
                                            <td><span class="badge badge-warning"><?= htmlspecialchars(
                                                $m["username"] ?? "Silinmiş",
                                            ) ?></span></td>
                                            <td class="encrypted-msg" data-raw="<?= htmlspecialchars(
                                                $m["message"],
                                            ) ?>">
                                                <div style="max-width: 300px; overflow: hidden; text-overflow: ellipsis; font-family: var(--font-mono); font-size: 11px; color: var(--text-dim);">
                                                    <?= htmlspecialchars(
                                                        $m["message"],
                                                    ) ?>
                                                </div>
                                            </td>
                                            <td><small><?= $m[
                                                "created_at"
                                            ] ?></small></td>
                                            <td style="text-align: right;">
                                                <button class="btn btn-sm btn-danger" onclick="doChatAction('delete_message', {msg_id: <?= $m[
                                                    "id"
                                                ] ?>, msg_type: 'public'})"><i class="fas fa-trash"></i></button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Admin Mesaj Gönderimi Tab -->
                        <div id="chat-impersonate-tab" class="chat-tab-content" style="display: none;">
                            <form onsubmit="submitChatImpersonate(event)">
                                <input type="hidden" name="action" value="send_as_user">
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                                    <div>
                                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Gönderen Kullanıcı</label>
                                        <select name="sender_id" class="input-field" required>
                                            <option value="" disabled selected>-- Gönderen Seçin --</option>
                                            <?php foreach (
                                                $chat_users
                                                as $u
                                            ): ?>
                                                <option value="<?= $u[
                                                    "id"
                                                ] ?>"><?= htmlspecialchars(
    $u["username"],
) ?> (ID: <?= $u["id"] ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Alıcı</label>
                                        <select name="receiver_id" class="input-field" required>
                                            <option value="0">🌍 Herkese Açık Oda</option>
                                            <?php foreach (
                                                $chat_users
                                                as $u
                                            ): ?>
                                                <option value="<?= $u[
                                                    "id"
                                                ] ?>">👤 <?= htmlspecialchars(
    $u["username"],
) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div style="margin-bottom: 1rem;">
                                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Mesaj İçeriği</label>
                                    <input type="text" name="message" class="input-field" placeholder="Gönderilecek mesajı yazın..." required autocomplete="off">
                                </div>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Gönder</button>
                            </form>
                        </div>

                        <!-- Loglar Tab -->
                        <div id="chat-logs-tab" class="chat-tab-content" style="display: none;">
                            <div class="table-wrapper">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>IP Adresi</th>
                                            <th>İşlem Tipi</th>
                                            <th>Tarih</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($chat_ip_logs as $l): ?>
                                        <tr>
                                            <td><?= $l["id"] ?></td>
                                            <td style="font-family: monospace;"><?= htmlspecialchars(
                                                $l["ip_address"],
                                            ) ?></td>
                                            <td>
                                                <?php if (
                                                    $l["action_type"] ==
                                                    "register"
                                                ) {
                                                    echo '<span class="badge badge-success">Kayıt Olma</span>';
                                                } elseif (
                                                    $l["action_type"] ==
                                                    "failed_login"
                                                ) {
                                                    echo '<span class="badge badge-danger">Hatalı Şifre</span>';
                                                } else {
                                                    echo htmlspecialchars(
                                                        $l["action_type"],
                                                    );
                                                } ?>
                                            </td>
                                            <td><?= $l["created_at"] ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Tehlikeli Bölge Tab -->
                        <div id="chat-danger-tab" class="chat-tab-content" style="display: none;">
                            <div style="padding: 1.5rem; border: 2px dashed var(--seal); border-radius: var(--radius); display: flex; justify-content: space-between; align-items: center; background: rgba(161,63,52,0.05);">
                                <div>
                                    <strong style="display: block; font-size: 1.1rem; margin-bottom: 0.5rem; color: var(--seal);">Sohbet Geçmişini Temizle</strong>
                                    <small style="color: var(--text-dim);">Public ve Private tüm mesajları veritabanından tamamen siler (TRUNCATE).</small>
                                </div>
                                <button class="btn btn-danger" onclick="if(confirm('EMİN MİSİNİZ? Tüm sohbetler tamamen silinecek!')) { doChatAction('wipe_chat'); }"><i class="fas fa-bomb"></i> SOHBETİ SIFIRLA</button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (
                    !empty($selected_table) &&
                    in_array($selected_table, $tables)
                ): ?>
                    <div class="card" id="dataCard">
                        <div class="card-header"><h2 class="card-title"><i class="fas fa-list-ul"></i> <?php echo htmlspecialchars(
                            translate_column_name(
                                $selected_table,
                                $translations_php,
                            ),
                        ); ?> İçeriği</h2></div>
                        <div class="card-body">
                            <div class="table-controls">
                                <div class="table-search"><input type="text" id="tableSearchInput" class="input-field" placeholder="Tabloda ara..." onkeyup="filterTableRows()"></div>
                                <div class="table-actions">
                                    <a href="export_table.php?table=<?php echo urlencode(
                                        $selected_table,
                                    ); ?>" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> CSV Aktar</a>
                                    <button onclick="decryptBrowserSide()" class="btn btn-purple btn-sm"><i class="fas fa-unlock"></i> Şifreleri Çöz (Browser)</button>
                                    <?php if (
                                        $can_edit
                                    ): ?><a href="ekle.php?table=<?php echo urlencode(
    $selected_table,
); ?>&action=add" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Yeni Kayıt Ekle</a><?php endif; ?>
                                </div>
                            </div>
                            <div class="info-box"><p><strong>Toplam Kayıt:</strong> <?php echo number_format(
                                $total_records,
                            ); ?> | <strong>Sayfa:</strong> <?php echo $page .
     " / " .
     ($total_pages > 0 ? $total_pages : 1); ?></p></div>
                            <?php if (!empty($table_data)): ?>
                                <div class="table-wrapper">
                                    <table class="data-table" id="mainDataTable">
                                        <thead>
                                            <tr>
                                                <?php foreach (
                                                    array_keys($table_data[0])
                                                    as $column_name_key
                                                ):

                                                    $order_icon_html = "";
                                                    if (
                                                        $sort_column &&
                                                        $column_name_key ==
                                                            $sort_column
                                                    ) {
                                                        $order_icon_html =
                                                            $sort_order == "ASC"
                                                                ? '<i class="fas fa-arrow-up sort-icon"></i>'
                                                                : '<i class="fas fa-arrow-down sort-icon"></i>';
                                                    }
                                                    ?>
                                                    <th><a href="?table=<?php echo urlencode(
                                                        $selected_table,
                                                    ); ?>&page=<?php echo $page; ?>&sort=<?php echo urlencode(
    $column_name_key,
); ?>&order=<?php echo $sort_column &&
$column_name_key == $sort_column &&
$sort_order == "ASC"
    ? "DESC"
    : "ASC"; ?>"><?php
echo htmlspecialchars(
    translate_column_name($column_name_key, $translations_php),
);
echo $order_icon_html;
?></a></th>
                                                <?php
                                                endforeach; ?>
                                                <?php if (
                                                    $primary_key_column &&
                                                    ($can_edit ||
                                                        $can_delete)
                                                ): ?><th style="text-align:right;">İşlemler</th><?php endif; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach (
                                                $table_data
                                                as $row_data
                                            ): ?>
                                                <tr>
                                                    <?php
                                                    $current_row_id_value =
                                                        $primary_key_column &&
                                                        isset(
                                                            $row_data[
                                                                $primary_key_column
                                                            ],
                                                        )
                                                            ? $row_data[
                                                                $primary_key_column
                                                            ]
                                                            : null;
                                                    foreach (
                                                        $row_data
                                                        as $column_name =>
                                                            $value
                                                    ):

                                                        $td_classes = [];
                                                        $wrappable_columns = [
                                                            "content",
                                                            "mesaj",
                                                            "admin_yaniti",
                                                            "file_path",
                                                            "description",
                                                        ];
                                                        if (
                                                            in_array(
                                                                $column_name,
                                                                $wrappable_columns,
                                                            )
                                                        ) {
                                                            $td_classes[] =
                                                                "wrappable";
                                                        }
                                                        if (
                                                            is_string($value) &&
                                                            mb_strlen(
                                                                $value,
                                                                "UTF-8",
                                                            ) > 50
                                                        ) {
                                                            $td_classes[] =
                                                                "has-tooltip";
                                                        }

                                                        $columns_to_shorten = [
                                                            "original_name",
                                                            "content",
                                                            "mesaj",
                                                            "admin_yaniti",
                                                            "file_path",
                                                            "description",
                                                            "konu",
                                                            "extra_data",
                                                            "reason",
                                                        ];
                                                        $char_limit = 25;
                                                        $display_value = htmlspecialchars(
                                                            (string) $value,
                                                        );

                                                        if (
                                                            in_array(
                                                                $column_name,
                                                                $columns_to_shorten,
                                                            ) &&
                                                            mb_strlen(
                                                                $value,
                                                                "UTF-8",
                                                            ) > $char_limit
                                                        ) {
                                                            $display_value =
                                                                htmlspecialchars(
                                                                    mb_substr(
                                                                        $value,
                                                                        0,
                                                                        $char_limit,
                                                                        "UTF-8",
                                                                    ),
                                                                ) . "...";
                                                        }
                                                        ?>
                                                        <td data-label="<?php echo htmlspecialchars(
                                                            translate_column_name(
                                                                $column_name,
                                                                $translations_php,
                                                            ),
                                                        ); ?>" class="<?php echo implode(
    " ",
    $td_classes,
); ?>" title="<?php echo htmlspecialchars((string) $value); ?>">
                                                            <?php if (
                                                                $column_name ===
                                                                    "is_protected" ||
                                                                $column_name ===
                                                                    "cozuldu" ||
                                                                $column_name ===
                                                                    "kullanici_okudu"
                                                            ) {
                                                                echo $value == 1
                                                                    ? "<span class='badge badge-success'><i class='fas fa-check-circle'></i> Evet</span>"
                                                                    : "<span class='badge badge-danger'><i class='fas fa-times-circle'></i> Hayır</span>";
                                                            } elseif (
                                                                $column_name ===
                                                                    "password" &&
                                                                !empty($value)
                                                            ) {
                                                                echo "<span class='badge badge-danger'><i class='fas fa-key'></i> Gizli</span>";
                                                            } else {
                                                                echo $display_value;
                                                            } ?>
                                                        </td>
                                                    <?php
                                                    endforeach;
                                                    ?>

                                                    <?php if (
                                                        $primary_key_column &&
                                                        $current_row_id_value !==
                                                            null &&
                                                        ($can_edit ||
                                                            $can_delete)
                                                    ): ?>
                                                        <td class="action-buttons" data-label="İşlemler">
                                                            <?php if (
                                                                $can_edit
                                                            ): ?>
                                                                <a href="duzenle.php?table=<?php echo urlencode(
                                                                    $selected_table,
                                                                ); ?>&id=<?php echo urlencode(
    $current_row_id_value,
); ?>&id_field=<?php echo urlencode(
    $primary_key_column,
); ?>" class="btn btn-primary btn-sm" title="Düzenle"><i class="fas fa-pencil-alt"></i></a>
                                                            <?php endif; ?>
                                                            <?php if (
                                                                $can_delete
                                                            ): ?>
                                                                <a href="?table=<?php echo urlencode(
                                                                    $selected_table,
                                                                ); ?>&page=<?php echo $page; ?>&delete=1&id=<?php echo urlencode(
    $current_row_id_value,
); ?>&id_field=<?php echo urlencode(
    $primary_key_column,
); ?>" class="btn btn-danger btn-sm" title="Sil" onclick="return confirm('Silmek istediğinize emin misiniz?');"><i class="fas fa-trash"></i></a>
                                                            <?php endif; ?>
                                                        </td>
                                                    <?php elseif (
                                                        $can_edit ||
                                                        $can_delete
                                                    ): ?>
                                                        <td class="action-buttons" data-label="İşlemler"><span class="badge badge-warning" title="Anahtar bulunamadı"><i class="fas fa-ban"></i></span></td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php if ($total_pages > 1): ?>
                                <div class="pagination">
                                    <?php
                                    $url_params_pagination =
                                        "&table=" . urlencode($selected_table);
                                    if ($sort_column) {
                                        $url_params_pagination .=
                                            "&sort=" .
                                            urlencode($sort_column) .
                                            "&order=" .
                                            $sort_order;
                                    }
                                    ?>
                                    <?php if ($page > 1): ?>
                                        <a href="?page=1<?php echo $url_params_pagination; ?>">«</a><a href="?page=<?php
echo $page - 1;
echo $url_params_pagination;
?>">‹</a>
                                    <?php else: ?><span class="disabled">«</span> <span class="disabled">‹</span><?php endif; ?>
                                    <?php
                                    $num_links_pagination = 2;
                                    $start_pagination = max(
                                        1,
                                        $page - $num_links_pagination,
                                    );
                                    $end_pagination = min(
                                        $total_pages,
                                        $page + $num_links_pagination,
                                    );
                                    if ($start_pagination > 1) {
                                        echo "<a href='?page=1" .
                                            $url_params_pagination .
                                            "'>1</a>";
                                        if ($start_pagination > 2) {
                                            echo "<span class='disabled'>...</span>";
                                        }
                                    }
                                    for (
                                        $i = $start_pagination;
                                        $i <= $end_pagination;
                                        $i++
                                    ): ?><a href="?page=<?php
echo $i;
echo $url_params_pagination;
?>" class="<?php if ($page == $i) {
    echo "active";
} ?>"><?php echo $i; ?></a><?php endfor;
                                    if ($end_pagination < $total_pages) {
                                        if (
                                            $end_pagination <
                                            $total_pages - 1
                                        ) {
                                            echo "<span class='disabled'>...</span>";
                                        }
                                        echo "<a href='?page=" .
                                            $total_pages .
                                            $url_params_pagination .
                                            "'>" .
                                            $total_pages .
                                            "</a>";
                                    }
                                    ?>
                                    <?php if ($page < $total_pages): ?>
                                        <a href="?page=<?php
                                        echo $page + 1;
                                        echo $url_params_pagination;
                                        ?>">›</a><a href="?page=<?php
echo $total_pages;
echo $url_params_pagination;
?>">»</a>
                                    <?php else: ?><span class="disabled">›</span> <span class="disabled">»</span><?php endif; ?>
                                </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="no-data"><i class="fas fa-box-open"></i><p>Bu tabloda veri bulunamadı.</p></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($columns)): ?>
                    <div class="card" id="structureCard">
                        <div class="card-header collapsed" data-target="#structureBody"><h2 class="card-title"><i class="fas fa-sitemap"></i> Tablo Yapısı</h2><i class="fas fa-chevron-down collapse-icon"></i></div>
                        <div class="card-body collapsed" id="structureBody">
                            <div class="table-wrapper">
                                <table class="data-table">
                                    <thead><tr><th>Alan Adı</th><th>Veri Tipi</th><th>Boş Olabilir</th><th>Anahtar</th><th>Varsayılan</th><th>Ekstra</th></tr></thead>
                                    <tbody>
                                        <?php foreach (
                                            $columns
                                            as $column_info
                                        ): ?>
                                            <tr>
                                                <td data-label="Alan Adı"><?php echo htmlspecialchars(
                                                    $column_info["Field"],
                                                ); ?></td>
                                                <td data-label="Veri Tipi"><span class="badge badge-primary"><?php echo htmlspecialchars(
                                                    $column_info["Type"],
                                                ); ?></span></td>
                                                <td data-label="Boş Olabilir"><?php echo $column_info[
                                                    "Null"
                                                ] === "NO"
                                                    ? "<span class='badge badge-danger'>Hayır</span>"
                                                    : "<span class='badge badge-success'>Evet</span>"; ?></td>
                                                <td data-label="Anahtar"><?php echo !empty(
                                                    $column_info["Key"]
                                                )
                                                    ? "<span class='badge badge-key'><i class='fas fa-key'></i> " .
                                                        htmlspecialchars(
                                                            $column_info["Key"],
                                                        ) .
                                                        "</span>"
                                                    : "-"; ?></td>
                                                <td data-label="Varsayılan"><?php echo $column_info[
                                                    "Default"
                                                ] !== null
                                                    ? htmlspecialchars(
                                                        $column_info["Default"],
                                                    )
                                                    : "<span class='badge badge-warning'>NULL</span>"; ?></td>
                                                <td data-label="Ekstra"><?php echo !empty(
                                                    $column_info["Extra"]
                                                )
                                                    ? htmlspecialchars(
                                                        $column_info["Extra"],
                                                    )
                                                    : "-"; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="card"><div class="no-data"><i class="fas fa-database"></i><p>Lütfen soldaki menüden bir tablo seçin.</p></div></div>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const loadingOverlay = document.getElementById('loading-overlay');
    if (loadingOverlay) { setTimeout(() => { loadingOverlay.classList.add('hidden'); document.getElementById('app-container').style.visibility = 'visible'; }, 1200); }
    const toastMessage = '<?php echo $toast_message; ?>'; if (toastMessage) { showToast(toastMessage, '<?php echo $toast_type; ?>'); }

    const settingSwitches = document.querySelectorAll('.setting-switch');
    settingSwitches.forEach(switchElement => {
        switchElement.addEventListener('change', function() {
            const isChecked = this.checked; const settingKey = this.dataset.key;
            const formData = new FormData(); formData.append('action', 'toggle_setting'); formData.append('setting_key', settingKey); formData.append('setting_status', isChecked);
            fetch('adminpaneli.php', { method: 'POST', body: formData }).then(response => response.json()).then(data => {
    			let message, type = 'success'; let settingName = settingKey === 'bakim_modu_aktif' ? 'Bakım Modu' : (settingKey === 'cloudflare_turnstile_enabled' ? 'CAPTCHA' : 'Sadece TR Erişimi');
                if (data.success) { message = `${settingName} güncellendi.`; if(settingKey === 'bakim_modu_aktif') setTimeout(()=>location.reload(), 1500); }
                else { message = `Hata: güncellenemedi.`; type = 'danger'; this.checked = !isChecked; } showToast(message, type);
            }).catch(() => { showToast('Ağ hatası.', 'danger'); this.checked = !isChecked; });
        });
    });

    const collapsibleHeaders = document.querySelectorAll('.card-header[data-target]');
    collapsibleHeaders.forEach(header => { header.addEventListener('click', function() { document.querySelector(this.getAttribute('data-target')).classList.toggle('collapsed'); this.classList.toggle('collapsed'); }); });

    const menuToggle = document.getElementById('menu-toggle'); const sidebar = document.getElementById('sidebar'); const sidebarOverlay = document.getElementById('sidebar-overlay'); const sidebarCloseBtn = document.getElementById('sidebar-close-btn');
    const closeSidebar = () => { sidebar.classList.remove('open'); sidebarOverlay.classList.remove('open'); };
    if(menuToggle) { menuToggle.addEventListener('click', () => { sidebar.classList.add('open'); sidebarOverlay.classList.add('open'); }); sidebarOverlay.addEventListener('click', closeSidebar); sidebarCloseBtn.addEventListener('click', closeSidebar); }

    document.getElementById('theme-toggle').addEventListener('click', () => { const html = document.documentElement; if (html.classList.contains('dark')) { html.classList.replace('dark', 'light'); localStorage.setItem('theme', 'light'); } else { html.classList.replace('light', 'dark'); localStorage.setItem('theme', 'dark'); } });
});

function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) { container = document.createElement('div'); container.id = 'toast-container'; container.style.cssText = 'position:fixed!important;top:20px!important;right:20px!important;z-index:99999!important;display:flex!important;flex-direction:column!important;gap:1rem!important;pointer-events:none!important;margin:0!important;padding:0!important;'; document.body.appendChild(container); }
    const toast = document.createElement('div'); toast.className = `toast toast-${type}`; toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-times-circle'} toast-icon"></i><span>${message}</span>`;
    container.appendChild(toast); setTimeout(() => { toast.remove(); }, 5000);
}

function filterTableRows() {
    const filter = document.getElementById("tableSearchInput").value.toUpperCase();
    const trs = document.getElementById("mainDataTable")?.querySelector("tbody")?.querySelectorAll("tr");
    if(!trs) return;
    for (const tr of trs) {
        let found = false; const tds = tr.querySelectorAll("td");
        for (const td of tds) { if (td.title.toUpperCase().includes(filter) || td.textContent.toUpperCase().includes(filter)) { found = true; break; } }
        tr.style.display = found ? "" : "none";
    }
}

const BROWSER_DECRYPT_KEY = "<?= SECRET_KEY ?>";
async function decryptBrowserSide() {
    const cells = (document.getElementById("mainDataTable") || document.getElementById("mainTable"))?.querySelectorAll("td");
    if (!cells) return;
    let keyBytes = new Uint8Array(32); keyBytes.set(new TextEncoder().encode(BROWSER_DECRYPT_KEY).slice(0, 32));
    let count = 0;
    try {
        const cryptoKey = await crypto.subtle.importKey("raw", keyBytes, "AES-CBC", false, ["decrypt"]);
        for (let cell of cells) {
            try {
                let parts = atob((cell.getAttribute('title') || cell.textContent).trim()).split("::");
                if (parts.length === 2) {
                    const decrypted = await crypto.subtle.decrypt({ name: "AES-CBC", iv: Uint8Array.from(parts[1], c => c.charCodeAt(0)) }, cryptoKey, Uint8Array.from(atob(parts[0]), c => c.charCodeAt(0)));
                    let text = new TextDecoder().decode(decrypted);
                    cell.innerHTML = `<span style="color:#00a884; font-weight:bold;"><i class="fas fa-unlock"></i> ${text}</span>`; cell.title = "Orijinal: " + text; count++;
                }
            } catch (e) {}
        }
        showToast(count > 0 ? `${count} mesaj başarıyla çözüldü!` : "Çözülecek veri bulunamadı.", count > 0 ? 'success' : 'danger');
    } catch (err) { showToast("Anahtar hatası!", "danger"); }
}
const myRandomMsgs = [
    "Yine mi sen? Şaka şaka, kral geldi açılın!",
    "Sunucular senin geldiğini görünce hafifçe titredi ama kriz teğet geçti.",
    "Sistem stabil çalışıyordu... ta ki sen giriş yapana kadar. Hoş geldin!",
    "Yine hangi tabloyu yanlışlıkla DROP etmeye geldin?",
    "Patlat bir SQL sorgusu da neşemizi bulalım!",
    "Dikkat! Ortama süper admin giriş yaptı, herkes ayağa kalksın.",
    "Log dosyaları 'Lütfen bizi silme' diye ağlaşıyor. Merhamet et patron!",
    "Giriş yapıldı: Yetki %100, kahve oranı %0, stres %150.",
    "Bugün neyi patlatıyoruz? Önce test sunucusu, sonra canlı!",
    "Umarım Cuma günü canlıya kod çıkmaya gelmemişsindir...",
    "Hoş geldin! Sen girince sunucu fanları heyecandan 5000 RPM'e çıktı.",
    "Format atmaya gelmediysen sıkıntı yok, buyur geç.",
    "Veritabanı: 'Yine geldi tipini sevdiğim...' Şaka şaka, hoş geldin!",
    "Açılın! Kodların efendisi, hatasız derlemelerin mimarı geldi.",
    "Son yedek 3 ay önce alındı ama kime ne anlatıyoruz ki? Salla gitsin!",
    "Panik yok! Alt tarafı tüm sistemin kaderi senin iki dudağının arasında.",
    "Bugün de 'Çalışıyorsa sakın dokunma' ilkesini çiğneyecek gibisin...",
    "Hoş geldin patron! Arkada 'DELETE FROM' komutu açık kalmış dikkat et.",
    "Sistem hazır, veriler taze, çaylar sıcak. Ne duruyorsun, bas tuşlara!",
    "Giriş başarılı! Kahveni içtiysen söyle de CPU kullanımını düşürelim."
];

window.addEventListener('DOMContentLoaded', () => { const rLine = document.getElementById('random-line'); if(rLine) rLine.textContent = myRandomMsgs[Math.floor(Math.random() * myRandomMsgs.length)]; });

// SOHBET YÖNETİMİ JAVASCRIPT FONKSİYONLARI

// Tab geçişleri
document.querySelectorAll('.chat-tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.chat-tab-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');

        document.querySelectorAll('.chat-tab-content').forEach(content => content.style.display = 'none');
        const target = this.getAttribute('data-target');
        document.getElementById(target).style.display = 'block';
    });
});

// Genel AJAX işleyici
async function doChatAction(action, dataObj = {}) {
    const fd = new FormData();
    fd.append('action', action);
    for(let key in dataObj) { fd.append(key, dataObj[key]); }

    try {
        const res = await fetch('adminpaneli.php', { method: 'POST', body: fd });
        const data = await res.json();
        showToast(data.msg, data.status);
        if(data.status === 'success') {
            setTimeout(() => location.reload(), 1500);
        }
    } catch (err) {
        showToast('Bağlantı hatası!', 'error');
    }
}

// Şifre değiştirme UI
function openChatPasswordModal(userId, username) {
    document.getElementById('chat-pwd-user-id').value = userId;
    document.getElementById('chat-pwd-username').innerText = username;
    const form = document.getElementById('chat-password-form');
    form.style.display = 'block';
    form.scrollIntoView({behavior: "smooth"});
}

async function submitChatPassword(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    try {
        const res = await fetch('adminpaneli.php', { method: 'POST', body: fd });
        const data = await res.json();
        showToast(data.msg, data.status);
        if(data.status === 'success') {
            e.target.reset();
            document.getElementById('chat-password-form').style.display = 'none';
        }
    } catch(err) {
        showToast('Bağlantı hatası', 'error');
    }
}

// Impersonate gönderim
async function submitChatImpersonate(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    try {
        const res = await fetch('adminpaneli.php', { method: 'POST', body: fd });
        const data = await res.json();
        showToast(data.msg, data.status);
        if(data.status === 'success') {
            e.target.reset();
        }
    } catch(err) {
        showToast('Hata oluştu.', 'error');
    }
}

// Browser side decrypt (sohbet mesajları için)
const CHAT_SECRET_KEY = "<?= SECRET_KEY ?>";
async function decryptChatMessages() {
    const cells = document.querySelectorAll('.encrypted-msg');
    let successCount = 0;

    const encoder = new TextEncoder();
    let keyBytes = new Uint8Array(32);
    keyBytes.set(encoder.encode(CHAT_SECRET_KEY).slice(0, 32));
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
