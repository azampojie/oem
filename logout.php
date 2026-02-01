<?php
session_start();
require_once 'config/db.php';
require_once 'config/config.php';

// Log logout activity if user is logged in
if (isLoggedIn()) {
    logActivity($_SESSION['user_id'], 'logout');
}

// Destroy session
session_unset();
session_destroy();

// Redirect to login page
header('Location: login.php');
exit();
?>