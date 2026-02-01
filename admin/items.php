<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$item_id = $_GET['id'] ?? null;

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_action = $_POST['action'] ?? '';
    
    try {
        switch ($post_action) {
            case 'create':
                // Create new item
                $item_code = strtoupper(trim($_POST['item_code']));
                $item_name = trim($_POST['item_name']);
                $category_id = $_POST['category_id'] ?: null;
                $item_type = $_POST['item_type'];
                $description = trim($_POST['description']);
                $unit = trim($_POST['unit']);
                $current_stock = (int)$_POST['current_stock'];
                $minimum_stock = (int)$_POST['minimum_stock'];
                $maximum_stock = $_POST['maximum_stock'] ? (int)$_POST['maximum_stock'] : null;
                $unit_price = (float)$_POST['unit_price'];
                $location = trim($_POST['location']);
                
                // Handle image upload
                $image_path = null;
                if (!empty($_FILES['image']['tmp_name'])) {
                    $image_path = uploadImage($_FILES['image'], 'items');
                    if (!$image_path) {
                        throw new Exception("Failed to upload image");
                    }
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO items (item_code, item_name, category_id, item_type, description, unit, 
                                     current_stock, minimum_stock, maximum_stock, unit_price, location, image_path, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
                ");
                
                $stmt->execute([
                    $item_code, $item_name, $category_id, $item_type, $description, $unit,
                    $current_stock, $minimum_stock, $maximum_stock, $unit_price, $location, $image_path
                ]);
                
                // Log initial stock
                $new_item_id = $pdo->lastInsertId();
                if ($current_stock > 0) {
                    $pdo->prepare("
                        INSERT INTO stock_movements (item_id, movement_type, quantity, stock_before, stock_after, reason, created_by) 
                        VALUES (?, 'in', ?, 0, ?, 'initial_stock', ?)
                    ")->execute([$new_item_id, $current_stock, $current_stock, $_SESSION['user_id']]);
                }
                
                logActivity($_SESSION['user_id'], 'create_item', 'items', $new_item_id);
                $message = "Item created successfully!";
                break;
                
            case 'update':
                // Update existing item
                $item_id = $_POST['item_id'];
                $item_code = strtoupper(trim($_POST['item_code']));
                $item_name = trim($_POST['item_name']);
                $category_id = $_POST['category_id'] ?: null;
                $item_type = $_POST['item_type'];
                $description = trim($_POST['description']);
                $unit = trim($_POST['unit']);
                $minimum_stock = (int)$_POST['minimum_stock'];
                $maximum_stock = $_POST['maximum_stock'] ? (int)$_POST['maximum_stock'] : null;
                $unit_price = (float)$_POST['unit_price'];
                $location = trim($_POST['location']);
                $status = $_POST['status'];
                
                // Get current item data
                $current_stmt = $pdo->prepare("SELECT * FROM items WHERE item_id = ?");
                $current_stmt->execute([$item_id]);
                $current_item = $current_stmt->fetch();
                
                // Handle image upload
                $image_path = $current_item['image_path'];
                if (!empty($_FILES['image']['tmp_name'])) {
                    $new_image = uploadImage($_FILES['image'], 'items');
                    if ($new_image) {
                        // Delete old image if exists
                        if ($image_path && file_exists(UPLOAD_PATH . $image_path)) {
                            unlink(UPLOAD_PATH . $image_path);
                        }
                        $image_path = $new_image;
                    }
                }
                
                $stmt = $pdo->prepare("
                    UPDATE items 
                    SET item_code = ?, item_name = ?, category_id = ?, item_type = ?, description = ?, 
                        unit = ?, minimum_stock = ?, maximum_stock = ?, unit_price = ?, location = ?, 
                        image_path = ?, status = ?
                    WHERE item_id = ?
                ");
                
                $stmt->execute([
                    $item_code, $item_name, $category_id, $item_type, $description, $unit,
                    $minimum_stock, $maximum_stock, $unit_price, $location, $image_path, $status, $item_id
                ]);
                
                logActivity($_SESSION['user_id'], 'update_item', 'items', $item_id, $current_item);
                $message = "Item updated successfully!";
                break;
                
            case 'delete':
                // Soft delete (mark as inactive)
                $item_id = $_POST['item_id'];
                
                $stmt = $pdo->prepare("UPDATE items SET status = 'inactive' WHERE item_id = ?");
                $stmt->execute([$item_id]);
                
                logActivity($_SESSION['user_id'], 'delete_item', 'items', $item_id);
                $message = "Item deleted successfully!";
                break;
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
    
    // Redirect to avoid resubmission
    if (!$error) {
        header("Location: items.php?message=" . urlencode($message));
        exit;
    }
}

// Get message from URL
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}

// Get categories for dropdown
$categories = $pdo->query("SELECT * FROM item_categories ORDER BY category_name")->fetchAll();

// Handle different actions
switch ($action) {
    case 'add':
    case 'edit':
        // Get item data for edit
        $item = null;
        if ($action === 'edit' && $item_id) {
            $stmt = $pdo->prepare("SELECT * FROM items WHERE item_id = ?");
            $stmt->execute([$item_id]);
            $item = $stmt->fetch();
            
            if (!$item) {
                header("Location: items.php?error=" . urlencode("Item not found"));
                exit;
            }
        }
        break;
        
    case 'view':
        // Get item details with stock movements
        if ($item_id) {
            $stmt = $pdo->prepare("
                SELECT i.*, ic.category_name 
                FROM items i 
                LEFT JOIN item_categories ic ON i.category_id = ic.category_id 
                WHERE i.item_id = ?
            ");
            $stmt->execute([$item_id]);
            $item = $stmt->fetch();
            
            // Get stock movements
            $movements_stmt = $pdo->prepare("
                SELECT sm.*, u.full_name, t.transaction_code
                FROM stock_movements sm
                LEFT JOIN users u ON sm.created_by = u.user_id
                LEFT JOIN transactions t ON sm.transaction_id = t.transaction_id
                WHERE sm.item_id = ?
                ORDER BY sm.created_at DESC
                LIMIT 20
            ");
            $movements_stmt->execute([$item_id]);
            $movements = $movements_stmt->fetchAll();
        }
        break;
        
    default:
        // List all items with pagination and search
        $search = $_GET['search'] ?? '';
        $category_filter = $_GET['category'] ?? '';
        $status_filter = $_GET['status'] ?? 'active';
        $page = (int)($_GET['page'] ?? 1);
        $limit = ITEMS_PER_PAGE;
        $offset = ($page - 1) * $limit;
        
        // Build query
        $where_conditions = [];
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
        
        if ($status_filter !== 'all') {
            $where_conditions[] = "i.status = ?";
            $params[] = $status_filter;
        }
        
        $where_clause = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";
        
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
            ORDER BY i.item_name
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
        <?php 
        echo $action === 'add' ? 'Add New Item' : 
             ($action === 'edit' ? 'Edit Item' : 
             ($action === 'view' ? 'View Item' : 'Item Management')); 
        ?> - Office Inventory System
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
                <!-- ITEM LIST VIEW -->
                <div class="page-title">
                    <h1>Item Management</h1>
                    <p>Manage your inventory items</p>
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
                            
                            <select name="status" class="form-select" style="width: 120px;">
                                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                                <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>
                        </form>
                    </div>
                    
                    <a href="items.php?action=add" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add New Item
                    </a>
                </div>

                <!-- Items Table -->
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Type</th>
                                <th>Stock</th>
                                <th>Unit Price</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-box-open" style="font-size: 48px; color: var(--text-muted); margin-bottom: 15px;"></i>
                                        <div>No items found</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td>
                                            <?php if ($item['image_path']): ?>
                                                <img src="../assets/images/<?php echo htmlspecialchars($item['image_path']); ?>" 
                                                     alt="Item image" style="width: 40px; height: 40px; object-fit: cover; border-radius: 5px;">
                                            <?php else: ?>
                                                <div style="width: 40px; height: 40px; background: var(--bg-accent); border-radius: 5px; display: flex; align-items: center; justify-content: center;">
                                                    <i class="fas fa-image" style="color: var(--text-muted);"></i>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                        <td><?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?></td>
                                        <td>
                                            <span style="text-transform: capitalize; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem;
                                                         background: <?php echo $item['item_type'] === 'supplies' ? 'var(--success)' : 'var(--primary)'; ?>; 
                                                         color: white;">
                                                <?php echo $item['item_type']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="color: <?php 
                                                echo $item['stock_status'] === 'out_of_stock' ? 'var(--danger)' : 
                                                    ($item['stock_status'] === 'low_stock' ? 'var(--warning)' : 'var(--success)'); 
                                            ?>;">
                                                <?php echo number_format($item['current_stock']); ?> <?php echo $item['unit']; ?>
                                                <?php if ($item['stock_status'] !== 'normal'): ?>
                                                    <i class="fas fa-exclamation-triangle" style="margin-left: 5px;"></i>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td><?php echo formatCurrency($item['unit_price']); ?></td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem;
                                                         background: <?php echo $item['status'] === 'active' ? 'var(--success)' : 'var(--danger)'; ?>; 
                                                         color: white;">
                                                <?php echo ucfirst($item['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="display: flex; gap: 5px;">
                                                <a href="items.php?action=view&id=<?php echo $item['item_id']; ?>" 
                                                   class="btn" style="padding: 5px 10px; background: var(--primary); color: white;"
                                                   title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="items.php?action=edit&id=<?php echo $item['item_id']; ?>" 
                                                   class="btn" style="padding: 5px 10px; background: var(--warning); color: white;"
                                                   title="Edit Item">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <?php if ($item['status'] === 'active'): ?>
                                                    <form method="POST" style="display: inline;" 
                                                          onsubmit="return confirm('Are you sure you want to delete this item?')">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                                                        <button type="submit" class="btn" style="padding: 5px 10px; background: var(--danger); color: white;"
                                                                title="Delete Item">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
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
                                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo $category_filter; ?>&status=<?php echo $status_filter; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>

            <?php elseif ($action === 'add' || $action === 'edit'): ?>
                <!-- ADD/EDIT FORM -->
                <div class="page-title">
                    <h1><?php echo $action === 'add' ? 'Add New Item' : 'Edit Item'; ?></h1>
                    <p><?php echo $action === 'add' ? 'Create a new inventory item' : 'Update item information'; ?></p>
                </div>

                <div class="card" style="max-width: 800px;">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="<?php echo $action === 'add' ? 'create' : 'update'; ?>">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="item_code">Item Code *</label>
                                <input type="text" id="item_code" name="item_code" class="form-input" required
                                       value="<?php echo htmlspecialchars($item['item_code'] ?? ''); ?>"
                                       placeholder="e.g., PEN001">
                            </div>
                            
                            <div class="form-group">
                                <label for="item_name">Item Name *</label>
                                <input type="text" id="item_name" name="item_name" class="form-input" required
                                       value="<?php echo htmlspecialchars($item['item_name'] ?? ''); ?>"
                                       placeholder="e.g., Ballpoint Pen">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="category_id">Category</label>
                                <select id="category_id" name="category_id" class="form-select">
                                    <option value="">Select Category</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?php echo $category['category_id']; ?>"
                                                <?php echo ($item['category_id'] ?? '') == $category['category_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($category['category_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="item_type">Item Type *</label>
                                <select id="item_type" name="item_type" class="form-select" required>
                                    <option value="supplies" <?php echo ($item['item_type'] ?? '') === 'supplies' ? 'selected' : ''; ?>>Supplies</option>
                                    <option value="equipment" <?php echo ($item['item_type'] ?? '') === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" class="form-input" rows="3"
                                      placeholder="Item description..."><?php echo htmlspecialchars($item['description'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="unit">Unit *</label>
                                <input type="text" id="unit" name="unit" class="form-input" required
                                       value="<?php echo htmlspecialchars($item['unit'] ?? 'pcs'); ?>"
                                       placeholder="e.g., pcs, box, ream">
                            </div>
                            
                            <?php if ($action === 'add'): ?>
                                <div class="form-group">
                                    <label for="current_stock">Initial Stock *</label>
                                    <input type="number" id="current_stock" name="current_stock" class="form-input" required min="0"
                                           value="<?php echo $item['current_stock'] ?? '0'; ?>">
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="minimum_stock">Minimum Stock *</label>
                                <input type="number" id="minimum_stock" name="minimum_stock" class="form-input" required min="0"
                                       value="<?php echo $item['minimum_stock'] ?? '0'; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="maximum_stock">Maximum Stock</label>
                                <input type="number" id="maximum_stock" name="maximum_stock" class="form-input" min="0"
                                       value="<?php echo $item['maximum_stock'] ?? ''; ?>"
                                       placeholder="Optional">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="unit_price">Unit Price (RM) *</label>
                                <input type="number" id="unit_price" name="unit_price" class="form-input" required min="0" step="0.01"
                                       value="<?php echo $item['unit_price'] ?? '0.00'; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="location">Storage Location</label>
                                <input type="text" id="location" name="location" class="form-input"
                                       value="<?php echo htmlspecialchars($item['location'] ?? ''); ?>"
                                       placeholder="e.g., Storage Room A1">
                            </div>
                        </div>
                        
                        <?php if ($action === 'edit'): ?>
                            <div class="form-group">
                                <label for="status">Status *</label>
                                <select id="status" name="status" class="form-select" required>
                                    <option value="active" <?php echo ($item['status'] ?? '') === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo ($item['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    <option value="discontinued" <?php echo ($item['status'] ?? '') === 'discontinued' ? 'selected' : ''; ?>>Discontinued</option>
                                </select>
                            </div>
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label for="image">Item Image</label>
                            <input type="file" id="image" name="image" class="form-input" accept="image/*">
                        <?php if ($action === 'edit' && $item['image_path']): ?>
                                <div style="margin-top: 10px;">
                                    <img src="../assets/images/<?php echo htmlspecialchars($item['image_path']); ?>" 
                                         alt="Current image" style="max-width: 150px; max-height: 150px; border-radius: 8px;">
                                    <p style="font-size: 0.9rem; color: var(--text-muted); margin-top: 5px;">Current image</p>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 30px;">
                            <a href="items.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> <?php echo $action === 'add' ? 'Create Item' : 'Update Item'; ?>
                            </button>
                        </div>
                    </form>
                </div>

            <?php elseif ($action === 'view' && $item): ?>
                <!-- VIEW ITEM DETAILS -->
                <div class="page-title">
                    <h1><?php echo htmlspecialchars($item['item_name']); ?></h1>
                    <p>Item Details & Stock Movement History</p>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                    <!-- Item Details -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Item Information</h3>
                        
                        <?php if ($item['image_path']): ?>
                            <div style="text-align: center; margin-bottom: 20px;">
                                <img src="../assets/images/<?php echo htmlspecialchars($item['image_path']); ?>" 
                                     alt="Item image" style="max-width: 200px; max-height: 200px; border-radius: 10px; object-fit: cover;">
                            </div>
                        <?php endif; ?>
                        
                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Code:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['item_code']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Category:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Type:</td>
                                <td style="padding: 8px 0;">
                                    <span style="text-transform: capitalize; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem;
                                                 background: <?php echo $item['item_type'] === 'supplies' ? 'var(--success)' : 'var(--primary)'; ?>; 
                                                 color: white;">
                                        <?php echo $item['item_type']; ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Description:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['description'] ?: 'No description'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Unit:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['unit']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Unit Price:</td>
                                <td style="padding: 8px 0;"><?php echo formatCurrency($item['unit_price']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Location:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($item['location'] ?: 'Not specified'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Status:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem;
                                                 background: <?php echo $item['status'] === 'active' ? 'var(--success)' : 'var(--danger)'; ?>; 
                                                 color: white;">
                                        <?php echo ucfirst($item['status']); ?>
                                    </span>
                                </td>
                            </tr>
                        </table>
                        
                        <div style="margin-top: 20px; display: flex; gap: 10px;">
                            <a href="items.php?action=edit&id=<?php echo $item['item_id']; ?>" 
                               class="btn" style="background: var(--warning); color: white; flex: 1;">
                                <i class="fas fa-edit"></i> Edit Item
                            </a>
                            <a href="stock_adjustment.php?item_id=<?php echo $item['item_id']; ?>" 
                               class="btn" style="background: var(--primary); color: white; flex: 1;">
                                <i class="fas fa-edit"></i> Adjust Stock
                            </a>
                        </div>
                    </div>
                    
                    <!-- Stock Information -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Stock Information</h3>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                            <div style="text-align: center; padding: 20px; background: var(--bg-primary); border-radius: 10px;">
                                <div style="font-size: 2rem; font-weight: bold; color: var(--primary);">
                                    <?php echo number_format($item['current_stock']); ?>
                                </div>
                                <div style="color: var(--text-secondary); font-size: 0.9rem;">Current Stock</div>
                            </div>
                            
                            <div style="text-align: center; padding: 20px; background: var(--bg-primary); border-radius: 10px;">
                                <div style="font-size: 2rem; font-weight: bold; color: var(--warning);">
                                    <?php echo number_format($item['minimum_stock']); ?>
                                </div>
                                <div style="color: var(--text-secondary); font-size: 0.9rem;">Minimum Stock</div>
                            </div>
                        </div>
                        
                        <?php if ($item['maximum_stock']): ?>
                            <div style="text-align: center; padding: 15px; background: var(--bg-primary); border-radius: 10px; margin-bottom: 20px;">
                                <div style="font-size: 1.5rem; font-weight: bold; color: var(--success);">
                                    <?php echo number_format($item['maximum_stock']); ?>
                                </div>
                                <div style="color: var(--text-secondary); font-size: 0.9rem;">Maximum Stock</div>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Stock Status -->
                        <?php 
                        $stock_status = $item['current_stock'] == 0 ? 'out_of_stock' : 
                                       ($item['current_stock'] <= $item['minimum_stock'] ? 'low_stock' : 'normal');
                        $status_text = $stock_status === 'out_of_stock' ? 'Out of Stock' : 
                                      ($stock_status === 'low_stock' ? 'Low Stock' : 'Normal Stock');
                        $status_color = $stock_status === 'out_of_stock' ? 'var(--danger)' : 
                                       ($stock_status === 'low_stock' ? 'var(--warning)' : 'var(--success)');
                        ?>
                        
                        <div style="text-align: center; padding: 15px; background: <?php echo $status_color; ?>; 
                                    color: white; border-radius: 10px; margin-bottom: 20px;">
                            <i class="fas fa-<?php echo $stock_status === 'normal' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                            <strong><?php echo $status_text; ?></strong>
                        </div>
                        
                        <!-- Total Value -->
                        <div style="padding: 15px; background: var(--bg-accent); border-radius: 10px;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <span style="font-weight: 600;">Total Value:</span>
                                <span style="font-size: 1.2rem; font-weight: bold; color: var(--primary);">
                                    <?php echo formatCurrency($item['current_stock'] * $item['unit_price']); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Stock Movement History -->
                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Stock Movement History (Last 20)</h3>
                    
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
                                        <th>Quantity</th>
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
                                            <td>
                                                <?php if ($movement['transaction_code']): ?>
                                                    <a href="transactions.php?code=<?php echo $movement['transaction_code']; ?>" 
                                                       style="color: var(--primary); text-decoration: none;">
                                                        <?php echo htmlspecialchars($movement['transaction_code']); ?>
                                                    </a>
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars(str_replace('_', ' ', $movement['reason'])); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($movement['full_name'] ?? 'System'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div style="margin-top: 20px;">
                    <a href="items.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                        <i class="fas fa-arrow-left"></i> Back to Items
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
        setActiveNav('items');
        
        // Auto-uppercase item code
        const itemCodeInput = document.getElementById('item_code');
        if (itemCodeInput) {
            itemCodeInput.addEventListener('input', function() {
                this.value = this.value.toUpperCase();
            });
        }
        
        // Form validation
        const form = document.querySelector('form');
        if (form) {
            form.addEventListener('submit', function(e) {
                if (!validateForm(this)) {
                    e.preventDefault();
                }
            });
        }
        
        // Image preview
        const imageInput = document.getElementById('image');
        if (imageInput) {
            imageInput.addEventListener('change', function() {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        // Remove existing preview
                        const existingPreview = document.getElementById('image-preview');
                        if (existingPreview) {
                            existingPreview.remove();
                        }
                        
                        // Create preview
                        const preview = document.createElement('div');
                        preview.id = 'image-preview';
                        preview.style.marginTop = '10px';
                        preview.innerHTML = `
                            <img src="${e.target.result}" alt="Preview" 
                                 style="max-width: 150px; max-height: 150px; border-radius: 8px; object-fit: cover;">
                            <p style="font-size: 0.9rem; color: var(--text-muted); margin-top: 5px;">New image preview</p>
                        `;
                        imageInput.parentNode.appendChild(preview);
                    };
                    reader.readAsDataURL(file);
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