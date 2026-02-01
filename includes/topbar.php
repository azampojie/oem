<?php
// Ensure config is loaded
if (!function_exists('getUserInitials')) {
    require_once '../config/config.php';
}

// Get user initials for avatar
$userInitials = getUserInitials($_SESSION['full_name']);
?>

<header class="topbar">
    <div class="topbar-left">
        <button class="sidebar-toggle" id="sidebarToggle">
            <i class="fas fa-bars"></i>
        </button>
        <h2 id="pageTitle">Dashboard</h2>
    </div>
    
    <div class="topbar-right">
        <!-- Combined Theme Toggle with Notifications -->
        <button class="theme-toggle" id="themeToggle" style="position: relative;">
            <i class="fas fa-moon"></i>
            <?php if (isAdmin()): ?>
                <?php
                // Get unread notification count
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = FALSE");
                $stmt->execute([$_SESSION['user_id']]);
                $unreadCount = $stmt->fetchColumn();

                if ($unreadCount > 0):
                ?>
                <span class="notification-badge" style="
                    position: absolute;
                    top: -5px;
                    right: -5px;
                    background: var(--danger);
                    color: white;
                    border-radius: 50%;
                    width: 18px;
                    height: 18px;
                    font-size: 10px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-weight: bold;
                    animation: pulse 2s infinite;
                "><?php echo $unreadCount > 9 ? '9+' : $unreadCount; ?></span>
                <?php endif; ?>
            <?php endif; ?>
        </button>
        
        <!-- User Info -->
        <div class="user-info">
            <div class="user-avatar"><?php echo $userInitials; ?></div>
            <div>
                <div style="font-weight: 600; color: var(--text-primary);">
                    <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                </div>
                <div style="font-size: 0.8rem; color: var(--text-muted);">
                    <?php 
                    if ($_SESSION['role'] === 'admin') {
                        echo 'Administrator';
                    } else {
                        echo htmlspecialchars($_SESSION['department']);
                    }
                    ?>
                </div>
            </div>
        </div>
        
        <!-- Logout -->
        <a href="../logout.php" class="btn" style="background: var(--danger); color: white; padding: 8px 15px; text-decoration: none;" 
           onclick="return confirm('Are you sure you want to logout?')">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>
</header>