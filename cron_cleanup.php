<?php

// Bu betik, 'require_once' ile çağrıldığında çalışır.

error_reporting(0);

ini_set('display_errors', 0);

// TIMEZONE'U EN BAŞTA AYARLA - UPLOAD.PHP İLE AYNI OLMALI!

date_default_timezone_set('Europe/Istanbul');

// Gerekli veritabanı dosyasını güvenli yoldan dahil et

require_once __DIR__ . '/database.php';

// Veritabanı bağlantısını kur

$dbConnection = connectToDatabase();

// Bağlantı kurulamazsa işlemi sessizce sonlandır

if (!$dbConnection) {

    return;

}

// PHP'nin kendi saatini kullan (upload.php ile aynı mantık)

$currentTimestamp = time();

$now = date('Y-m-d H:i:s', $currentTimestamp);

// --- 1. DOSYALARI TEMİZLE (Süre veya İndirme Limiti Dolanlar) ---

// Önce sunucudan silinecek dosyaların yollarını al

$files_to_unlink = [];

$sql_select_files = "SELECT file_path FROM files WHERE expire_time < ? OR (view_limit > 0 AND download_count >= view_limit)";

if ($stmt = $dbConnection->prepare($sql_select_files)) {

    $stmt->bind_param("s", $now);

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {

        $files_to_unlink[] = $row['file_path'];

    }

    $stmt->close();

}

// Şimdi veritabanından ilgili dosya kayıtlarını sil

$sql_delete_files = "DELETE FROM files WHERE expire_time < ? OR (view_limit > 0 AND download_count >= view_limit)";

if ($stmt = $dbConnection->prepare($sql_delete_files)) {

    $stmt->bind_param("s", $now);

    $stmt->execute();

    $stmt->close();

}

// Son olarak fiziksel dosyaları sunucudan sil

foreach ($files_to_unlink as $filePath) {

    if (file_exists($filePath) && is_file($filePath)) {

        @unlink($filePath);

    }

}

// --- 2. METİNLERİ TEMİZLE (Süre veya Görüntüleme Limiti Dolanlar) ---

$sql_delete_texts = "DELETE FROM texts WHERE expire_time < ? OR (view_limit > 0 AND view_count >= view_limit)";

if ($stmt = $dbConnection->prepare($sql_delete_texts)) {

    $stmt->bind_param("s", $now);

    $stmt->execute();

    $stmt->close();

}

// Veritabanı bağlantısını kapat

$dbConnection->close();

?>