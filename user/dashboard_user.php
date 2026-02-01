<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

// Get user statistics
try {
    $user_id = $_SESSION['user_id'];
    
    // Items taken this month
    $items_this_month = $pdo->prepare("
        SELECT COALESCE(SUM(td.quantity), 0) as total
        FROM transactions t
        JOIN transaction_details td ON t.transaction_id = td.transaction_id
        WHERE t.user_id = ? AND MONTH(t.transaction_date) = MONTH(NOW()) AND YEAR(t.transaction_date) = YEAR(NOW())
    ");
    $items_this_month->execute([$user_id]);
    $monthly_items = $items_this_month->fetchColumn();
    
    // Transactions today
    $transactions_today = $pdo->prepare("
        SELECT COUNT(*) FROM transactions 
        WHERE user_id = ? AND DATE(transaction_date) = CURDATE()
    ");
    $transactions_today->execute([$user_id]);
    $daily_transactions = $transactions_today->fetchColumn();
    
    // Recent transactions
    $recent_transactions = $pdo->prepare("
        SELECT 
            t.transaction_code,
            t.transaction_date,
            GROUP_CONCAT(CONCAT(i.item_name, ' (', td.quantity, ')') SEPARATOR ', ') as items_summary
        FROM transactions t
        JOIN transaction_details td ON t.transaction_id = td.transaction_id
        JOIN items i ON td.item_id = i.item_id
        WHERE t.user_id = ?
        GROUP BY t.transaction_id
        ORDER BY t.transaction_date DESC
        LIMIT 5
    ");
    $recent_transactions->execute([$user_id]);
    $transactions = $recent_transactions->fetchAll();
    
    // Active announcements for users
    $announcements = $pdo->query("
        SELECT * FROM v_active_announcements 
        WHERE target_audience IN ('all', 'users_only') 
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
    <title>User Dashboard - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="dashboard-container">
    <!-- Sidebar -->
    <?php include '../includes/sidebar_user.php'; ?>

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
                <h1>Welcome Back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!</h1>
                <p>Ready to manage your office supplies? Here are your quick actions.</p>
            </div>

            <!-- Quick Actions for Users -->
            <div class="quick-actions">
                <a href="take_items.php" class="action-card">
                    <div class="action-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div>
                        <div style="font-weight: 600; margin-bottom: 3px;">Take Items</div>
                        <div style="font-size: 0.9rem; color: var(--text-muted);">Get office supplies</div>
                    </div>
                </a>
                
                <a href="my_transactions.php" class="action-card">
                    <div class="action-icon">
                        <i class="fas fa-history"></i>
                    </div>
                    <div>
                        <div style="font-weight: 600; margin-bottom: 3px;">My Transactions</div>
                        <div style="font-size: 0.9rem; color: var(--text-muted);">View your history</div>
                    </div>
                </a>
                
                <a href="browse_items.php" class="action-card">
                    <div class="action-icon">
                        <i class="fas fa-search"></i>
                    </div>
                    <div>
                        <div style="font-weight: 600; margin-bottom: 3px;">Browse Items</div>
                        <div style="font-size: 0.9rem; color: var(--text-muted);">Check availability</div>
                    </div>
                </a>
            </div>

            <!-- User Stats -->
            <div class="card-grid">
                <div class="card stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-shopping-bag"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($monthly_items); ?></div>
                    <div class="stat-label">Items Taken This Month</div>
                </div>
                
                <div class="card stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($daily_transactions); ?></div>
                    <div class="stat-label">Transactions Today</div>
                </div>
                
                <div class="card stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-number">0</div>
                    <div class="stat-label">Pending Returns</div>
                </div>
            </div>

            <!-- Recent Transactions -->
            <div class="activity-list">
                <div class="activity-header">
                    <h3 style="color: var(--text-primary);">My Recent Transactions</h3>
                </div>
                
                <?php if (!empty($transactions)): ?>
                    <?php foreach ($transactions as $transaction): ?>
                        <div class="activity-item">
                            <div class="activity-icon primary">
                                <i class="fas fa-shopping-cart"></i>
                            </div>
                            <div class="activity-content">
                                <div class="activity-title">
                                    Took: <?php echo htmlspecialchars($transaction['items_summary']); ?>
                                </div>
                                <div class="activity-time">
                                    <?php echo date('M j, Y g:i A', strtotime($transaction['transaction_date'])); ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="activity-item">
                        <div class="activity-content">
                            <div class="activity-title">No transactions yet</div>
                            <div class="activity-time">Start by taking some items!</div>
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
        setActiveNav('user-dashboard');
        
        // Setup theme toggle specifically
        const themeToggle = document.getElementById('themeToggle');
        if (themeToggle) {
            themeToggle.addEventListener('click', function() {
                toggleTheme();
            });
        }
        
        // Setup sidebar toggle
        const sidebarToggle = document.querySelector('.sidebar-toggle');
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', function() {
                toggleSidebar('userSidebar');
            });
        }
    });
</script>

</body>
</html>