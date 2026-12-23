<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');

require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/database.php';

$maintenance = false;

try {
    if (isAppInstalled()) {
        $conn = connectToDatabase();
        if ($conn && !$conn->connect_error) {
            $res = $conn->query("SELECT ayar_degeri FROM ayarlar WHERE ayar_anahtari = 'bakim_modu_aktif'");
            if ($res && ($row = $res->fetch_assoc())) {
                $maintenance = ((string)$row['ayar_degeri'] === '1');
            }
            $conn->close();
        }
    }
} catch (Throwable $e) {
    $maintenance = false;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

echo json_encode([
    'ok' => true,
    'maintenance' => $maintenance,
    'data' => $maintenance,
], JSON_UNESCAPED_UNICODE);
exit();
