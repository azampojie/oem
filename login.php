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

// Handle login
if ($_POST['action'] ?? '' == 'login') {
    require_once 'config/db.php';
    
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (!empty($email) && !empty($password)) {
        $stmt = $pdo->prepare("SELECT user_id, staff_no, email, full_name, role, department, password_hash, status FROM users WHERE email = ? AND status = 'active'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password_hash'])) {
            // Set session
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['staff_no'] = $user['staff_no'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['department'] = $user['department'];
            
            // Log login activity
            $log_stmt = $pdo->prepare("INSERT INTO system_logs (user_id, action, ip_address, user_agent) VALUES (?, 'login', ?, ?)");
            $log_stmt->execute([
                $user['user_id'],
                $_SERVER['REMOTE_ADDR'] ?? '',
                $_SERVER['HTTP_USER_AGENT'] ?? ''
            ]);
            
            // Redirect based on role
            if ($user['role'] == 'admin') {
                header('Location: admin/dashboard_admin.php');
            } else {
                header('Location: user/dashboard_user.php');
            }
            exit();
        } else {
            $error = "Invalid email or password.";
        }
    } else {
        $error = "Please fill in all fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - OSMAS</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="login-container">
    <div class="login-card">
        <div class="login-header">
            <div class="logo">KOD</div>
            <h1>Office Supplies Management System</h1>
            <p>Sign in to your account</p>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error" style="margin-bottom: 20px; padding: 15px; background: var(--danger); color: white; border-radius: 10px;">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST">
            <input type="hidden" name="action" value="login">
            
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-input" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            </div>
            
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-input" required>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-sign-in-alt"></i>
                Sign In
            </button>
        </form>
            <div style="text-align: center; margin-top: 20px;">
                <a href="signup.php" style="color: var(--primary); text-decoration: none; font-size: 0.9rem;">
                    <i class="fas fa-user-plus"></i> Don't have an account? Sign Up
                </a>
            </div>
        <div style="margin-top: 20px; text-align: center; font-size: 0.9rem; color: var(--text-muted);">
            <p>Need help?</p>
                <p><strong>Contact :</strong> azamfauzi @ 0129603457</p>
        </div>
    </div>
</div>

<script src="assets/js/script.js"></script>
<script>
    // Theme initialization
    document.addEventListener('DOMContentLoaded', function() {
        initializeTheme();
    });
</script>

</body>
</html>