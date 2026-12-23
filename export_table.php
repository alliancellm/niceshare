<?php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {

    header("Location: admin.php");
    exit;
}



require_once 'database.php';

$conn = connectToDatabase();

$table_name = isset($_GET['table']) ? $_GET['table'] : '';

if (empty($table_name)) {
    echo "Tablo adı belirtilmedi!";
    exit;
}

$query = "SELECT * FROM `$table_name` LIMIT 1000";
$result = $conn->query($query);

if (!$result) {
    echo "Sorgu hatası: " . $conn->error;
    exit;
}

$conn->close();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $table_name . '_exp.csv"');

$output = fopen('php://output', 'w');

fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    fputcsv($output, array_keys($row));
    
    fputcsv($output, $row);
    
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, $row);
    }
}

fclose($output);
?>
