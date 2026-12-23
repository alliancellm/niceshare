<?php
session_start(); 

if (isset($_GET["logout"])) {
    
    $_SESSION['message'] = "Başarıyla çıkış yapıldı."; 
    
    session_unset();
    session_destroy();
    

    header("Location: index.php");
    exit;
}
?>