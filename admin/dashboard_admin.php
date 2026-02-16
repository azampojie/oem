<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

// Get dashboard statistics
try {
    // Total items
    $total_items = $pdo->query("SELECT COUNT(*) FROM items WHERE status = 'active'")->fetchColumn();
    
    // Transactions today
    $transactions_today = $pdo->query("SELECT COUNT(*) FROM transactions WHERE DATE(transaction_date) = CURDATE()")->fetchColumn();
    
    // Low stock items
    $low_stock = $pdo->query("SELECT COUNT(*) FROM items WHERE current_stock <= minimum_stock AND status = 'active'")->fetchColumn();
    
    // Out of stock items
    $out_of_stock = $pdo->query("SELECT COUNT(*) FROM items WHERE current_stock = 0 AND status = 'active'")->fetchColumn();

    // Pending transactions (awaiting approval)
    $pending_transactions = $pdo->query("SELECT COUNT(*) FROM transactions WHERE status = 'pending'")->fetchColumn();
    
    // Recent activities
    $recent_activities = $pdo->query("
        SELECT 
            t.transaction_code,
            u.full_name,
            t.transaction_date,
            COUNT(td.item_id) as item_count
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
        WHERE t.transaction_date >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        GROUP BY t.transaction_id
        ORDER BY t.transaction_date DESC
        LIMIT 5
    ")->fetchAll();
    
    // Active announcements
    $announcements = $pdo->query("
        SELECT * FROM v_active_announcements 
        WHERE target_audience IN ('all', 'admin_only') 
        ORDER BY priority DESC, created_at DESC 
        LIMIT 3
    ")->fetchAll();
    
} catch (Exception $e) {
    $error = "Error loading dashboard data: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="dashboard-container">
    <!-- Sidebar -->
    <?php include '../includes/sidebar_admin.php'; ?>

    <main class="main-content">
        <!-- Topbar -->
        <?php include '../includes/topbar.php'; ?>

        <div class="dashboard-content">
            <!-- Announcements -->
            <?php if (!empty($announcements)): ?>
                <?php foreach ($announcements as $announcement): ?>
                    <div class="announcement-banner <?php echo $announcement['priority'] == 'high' ? 'urgent' : ''; ?>">
                        <i class="fas fa-<?php echo $announcement['announcement_type'] == 'urgent' ? 'exclamation-triangle' : 'bullhorn'; ?>"></i>
                        <div>
                            <strong><?php echo htmlspecialchars($announcement['title']); ?>:</strong> 
                            <?php echo htmlspecialchars($announcement['content']); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- Page Title -->
            <div class="page-title">
                <h1>Admin Dashboard</h1>
                <p>Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>! Here's what's happening with your inventory system today.</p>
            </div>

            <!-- Statistics Cards -->
            <div class="card-grid">
                <div class="card stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-boxes"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($total_items); ?></div>
                    <div class="stat-label">Total Items</div>
                </div>
                
                <div class="card stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($transactions_today); ?></div>
                    <div class="stat-label">Transactions Today</div>
                </div>

                <a href="transactions.php?status=pending" style="text-decoration: none;">
                    <div class="card stat-card" style="<?php echo $pending_transactions > 0 ? 'border: 2px solid var(--warning);' : ''; ?>">
                        <div class="stat-icon warning" style="background: var(--warning);">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-number" style="<?php echo $pending_transactions > 0 ? 'color: var(--warning);' : ''; ?>"><?php echo number_format($pending_transactions); ?></div>
                        <div class="stat-label">Pending Approval</div>
                    </div>
                </a>

                <div class="card stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($low_stock); ?></div>
                    <div class="stat-label">Low Stock Items</div>
                </div>
                
                <div class="card stat-card">
                    <div class="stat-icon danger">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($out_of_stock); ?></div>
                    <div class="stat-label">Out of Stock</div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="quick-actions">
                <a href="items.php?action=add" class="action-card">
                    <div class="action-icon">
                        <i class="fas fa-plus"></i>
                    </div>
                    <div>
                        <div style="font-weight: 600; margin-bottom: 3px;">Add New Item</div>
                        <div style="font-size: 0.9rem; color: var(--text-muted);">Add items to inventory</div>
                    </div>
                </a>
                
                <a href="stock_adjustment.php" class="action-card">
                    <div class="action-icon">
                        <i class="fas fa-edit"></i>
                    </div>
                    <div>
                        <div style="font-weight: 600; margin-bottom: 3px;">Stock Adjustment</div>
                        <div style="font-size: 0.9rem; color: var(--text-muted);">Adjust inventory levels</div>
                    </div>
                </a>
                
                <a href="users.php?action=add" class="action-card">
                    <div class="action-icon">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <div>
                        <div style="font-weight: 600; margin-bottom: 3px;">Add User</div>
                        <div style="font-size: 0.9rem; color: var(--text-muted);">Create new staff account</div>
                    </div>
                </a>
            </div>

            <!-- Recent Activities -->
            <div class="activity-list">
                <div class="activity-header">
                    <h3 style="color: var(--text-primary);">Recent Activities</h3>
                </div>
                
                <?php if (!empty($recent_activities)): ?>
                    <?php foreach ($recent_activities as $activity): ?>
                        <div class="activity-item">
                            <div class="activity-icon primary">
                                <i class="fas fa-shopping-cart"></i>
                            </div>
                            <div class="activity-content">
                                <div class="activity-title">
                                    <?php echo htmlspecialchars($activity['full_name']); ?> took 
                                    <?php echo $activity['item_count']; ?> item(s)
                                </div>
                                <div class="activity-time">
                                    <?php echo date('M j, Y g:i A', strtotime($activity['transaction_date'])); ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="activity-item">
                        <div class="activity-content">
                            <div class="activity-title">No recent activities</div>
                            <div class="activity-time">System is ready for use</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<!-- Footer -->
<?php include '../includes/footer.php'; ?>

<script src="../assets/js/script.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initializeTheme();
        setupNavigation();
        
        // Set active navigation
        setActiveNav('dashboard');
        
        // Setup theme toggle with notification functionality
        const themeToggleBtn = document.getElementById('themeToggle');
        if (themeToggleBtn) {
            themeToggleBtn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                toggleTheme();

                // Add click feedback for notification badge
                const notificationBadge = this.querySelector('.notification-badge');
                if (notificationBadge) {
                    // Briefly pause animation on click
                    notificationBadge.style.animation = 'none';
                    setTimeout(() => {
                        notificationBadge.style.animation = 'pulse 2s infinite';
                    }, 100);
                }
            });
        }
    });
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Setup sidebar submenu functionality
    document.querySelectorAll('.nav-link[data-submenu]').forEach((link) => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const parentItem = this.closest('.nav-item');
            
            // Close other expanded menus
            document.querySelectorAll('.nav-item.expanded').forEach(item => {
                if (item !== parentItem) {
                    item.classList.remove('expanded');
                }
            });
            
            // Toggle current menu
            parentItem.classList.toggle('expanded');
        });
    });
    
    console.log('Sidebar navigation setup complete!');
});
</script>

</body>
</html>