<?php
declare(strict_types=1);

ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/app/users.php';
require_once __DIR__ . '/app/database.php';

function send_json_response(array $payload, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit();
}

$response = ['success' => false, 'message' => 'Geçersiz bir istek yapıldı.'];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['action'])) {
        send_json_response($response, 400);
    }

    // CSRF validation when token is present in session
    if (!empty($_SESSION['csrf_token'])) {
        $postedCsrf = (string)($_POST['csrf_token'] ?? '');
        if ($postedCsrf === '' || !hash_equals($_SESSION['csrf_token'], $postedCsrf)) {
            send_json_response(['success' => false, 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.'], 403);
        }
    }

    $action = (string)$_POST['action'];

    if ($action === 'register' && isset($_POST['username'], $_POST['password'], $_POST['email'])) {
        $username = trim((string)$_POST['username']);
        $password = (string)$_POST['password'];
        $email = trim((string)$_POST['email']);

        if ($username === '' || $password === '' || $email === '') {
            $response['message'] = 'Tüm alanların doldurulması zorunludur.';
        } elseif (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
            $response['message'] = 'Kullanıcı adı 3–50 karakter olmalı ve yalnızca harf, rakam veya alt çizgi içermelidir.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $response['message'] = 'Geçerli bir e-posta adresi girin.';
        } elseif (strlen($password) < 6) {
            $response['message'] = 'Şifre en az 6 karakter olmalıdır.';
        } else {
            if (registerUser($username, $password, $email)) {
                loginUser($username, $password);
                session_regenerate_id(true);
                $response = [
                    'success' => true,
                    'message' => 'Kayıt başarılı! Yönlendiriliyorsunuz...',
                ];
            } else {
                $response['message'] = 'Kayıt başarısız. Kullanıcı adı veya e-posta zaten kullanılıyor olabilir.';
            }
        }
    } elseif ($action === 'login' && isset($_POST['username'], $_POST['password'])) {
        $username = trim((string)$_POST['username']);
        $password = (string)$_POST['password'];

        if ($username === '' || $password === '') {
            $response['message'] = 'Kullanıcı adı ve şifre alanları boş bırakılamaz.';
        } elseif (loginUser($username, $password)) {
            session_regenerate_id(true);
            $response = [
                'success' => true,
                'message' => 'Giriş başarılı! Sayfa yenileniyor...',
            ];
        } else {
            $response['message'] = 'Giriş başarısız. Kullanıcı adı veya şifre hatalı.';
        }
    }
} catch (Throwable $e) {
    send_json_response(['success' => false, 'message' => 'İşlem sırasında bir sunucu hatası oluştu.'], 500);
}

send_json_response($response, 200);
