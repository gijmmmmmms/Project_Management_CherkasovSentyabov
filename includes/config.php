<?php
session_start();

define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'project_management');

try {
    $db = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8", DB_USER, DB_PASS);
} catch(PDOException $e) {
    die("Ошибка подключения: " . $e->getMessage());
}


function redirect($url) {
    header("Location: $url");
    exit();
}

function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        redirect('pages/login.php');
    }
}
?>