<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 405 Method Not Allowed');
    echo json_encode(['status' => 'danger', 'message' => 'Yalnızca POST istekleri kabul edilir.']);
    exit;
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['status' => 'danger', 'message' => 'Yetkisiz erişim. Lütfen tekrar giriş yapın.']);
    exit;
}

$is_superadmin = ((!empty($is_superadmin)));
$can_edit = $is_superadmin || (isset($_SESSION["can_edit"]) && $_SESSION["can_edit"] == 1);

if (!$can_edit) {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['status' => 'danger', 'message' => 'Dosya kaydetme yetkiniz bulunmuyor.']);
    exit;
}

$file_param = $_POST['file_path_save'] ?? null;
$file_content = $_POST['file_content_save'] ?? null;
$base_dir = __DIR__;

if ($file_param === null || $file_content === null) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['status' => 'danger', 'message' => 'Eksik parametreler.']);
    exit;
}

$response = [];
$abs_path = realpath($base_dir . DIRECTORY_SEPARATOR . $file_param);

if ($abs_path && strpos($abs_path, $base_dir) === 0 && is_file($abs_path)) {
    if (is_writable($abs_path)) {
        if (file_put_contents($abs_path, $file_content) !== false) {
            $response = ['status' => 'success', 'message' => htmlspecialchars(basename($file_param)) . ' başarıyla kaydedildi.'];
        } else {
            $response = ['status' => 'danger', 'message' => 'Dosya kaydedilemedi. Sunucu hatası.'];
        }
    } else {
        $response = ['status' => 'danger', 'message' => 'Dosya yazılamaz. İzinleri kontrol edin.'];
    }
} else {
    $response = ['status' => 'danger', 'message' => 'Geçersiz dosya yolu veya dosya bulunamadı.'];
}

echo json_encode($response);
exit;