<?php
header('Content-Type: text/html; charset=utf-8');
require_once 'database.php';

function createUsersTable() {
    $conn = connectToDatabase();
    
    $usersTableQuery = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE,
        password VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        email VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $conn->query($usersTableQuery);
    $conn->close();
}

function registerUser($username, $password, $email) {
    $conn = connectToDatabase();
    
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
    $checkStmt->bind_param("ss", $username, $email);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        $checkStmt->close();
        $conn->close();
        return false;
    }
    
    $checkStmt->close();
    
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    
    $stmt = $conn->prepare("INSERT INTO users (username, password, email) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $username, $hashedPassword, $email);
    
    $result = $stmt->execute();
    
    $stmt->close();
    $conn->close();
    
    return $result;
}

function loginUser($username, $password) {
    $conn = connectToDatabase();
    
    $stmt = $conn->prepare("SELECT id, username, password FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $stmt->close();
            $conn->close();
            return true;
        }
    }
    
    $stmt->close();
    $conn->close();
    return false;
}

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function getUserFiles($userId) {
    $conn = connectToDatabase();
    
    $stmt = $conn->prepare("SELECT * FROM files WHERE user_id = ? ORDER BY upload_time DESC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $files = [];
    while ($row = $result->fetch_assoc()) {
        $files[] = $row;
    }
    
    $stmt->close();
    $conn->close();
    
    return $files;
}

function getUserTexts($userId) {
    $conn = connectToDatabase();
    
    $stmt = $conn->prepare("SELECT * FROM texts WHERE user_id = ? ORDER BY upload_time DESC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $texts = [];
    while ($row = $result->fetch_assoc()) {
        $texts[] = $row;
    }
    
    $stmt->close();
    $conn->close();
    
    return $texts;
}

function deleteUserFile($fileId, $userId) {
    $conn = connectToDatabase();
    
    $stmt = $conn->prepare("SELECT file_path FROM files WHERE file_id = ? AND user_id = ?");
    $stmt->bind_param("si", $fileId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $file = $result->fetch_assoc();
        
        if (file_exists($file['file_path'])) {
            unlink($file['file_path']);
        }
        
        $deleteStmt = $conn->prepare("DELETE FROM files WHERE file_id = ? AND user_id = ?");
        $deleteStmt->bind_param("si", $fileId, $userId);
        $success = $deleteStmt->execute();
        $deleteStmt->close();
        
        $stmt->close();
        $conn->close();
        
        return $success;
    }
    
    $stmt->close();
    $conn->close();
    
    return false;
}

function deleteUserText($textId, $userId) {
    $conn = connectToDatabase();
    
    $stmt = $conn->prepare("DELETE FROM texts WHERE text_id = ? AND user_id = ?");
    $stmt->bind_param("si", $textId, $userId);
    $success = $stmt->execute();
    
    $stmt->close();
    $conn->close();
    
    return $success;
}

function updateUserText($textId, $userId, $newContent) {
    $conn = connectToDatabase();
    
    $stmt = $conn->prepare("UPDATE texts SET content = ? WHERE text_id = ? AND user_id = ?");
    $stmt->bind_param("ssi", $newContent, $textId, $userId);
    $success = $stmt->execute();
    
    $stmt->close();
    $conn->close();
    
    return $success;
}

function logoutUser() {
    $_SESSION = array();
    
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    session_destroy();
}

function addUserIdToFilesTable() {
    $conn = connectToDatabase();
    
    $checkColumnQuery = "SHOW COLUMNS FROM files LIKE 'user_id'";
    $result = $conn->query($checkColumnQuery);
    if ($result->num_rows == 0) {
        $conn->query("ALTER TABLE files ADD COLUMN user_id INT DEFAULT NULL");
    }
    
    $conn->close();
}

function addUserIdToTextsTable() {
    $conn = connectToDatabase();
    
    $checkColumnQuery = "SHOW COLUMNS FROM texts LIKE 'user_id'";
    $result = $conn->query($checkColumnQuery);
    if ($result->num_rows == 0) {
        $conn->query("ALTER TABLE texts ADD COLUMN user_id INT DEFAULT NULL");
    }
    
    $conn->close();
}

createUsersTable();
addUserIdToFilesTable();
addUserIdToTextsTable();
?>