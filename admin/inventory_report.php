<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

// Get filter parameters
$category_filter = $_GET['category'] ?? '';
$type_filter = $_GET['type'] ?? '';
$status_filter = $_GET['status'] ?? 'all';
$stock_filter = $_GET['stock'] ?? 'all';
$export_format = $_GET['export'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$items_per_page = 20;

// Build query conditions
$where_conditions = [];
$params = [];

if ($category_filter) {
    $where_conditions[] = "i.category_id = ?";
    $params[] = $category_filter;
}

if ($type_filter) {
    $where_conditions[] = "i.item_type = ?";
    $params[] = $type_filter;
}

if ($status_filter !== 'all') {
    $where_conditions[] = "i.status = ?";
    $params[] = $status_filter;
}

if ($stock_filter !== 'all') {
    switch ($stock_filter) {
        case 'available':
            $where_conditions[] = "i.current_stock > 0";
            break;
        case 'low_stock':
            $where_conditions[] = "i.current_stock > 0 AND i.current_stock <= i.minimum_stock";
            break;
        case 'out_of_stock':
            $where_conditions[] = "i.current_stock = 0";
            break;
        case 'negative':
            $where_conditions[] = "i.current_stock < 0";
            break;
    }
}

$where_clause = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Calculate pagination
$offset = ($page - 1) * $items_per_page;

// Get total count for pagination
$count_query = "
    SELECT COUNT(DISTINCT i.item_id)
    FROM items i
    LEFT JOIN item_categories ic ON i.category_id = ic.category_id
    $where_clause
";
$count_stmt = $pdo->prepare($count_query);
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $items_per_page);

// Get inventory data with pagination
$inventory_query = "
    SELECT
        i.*,
        ic.category_name,
        CASE
            WHEN i.current_stock < 0 THEN 'negative'
            WHEN i.current_stock = 0 THEN 'out_of_stock'
            WHEN i.current_stock <= i.minimum_stock THEN 'low_stock'
            ELSE 'normal'
        END as stock_status,
        (i.current_stock * i.unit_price) as total_value,
        COUNT(td.transaction_id) as transaction_count,
        SUM(td.quantity) as total_taken,
        MAX(t.transaction_date) as last_transaction
    FROM items i
    LEFT JOIN item_categories ic ON i.category_id = ic.category_id
    LEFT JOIN transaction_details td ON i.item_id = td.item_id
    LEFT JOIN transactions t ON td.transaction_id = t.transaction_id
    $where_clause
    GROUP BY i.item_id
    ORDER BY i.item_name
    LIMIT $items_per_page OFFSET $offset
";

$inventory_stmt = $pdo->prepare($inventory_query);
$inventory_stmt->execute($params);
$inventory_items = $inventory_stmt->fetchAll();

// For export - get all items without pagination
if ($export_format) {
    $export_query = "
        SELECT
            i.*,
            ic.category_name,
            CASE
                WHEN i.current_stock < 0 THEN 'negative'
                WHEN i.current_stock = 0 THEN 'out_of_stock'
                WHEN i.current_stock <= i.minimum_stock THEN 'low_stock'
                ELSE 'normal'
            END as stock_status,
            (i.current_stock * i.unit_price) as total_value,
            COUNT(td.transaction_id) as transaction_count,
            SUM(td.quantity) as total_taken,
            MAX(t.transaction_date) as last_transaction
        FROM items i
        LEFT JOIN item_categories ic ON i.category_id = ic.category_id
        LEFT JOIN transaction_details td ON i.item_id = td.item_id
        LEFT JOIN transactions t ON td.transaction_id = t.transaction_id
        $where_clause
        GROUP BY i.item_id
        ORDER BY i.item_name
    ";

    $export_stmt = $pdo->prepare($export_query);
    $export_stmt->execute($params);
    $inventory_items = $export_stmt->fetchAll(); // Override for export
}

// Get summary statistics
$summary_query = "
    SELECT 
        COUNT(*) as total_items,
        COUNT(CASE WHEN current_stock > 0 THEN 1 END) as available_items,
        COUNT(CASE WHEN current_stock = 0 THEN 1 END) as out_of_stock_items,
        COUNT(CASE WHEN current_stock > 0 AND current_stock <= minimum_stock THEN 1 END) as low_stock_items,
        COUNT(CASE WHEN current_stock < 0 THEN 1 END) as negative_stock_items,
        SUM(current_stock * unit_price) as total_inventory_value,
        AVG(current_stock * unit_price) as avg_item_value
    FROM items i
    $where_clause
";

$summary_stmt = $pdo->prepare($summary_query);
$summary_stmt->execute($params);
$summary = $summary_stmt->fetch();

// Get categories for filter
$categories = $pdo->query("SELECT * FROM item_categories ORDER BY category_name")->fetchAll();

// Handle export
if ($export_format) {
    switch ($export_format) {
        case 'csv':
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="inventory_report_' . date('Y-m-d') . '.csv"');
            
            $output = fopen('php://output', 'w');
            
            // CSV headers
            fputcsv($output, [
                'Item Code', 'Item Name', 'Category', 'Type', 'Current Stock', 'Unit', 
                'Minimum Stock', 'Unit Price', 'Total Value', 'Status', 'Location', 
                'Total Taken', 'Last Transaction', 'Created Date'
            ]);
            
            // CSV data
            foreach ($inventory_items as $item) {
                fputcsv($output, [
                    $item['item_code'],
                    $item['item_name'],
                    $item['category_name'] ?? 'No Category',
                    ucfirst($item['item_type']),
                    $item['current_stock'],
                    $item['unit'],
                    $item['minimum_stock'],
                    $item['unit_price'],
                    $item['total_value'],
                    ucfirst(str_replace('_', ' ', $item['stock_status'])),
                    $item['location'] ?? '',
                    $item['total_taken'] ?? 0,
                    $item['last_transaction'] ? date('Y-m-d H:i:s', strtotime($item['last_transaction'])) : '',
                    date('Y-m-d H:i:s', strtotime($item['created_at']))
                ]);
            }
            
            fclose($output);
            exit;
            
        case 'print':
            // Print view will be handled by JavaScript
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Report - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .report-container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .summary-card {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .summary-card:hover {
            box-shadow: var(--shadow);
            transform: translateY(-2px);
        }
        
        .summary-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 8px;
        }
        
        .summary-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .summary-normal { color: var(--success); }
        .summary-warning { color: var(--warning); }
        .summary-danger { color: var(--danger); }
        .summary-info { color: var(--primary); }
        
        .filters-section {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .report-table {
            background: var(--bg-secondary);
            border-radius: 15px;
            border: 1px solid var(--border-color);
            overflow: hidden;
        }
        
        .table-header {
            background: var(--bg-accent);
            padding: 20px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .export-buttons {
            display: flex;
            gap: 10px;
        }
        
        .status-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }
        
        .status-normal { background: var(--success); }
        .status-low-stock { background: var(--warning); }
        .status-out-of-stock { background: var(--danger); }
        .status-negative { background: #8b5cf6; }
        
        .value-positive { color: var(--success); font-weight: 600; }
        .value-zero { color: var(--text-muted); }
        .value-negative { color: var(--danger); font-weight: 600; }
        
        @media print {
            .no-print { display: none !important; }
            .dashboard-container { display: block !important; }
            .main-content { margin-left: 0 !important; }
            .sidebar { display: none !important; }
            .topbar { display: none !important; }
            .report-container { max-width: none; }
            
            .page-title h1 {
                color: #000 !important;
                font-size: 24px;
            }
            
            .table {
                font-size: 12px;
            }
            
            .summary-grid {
                grid-template-columns: repeat(4, 1fr);
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>

<div class="dashboard-container">
    <!-- Sidebar -->
    <?php include '../includes/sidebar_admin.php'; ?>

    <main class="main-content">
        <!-- Topbar -->
        <?php include '../includes/topbar.php'; ?>

        <div class="dashboard-content">
            <div class="report-container">
                <div class="page-title">
                    <h1>Inventory Report</h1>
                    <p>Comprehensive inventory analysis and stock status overview</p>
                </div>

                <!-- Summary Statistics -->
                <div class="summary-grid">
                    <div class="summary-card">
                        <div class="summary-number summary-info"><?php echo number_format($summary['total_items']); ?></div>
                        <div class="summary-label">Total Items</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-number summary-normal"><?php echo number_format($summary['available_items']); ?></div>
                        <div class="summary-label">Available Items</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-number summary-warning"><?php echo number_format($summary['low_stock_items']); ?></div>
                        <div class="summary-label">Low Stock Items</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-number summary-danger"><?php echo number_format($summary['out_of_stock_items']); ?></div>
                        <div class="summary-label">Out of Stock</div>
                    </div>
                    
                    <?php if ($summary['negative_stock_items'] > 0): ?>
                    <div class="summary-card">
                        <div class="summary-number" style="color: #8b5cf6;"><?php echo number_format($summary['negative_stock_items']); ?></div>
                        <div class="summary-label">Negative Stock</div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="summary-card">
                        <div class="summary-number summary-info"><?php echo formatCurrency($summary['total_inventory_value']); ?></div>
                        <div class="summary-label">Total Value</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-number summary-info"><?php echo formatCurrency($summary['avg_item_value']); ?></div>
                        <div class="summary-label">Average Value</div>
                    </div>
                </div>

                <!-- Filters Section -->
                <div class="filters-section no-print">
                    <h3 style="color: var(--text-primary); margin-bottom: 15px;">
                        <i class="fas fa-filter"></i> Report Filters
                    </h3>
                    
                    <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="category">Category</label>
                            <select id="category" name="category" class="form-select">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['category_id']; ?>"
                                            <?php echo $category_filter == $category['category_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="type">Type</label>
                            <select id="type" name="type" class="form-select">
                                <option value="">All Types</option>
                                <option value="supplies" <?php echo $type_filter === 'supplies' ? 'selected' : ''; ?>>Supplies</option>
                                <option value="equipment" <?php echo $type_filter === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                            </select>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="status">Status</label>
                            <select id="status" name="status" class="form-select">
                                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                                <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="stock">Stock Level</label>
                            <select id="stock" name="stock" class="form-select">
                                <option value="all" <?php echo $stock_filter === 'all' ? 'selected' : ''; ?>>All Levels</option>
                                <option value="available" <?php echo $stock_filter === 'available' ? 'selected' : ''; ?>>Available</option>
                                <option value="low_stock" <?php echo $stock_filter === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                                <option value="out_of_stock" <?php echo $stock_filter === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                                <option value="negative" <?php echo $stock_filter === 'negative' ? 'selected' : ''; ?>>Negative Stock</option>
                            </select>
                        </div>
                        
                        <div style="display: flex; gap: 10px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i> Apply Filters
                            </button>
                            <a href="inventory_report.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                <i class="fas fa-times"></i> Clear
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Report Table -->
                <div class="report-table">
                    <div class="table-header no-print">
                        <div>
                            <h3 style="color: var(--text-primary); margin: 0;">
                                <i class="fas fa-table"></i> Inventory Details
                                <span style="font-size: 0.8rem; color: var(--text-muted); margin-left: 10px;">
                                    <?php if (!$export_format): ?>
                                        (<?php echo count($inventory_items); ?> of <?php echo number_format($total_items); ?> items - Page <?php echo $page; ?> of <?php echo $total_pages; ?>)
                                    <?php else: ?>
                                        (<?php echo count($inventory_items); ?> items)
                                    <?php endif; ?>
                                </span>
                            </h3>
                        </div>
                        
                        <div class="export-buttons">
                            <button onclick="printReport()" class="btn" style="background: var(--success); color: white;">
                                <i class="fas fa-print"></i> Print
                            </button>
                            <a href="?<?php echo $_SERVER['QUERY_STRING']; ?>&export=csv" class="btn" style="background: var(--primary); color: white;">
                                <i class="fas fa-file-csv"></i> Export CSV
                            </a>
                        </div>
                    </div>
                    
                    <?php if (empty($inventory_items)): ?>
                        <div style="text-align: center; padding: 60px 20px;">
                            <i class="fas fa-search" style="font-size: 48px; color: var(--text-muted); margin-bottom: 20px;"></i>
                            <h3 style="color: var(--text-primary); margin-bottom: 10px;">No Items Found</h3>
                            <p style="color: var(--text-muted);">
                                No items match your filter criteria. Try adjusting the filters above.
                            </p>
                        </div>
                    <?php else: ?>
                        <div style="overflow-x: auto;">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Item Name</th>
                                        <th>Category</th>
                                        <th>Type</th>
                                        <th>Current Stock</th>
                                        <th>Min Stock</th>
                                        <th>Unit Price</th>
                                        <th>Total Value</th>
                                        <th>Status</th>
                                        <th>Location</th>
                                        <th class="no-print">Usage</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($inventory_items as $item): ?>
                                        <tr>
                                            <td style="font-family: monospace; font-weight: 600; color: var(--primary);">
                                                <?php echo htmlspecialchars($item['item_code']); ?>
                                            </td>
                                            <td>
                                                <strong style="color: var(--text-primary);">
                                                    <?php echo htmlspecialchars($item['item_name']); ?>
                                                </strong>
                                            </td>
                                            <td><?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?></td>
                                            <td style="text-transform: capitalize;"><?php echo $item['item_type']; ?></td>
                                            <td>
                                                <span class="<?php echo $item['current_stock'] > 0 ? ($item['current_stock'] < 0 ? 'value-negative' : 'value-positive') : 'value-zero'; ?>">
                                                    <?php echo number_format($item['current_stock']); ?> <?php echo htmlspecialchars($item['unit']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo number_format($item['minimum_stock']); ?> <?php echo htmlspecialchars($item['unit']); ?></td>
                                            <td><?php echo formatCurrency($item['unit_price']); ?></td>
                                            <td>
                                                <strong class="<?php echo $item['total_value'] > 0 ? 'value-positive' : 'value-zero'; ?>">
                                                    <?php echo formatCurrency($item['total_value']); ?>
                                                </strong>
                                            </td>
                                            <td>
                                                <span class="status-indicator status-<?php echo str_replace('_', '-', $item['stock_status']); ?>"></span>
                                                <?php echo ucfirst(str_replace('_', ' ', $item['stock_status'])); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($item['location'] ?: 'Not specified'); ?></td>
                                            <td class="no-print">
                                                <div style="font-size: 0.8rem;">
                                                    <div style="color: var(--text-primary);">
                                                        <strong><?php echo number_format($item['total_taken'] ?? 0); ?></strong> taken
                                                    </div>
                                                    <?php if ($item['last_transaction']): ?>
                                                        <div style="color: var(--text-muted);">
                                                            Last: <?php echo date('M j', strtotime($item['last_transaction'])); ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <div style="color: var(--text-muted);">Never used</div>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background: var(--bg-accent); font-weight: 600;">
                                        <td colspan="7" style="text-align: right; padding: 15px;">
                                            <strong>Total Inventory Value:</strong>
                                        </td>
                                        <td style="padding: 15px;">
                                            <strong style="color: var(--primary); font-size: 1.1rem;">
                                                <?php echo formatCurrency(array_sum(array_column($inventory_items, 'total_value'))); ?>
                                            </strong>
                                        </td>
                                        <td colspan="3"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Pagination -->
                <?php if (!$export_format && $total_pages > 1): ?>
                    <div style="margin: 20px 0; display: flex; justify-content: center; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <!-- Previous Button -->
                        <?php if ($page > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>"
                               class="btn" style="background: var(--primary); color: white;">
                                <i class="fas fa-chevron-left"></i> Previous
                            </a>
                        <?php endif; ?>

                        <!-- Page Numbers -->
                        <div style="display: flex; gap: 5px; align-items: center;">
                            <?php
                            // Calculate page range to show
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);

                            // Show first page if not in range
                            if ($start_page > 1): ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>"
                                   class="btn" style="background: var(--bg-accent); color: var(--text-primary); min-width: 35px; text-align: center;">1</a>
                                <?php if ($start_page > 2): ?>
                                    <span style="color: var(--text-muted);">...</span>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                                <?php if ($i === $page): ?>
                                    <span class="btn" style="background: var(--primary); color: white; min-width: 35px; text-align: center;"><?php echo $i; ?></span>
                                <?php else: ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"
                                       class="btn" style="background: var(--bg-accent); color: var(--text-primary); min-width: 35px; text-align: center;"><?php echo $i; ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>

                            <!-- Show last page if not in range -->
                            <?php if ($end_page < $total_pages): ?>
                                <?php if ($end_page < $total_pages - 1): ?>
                                    <span style="color: var(--text-muted);">...</span>
                                <?php endif; ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $total_pages])); ?>"
                                   class="btn" style="background: var(--bg-accent); color: var(--text-primary); min-width: 35px; text-align: center;"><?php echo $total_pages; ?></a>
                            <?php endif; ?>
                        </div>

                        <!-- Next Button -->
                        <?php if ($page < $total_pages): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>"
                               class="btn" style="background: var(--primary); color: white;">
                                Next <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>

                    <!-- Page Info -->
                    <div style="text-align: center; margin: 10px 0; color: var(--text-muted); font-size: 0.9rem;">
                        Showing <?php echo number_format(($page - 1) * $items_per_page + 1); ?> to
                        <?php echo number_format(min($page * $items_per_page, $total_items)); ?> of
                        <?php echo number_format($total_items); ?> items
                    </div>
                <?php endif; ?>

                <!-- Report Footer -->
                <div style="margin-top: 30px; padding: 20px; background: var(--bg-secondary); border-radius: 10px; border: 1px solid var(--border-color);">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
                        <div style="color: var(--text-secondary); font-size: 0.9rem;">
                            <strong>Report generated on:</strong> <?php echo date('M j, Y g:i A'); ?><br>
                            <strong>Generated by:</strong> <?php echo htmlspecialchars($_SESSION['full_name']); ?> (<?php echo htmlspecialchars($_SESSION['staff_no']); ?>)
                        </div>
                        
                        <div style="text-align: right; color: var(--text-secondary); font-size: 0.9rem;">
                            <strong>Filters applied:</strong><br>
                            <?php
                            $applied_filters = [];
                            if ($category_filter) {
                                $cat_name = '';
                                foreach ($categories as $cat) {
                                    if ($cat['category_id'] == $category_filter) {
                                        $cat_name = $cat['category_name'];
                                        break;
                                    }
                                }
                                $applied_filters[] = "Category: $cat_name";
                            }
                            if ($type_filter) $applied_filters[] = "Type: " . ucfirst($type_filter);
                            if ($status_filter !== 'all') $applied_filters[] = "Status: " . ucfirst($status_filter);
                            if ($stock_filter !== 'all') $applied_filters[] = "Stock: " . ucfirst(str_replace('_', ' ', $stock_filter));
                            
                            echo !empty($applied_filters) ? implode(', ', $applied_filters) : 'None';
                            ?>
                        </div>
                    </div>
                </div>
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
        
        // Set active navigation
        setActiveNav('inventory-report');
    });
    
    function printReport() {
        // Hide no-print elements
        const noPrintElements = document.querySelectorAll('.no-print');
        noPrintElements.forEach(el => el.style.display = 'none');
        
        // Print
        window.print();
        
        // Restore no-print elements
        noPrintElements.forEach(el => el.style.display = '');
    }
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