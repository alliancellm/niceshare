<?php
// serve_preview.php
session_start();
require_once "database.php";

if (!isset($_GET['f']) || !preg_match("/^[a-zA-Z0-9]+$/", $_GET['f'])) {
    http_response_code(400);
    exit("Geçersiz dosya kimliği.");
}

$contentID = $_GET['f'];

$db = connectToDatabase();
$stmt = $db->prepare("SELECT file_path, file_type, is_protected, password FROM files WHERE file_id = ?");
$stmt->bind_param("s", $contentID);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404); 
    exit("Dosya bulunamadı.");
}

$fileInfo = $result->fetch_assoc();
$stmt->close();
$db->close();

$isProtected = (int)$fileInfo['is_protected'] > 0;
if ($isProtected && (!isset($_SESSION["password_verified_" . $contentID]) || $_SESSION["password_verified_" . $contentID] !== true)) {
    http_response_code(403);
    exit("Erişim yetkiniz yok.");
}

$filePath = $fileInfo['file_path'];
if (!file_exists($filePath)) {
    http_response_code(404);
    exit("Dosya sunucuda bulunamadı.");
}

header("Content-Type: " . $fileInfo['file_type']);

header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; object-src 'none'; script-src 'none';");

header("Content-Disposition: inline; filename=\"" . basename($filePath) . "\"");

readfile($filePath);
exit;
?>