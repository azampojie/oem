<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$item_id = $_GET['item_id'] ?? null;

// Handle stock adjustment form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_action = $_POST['action'] ?? '';

    try {
        switch ($post_action) {
            case 'adjust':
                $item_id = (int)$_POST['item_id'];
                $adjustment_type = $_POST['adjustment_type'];
                $quantity_change = (int)$_POST['quantity_change'];
                $new_quantity = (int)$_POST['new_quantity'];
                $reason = trim($_POST['reason']);
                $notes = trim($_POST['notes']);

                // Get current stock
                $stmt = $pdo->prepare("SELECT current_stock, item_name FROM items WHERE item_id = ?");
                $stmt->execute([$item_id]);
                $current_item = $stmt->fetch();

                if (!$current_item) {
                    throw new Exception("Item not found");
                }

                $current_stock = $current_item['current_stock'];
                $final_quantity = $new_quantity;

                // Calculate quantity change if using relative adjustment
                if ($adjustment_type === 'relative') {
                    $final_quantity = $current_stock + $quantity_change;
                    if ($final_quantity < 0) {
                        throw new Exception("Adjustment would result in negative stock");
                    }
                }

                // Use stored procedure to adjust stock
                $stmt = $pdo->prepare("CALL AdjustStock(?, ?, ?, ?, ?)");
                $stmt->execute([
                    $item_id,
                    $final_quantity,
                    $reason,
                    $notes,
                    $_SESSION['user_id']
                ]);

                logActivity($_SESSION['user_id'], 'adjust_stock', 'items', $item_id, ['old_stock' => $current_stock, 'new_stock' => $final_quantity]);

                $message = "Stock adjusted successfully! " . htmlspecialchars($current_item['item_name']) . " stock changed from {$current_stock} to {$final_quantity}";
                break;
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }

    // Redirect to avoid resubmission
    if (!$error) {
        header("Location: stock_adjustment.php?message=" . urlencode($message));
        exit;
    }
}

// Get message from URL
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}

// Handle different actions
switch ($action) {
    case 'adjust':
        // Get item data for adjustment
        $item = null;
        if ($item_id) {
            $stmt = $pdo->prepare("
                SELECT i.*, ic.category_name
                FROM items i
                LEFT JOIN item_categories ic ON i.category_id = ic.category_id
                WHERE i.item_id = ? AND i.status = 'active'
            ");
            $stmt->execute([$item_id]);
            $item = $stmt->fetch();

            if (!$item) {
                header("Location: stock_adjustment.php?error=" . urlencode("Item not found or inactive"));
                exit;
            }
        }
        break;

    default:
        // List all active items for stock adjustment
        $search = $_GET['search'] ?? '';
        $category_filter = $_GET['category'] ?? '';
        $stock_filter = $_GET['stock_filter'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $limit = ITEMS_PER_PAGE;
        $offset = ($page - 1) * $limit;

        // Get categories for dropdown
        $categories = $pdo->query("SELECT * FROM item_categories ORDER BY category_name")->fetchAll();

        // Build query
        $where_conditions = ["i.status = 'active'"];
        $params = [];

        if ($search) {
            $where_conditions[] = "(i.item_name LIKE ? OR i.item_code LIKE ? OR i.description LIKE ?)";
            $search_term = "%$search%";
            $params = array_merge($params, [$search_term, $search_term, $search_term]);
        }

        if ($category_filter) {
            $where_conditions[] = "i.category_id = ?";
            $params[] = $category_filter;
        }

        if ($stock_filter) {
            switch ($stock_filter) {
                case 'low':
                    $where_conditions[] = "i.current_stock <= i.minimum_stock AND i.current_stock > 0";
                    break;
                case 'out':
                    $where_conditions[] = "i.current_stock = 0";
                    break;
                case 'normal':
                    $where_conditions[] = "i.current_stock > i.minimum_stock";
                    break;
            }
        }

        $where_clause = "WHERE " . implode(" AND ", $where_conditions);

        // Get total count
        $count_query = "
            SELECT COUNT(*)
            FROM items i
            LEFT JOIN item_categories ic ON i.category_id = ic.category_id
            $where_clause
        ";
        $count_stmt = $pdo->prepare($count_query);
        $count_stmt->execute($params);
        $total_items = $count_stmt->fetchColumn();
        $total_pages = ceil($total_items / $limit);

        // Get items
        $items_query = "
            SELECT i.*, ic.category_name,
                   CASE
                       WHEN i.current_stock = 0 THEN 'out_of_stock'
                       WHEN i.current_stock <= i.minimum_stock THEN 'low_stock'
                       ELSE 'normal'
                   END as stock_status
            FROM items i
            LEFT JOIN item_categories ic ON i.category_id = ic.category_id
            $where_clause
            ORDER BY
                CASE
                    WHEN i.current_stock = 0 THEN 1
                    WHEN i.current_stock <= i.minimum_stock THEN 2
                    ELSE 3
                END,
                i.item_name
            LIMIT $limit OFFSET $offset
        ";
        $items_stmt = $pdo->prepare($items_query);
        $items_stmt->execute($params);
        $items = $items_stmt->fetchAll();
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?php echo $action === 'adjust' ? 'Stock Adjustment' : 'Stock Management'; ?> - Office Inventory System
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
                <!-- STOCK MANAGEMENT LIST -->
                <div class="page-title">
                    <h1>Stock Management</h1>
                    <p>Adjust inventory stock levels</p>
                </div>

                <!-- Controls -->
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
                    <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                        <!-- Search -->
                        <form method="GET" style="display: flex; gap: 10px;">
                            <input type="text" name="search" placeholder="Search items..."
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   class="form-input" style="width: 250px;">

                            <select name="category" class="form-select" style="width: 150px;">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['category_id']; ?>"
                                            <?php echo $category_filter == $category['category_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="stock_filter" class="form-select" style="width: 150px;">
                                <option value="">All Stock Levels</option>
                                <option value="out" <?php echo $stock_filter === 'out' ? 'selected' : ''; ?>>Out of Stock</option>
                                <option value="low" <?php echo $stock_filter === 'low' ? 'selected' : ''; ?>>Low Stock</option>
                                <option value="normal" <?php echo $stock_filter === 'normal' ? 'selected' : ''; ?>>Normal Stock</option>
                            </select>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>
                        </form>
                    </div>

                    <a href="items.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                        <i class="fas fa-arrow-left"></i> Back to Items
                    </a>
                </div>

                <!-- Items Table -->
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Current Stock</th>
                                <th>Min Stock</th>
                                <th>Stock Status</th>
                                <th>Last Movement</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-box-open" style="font-size: 48px; color: var(--text-muted); margin-bottom: 15px;"></i>
                                        <div>No items found</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php
                                // Get last movements for all items
                                $item_ids = array_column($items, 'item_id');
                                if (!empty($item_ids)) {
                                    $placeholders = str_repeat('?,', count($item_ids) - 1) . '?';
                                    $movements_stmt = $pdo->prepare("
                                        SELECT sm.item_id, sm.created_at, sm.movement_type, sm.reason
                                        FROM stock_movements sm
                                        WHERE sm.item_id IN ($placeholders)
                                        AND sm.movement_id IN (
                                            SELECT MAX(movement_id)
                                            FROM stock_movements
                                            WHERE item_id = sm.item_id
                                        )
                                    ");
                                    $movements_stmt->execute($item_ids);
                                    $last_movements = [];
                                    while ($movement = $movements_stmt->fetch()) {
                                        $last_movements[$movement['item_id']] = $movement;
                                    }
                                }
                                ?>

                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                        <td><?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?></td>
                                        <td>
                                            <span style="font-weight: 600; color: <?php
                                                echo $item['stock_status'] === 'out_of_stock' ? 'var(--danger)' :
                                                    ($item['stock_status'] === 'low_stock' ? 'var(--warning)' : 'var(--success)');
                                            ?>;">
                                                <?php echo number_format($item['current_stock']); ?> <?php echo $item['unit']; ?>
                                            </span>
                                        </td>
                                        <td><?php echo number_format($item['minimum_stock']); ?> <?php echo $item['unit']; ?></td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php
                                                            echo $item['stock_status'] === 'out_of_stock' ? 'var(--danger)' :
                                                                ($item['stock_status'] === 'low_stock' ? 'var(--warning)' : 'var(--success)');
                                                         ?>;">
                                                <?php
                                                echo $item['stock_status'] === 'out_of_stock' ? 'Out of Stock' :
                                                    ($item['stock_status'] === 'low_stock' ? 'Low Stock' : 'Normal');
                                                ?>
                                                <?php if ($item['stock_status'] !== 'normal'): ?>
                                                    <i class="fas fa-exclamation-triangle" style="margin-left: 5px;"></i>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (isset($last_movements[$item['item_id']])): ?>
                                                <?php $movement = $last_movements[$item['item_id']]; ?>
                                                <small style="color: var(--text-muted);">
                                                    <?php echo date('M j, Y', strtotime($movement['created_at'])); ?><br>
                                                    <span style="color: <?php echo $movement['movement_type'] === 'in' ? 'var(--success)' : ($movement['movement_type'] === 'out' ? 'var(--danger)' : 'var(--warning)'); ?>;">
                                                        <?php echo strtoupper($movement['movement_type']); ?>
                                                    </span>
                                                </small>
                                            <?php else: ?>
                                                <small style="color: var(--text-muted);">No movement</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="stock_adjustment.php?action=adjust&item_id=<?php echo $item['item_id']; ?>"
                                               class="btn btn-primary" style="padding: 5px 15px; font-size: 0.9rem;"
                                               title="Adjust Stock">
                                                <i class="fas fa-edit"></i> Adjust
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
                                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo $category_filter; ?>&stock_filter=<?php echo $stock_filter; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>

            <?php elseif ($action === 'adjust' && $item): ?>
                <!-- STOCK ADJUSTMENT FORM -->
                <div class="page-title">
                    <h1>Stock Adjustment</h1>
                    <p>Adjust stock level for: <strong><?php echo htmlspecialchars($item['item_name']); ?></strong></p>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                    <!-- Current Stock Info -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Current Stock Information</h3>

                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Item Code:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['item_code']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Category:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Unit:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['unit']); ?></td>
                            </tr>
                        </table>

                        <div style="margin-top: 20px;">
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                                <div style="text-align: center; padding: 15px; background: var(--bg-primary); border-radius: 8px;">
                                    <div style="font-size: 1.8rem; font-weight: bold; color: var(--primary);" id="current-stock">
                                        <?php echo number_format($item['current_stock']); ?>
                                    </div>
                                    <div style="color: var(--text-secondary); font-size: 0.9rem;">Current Stock</div>
                                </div>

                                <div style="text-align: center; padding: 15px; background: var(--bg-primary); border-radius: 8px;">
                                    <div style="font-size: 1.8rem; font-weight: bold; color: var(--warning);">
                                        <?php echo number_format($item['minimum_stock']); ?>
                                    </div>
                                    <div style="color: var(--text-secondary); font-size: 0.9rem;">Minimum Stock</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Stock Adjustment Form -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Adjustment Form</h3>

                        <form method="POST" id="adjustment-form">
                            <input type="hidden" name="action" value="adjust">
                            <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                            <input type="hidden" id="calculated_change" name="quantity_change" value="">
                            <input type="hidden" id="final_quantity" name="new_quantity" value="">

                            <div class="form-group">
                                <label for="adjustment_type">Adjustment Type *</label>
                                <select id="adjustment_type" name="adjustment_type" class="form-select" required>
                                    <option value="">Select adjustment type</option>
                                    <option value="relative">Relative (+/- quantity)</option>
                                    <option value="absolute">Absolute (set exact quantity)</option>
                                </select>
                            </div>

                            <div class="form-group" id="relative-input" style="display: none;">
                                <label for="user_quantity">Quantity Change *</label>
                                <div style="display: flex; gap: 10px;">
                                    <select id="change-type" class="form-select" style="width: 80px;">
                                        <option value="add">+</option>
                                        <option value="subtract">-</option>
                                    </select>
                                    <input type="number" id="user_quantity" class="form-input" min="1"
                                           placeholder="Enter quantity to add/subtract">
                                </div>
                                <small style="color: var(--text-muted); margin-top: 5px;">
                                    Current stock: <span id="current-display"><?php echo $item['current_stock']; ?></span> <?php echo $item['unit']; ?>
                                </small>
                            </div>

                            <div class="form-group" id="absolute-input" style="display: none;">
                                <label for="user_new_quantity">New Stock Quantity *</label>
                                <input type="number" id="user_new_quantity" class="form-input" min="0"
                                       placeholder="Enter exact stock quantity">
                                <small style="color: var(--text-muted); margin-top: 5px;">
                                    This will set the stock to exactly this amount
                                </small>
                            </div>

                            <div class="form-group">
                                <label for="reason">Reason *</label>
                                <select id="reason" name="reason" class="form-select" required>
                                    <option value="">Select reason</option>
                                    <option value="manual_adjustment">Manual Adjustment</option>
                                    <option value="stock_count">Physical Stock Count</option>
                                    <option value="damaged_items">Damaged Items</option>
                                    <option value="expired_items">Expired Items</option>
                                    <option value="found_items">Found Items</option>
                                    <option value="supplier_correction">Supplier Correction</option>
                                    <option value="system_error">System Error Correction</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="notes">Notes</label>
                                <textarea id="notes" name="notes" class="form-input" rows="3"
                                          placeholder="Additional notes about this adjustment..."></textarea>
                            </div>

                            <!-- Preview -->
                            <div id="adjustment-preview" style="display: none; margin-top: 20px; padding: 15px; background: var(--bg-accent); border-radius: 8px; border-left: 4px solid var(--primary);">
                                <h4 style="margin: 0 0 10px 0; color: var(--text-primary);">Adjustment Preview</h4>
                                <div id="preview-content"></div>
                            </div>

                            <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 30px;">
                                <a href="stock_adjustment.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                    <i class="fas fa-times"></i> Cancel
                                </a>
                                <button type="submit" class="btn btn-primary" id="submit-btn" disabled>
                                    <i class="fas fa-save"></i> Apply Adjustment
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Recent Stock Movements -->
                <?php
                $movements_stmt = $pdo->prepare("
                    SELECT sm.*, u.full_name, t.transaction_code
                    FROM stock_movements sm
                    LEFT JOIN users u ON sm.created_by = u.user_id
                    LEFT JOIN transactions t ON sm.transaction_id = t.transaction_id
                    WHERE sm.item_id = ?
                    ORDER BY sm.created_at DESC
                    LIMIT 10
                ");
                $movements_stmt->execute([$item['item_id']]);
                $movements = $movements_stmt->fetchAll();
                ?>

                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Recent Stock Movements (Last 10)</h3>

                    <?php if (empty($movements)): ?>
                        <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                            <i class="fas fa-history" style="font-size: 48px; margin-bottom: 15px;"></i>
                            <div>No stock movements recorded</div>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>Change</th>
                                        <th>Stock Before</th>
                                        <th>Stock After</th>
                                        <th>Reason</th>
                                        <th>User</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($movements as $movement): ?>
                                        <tr>
                                            <td><?php echo date('M j, Y g:i A', strtotime($movement['created_at'])); ?></td>
                                            <td>
                                                <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                             background: <?php
                                                                echo $movement['movement_type'] === 'in' ? 'var(--success)' :
                                                                    ($movement['movement_type'] === 'out' ? 'var(--danger)' : 'var(--warning)');
                                                             ?>;">
                                                    <?php echo strtoupper($movement['movement_type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span style="color: <?php echo $movement['quantity'] > 0 ? 'var(--success)' : 'var(--danger)'; ?>; font-weight: 600;">
                                                    <?php echo $movement['quantity'] > 0 ? '+' : ''; ?><?php echo number_format($movement['quantity']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo number_format($movement['stock_before']); ?></td>
                                            <td><?php echo number_format($movement['stock_after']); ?></td>
                                            <td><?php echo htmlspecialchars(str_replace('_', ' ', ucwords($movement['reason']))); ?></td>
                                            <td><?php echo htmlspecialchars($movement['full_name'] ?? 'System'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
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
    setActiveNav('stock');

    // Stock adjustment form logic
    const adjustmentForm = document.getElementById('adjustment-form');
    if (adjustmentForm) {
        const adjustmentType = document.getElementById('adjustment_type');
        const relativeInput = document.getElementById('relative-input');
        const absoluteInput = document.getElementById('absolute-input');
        const userQuantity = document.getElementById('user_quantity');
        const userNewQuantity = document.getElementById('user_new_quantity');
        const changeType = document.getElementById('change-type');
        const calculatedChange = document.getElementById('calculated_change');
        const finalQuantity = document.getElementById('final_quantity');
        const submitBtn = document.getElementById('submit-btn');
        const preview = document.getElementById('adjustment-preview');
        const previewContent = document.getElementById('preview-content');
        const currentStock = <?php echo $item['current_stock'] ?? 0; ?>;
        const minStock = <?php echo $item['minimum_stock'] ?? 0; ?>;
        const unit = '<?php echo $item['unit'] ?? 'pcs'; ?>';

        // Toggle input fields based on adjustment type
        adjustmentType.addEventListener('change', function() {
            const type = this.value;
            if (type === 'relative') {
                relativeInput.style.display = 'block';
                absoluteInput.style.display = 'none';
                userNewQuantity.required = false;
                userQuantity.required = true;
            } else if (type === 'absolute') {
                relativeInput.style.display = 'none';
                absoluteInput.style.display = 'block';
                userQuantity.required = false;
                userNewQuantity.required = true;
            } else {
                relativeInput.style.display = 'none';
                absoluteInput.style.display = 'none';
                userQuantity.required = false;
                userNewQuantity.required = false;
            }
            updatePreview();
        });

        // Update preview when values change
        [userQuantity, userNewQuantity, changeType].forEach(element => {
            if (element) {
                element.addEventListener('input', updatePreview);
                element.addEventListener('change', updatePreview);
            }
        });

        function updatePreview() {
            const type = adjustmentType.value;
            let finalStock = currentStock;
            let change = 0;
            let valid = false;

            if (type === 'relative' && userQuantity.value) {
                const qty = parseInt(userQuantity.value) || 0;
                change = changeType.value === 'add' ? qty : -qty;
                finalStock = currentStock + change;
                valid = qty > 0 && finalStock >= 0;

                // Update hidden inputs for form submission
                calculatedChange.value = change;
                finalQuantity.value = finalStock;

            } else if (type === 'absolute' && userNewQuantity.value !== '') {
                finalStock = parseInt(userNewQuantity.value) || 0;
                change = finalStock - currentStock;
                valid = finalStock >= 0;

                // Update hidden inputs for form submission
                calculatedChange.value = change;
                finalQuantity.value = finalStock;
            }

            if (valid && type) {
                preview.style.display = 'block';

                const stockStatus = finalStock === 0 ? 'Out of Stock' :
                                   (finalStock <= minStock ? 'Low Stock' : 'Normal Stock');
                const statusColor = finalStock === 0 ? 'var(--danger)' :
                                   (finalStock <= minStock ? 'var(--warning)' : 'var(--success)');

                previewContent.innerHTML = `
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                        <div>
                            <strong>Current Stock:</strong><br>
                            <span style="font-size: 1.2rem;">${currentStock.toLocaleString()} ${unit}</span>
                        </div>
                        <div>
                            <strong>Change:</strong><br>
                            <span style="font-size: 1.2rem; color: ${change >= 0 ? 'var(--success)' : 'var(--danger)'};">
                                ${change >= 0 ? '+' : ''}${change.toLocaleString()} ${unit}
                            </span>
                        </div>
                        <div>
                            <strong>New Stock:</strong><br>
                            <span style="font-size: 1.2rem; color: ${statusColor};">${finalStock.toLocaleString()} ${unit}</span>
                        </div>
                    </div>
                    <div style="padding: 8px 12px; background: ${statusColor}; color: white; border-radius: 4px; text-align: center; font-weight: 600;">
                        ${stockStatus}
                    </div>
                `;

                submitBtn.disabled = false;
            } else {
                preview.style.display = 'none';
                submitBtn.disabled = true;
            }
        }

        // Form validation
        adjustmentForm.addEventListener('submit', function(e) {
            const type = adjustmentType.value;
            const reason = document.getElementById('reason').value;

            if (!type || !reason) {
                e.preventDefault();
                alert('Please fill in all required fields');
                return;
            }

            let finalStock = currentStock;
            if (type === 'relative') {
                const qty = parseInt(userQuantity.value) || 0;
                const change = changeType.value === 'add' ? qty : -qty;
                finalStock = currentStock + change;
            } else if (type === 'absolute') {
                finalStock = parseInt(userNewQuantity.value) || 0;
            }

            if (finalStock < 0) {
                e.preventDefault();
                alert('Stock cannot be negative');
                return;
            }

            // Confirmation for significant changes
            const change = Math.abs(finalStock - currentStock);
            const percentChange = currentStock > 0 ? (change / currentStock) * 100 : 0;

            if (percentChange > 50 || change > 100) {
                if (!confirm(`This is a significant stock change (${change.toLocaleString()} ${unit}). Are you sure you want to proceed?`)) {
                    e.preventDefault();
                    return;
                }
            }

            // Special warning for setting stock to zero
            if (finalStock === 0 && currentStock > 0) {
                if (!confirm('You are setting the stock to zero. This will mark the item as out of stock. Continue?')) {
                    e.preventDefault();
                    return;
                }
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