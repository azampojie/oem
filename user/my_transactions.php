<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check if user is logged in
checkLogin();

$user_id = $_SESSION['user_id'];
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$limit = 10;
$offset = ($page - 1) * $limit;

// Build query conditions
$where_conditions = ["t.user_id = ?"];
$params = [$user_id];

if ($search) {
    $where_conditions[] = "(t.transaction_code LIKE ? OR t.notes LIKE ? OR i.item_name LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
}

if ($status_filter) {
    $where_conditions[] = "t.status = ?";
    $params[] = $status_filter;
}

if ($date_from) {
    $where_conditions[] = "DATE(t.transaction_date) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $where_conditions[] = "DATE(t.transaction_date) <= ?";
    $params[] = $date_to;
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Get total count for pagination
$count_query = "
    SELECT COUNT(DISTINCT t.transaction_id) 
    FROM transactions t 
    LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
    LEFT JOIN items i ON td.item_id = i.item_id
    $where_clause
";
$count_stmt = $pdo->prepare($count_query);
$count_stmt->execute($params);
$total_transactions = $count_stmt->fetchColumn();
$total_pages = ceil($total_transactions / $limit);

// Get user transactions with details
$transactions_query = "
    SELECT 
        t.*,
        COUNT(td.item_id) as item_count,
        SUM(td.quantity) as total_quantity,
        SUM(td.total_value) as total_value,
        GROUP_CONCAT(
            CONCAT(i.item_name, ' (', td.quantity, ' ', i.unit, ')')
            ORDER BY i.item_name
            SEPARATOR ', '
        ) as items_summary
    FROM transactions t
    LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
    LEFT JOIN items i ON td.item_id = i.item_id
    $where_clause
    GROUP BY t.transaction_id
    ORDER BY t.transaction_date DESC
    LIMIT $limit OFFSET $offset
";

$transactions_stmt = $pdo->prepare($transactions_query);
$transactions_stmt->execute($params);
$transactions = $transactions_stmt->fetchAll();

// Get user statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_transactions,
        SUM(td.quantity) as total_items_taken,
        SUM(td.total_value) as total_value,
        MAX(t.transaction_date) as last_transaction,
        COUNT(CASE WHEN t.transaction_date >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as this_month_transactions
    FROM transactions t
    LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
    WHERE t.user_id = ?
";
$stats_stmt = $pdo->prepare($stats_query);
$stats_stmt->execute([$user_id]);
$user_stats = $stats_stmt->fetch();

// Get specific transaction details if viewing one
$transaction_details = [];
$view_transaction = $_GET['view'] ?? null;
if ($view_transaction) {
    $details_query = "
        SELECT 
            td.*,
            i.item_name,
            i.item_code,
            i.unit,
            i.image_path
        FROM transaction_details td
        JOIN items i ON td.item_id = i.item_id
        JOIN transactions t ON td.transaction_id = t.transaction_id
        WHERE t.transaction_code = ? AND t.user_id = ?
        ORDER BY i.item_name
    ";
    $details_stmt = $pdo->prepare($details_query);
    $details_stmt->execute([$view_transaction, $user_id]);
    $transaction_details = $details_stmt->fetchAll();
    
    // Get transaction info
    $transaction_info_stmt = $pdo->prepare("SELECT * FROM transactions WHERE transaction_code = ? AND user_id = ?");
    $transaction_info_stmt->execute([$view_transaction, $user_id]);
    $transaction_info = $transaction_info_stmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Transactions - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .transaction-card {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
            position: relative;
        }
        
        .transaction-card:hover {
            box-shadow: var(--shadow-lg);
            transform: translateY(-2px);
        }
        
        .transaction-code {
            font-family: 'Courier New', monospace;
            background: var(--bg-primary);
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: bold;
            color: var(--primary);
        }
        
        .status-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            color: white;
        }
        
        .status-completed { background: var(--success); }
        .status-pending { background: var(--warning); }
        .status-cancelled { background: var(--danger); }
        
        .items-preview {
            background: var(--bg-primary);
            padding: 10px;
            border-radius: 8px;
            margin: 10px 0;
            font-size: 0.9rem;
            color: var(--text-secondary);
        }
        
        .stat-card {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            box-shadow: var(--shadow);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }
        
        .detail-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            align-items: center;
            justify-content: center;
        }
        
        .detail-modal.show {
            display: flex;
        }
        
        .detail-content {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            max-width: 800px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .item-detail {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            margin-bottom: 10px;
        }
        
        .item-image {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            object-fit: cover;
        }
        
        .item-placeholder {
            width: 50px;
            height: 50px;
            background: var(--bg-accent);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
        }
    </style>
</head>
<body>

<div class="dashboard-container">
    <!-- Sidebar -->
    <?php include '../includes/sidebar_user.php'; ?>

    <main class="main-content">
        <!-- Topbar -->
        <?php include '../includes/topbar.php'; ?>

        <div class="dashboard-content">
            <?php if ($view_transaction && $transaction_info): ?>
                <!-- TRANSACTION DETAIL VIEW -->
                <div class="page-title">
                    <h1>Transaction Details</h1>
                    <p>
                        <a href="my_transactions.php" style="color: var(--primary); text-decoration: none;">
                            <i class="fas fa-arrow-left"></i> Back to My Transactions
                        </a>
                    </p>
                </div>

                <!-- Transaction Info -->
                <div class="card" style="margin-bottom: 20px;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                        <div>
                            <h4 style="color: var(--text-secondary); margin-bottom: 5px;">Transaction Code</h4>
                            <span class="transaction-code"><?php echo htmlspecialchars($transaction_info['transaction_code']); ?></span>
                        </div>
                        
                        <div>
                            <h4 style="color: var(--text-secondary); margin-bottom: 5px;">Date & Time</h4>
                            <div style="color: var(--text-primary);">
                                <?php echo date('M j, Y g:i A', strtotime($transaction_info['transaction_date'])); ?>
                            </div>
                        </div>
                        
                        <div>
                            <h4 style="color: var(--text-secondary); margin-bottom: 5px;">Status</h4>
                            <span class="status-badge status-<?php echo $transaction_info['status']; ?>">
                                <?php echo ucfirst($transaction_info['status']); ?>
                            </span>
                        </div>
                        
                        <div>
                            <h4 style="color: var(--text-secondary); margin-bottom: 5px;">Total Items</h4>
                            <div style="color: var(--text-primary); font-weight: bold;">
                                <?php echo count($transaction_details); ?> different item(s)
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($transaction_info['notes']): ?>
                        <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border-color);">
                            <h4 style="color: var(--text-secondary); margin-bottom: 10px;">Notes</h4>
                            <div style="background: var(--bg-primary); padding: 15px; border-radius: 8px; color: var(--text-primary);">
                                <?php echo nl2br(htmlspecialchars($transaction_info['notes'])); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Items Taken -->
                <div class="card">
                    <h3 style="color: var(--text-primary); margin-bottom: 20px;">Items Taken</h3>
                    
                    <?php if (empty($transaction_details)): ?>
                        <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                            <i class="fas fa-box-open" style="font-size: 48px; margin-bottom: 15px;"></i>
                            <div>No items found for this transaction</div>
                        </div>
                    <?php else: ?>
                        <div style="display: grid; gap: 10px;">
                            <?php foreach ($transaction_details as $detail): ?>
                                <div class="item-detail">
                                    <?php if ($detail['image_path']): ?>
                                        <img src="../assets/images/<?php echo htmlspecialchars($detail['image_path']); ?>" 
                                             alt="Item image" class="item-image">
                                    <?php else: ?>
                                        <div class="item-placeholder">
                                            <i class="fas fa-box"></i>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div style="flex: 1;">
                                        <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 5px;">
                                            <?php echo htmlspecialchars($detail['item_name']); ?>
                                        </div>
                                        <div style="font-size: 0.9rem; color: var(--text-secondary);">
                                            Code: <?php echo htmlspecialchars($detail['item_code']); ?>
                                        </div>
                                    </div>
                                    
                                    <div style="text-align: right;">
                                        <div style="font-size: 1.2rem; font-weight: bold; color: var(--primary);">
                                            <?php echo number_format($detail['quantity']); ?> <?php echo htmlspecialchars($detail['unit']); ?>
                                        </div>
                                        <div style="font-size: 0.8rem; color: var(--text-muted);">
                                            <?php echo formatCurrency($detail['total_value']); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Transaction Summary -->
                        <div style="margin-top: 20px; padding-top: 20px; border-top: 2px solid var(--border-color);">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <strong style="color: var(--text-primary);">Total Items:</strong>
                                    <span style="color: var(--primary); font-weight: bold;">
                                        <?php echo array_sum(array_column($transaction_details, 'quantity')); ?>
                                    </span>
                                </div>
                                <div>
                                    <strong style="color: var(--text-primary);">Total Value:</strong>
                                    <span style="color: var(--primary); font-weight: bold; font-size: 1.2rem;">
                                        <?php echo formatCurrency(array_sum(array_column($transaction_details, 'total_value'))); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <!-- MAIN TRANSACTIONS VIEW -->
                <div class="page-title">
                    <h1>My Transactions</h1>
                    <p>View your transaction history and item requests</p>
                </div>

                <!-- User Statistics -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px;">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo number_format($user_stats['total_transactions'] ?? 0); ?></div>
                        <div class="stat-label">Total Transactions</div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-number"><?php echo number_format($user_stats['total_items_taken'] ?? 0); ?></div>
                        <div class="stat-label">Items Taken</div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-number"><?php echo number_format($user_stats['this_month_transactions'] ?? 0); ?></div>
                        <div class="stat-label">This Month</div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $user_stats['total_value'] ? formatCurrency($user_stats['total_value']) : 'RM 0'; ?></div>
                        <div class="stat-label">Total Value</div>
                    </div>
                </div>

                <!-- Search and Filters -->
                <div class="card" style="margin-bottom: 20px;">
                    <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="search">Search</label>
                            <input type="text" id="search" name="search" class="form-input" 
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   placeholder="Transaction code, items, notes...">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="status">Status</label>
                            <select id="status" name="status" class="form-select">
                                <option value="">All Status</option>
                                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="date_from">Date From</label>
                            <input type="date" id="date_from" name="date_from" class="form-input"
                                   value="<?php echo htmlspecialchars($date_from); ?>">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="date_to">Date To</label>
                            <input type="date" id="date_to" name="date_to" class="form-input"
                                   value="<?php echo htmlspecialchars($date_to); ?>">
                        </div>
                        
                        <div style="display: flex; gap: 10px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>
                            <a href="my_transactions.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                <i class="fas fa-times"></i> Clear
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Transactions List -->
                <?php if (empty($transactions)): ?>
                    <div style="text-align: center; padding: 60px 20px; background: var(--bg-secondary); border-radius: 15px; border: 1px solid var(--border-color);">
                        <i class="fas fa-receipt" style="font-size: 48px; color: var(--text-muted); margin-bottom: 20px;"></i>
                        <h3 style="color: var(--text-primary); margin-bottom: 10px;">No Transactions Found</h3>
                        <p style="color: var(--text-muted); margin-bottom: 20px;">
                            <?php if ($search || $status_filter || $date_from || $date_to): ?>
                                No transactions match your search criteria.
                            <?php else: ?>
                                You haven't taken any items yet.
                            <?php endif; ?>
                        </p>
                        <a href="take_items.php" class="btn btn-primary">
                            <i class="fas fa-shopping-cart"></i> Take Items
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($transactions as $transaction): ?>
                        <div class="transaction-card">
                            <!-- Status Badge -->
                            <div class="status-badge status-<?php echo $transaction['status']; ?>">
                                <?php echo ucfirst($transaction['status']); ?>
                            </div>
                            
                            <!-- Header -->
                            <div style="margin-bottom: 15px;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-right: 80px;">
                                    <div>
                                        <div class="transaction-code" style="margin-bottom: 8px;">
                                            <?php echo htmlspecialchars($transaction['transaction_code']); ?>
                                        </div>
                                        
                                        <div style="color: var(--text-secondary); font-size: 0.9rem;">
                                            <i class="fas fa-clock"></i>
                                            <?php echo date('M j, Y g:i A', strtotime($transaction['transaction_date'])); ?>
                                        </div>
                                    </div>
                                    
                                    <div style="text-align: right;">
                                        <div style="color: var(--text-primary); font-weight: 600; margin-bottom: 3px;">
                                            <?php echo $transaction['item_count']; ?> item type(s)
                                        </div>
                                        <div style="color: var(--text-secondary); font-size: 0.9rem;">
                                            Total: <?php echo number_format($transaction['total_quantity']); ?> items
                                        </div>
                                        <div style="color: var(--primary); font-weight: bold; font-size: 0.9rem;">
                                            <?php echo formatCurrency($transaction['total_value'] ?? 0); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Items Preview -->
                            <div class="items-preview">
                                <strong>Items:</strong> 
                                <?php 
                                $preview = $transaction['items_summary'];
                                if (strlen($preview) > 100) {
                                    echo htmlspecialchars(substr($preview, 0, 100)) . '...';
                                } else {
                                    echo htmlspecialchars($preview);
                                }
                                ?>
                            </div>
                            
                            <!-- Notes -->
                            <?php if ($transaction['notes']): ?>
                                <div style="margin: 10px 0; padding: 10px; background: var(--bg-primary); border-radius: 6px; font-size: 0.9rem;">
                                    <strong style="color: var(--text-secondary);">Notes:</strong>
                                    <span style="color: var(--text-primary);">
                                        <?php echo htmlspecialchars($transaction['notes']); ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Actions -->
                            <div style="display: flex; gap: 10px; margin-top: 15px;">
                                <a href="my_transactions.php?view=<?php echo urlencode($transaction['transaction_code']); ?>" 
                                   class="btn" style="background: var(--primary); color: white; padding: 8px 15px;">
                                    <i class="fas fa-eye"></i> View Details
                                </a>
                                
                                <button onclick="printTransaction('<?php echo $transaction['transaction_code']; ?>')" 
                                        class="btn" style="background: var(--success); color: white; padding: 8px 15px;">
                                    <i class="fas fa-print"></i> Print
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php
                            $base_url = "my_transactions.php?search=" . urlencode($search) . 
                                       "&status=" . urlencode($status_filter) . 
                                       "&date_from=" . urlencode($date_from) . 
                                       "&date_to=" . urlencode($date_to);
                            ?>
                            
                            <?php if ($page > 1): ?>
                                <a href="<?php echo $base_url; ?>&page=<?php echo $page - 1; ?>">
                                    <i class="fas fa-chevron-left"></i> Previous
                                </a>
                            <?php endif; ?>
                            
                            <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                <?php if ($i === $page): ?>
                                    <span class="current"><?php echo $i; ?></span>
                                <?php else: ?>
                                    <a href="<?php echo $base_url; ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <a href="<?php echo $base_url; ?>&page=<?php echo $page + 1; ?>">
                                    Next <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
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
        setActiveNav('my-transactions');
    });
    
    function printTransaction(transactionCode) {
        // Create a new window for printing
        const printWindow = window.open('', '_blank');
        
        if (!printWindow) {
            showNotification('Please allow popups to print transaction details', 'error');
            return;
        }
        
        // You can create a proper print view here
        printWindow.document.write(`
            <html>
            <head>
                <title>Transaction Receipt - ${transactionCode}</title>
                <style>
                    body { font-family: Arial, sans-serif; margin: 20px; }
                    .header { text-align: center; margin-bottom: 30px; }
                    .transaction-code { font-family: monospace; font-weight: bold; }
                    .details { margin: 20px 0; }
                    .footer { margin-top: 30px; text-align: center; font-size: 0.9em; color: #666; }
                </style>
            </head>
            <body>
                <div class="header">
                    <h2>Office Inventory System</h2>
                    <h3>Transaction Receipt</h3>
                </div>
                
                <div class="details">
                    <p><strong>Transaction Code:</strong> <span class="transaction-code">${transactionCode}</span></p>
                    <p><strong>User:</strong> <?php echo $_SESSION['full_name']; ?></p>
                    <p><strong>Staff ID:</strong> <?php echo $_SESSION['staff_no']; ?></p>
                    <p><strong>Print Date:</strong> ${new Date().toLocaleString()}</p>
                </div>
                
                <div class="footer">
                    <p>This is a system-generated receipt.</p>
                    <p>For detailed transaction information, please view online.</p>
                </div>
            </body>
            </html>
        `);
        
        printWindow.document.close();
        printWindow.print();
        printWindow.close();
        
        showNotification('Print dialog opened', 'success', 1500);
    }
</script>

</body>
</html>