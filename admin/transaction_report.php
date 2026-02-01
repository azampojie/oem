<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

$message = '';
$error = '';

// Get date filters
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // Default to start of current month
$date_to = $_GET['date_to'] ?? date('Y-m-d'); // Default to today
$user_filter = $_GET['user_filter'] ?? '';
$type_filter = $_GET['type_filter'] ?? '';
$department_filter = $_GET['department_filter'] ?? '';

try {
    // Build base conditions for filtering
    $where_conditions = ["DATE(t.transaction_date) BETWEEN ? AND ?"];
    $params = [$date_from, $date_to];

    if ($user_filter) {
        $where_conditions[] = "t.user_id = ?";
        $params[] = $user_filter;
    }

    if ($type_filter) {
        $where_conditions[] = "t.transaction_type = ?";
        $params[] = $type_filter;
    }

    if ($department_filter) {
        $where_conditions[] = "u.department = ?";
        $params[] = $department_filter;
    }

    $where_clause = "WHERE " . implode(" AND ", $where_conditions);

    // 1. SUMMARY STATISTICS
    $summary_query = "
        SELECT
            COUNT(DISTINCT t.transaction_id) as total_transactions,
            COUNT(DISTINCT t.user_id) as unique_users,
            SUM(CASE WHEN t.transaction_type = 'take' THEN 1 ELSE 0 END) as take_transactions,
            SUM(CASE WHEN t.transaction_type = 'return' THEN 1 ELSE 0 END) as return_transactions,
            COALESCE(SUM(td.quantity), 0) as total_items_moved,
            COALESCE(SUM(td.total_value), 0) as total_value
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
        $where_clause
    ";

    $summary_stmt = $pdo->prepare($summary_query);
    $summary_stmt->execute($params);
    $summary = $summary_stmt->fetch();

    // 2. DAILY TRANSACTION TRENDS
    $daily_query = "
        SELECT
            DATE(t.transaction_date) as transaction_date,
            COUNT(DISTINCT t.transaction_id) as transaction_count,
            COALESCE(SUM(td.quantity), 0) as total_quantity,
            COALESCE(SUM(td.total_value), 0) as total_value,
            SUM(CASE WHEN t.transaction_type = 'take' THEN 1 ELSE 0 END) as take_count,
            SUM(CASE WHEN t.transaction_type = 'return' THEN 1 ELSE 0 END) as return_count
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
        $where_clause
        GROUP BY DATE(t.transaction_date)
        ORDER BY DATE(t.transaction_date) ASC
    ";

    $daily_stmt = $pdo->prepare($daily_query);
    $daily_stmt->execute($params);
    $daily_data = $daily_stmt->fetchAll();

    // 3. TOP USERS BY TRANSACTIONS
    $top_users_query = "
        SELECT
            u.full_name,
            u.staff_no,
            u.department,
            COUNT(DISTINCT t.transaction_id) as transaction_count,
            COALESCE(SUM(td.quantity), 0) as total_items,
            COALESCE(SUM(td.total_value), 0) as total_value,
            SUM(CASE WHEN t.transaction_type = 'take' THEN 1 ELSE 0 END) as take_count,
            SUM(CASE WHEN t.transaction_type = 'return' THEN 1 ELSE 0 END) as return_count
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
        $where_clause
        GROUP BY u.user_id, u.full_name, u.staff_no, u.department
        ORDER BY transaction_count DESC
        LIMIT 10
    ";

    $top_users_stmt = $pdo->prepare($top_users_query);
    $top_users_stmt->execute($params);
    $top_users = $top_users_stmt->fetchAll();

    // 4. TOP ITEMS BY QUANTITY
    $top_items_query = "
        SELECT
            i.item_code,
            i.item_name,
            ic.category_name,
            SUM(td.quantity) as total_quantity,
            COUNT(DISTINCT t.transaction_id) as transaction_count,
            SUM(td.total_value) as total_value,
            i.current_stock
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        JOIN transaction_details td ON t.transaction_id = td.transaction_id
        JOIN items i ON td.item_id = i.item_id
        LEFT JOIN item_categories ic ON i.category_id = ic.category_id
        $where_clause
        GROUP BY i.item_id, i.item_code, i.item_name, ic.category_name, i.current_stock
        ORDER BY total_quantity DESC
        LIMIT 10
    ";

    $top_items_stmt = $pdo->prepare($top_items_query);
    $top_items_stmt->execute($params);
    $top_items = $top_items_stmt->fetchAll();

    // 5. DEPARTMENT ANALYSIS
    $dept_query = "
        SELECT
            COALESCE(u.department, 'N/A') as department,
            COUNT(DISTINCT t.transaction_id) as transaction_count,
            COUNT(DISTINCT u.user_id) as user_count,
            COALESCE(SUM(td.quantity), 0) as total_items,
            COALESCE(SUM(td.total_value), 0) as total_value
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
        $where_clause
        GROUP BY u.department
        ORDER BY transaction_count DESC
    ";

    $dept_stmt = $pdo->prepare($dept_query);
    $dept_stmt->execute($params);
    $department_data = $dept_stmt->fetchAll();

    // 6. HOURLY PATTERN ANALYSIS
    $hourly_query = "
        SELECT
            HOUR(t.transaction_date) as hour,
            COUNT(DISTINCT t.transaction_id) as transaction_count
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        $where_clause
        GROUP BY HOUR(t.transaction_date)
        ORDER BY hour
    ";

    $hourly_stmt = $pdo->prepare($hourly_query);
    $hourly_stmt->execute($params);
    $hourly_data = $hourly_stmt->fetchAll();

    // Get filter options
    $users = $pdo->query("SELECT user_id, staff_no, full_name FROM users ORDER BY full_name")->fetchAll();
    $departments = $pdo->query("SELECT DISTINCT department FROM users WHERE department IS NOT NULL AND department != '' ORDER BY department")->fetchAll();

} catch (Exception $e) {
    $error = "Error loading report data: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction Report - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

            <!-- Page Title -->
            <div class="page-title">
                <h1>Transaction Report</h1>
                <p>Comprehensive analysis of inventory transactions</p>
            </div>

            <!-- Filter Controls -->
            <div class="card" style="margin-bottom: 20px;">
                <form method="GET" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: end;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="date_from">From Date</label>
                        <input type="date" id="date_from" name="date_from" class="form-input"
                               value="<?php echo htmlspecialchars($date_from); ?>" required>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="date_to">To Date</label>
                        <input type="date" id="date_to" name="date_to" class="form-input"
                               value="<?php echo htmlspecialchars($date_to); ?>" required>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="user_filter">User</label>
                        <select id="user_filter" name="user_filter" class="form-select">
                            <option value="">All Users</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user['user_id']; ?>"
                                        <?php echo $user_filter == $user['user_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['full_name'] . ' (' . $user['staff_no'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="type_filter">Type</label>
                        <select id="type_filter" name="type_filter" class="form-select">
                            <option value="">All Types</option>
                            <option value="take" <?php echo $type_filter === 'take' ? 'selected' : ''; ?>>Take</option>
                            <option value="return" <?php echo $type_filter === 'return' ? 'selected' : ''; ?>>Return</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="department_filter">Department</label>
                        <select id="department_filter" name="department_filter" class="form-select">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept['department']); ?>"
                                        <?php echo $department_filter === $dept['department'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['department']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-chart-line"></i> Generate Report
                    </button>

                    <?php if ($date_from || $date_to || $user_filter || $type_filter || $department_filter): ?>
                        <a href="transaction_report.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                            <i class="fas fa-times"></i> Clear Filters
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Summary Statistics -->
            <div class="card-grid" style="margin-bottom: 30px;">
                <div class="card stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($summary['total_transactions']); ?></div>
                    <div class="stat-label">Total Transactions</div>
                </div>

                <div class="card stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($summary['unique_users']); ?></div>
                    <div class="stat-label">Active Users</div>
                </div>

                <div class="card stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-boxes"></i>
                    </div>
                    <div class="stat-number"><?php echo number_format($summary['total_items_moved']); ?></div>
                    <div class="stat-label">Items Moved</div>
                </div>

                <div class="card stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                    <div class="stat-number"><?php echo formatCurrency($summary['total_value']); ?></div>
                    <div class="stat-label">Total Value</div>
                </div>
            </div>

            <!-- Additional Summary Cards -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                <div class="card">
                    <h3 style="margin-bottom: 15px; color: var(--text-primary);">Transaction Types</h3>
                    <div style="display: flex; justify-content: space-around; text-align: center;">
                        <div>
                            <div style="font-size: 1.8rem; font-weight: bold; color: var(--primary);">
                                <?php echo number_format($summary['take_transactions'] ?? 0); ?>
                            </div>
                            <div style="color: var(--text-secondary);">Take Transactions</div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);">
                                <?php
                                $take_percentage = $summary['total_transactions'] > 0 ?
                                    round(($summary['take_transactions'] / $summary['total_transactions']) * 100, 1) : 0;
                                echo $take_percentage . '%';
                                ?>
                            </div>
                        </div>
                        <div>
                            <div style="font-size: 1.8rem; font-weight: bold; color: var(--success);">
                                <?php echo number_format($summary['return_transactions'] ?? 0); ?>
                            </div>
                            <div style="color: var(--text-secondary);">Return Transactions</div>
                            <div style="font-size: 0.8rem; color: var(--text-muted);">
                                <?php
                                $return_percentage = $summary['total_transactions'] > 0 ?
                                    round(($summary['return_transactions'] / $summary['total_transactions']) * 100, 1) : 0;
                                echo $return_percentage . '%';
                                ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <h3 style="margin-bottom: 15px; color: var(--text-primary);">Date Range Summary</h3>
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Period:</td>
                            <td style="padding: 8px 0;">
                                <?php echo date('M j, Y', strtotime($date_from)) . ' - ' . date('M j, Y', strtotime($date_to)); ?>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Days:</td>
                            <td style="padding: 8px 0;">
                                <?php
                                $days_diff = (strtotime($date_to) - strtotime($date_from)) / (60 * 60 * 24) + 1;
                                echo number_format($days_diff) . ' days';
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Avg/Day:</td>
                            <td style="padding: 8px 0;">
                                <?php echo number_format($summary['total_transactions'] / max($days_diff, 1), 1) . ' transactions'; ?>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Avg Value/Day:</td>
                            <td style="padding: 8px 0;"><?php echo formatCurrency($summary['total_value'] / max($days_diff, 1)); ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Charts Row -->
            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-bottom: 30px;">
                <!-- Daily Transaction Trend Chart -->
                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Daily Transaction Trends</h3>
                    <canvas id="dailyTrendChart" style="max-height: 400px;"></canvas>
                </div>

                <!-- Hourly Pattern Chart -->
                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Hourly Patterns</h3>
                    <canvas id="hourlyPatternChart" style="max-height: 400px;"></canvas>
                </div>
            </div>

            <!-- Data Tables Row -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                <!-- Top Users -->
                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Top 10 Users by Transactions</h3>
                    <?php if (empty($top_users)): ?>
                        <div style="text-align: center; padding: 20px; color: var(--text-muted);">
                            No transaction data available
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Department</th>
                                        <th>Transactions</th>
                                        <th>Items</th>
                                        <th>Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_users as $user): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight: 600;"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?php echo htmlspecialchars($user['staff_no']); ?></div>
                                            </td>
                                            <td><?php echo htmlspecialchars($user['department'] ?: 'N/A'); ?></td>
                                            <td style="text-align: center;">
                                                <div><?php echo number_format($user['transaction_count']); ?></div>
                                                <div style="font-size: 0.8rem; color: var(--text-muted);">
                                                    <?php echo number_format($user['take_count']); ?>T / <?php echo number_format($user['return_count']); ?>R
                                                </div>
                                            </td>
                                            <td style="text-align: center;"><?php echo number_format($user['total_items']); ?></td>
                                            <td><?php echo formatCurrency($user['total_value']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Top Items -->
                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Top 10 Items by Quantity</h3>
                    <?php if (empty($top_items)): ?>
                        <div style="text-align: center; padding: 20px; color: var(--text-muted);">
                            No transaction data available
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Category</th>
                                        <th>Qty Moved</th>
                                        <th>Current Stock</th>
                                        <th>Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_items as $item): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight: 600;"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?php echo htmlspecialchars($item['item_code']); ?></div>
                                            </td>
                                            <td><?php echo htmlspecialchars($item['category_name'] ?: 'N/A'); ?></td>
                                            <td style="text-align: center;">
                                                <div style="font-weight: 600;"><?php echo number_format($item['total_quantity']); ?></div>
                                                <div style="font-size: 0.8rem; color: var(--text-muted);">
                                                    <?php echo number_format($item['transaction_count']); ?> transactions
                                                </div>
                                            </td>
                                            <td style="text-align: center;"><?php echo number_format($item['current_stock']); ?></td>
                                            <td><?php echo formatCurrency($item['total_value']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Department Analysis -->
            <div class="card">
                <h3 style="margin-bottom: 20px; color: var(--text-primary);">Department Analysis</h3>
                <?php if (empty($department_data)): ?>
                    <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                        No transaction data available
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Department</th>
                                    <th>Active Users</th>
                                    <th>Total Transactions</th>
                                    <th>Total Items</th>
                                    <th>Total Value</th>
                                    <th>Avg per User</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($department_data as $dept): ?>
                                    <tr>
                                        <td style="font-weight: 600;"><?php echo htmlspecialchars($dept['department']); ?></td>
                                        <td style="text-align: center;"><?php echo number_format($dept['user_count']); ?></td>
                                        <td style="text-align: center;"><?php echo number_format($dept['transaction_count']); ?></td>
                                        <td style="text-align: center;"><?php echo number_format($dept['total_items']); ?></td>
                                        <td><?php echo formatCurrency($dept['total_value']); ?></td>
                                        <td style="text-align: center;">
                                            <?php echo number_format($dept['transaction_count'] / max($dept['user_count'], 1), 1); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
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
    setActiveNav('transaction-report');

    // Daily Trend Chart
    const dailyTrendCtx = document.getElementById('dailyTrendChart');
    if (dailyTrendCtx) {
        const dailyData = <?php echo json_encode($daily_data); ?>;

        new Chart(dailyTrendCtx, {
            type: 'line',
            data: {
                labels: dailyData.map(d => {
                    const date = new Date(d.transaction_date);
                    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                }),
                datasets: [{
                    label: 'Transactions',
                    data: dailyData.map(d => d.transaction_count),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.1,
                    fill: true
                }, {
                    label: 'Total Value',
                    data: dailyData.map(d => d.total_value),
                    borderColor: 'rgb(16, 185, 129)',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    tension: 0.1,
                    yAxisID: 'y1',
                    fill: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Number of Transactions'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Total Value (RM)'
                        },
                        grid: {
                            drawOnChartArea: false,
                        },
                    }
                },
                plugins: {
                    legend: {
                        display: true
                    }
                }
            }
        });
    }

    // Hourly Pattern Chart
    const hourlyPatternCtx = document.getElementById('hourlyPatternChart');
    if (hourlyPatternCtx) {
        const hourlyData = <?php echo json_encode($hourly_data); ?>;

        // Fill missing hours with 0
        const fullHourlyData = [];
        for (let i = 0; i < 24; i++) {
            const found = hourlyData.find(h => parseInt(h.hour) === i);
            fullHourlyData.push({
                hour: i,
                transaction_count: found ? found.transaction_count : 0
            });
        }

        new Chart(hourlyPatternCtx, {
            type: 'bar',
            data: {
                labels: fullHourlyData.map(d => {
                    const hour = d.hour;
                    return hour.toString().padStart(2, '0') + ':00';
                }),
                datasets: [{
                    label: 'Transactions',
                    data: fullHourlyData.map(d => d.transaction_count),
                    backgroundColor: 'rgba(245, 158, 11, 0.8)',
                    borderColor: 'rgb(245, 158, 11)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Transactions'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Hour of Day'
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    }

    // Date validation
    const dateFrom = document.getElementById('date_from');
    const dateTo = document.getElementById('date_to');

    function validateDates() {
        if (dateFrom.value && dateTo.value) {
            if (new Date(dateTo.value) < new Date(dateFrom.value)) {
                dateTo.setCustomValidity('End date must be after start date');
            } else {
                dateTo.setCustomValidity('');
            }
        }
    }

    if (dateFrom && dateTo) {
        dateFrom.addEventListener('change', validateDates);
        dateTo.addEventListener('change', validateDates);
    }
});
</script>

</body>
</html>