<?php
header('Content-Type: application/json');
require_once 'database.php';

$conn = connectToDatabase();
$sorgu = $conn->query("SELECT ayar_degeri FROM ayarlar WHERE ayar_anahtari = 'bakim_modu_aktif'");
$bakim = false;

if ($sorgu && $satir = $sorgu->fetch_assoc()) {
    $bakim = ($satir['ayar_degeri'] == '1');
}
$conn->close();

echo json_encode(['data' => $bakim]);