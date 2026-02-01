<?php
/**
 * Database Configuration File
 * Office Inventory System
 */

// Database credentials
define('DB_HOST', 'localhost');
define('DB_NAME', 'office_inventory');
define('DB_USER', 'root');
define('DB_PASS', '');  // Default Laragon password is empty
define('DB_CHARSET', 'utf8mb4');

// Database connection options
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    // Create PDO connection
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    
    // Set timezone to Malaysia
    $pdo->exec("SET time_zone = '+08:00'");
    
} catch (PDOException $e) {
    // Log error (in production, don't show detailed error to user)
    error_log("Database connection failed: " . $e->getMessage());
    
    // Show user-friendly error message
    die("
        <div style='
            max-width: 500px; 
            margin: 50px auto; 
            padding: 30px; 
            background: #f8d7da; 
            border: 1px solid #f5c6cb; 
            border-radius: 10px; 
            font-family: Arial, sans-serif;
            text-align: center;
        '>
            <h3 style='color: #721c24; margin-bottom: 15px;'>Database Connection Error</h3>
            <p style='color: #721c24; margin-bottom: 20px;'>
                Unable to connect to the database. Please check your configuration.
            </p>
            <div style='background: #fff; padding: 15px; border-radius: 5px; font-size: 0.9em;'>
                <strong>Make sure:</strong><br>
                • MySQL server is running<br>
                • Database 'office_inventory' exists<br>
                • Database credentials are correct<br>
                • Run the database schema first
            </div>
        </div>
    ");
}

// Function to test database connection
function testDatabaseConnection() {
    global $pdo;
    try {
        $stmt = $pdo->query('SELECT 1');
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

// Function to initialize database (create tables if not exist)
function initializeDatabase() {
    global $pdo;
    
    try {
        // Check if users table exists
        $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
        if ($stmt->rowCount() == 0) {
            // Database not initialized
            return false;
        }
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

// Create default admin user if not exists
function createDefaultAdmin() {
    global $pdo;
    
    try {
        // Check if admin exists
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin'");
        $stmt->execute();
        $adminCount = $stmt->fetchColumn();
        
        if ($adminCount == 0) {
            // Create default admin
            $adminData = [
                'staff_no' => 'ADM001',
                'email' => 'admin@company.com',
                'full_name' => 'System Administrator',
                'role' => 'admin',
                'department' => 'IT',
                'phone' => '012-3456789',
                'password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
                'status' => 'active'
            ];
            
            $sql = "INSERT INTO users (staff_no, email, full_name, role, department, phone, password_hash, status) 
                    VALUES (:staff_no, :email, :full_name, :role, :department, :phone, :password_hash, :status)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($adminData);
            
            // Create sample user
            $userData = [
                'staff_no' => 'STF001',
                'email' => 'user@company.com',
                'full_name' => 'John Doe',
                'role' => 'user',
                'department' => 'Finance',
                'phone' => '012-9876543',
                'password_hash' => password_hash('user123', PASSWORD_DEFAULT),
                'status' => 'active'
            ];
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($userData);
            
            return true;
        }
        return false;
    } catch (PDOException $e) {
        error_log("Error creating default users: " . $e->getMessage());
        return false;
    }
}

// Auto-create default users if database is initialized but no admin exists
if (initializeDatabase()) {
    createDefaultAdmin();
}
?>