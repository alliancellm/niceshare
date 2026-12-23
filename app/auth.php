<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Temel Oturum ve Gerçek Yetki Değişkenleri
$user_role = $_SESSION["user_role"] ?? "guest";
$username = $_SESSION["username"] ?? "yetkili";

$allowed_pages = is_array($_SESSION["allowed_pages"] ?? null) ? $_SESSION["allowed_pages"] : [];
$allowed_tables = is_array($_SESSION["allowed_tables"] ?? null) ? $_SESSION["allowed_tables"] : [];

$is_admin = (!empty($_SESSION["admin_logged_in"]) && $_SESSION["admin_logged_in"] === true)
    || $user_role === "admin";
$is_superadmin = $is_admin
    && in_array("ALL", $allowed_pages, true)
    && in_array("ALL", $allowed_tables, true);

$can_edit = $is_superadmin || (!empty($_SESSION["can_edit"]) && $_SESSION["can_edit"] == 1);
$can_delete = $is_superadmin || (!empty($_SESSION["can_delete"]) && $_SESSION["can_delete"] == 1);

// Global Kapsam Atamaları
$GLOBALS["user_role"] = $user_role;
$GLOBALS["username"] = $username;
$GLOBALS["is_admin"] = $is_admin;
$GLOBALS["is_superadmin"] = $is_superadmin;
$GLOBALS["can_edit"] = $can_edit;
$GLOBALS["can_delete"] = $can_delete;
$GLOBALS["allowed_pages"] = $allowed_pages;
$GLOBALS["allowed_tables"] = $allowed_tables;

// 2. Yardımcı Fonksiyonlar
function can_access_page($page_name)
{
    global $is_superadmin, $allowed_pages;
    return $is_superadmin
        || in_array("ALL", $allowed_pages, true)
        || in_array($page_name, $allowed_pages, true);
}

function can_access_table($table_name)
{
    global $is_superadmin, $allowed_tables;
    return $is_superadmin
        || in_array("ALL", $allowed_tables, true)
        || in_array($table_name, $allowed_tables, true);
}

// 3. Otomatik Sayfa Erişim Kontrolü
$current_page = basename($_SERVER["PHP_SELF"] ?? "");
$restricted_pages = ["cmd.php", "sql_sorgu.php"];

if (in_array($current_page, $restricted_pages, true) && !can_access_page($current_page)) {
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
    global $is_admin, $is_superadmin, $user_role;

    if ($require_auth && !$is_admin) {
        header("Location: /admin.php");
        exit();
    }

    if (!empty($allowed_roles)) {
        if ($is_superadmin) {
            return;
        }
        if (in_array("superadmin", $allowed_roles, true) && !$is_superadmin) {
            http_response_code(403);
            die('<body style="background:#0f131a;color:#c65648;display:flex;justify-content:center;align-items:center;height:100vh;font-family:monospace;font-size:18px;">403 - BU SAYFAYA ERİŞİM YETKİNİZ BULUNMAMAKTADIR.</body>');
        }
        if (!in_array($user_role, $allowed_roles, true) && !$is_admin) {
            http_response_code(403);
            die('<body style="background:#0f131a;color:#c65648;display:flex;justify-content:center;align-items:center;height:100vh;font-family:monospace;font-size:18px;">403 - BU SAYFAYA ERİŞİM YETKİNİZ BULUNMAMAKTADIR.</body>');
        }
    }
}
