<?php
require_once 'includes/config.php';

if (isset($_SESSION['user_id'])) {
    redirect('pages/dashboard.php');
} else {
    redirect('pages/login.php');
}
?>