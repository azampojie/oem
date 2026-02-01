<?php
session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] == 'admin') {
        header('Location: admin/dashboard_admin.php');
    } else {
        header('Location: user/dashboard_user.php');
    }
    exit();
}

require_once 'config/db.php';
require_once 'config/config.php';

$message = '';
$error = '';

// Handle signup
if ($_POST['action'] ?? '' == 'signup') {
    $staff_no = strtoupper(trim($_POST['staff_no']));
    $email = trim($_POST['email']);
    $full_name = trim($_POST['full_name']);
    $department = trim($_POST['department']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    try {
        // Validation
        if (empty($staff_no) || empty($email) || empty($full_name) || empty($password)) {
            throw new Exception("Please fill in all required fields.");
        }
        
        if ($password !== $confirm_password) {
            throw new Exception("Passwords do not match.");
        }
        
        if (strlen($password) < 6) {
            throw new Exception("Password must be at least 6 characters long.");
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Please enter a valid email address.");
        }
        
        // Check if staff number or email already exists
        $check_stmt = $pdo->prepare("SELECT staff_no, email FROM users WHERE staff_no = ? OR email = ?");
        $check_stmt->execute([$staff_no, $email]);
        $existing_user = $check_stmt->fetch();
        
        if ($existing_user) {
            if ($existing_user['staff_no'] === $staff_no) {
                throw new Exception("Staff number already exists.");
            } else {
                throw new Exception("Email address already exists.");
            }
        }
        
        // Create new user account
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("
            INSERT INTO users (staff_no, email, full_name, role, department, phone, password_hash, status) 
            VALUES (?, ?, ?, 'user', ?, ?, ?, 'active')
        ");
        
        $stmt->execute([
            $staff_no, 
            $email, 
            $full_name, 
            $department, 
            $phone, 
            $password_hash
        ]);
        
        $user_id = $pdo->lastInsertId();
        
        // Log registration activity
        $log_stmt = $pdo->prepare("INSERT INTO system_logs (user_id, action, ip_address, user_agent) VALUES (?, 'user_registration', ?, ?)");
        $log_stmt->execute([
            $user_id,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
        
        // Create notification for admins
        $admin_stmt = $pdo->prepare("SELECT user_id FROM users WHERE role = 'admin'");
        $admin_stmt->execute();
        $admins = $admin_stmt->fetchAll();
        
        foreach ($admins as $admin) {
            createNotification(
                $admin['user_id'],
                null,
                'system',
                'New User Registration',
                "New user {$full_name} ({$staff_no}) has registered for system access.",
                'medium'
            );
        }
        
        $message = "Account created successfully! You can now login with your credentials.";
        
    } catch (PDOException $e) {
        if ($e->getCode() == '23000') {
            $error = "Staff number or email already exists.";
        } else {
            $error = "Database error: " . $e->getMessage();
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<!-- Header dah buang -->

<div class="login-container" style="min-height: calc(100vh - 140px);">
    <div class="login-card" style="max-width: 600px;">
        <div class="login-header">
            <div class="logo">
                <i class="fas fa-user-plus"></i>
            </div>
            <h1>Create Account</h1>
            <p>Register for inventory system access</p>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success" style="margin-bottom: 20px; padding: 15px; background: var(--success); color: white; border-radius: 10px; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-check-circle"></i> 
                <div>
                    <?php echo htmlspecialchars($message); ?>
                    <div style="margin-top: 10px;">
                        <a href="login.php" style="color: white; text-decoration: underline;">← Back to Login</a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error" style="margin-bottom: 20px; padding: 15px; background: var(--danger); color: white; border-radius: 10px;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if (!$message): ?>
        <form method="POST" id="signupForm">
            <input type="hidden" name="action" value="signup">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="staff_no">Staff Number *</label>
                    <input type="text" id="staff_no" name="staff_no" class="form-input" required 
                           value="<?php echo htmlspecialchars($_POST['staff_no'] ?? ''); ?>"
                           placeholder="e.g., STF001" style="text-transform: uppercase;">
                </div>
                
                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" class="form-input" required
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                           placeholder="your.email@company.com">
                </div>
            </div>
            
            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" class="form-input" required
                       value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                       placeholder="Your Full Name">
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="department">Department</label>
                    <input type="text" id="department" name="department" class="form-input"
                           value="<?php echo htmlspecialchars($_POST['department'] ?? ''); ?>"
                           placeholder="e.g., Finance, IT, HR">
                </div>
                
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" class="form-input"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                           placeholder="012-345-6789">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="password">Password *</label>
                    <div style="position: relative;">
                        <input type="password" id="password" name="password" class="form-input" required
                               placeholder="Minimum 6 characters">
                        <button type="button" onclick="togglePassword('password')" 
                                style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-muted); cursor: pointer;">
                            <i class="fas fa-eye" id="password-eye"></i>
                        </button>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <div style="position: relative;">
                        <input type="password" id="confirm_password" name="confirm_password" class="form-input" required
                               placeholder="Re-enter password">
                        <button type="button" onclick="togglePassword('confirm_password')" 
                                style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-muted); cursor: pointer;">
                            <i class="fas fa-eye" id="confirm_password-eye"></i>
                        </button>
                    </div>
                </div>
            </div>
            
            <div style="background: var(--bg-primary); padding: 15px; border-radius: 10px; margin-bottom: 20px; font-size: 0.9rem; color: var(--text-secondary);">
                <h4 style="color: var(--text-primary); margin-bottom: 10px;">
                    <i class="fas fa-info-circle"></i> Registration Guidelines
                </h4>
                <ul style="margin: 0; padding-left: 20px;">
                    <li>Use your official staff number and company email</li>
                    <li>Your account will be created with User role access</li>
                    <li>Admin will be notified of your registration</li>
                    <li>Password must be at least 6 characters long</li>
                </ul>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-user-plus"></i>
                Create Account
            </button>
            
            <div style="text-align: center; margin-top: 20px;">
                <a href="login.php" style="color: var(--primary); text-decoration: none; font-size: 0.9rem;">
                    <i class="fas fa-arrow-left"></i> Already have an account? Sign In
                </a>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

<!-- Footer dah buang -->

<script src="assets/js/script.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initializeTheme();
        
        // Real-time clock for header and footer
        function updateClock() {
            const now = new Date();
            const options = {
                timeZone: 'Asia/Kuala_Lumpur',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: true
            };
            
            const timeString = now.toLocaleString('en-MY', options);
            const headerClock = document.getElementById('header-clock');
            const footerClock = document.getElementById('footer-clock');
            
            if (headerClock) headerClock.textContent = timeString;
            if (footerClock) footerClock.textContent = timeString;
        }
        
        updateClock();
        setInterval(updateClock, 1000);
        
        // Auto-uppercase staff number
        const staffNoInput = document.getElementById('staff_no');
        if (staffNoInput) {
            staffNoInput.addEventListener('input', function() {
                this.value = this.value.toUpperCase();
            });
        }
        
        // Form validation
        const form = document.getElementById('signupForm');
        if (form) {
            form.addEventListener('submit', function(e) {
                const password = document.getElementById('password').value;
                const confirmPassword = document.getElementById('confirm_password').value;
                
                if (password !== confirmPassword) {
                    e.preventDefault();
                    showNotification('Passwords do not match', 'error');
                    return false;
                }
                
                if (password.length < 6) {
                    e.preventDefault();
                    showNotification('Password must be at least 6 characters long', 'error');
                    return false;
                }
            });
        }
        
        // Real-time password match validation
        const confirmPasswordInput = document.getElementById('confirm_password');
        if (confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', function() {
                const password = document.getElementById('password').value;
                const confirmPassword = this.value;
                
                if (confirmPassword && password !== confirmPassword) {
                    this.style.borderColor = 'var(--danger)';
                } else {
                    this.style.borderColor = 'var(--border-color)';
                }
            });
        }
    });
    
    function togglePassword(fieldId) {
        const field = document.getElementById(fieldId);
        const eye = document.getElementById(fieldId + '-eye');
        
        if (field.type === 'password') {
            field.type = 'text';
            eye.className = 'fas fa-eye-slash';
        } else {
            field.type = 'password';
            eye.className = 'fas fa-eye';
        }
    }
</script>

</body>
</html>