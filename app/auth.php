<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Temel Oturum ve Yetki Değişkenleri
$user_role = $_SESSION["user_role"] ?? "guest";
$username = $_SESSION["username"] ?? "yetkili";

$is_god = $user_role === "god";
$is_admin = $user_role === "admin" || $is_god;

$allowed_pages = $_SESSION["allowed_pages"] ?? [];
$allowed_tables = $_SESSION["allowed_tables"] ?? [];

$can_edit =
    $is_god || (!empty($_SESSION["can_edit"]) && $_SESSION["can_edit"] == 1);
$can_delete =
    $is_god ||
    (!empty($_SESSION["can_delete"]) && $_SESSION["can_delete"] == 1);

// Global Kapsam Atamaları (require edilen dosyada direkt erişim için)
$GLOBALS["user_role"] = $user_role;
$GLOBALS["username"] = $username;
$GLOBALS["is_god"] = $is_god;
$GLOBALS["is_admin"] = $is_admin;
$GLOBALS["can_edit"] = $can_edit;
$GLOBALS["can_delete"] = $can_delete;
$GLOBALS["allowed_pages"] = $allowed_pages;
$GLOBALS["allowed_tables"] = $allowed_tables;

// 2. Yardımcı Fonksiyonlar
function can_access_page($page_name)
{
    global $is_god, $allowed_pages;
    return $is_god ||
        in_array("ALL", $allowed_pages, true) ||
        in_array($page_name, $allowed_pages, true);
}

function can_access_table($table_name)
{
    global $is_god, $allowed_tables;
    return $is_god ||
        in_array("ALL", $allowed_tables, true) ||
        in_array($table_name, $allowed_tables, true);
}

// 3. Otomatik Sayfa Erişim Kontrolü
$current_page = basename($_SERVER["PHP_SELF"]);
$restricted_pages = ["cmd.php", "sql.php"]; // Kontrol edilmesini istediğiniz sayfalar

if (
    in_array($current_page, $restricted_pages) &&
    !can_access_page($current_page)
) {
    $_SESSION["toast_message"] = "Bu sayfaya erişim yetkiniz yok.";
    $_SESSION["toast_type"] = "danger";
    header("Location: /admin/adminpaneli.php");
    exit();
}
/**
 * Sayfa Erişim Yetkisi Kontrol Eden Modüler Fonksiyon
 */
function check_access(array $allowed_roles = [], bool $require_auth = true)
{
    global $is_god, $user_role;

    if (
        $require_auth &&
        (!isset($_SESSION["user_role"]) || $user_role === "guest")
    ) {
        header("Location: /admin.php");
        exit();
    }

    if (!empty($allowed_roles)) {
        if ($is_god) {
            return;
        }

        if (!in_array($user_role, $allowed_roles, true)) {
            http_response_code(403);
            die(
                '<body style="background:#000;color:red;display:flex;justify-content:center;align-items:center;height:100vh;font-family:monospace;font-size:20px;">403 - BU SAYFAYA ERİŞİM YETKİNİZ BULUNMAMAKTADIR.</body>'
            );
        }
    }
}
?>
