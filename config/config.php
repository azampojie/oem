<?php
/**
 * Main Configuration File
 * Office Inventory System
 */

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Application Settings
define('APP_NAME', 'Office Inventory System');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/office-inventory/');

// Timezone setting
date_default_timezone_set('Asia/Kuala_Lumpur');

// Error reporting (set to 0 in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// File upload settings
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB
define('UPLOAD_PATH', __DIR__ . '/../assets/images/');
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif']);

// Pagination settings
define('ITEMS_PER_PAGE', 10);

// System settings
define('SYSTEM_EMAIL', 'admin@company.com');
define('COMPANY_NAME', 'Your Company Name');
define('COMPANY_ADDRESS', 'Your Company Address');

// Notification settings
define('ENABLE_EMAIL_NOTIFICATIONS', false); // Set to true when email is configured
define('LOW_STOCK_THRESHOLD', 5); // Default low stock threshold

// Transaction code format
define('TRANSACTION_CODE_PREFIX', 'TXN');

// Security settings
define('SESSION_TIMEOUT', 3600); // 1 hour in seconds
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 300); // 5 minutes

// Include database configuration
require_once __DIR__ . '/db.php';

// Helper functions
function redirect($url) {
    header("Location: $url");
    exit();
}

function sanitize_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function generateTransactionCode() {
    return TRANSACTION_CODE_PREFIX . '-' . date('Ymd') . '-' . sprintf('%04d', rand(1, 9999));
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function checkLogin() {
    if (!isLoggedIn()) {
        redirect('../login.php');
    }
    
    // Check session timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
        session_unset();
        session_destroy();
        redirect('../login.php');
    }
    
    $_SESSION['last_activity'] = time();
}

function checkAdminLogin() {
    checkLogin();
    if (!isAdmin()) {
        redirect('../user/dashboard_user.php');
    }
}

function formatCurrency($amount) {
    return 'RM ' . number_format($amount, 2);
}

function formatDate($date, $format = 'Y-m-d H:i:s') {
    return date($format, strtotime($date));
}

function getUserInitials($name) {
    $names = explode(' ', $name);
    $initials = '';
    foreach ($names as $n) {
        $initials .= strtoupper(substr($n, 0, 1));
    }
    return substr($initials, 0, 2);
}

function logActivity($user_id, $action, $table_affected = null, $record_id = null, $old_values = null, $new_values = null) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO system_logs (user_id, action, table_affected, record_id, old_values, new_values, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $user_id,
            $action,
            $table_affected,
            $record_id,
            $old_values ? json_encode($old_values) : null,
            $new_values ? json_encode($new_values) : null,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
        
        return true;
    } catch (PDOException $e) {
        error_log("Error logging activity: " . $e->getMessage());
        return false;
    }
}

function createNotification($user_id, $transaction_id, $type, $title, $message, $priority = 'medium') {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, transaction_id, notification_type, title, message, priority) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        return $stmt->execute([$user_id, $transaction_id, $type, $title, $message, $priority]);
    } catch (PDOException $e) {
        error_log("Error creating notification: " . $e->getMessage());
        return false;
    }
}

function uploadImage($file, $subfolder = '') {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return false;
    }
    
    // Build the upload directory path
    $uploadDir = UPLOAD_PATH;
    if ($subfolder) {
        $uploadDir .= $subfolder . '/';
    }
    
    // Create directory if it doesn't exist
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // Check file extension
    if (!in_array($fileExtension, ALLOWED_EXTENSIONS)) {
        return false;
    }
    
    // Check file size
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return false;
    }
    
    // Generate unique filename
    $fileName = uniqid() . '.' . $fileExtension;
    $filePath = $uploadDir . $fileName;
    
    if (move_uploaded_file($file['tmp_name'], $filePath)) {
        // Return the relative path from assets/images/
        return $subfolder ? $subfolder . '/' . $fileName : $fileName;
    }
    
    return false;
}

// Auto-update last activity for logged in users
if (isLoggedIn()) {
    $_SESSION['last_activity'] = time();
}
?>