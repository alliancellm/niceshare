<?php
function checkRateLimit($conn, $action_type, $max_requests = 5, $window_minutes = 10) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';

    // Süresi geçmiş kayıtları temizle
    $conn->query("DELETE FROM rate_limits WHERE started_at < NOW() - INTERVAL $window_minutes MINUTE");

    // Mevcut kaydı al
    $stmt = $conn->prepare("SELECT id, request_count FROM rate_limits WHERE ip_address = ? AND action_type = ?");
    $stmt->bind_param("ss", $ip, $action_type);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($result) {
        if ($result['request_count'] >= $max_requests) {
            log_security_event("Rate limit aşıldı: $action_type", basename($_SERVER['SCRIPT_NAME']));
            header("Location: error.php?msg=Çok fazla istek gönderdiniz. Lütfen bekleyin.");
            exit;
        }
        $stmt = $conn->prepare("UPDATE rate_limits SET request_count = request_count + 1 WHERE id = ?");
        $stmt->bind_param("i", $result['id']);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare("INSERT INTO rate_limits (ip_address, action_type, request_count, started_at) VALUES (?, ?, 1, NOW())");
        $stmt->bind_param("ss", $ip, $action_type);
        $stmt->execute();
        $stmt->close();
    }
}