<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'users.php';
require_once 'database.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'Geçersiz bir istek yapıldı.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'register' && isset($_POST['username'], $_POST['password'], $_POST['email'])) {
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        $email = trim($_POST['email']);

        if (empty($username) || empty($password) || empty($email)) {
            $response['message'] = 'Tüm alanların doldurulması zorunludur.';
        } else {
            $result = registerUser($username, $password, $email);
            if ($result) {
                $response['success'] = true;
                $response['message'] = 'Kayıt başarılı! Giriş yapmak için yönlendiriliyorsunuz.';
                
                // Kayıttan sonra otomatik giriş yap
                loginUser($username, $password);
            } else {
                $response['message'] = 'Kayıt başarısız. Kullanıcı adı veya e-posta zaten kullanılıyor olabilir.';
            }
        }
    } 
    elseif ($action === 'login' && isset($_POST['username'], $_POST['password'])) {
        $username = trim($_POST['username']);
        $password = $_POST['password'];

        if (empty($username) || empty($password)) {
            $response['message'] = 'Kullanıcı adı ve şifre alanları boş bırakılamaz.';
        } else {
            if (loginUser($username, $password)) {
                $response['success'] = true;
                $response['message'] = 'Giriş başarılı! Sayfa yenileniyor...';
            } else {
                $response['message'] = 'Giriş başarısız. Kullanıcı adı veya şifre hatalı.';
            }
        }
    }
}

echo json_encode($response);
exit();
?>