<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$transaction_id = $_GET['id'] ?? null;
$transaction_code = $_GET['code'] ?? null;

// Get message from URL
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}

if (isset($_GET['error'])) {
    $error = $_GET['error'];
}

// Handle different actions
switch ($action) {
    case 'view':
        // Get transaction details
        $transaction = null;
        $transaction_items = [];

        if ($transaction_id || $transaction_code) {
            // Get transaction details
            if ($transaction_id) {
                $stmt = $pdo->prepare("
                    SELECT t.*, u.staff_no, u.full_name, u.department, u.email
                    FROM transactions t
                    JOIN users u ON t.user_id = u.user_id
                    WHERE t.transaction_id = ?
                ");
                $stmt->execute([$transaction_id]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT t.*, u.staff_no, u.full_name, u.department, u.email
                    FROM transactions t
                    JOIN users u ON t.user_id = u.user_id
                    WHERE t.transaction_code = ?
                ");
                $stmt->execute([$transaction_code]);
            }

            $transaction = $stmt->fetch();

            if ($transaction) {
                // Get transaction items
                $items_stmt = $pdo->prepare("
                    SELECT td.*, i.item_name, i.item_code, i.unit, ic.category_name
                    FROM transaction_details td
                    JOIN items i ON td.item_id = i.item_id
                    LEFT JOIN item_categories ic ON i.category_id = ic.category_id
                    WHERE td.transaction_id = ?
                    ORDER BY i.item_name
                ");
                $items_stmt->execute([$transaction['transaction_id']]);
                $transaction_items = $items_stmt->fetchAll();
            }

            if (!$transaction) {
                header("Location: transactions.php?error=" . urlencode("Transaction not found"));
                exit;
            }
        } else {
            header("Location: transactions.php?error=" . urlencode("Transaction ID or code required"));
            exit;
        }
        break;

    default:
        // List all transactions with pagination and search
        $search = $_GET['search'] ?? '';
        $user_filter = $_GET['user'] ?? '';
        $status_filter = $_GET['status'] ?? '';
        $type_filter = $_GET['type'] ?? '';
        $date_from = $_GET['date_from'] ?? '';
        $date_to = $_GET['date_to'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $limit = ITEMS_PER_PAGE;
        $offset = ($page - 1) * $limit;

        // Build query
        $where_conditions = [];
        $params = [];

        if ($search) {
            $where_conditions[] = "(t.transaction_code LIKE ? OR u.full_name LIKE ? OR u.staff_no LIKE ? OR t.notes LIKE ?)";
            $search_term = "%$search%";
            $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
        }

        if ($user_filter) {
            $where_conditions[] = "t.user_id = ?";
            $params[] = $user_filter;
        }

        if ($status_filter) {
            $where_conditions[] = "t.status = ?";
            $params[] = $status_filter;
        }

        if ($type_filter) {
            $where_conditions[] = "t.transaction_type = ?";
            $params[] = $type_filter;
        }

        if ($date_from) {
            $where_conditions[] = "DATE(t.transaction_date) >= ?";
            $params[] = $date_from;
        }

        if ($date_to) {
            $where_conditions[] = "DATE(t.transaction_date) <= ?";
            $params[] = $date_to;
        }

        $where_clause = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";

        // Get total count
        $count_query = "
            SELECT COUNT(*)
            FROM transactions t
            JOIN users u ON t.user_id = u.user_id
            $where_clause
        ";
        $count_stmt = $pdo->prepare($count_query);
        $count_stmt->execute($params);
        $total_transactions = $count_stmt->fetchColumn();
        $total_pages = ceil($total_transactions / $limit);

        // Get transactions with summary data
        $transactions_query = "
            SELECT
                t.*,
                u.staff_no,
                u.full_name,
                u.department,
                COUNT(td.item_id) as total_items,
                SUM(td.quantity) as total_quantity,
                SUM(td.total_value) as total_value
            FROM transactions t
            JOIN users u ON t.user_id = u.user_id
            LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
            $where_clause
            GROUP BY t.transaction_id
            ORDER BY t.transaction_date DESC
            LIMIT $limit OFFSET $offset
        ";
        $transactions_stmt = $pdo->prepare($transactions_query);
        $transactions_stmt->execute($params);
        $transactions = $transactions_stmt->fetchAll();

        // Get users for filter dropdown
        $users = $pdo->query("SELECT user_id, staff_no, full_name FROM users ORDER BY full_name")->fetchAll();
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?php echo $action === 'view' ? 'Transaction Details' : 'Transaction Management'; ?> - Office Inventory System
    </title>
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
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($action === 'list'): ?>
                <!-- TRANSACTION LIST VIEW -->
                <div class="page-title">
                    <h1>All Transactions</h1>
                    <p>View and manage all inventory transactions</p>
                </div>

                <!-- Controls -->
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
                    <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                        <!-- Search -->
                        <form method="GET" style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <input type="text" name="search" placeholder="Search transactions..."
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   class="form-input" style="width: 200px;">

                            <select name="user" class="form-select" style="width: 150px;">
                                <option value="">All Users</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?php echo $user['user_id']; ?>"
                                            <?php echo $user_filter == $user['user_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($user['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="status" class="form-select" style="width: 120px;">
                                <option value="">All Status</option>
                                <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>

                            <select name="type" class="form-select" style="width: 120px;">
                                <option value="">All Types</option>
                                <option value="take" <?php echo $type_filter === 'take' ? 'selected' : ''; ?>>Take</option>
                                <option value="return" <?php echo $type_filter === 'return' ? 'selected' : ''; ?>>Return</option>
                            </select>

                            <input type="date" name="date_from" placeholder="From Date"
                                   value="<?php echo htmlspecialchars($date_from); ?>"
                                   class="form-input" style="width: 140px;">

                            <input type="date" name="date_to" placeholder="To Date"
                                   value="<?php echo htmlspecialchars($date_to); ?>"
                                   class="form-input" style="width: 140px;">

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>

                            <?php if ($search || $user_filter || $status_filter || $type_filter || $date_from || $date_to): ?>
                                <a href="transactions.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                    <i class="fas fa-times"></i> Clear
                                </a>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <!-- Transactions Table -->
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Transaction Code</th>
                                <th>User</th>
                                <th>Department</th>
                                <th>Type</th>
                                <th>Date</th>
                                <th>Items</th>
                                <th>Total Qty</th>
                                <th>Total Value</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr>
                                    <td colspan="10" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-receipt" style="font-size: 48px; color: var(--text-muted); margin-bottom: 15px;"></i>
                                        <div>No transactions found</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($transactions as $trans): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($trans['transaction_code']); ?></strong>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600;"><?php echo htmlspecialchars($trans['full_name']); ?></div>
                                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?php echo htmlspecialchars($trans['staff_no']); ?></div>
                                        </td>
                                        <td><?php echo htmlspecialchars($trans['department'] ?: 'N/A'); ?></td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php echo $trans['transaction_type'] === 'take' ? 'var(--primary)' : 'var(--success)'; ?>;">
                                                <?php echo ucfirst($trans['transaction_type']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div><?php echo date('M j, Y', strtotime($trans['transaction_date'])); ?></div>
                                            <div style="font-size: 0.8rem; color: var(--text-muted);"><?php echo date('g:i A', strtotime($trans['transaction_date'])); ?></div>
                                        </td>
                                        <td style="text-align: center;"><?php echo number_format($trans['total_items'] ?: 0); ?></td>
                                        <td style="text-align: center;"><?php echo number_format($trans['total_quantity'] ?: 0); ?></td>
                                        <td><?php echo formatCurrency($trans['total_value'] ?: 0); ?></td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php
                                                            echo $trans['status'] === 'completed' ? 'var(--success)' :
                                                                ($trans['status'] === 'pending' ? 'var(--warning)' : 'var(--danger)');
                                                         ?>;">
                                                <?php echo ucfirst($trans['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="transactions.php?action=view&id=<?php echo $trans['transaction_id']; ?>"
                                               class="btn btn-primary" style="padding: 5px 15px; font-size: 0.9rem;"
                                               title="View Details">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="current"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&user=<?php echo $user_filter; ?>&status=<?php echo $status_filter; ?>&type=<?php echo $type_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>

            <?php elseif ($action === 'view' && $transaction): ?>
                <!-- TRANSACTION DETAIL VIEW -->
                <div class="page-title">
                    <h1>Transaction Details</h1>
                    <p>Transaction: <strong><?php echo htmlspecialchars($transaction['transaction_code']); ?></strong></p>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                    <!-- Transaction Information -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Transaction Information</h3>

                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Transaction Code:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($transaction['transaction_code']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Type:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php echo $transaction['transaction_type'] === 'take' ? 'var(--primary)' : 'var(--success)'; ?>;">
                                        <?php echo ucfirst($transaction['transaction_type']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Date & Time:</td>
                                <td style="padding: 8px 0;"><?php echo date('M j, Y g:i A', strtotime($transaction['transaction_date'])); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Status:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php
                                                    echo $transaction['status'] === 'completed' ? 'var(--success)' :
                                                        ($transaction['status'] === 'pending' ? 'var(--warning)' : 'var(--danger)');
                                                 ?>;">
                                        <?php echo ucfirst($transaction['status']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Notes:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($transaction['notes'] ?: 'No notes'); ?></td>
                            </tr>
                        </table>
                    </div>

                    <!-- User Information -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">User Information</h3>

                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Staff No:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($transaction['staff_no']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Full Name:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($transaction['full_name']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Department:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($transaction['department'] ?: 'N/A'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Email:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($transaction['email']); ?></td>
                            </tr>
                        </table>

                        <?php
                        $total_items = count($transaction_items);
                        $total_quantity = array_sum(array_column($transaction_items, 'quantity'));
                        $total_value = array_sum(array_column($transaction_items, 'total_value'));
                        ?>

                        <div style="margin-top: 20px; padding: 15px; background: var(--bg-primary); border-radius: 8px;">
                            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; text-align: center;">
                                <div>
                                    <div style="font-size: 1.5rem; font-weight: bold; color: var(--primary);"><?php echo $total_items; ?></div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">Items</div>
                                </div>
                                <div>
                                    <div style="font-size: 1.5rem; font-weight: bold; color: var(--success);"><?php echo number_format($total_quantity); ?></div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">Total Qty</div>
                                </div>
                                <div>
                                    <div style="font-size: 1.5rem; font-weight: bold; color: var(--warning);"><?php echo formatCurrency($total_value); ?></div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">Total Value</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Transaction Items -->
                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Transaction Items</h3>

                    <?php if (empty($transaction_items)): ?>
                        <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                            <i class="fas fa-box-open" style="font-size: 48px; margin-bottom: 15px;"></i>
                            <div>No items in this transaction</div>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Item Code</th>
                                        <th>Item Name</th>
                                        <th>Category</th>
                                        <th>Quantity</th>
                                        <th>Unit Price</th>
                                        <th>Total Value</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($transaction_items as $item): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                            <td><?php echo htmlspecialchars($item['category_name'] ?: 'N/A'); ?></td>
                                            <td><?php echo number_format($item['quantity']); ?> <?php echo htmlspecialchars($item['unit']); ?></td>
                                            <td><?php echo formatCurrency($item['unit_price']); ?></td>
                                            <td style="font-weight: 600;"><?php echo formatCurrency($item['total_value']); ?></td>
                                            <td><?php echo htmlspecialchars($item['notes'] ?: '-'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background: var(--bg-accent); font-weight: 600;">
                                        <td colspan="3">TOTAL</td>
                                        <td><?php echo number_format($total_quantity); ?></td>
                                        <td>-</td>
                                        <td><?php echo formatCurrency($total_value); ?></td>
                                        <td>-</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div style="margin-top: 20px;">
                    <a href="transactions.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                        <i class="fas fa-arrow-left"></i> Back to Transactions
                    </a>
                </div>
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
    setActiveNav('transactions');

    // Auto-hide alerts
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            alert.style.transform = 'translateY(-20px)';
            setTimeout(() => {
                if (alert.parentNode) {
                    alert.parentNode.removeChild(alert);
                }
            }, 300);
        }, 5000);
    });
});
</script>

</body>
</html>