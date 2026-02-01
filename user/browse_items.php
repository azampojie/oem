<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check if user is logged in
checkLogin();

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$type_filter = $_GET['type'] ?? '';
$availability_filter = $_GET['availability'] ?? '';
$sort_by = $_GET['sort'] ?? 'name';
$sort_order = $_GET['order'] ?? 'asc';
$view_mode = $_GET['view'] ?? 'grid'; // grid or list
$page = (int)($_GET['page'] ?? 1);
$limit = 12; // Items per page
$offset = ($page - 1) * $limit;

// Build query conditions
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

if ($type_filter) {
    $where_conditions[] = "i.item_type = ?";
    $params[] = $type_filter;
}

if ($availability_filter) {
    switch ($availability_filter) {
        case 'available':
            $where_conditions[] = "i.current_stock > 0";
            break;
        case 'low_stock':
            $where_conditions[] = "i.current_stock > 0 AND i.current_stock <= i.minimum_stock";
            break;
        case 'out_of_stock':
            $where_conditions[] = "i.current_stock = 0";
            break;
    }
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Build order clause
$valid_sorts = ['name' => 'i.item_name', 'code' => 'i.item_code', 'stock' => 'i.current_stock', 'type' => 'i.item_type'];
$sort_field = $valid_sorts[$sort_by] ?? 'i.item_name';
$sort_direction = $sort_order === 'desc' ? 'DESC' : 'ASC';
$order_clause = "ORDER BY $sort_field $sort_direction";

// Get total count for pagination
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
               ELSE 'available'
           END as stock_status
    FROM items i 
    LEFT JOIN item_categories ic ON i.category_id = ic.category_id 
    $where_clause
    $order_clause
    LIMIT $limit OFFSET $offset
";

$items_stmt = $pdo->prepare($items_query);
$items_stmt->execute($params);
$items = $items_stmt->fetchAll();

// Get categories for filter
$categories = $pdo->query("SELECT * FROM item_categories ORDER BY category_name")->fetchAll();

// Get summary statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_items,
        COUNT(CASE WHEN current_stock > 0 THEN 1 END) as available_items,
        COUNT(CASE WHEN current_stock = 0 THEN 1 END) as out_of_stock_items,
        COUNT(CASE WHEN current_stock > 0 AND current_stock <= minimum_stock THEN 1 END) as low_stock_items
    FROM items 
    WHERE status = 'active'
";
$stats = $pdo->query($stats_query)->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Items - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .browse-container {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 20px;
            align-items: start;
        }
        
        .filters-sidebar {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 15px;
            padding: 20px;
            position: sticky;
            top: 20px;
        }
        
        .filter-group {
            margin-bottom: 20px;
        }
        
        .filter-group h4 {
            color: var(--text-primary);
            margin-bottom: 10px;
            font-size: 0.9rem;
            text-transform: uppercase;
            font-weight: 600;
        }
        
        .item-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
        }
        
        .item-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .item-card {
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 15px;
            padding: 20px;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
        }
        
        .item-card:hover {
            box-shadow: var(--shadow-lg);
            transform: translateY(-2px);
        }
        
        .item-card.out-of-stock {
            opacity: 0.6;
            border-color: var(--danger);
        }
        
        .item-card.low-stock {
            border-left: 4px solid var(--warning);
        }
        
        .item-image {
            width: 100%;
            height: 150px;
            border-radius: 10px;
            object-fit: cover;
            margin-bottom: 15px;
        }
        
        .item-placeholder {
            width: 100%;
            height: 150px;
            background: var(--bg-accent);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            color: var(--text-muted);
            font-size: 48px;
        }
        
        .stock-indicator {
            position: absolute;
            top: 15px;
            right: 15px;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            color: white;
            text-transform: uppercase;
        }
        
        .stock-available { background: var(--success); }
        .stock-low-stock { background: var(--warning); }
        .stock-out-of-stock { background: var(--danger); }
        
        .item-list-card {
            display: flex;
            align-items: center;
            gap: 20px;
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 15px;
            transition: all 0.3s ease;
        }
        
        .item-list-card:hover {
            box-shadow: var(--shadow);
        }
        
        .item-list-image {
            width: 80px;
            height: 80px;
            border-radius: 8px;
            object-fit: cover;
            flex-shrink: 0;
        }
        
        .item-list-placeholder {
            width: 80px;
            height: 80px;
            background: var(--bg-accent);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            font-size: 24px;
            flex-shrink: 0;
        }
        
        .view-toggle {
            display: flex;
            gap: 5px;
            background: var(--bg-accent);
            border-radius: 8px;
            padding: 4px;
        }
        
        .view-toggle button {
            background: none;
            border: none;
            padding: 8px 12px;
            border-radius: 4px;
            cursor: pointer;
            color: var(--text-secondary);
            transition: all 0.2s ease;
        }
        
        .view-toggle button.active {
            background: var(--primary);
            color: white;
        }
        
        .summary-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .stat-item {
            text-align: center;
            padding: 15px;
            background: var(--bg-primary);
            border-radius: 10px;
        }
        
        .stat-number {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }
        
        .item-modal {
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
        
        .item-modal.show {
            display: flex;
        }
        
        .modal-content {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            max-width: 600px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        @media (max-width: 768px) {
            .browse-container {
                grid-template-columns: 1fr;
            }
            
            .filters-sidebar {
                position: static;
            }
            
            .item-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            }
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
            <div class="page-title">
                <h1>Browse Items</h1>
                <p>Explore available office supplies and equipment</p>
            </div>

            <div class="browse-container">
                <!-- Filters Sidebar -->
                <div class="filters-sidebar">
                    <form method="GET" id="filtersForm">
                        <input type="hidden" name="view" value="<?php echo $view_mode; ?>">
                        
                        <!-- Summary Statistics -->
                        <div class="summary-stats">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo number_format($stats['total_items']); ?></div>
                                <div class="stat-label">Total Items</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo number_format($stats['available_items']); ?></div>
                                <div class="stat-label">Available</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo number_format($stats['low_stock_items']); ?></div>
                                <div class="stat-label">Low Stock</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo number_format($stats['out_of_stock_items']); ?></div>
                                <div class="stat-label">Out of Stock</div>
                            </div>
                        </div>
                        
                        <!-- Search -->
                        <div class="filter-group">
                            <h4>Search</h4>
                            <input type="text" name="search" class="form-input" 
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   placeholder="Search items...">
                        </div>
                        
                        <!-- Category Filter -->
                        <div class="filter-group">
                            <h4>Category</h4>
                            <select name="category" class="form-select">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['category_id']; ?>"
                                            <?php echo $category_filter == $category['category_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Type Filter -->
                        <div class="filter-group">
                            <h4>Type</h4>
                            <select name="type" class="form-select">
                                <option value="">All Types</option>
                                <option value="supplies" <?php echo $type_filter === 'supplies' ? 'selected' : ''; ?>>Supplies</option>
                                <option value="equipment" <?php echo $type_filter === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                            </select>
                        </div>
                        
                        <!-- Availability Filter -->
                        <div class="filter-group">
                            <h4>Availability</h4>
                            <select name="availability" class="form-select">
                                <option value="">All Items</option>
                                <option value="available" <?php echo $availability_filter === 'available' ? 'selected' : ''; ?>>Available</option>
                                <option value="low_stock" <?php echo $availability_filter === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                                <option value="out_of_stock" <?php echo $availability_filter === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                            </select>
                        </div>
                        
                        <!-- Sort Options -->
                        <div class="filter-group">
                            <h4>Sort By</h4>
                            <select name="sort" class="form-select">
                                <option value="name" <?php echo $sort_by === 'name' ? 'selected' : ''; ?>>Name</option>
                                <option value="code" <?php echo $sort_by === 'code' ? 'selected' : ''; ?>>Item Code</option>
                                <option value="stock" <?php echo $sort_by === 'stock' ? 'selected' : ''; ?>>Stock Level</option>
                                <option value="type" <?php echo $sort_by === 'type' ? 'selected' : ''; ?>>Type</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <h4>Order</h4>
                            <select name="order" class="form-select">
                                <option value="asc" <?php echo $sort_order === 'asc' ? 'selected' : ''; ?>>Ascending</option>
                                <option value="desc" <?php echo $sort_order === 'desc' ? 'selected' : ''; ?>>Descending</option>
                            </select>
                        </div>
                        
                        <div style="display: flex; gap: 10px;">
                            <button type="submit" class="btn btn-primary" style="flex: 1;">
                                <i class="fas fa-search"></i> Apply
                            </button>
                            <a href="browse_items.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary); flex: 1; text-align: center; text-decoration: none;">
                                <i class="fas fa-times"></i> Clear
                            </a>
                        </div>
                    </form>
                </div>

                <!-- Main Content -->
                <div>
                    <!-- Controls Bar -->
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
                        <div style="color: var(--text-secondary);">
                            Showing <?php echo count($items); ?> of <?php echo number_format($total_items); ?> items
                        </div>
                        
                        <div style="display: flex; align-items: center; gap: 15px;">
                            <!-- View Toggle -->
                            <div class="view-toggle">
                                <button type="button" class="<?php echo $view_mode === 'grid' ? 'active' : ''; ?>" 
                                        onclick="changeView('grid')" title="Grid View">
                                    <i class="fas fa-th"></i>
                                </button>
                                <button type="button" class="<?php echo $view_mode === 'list' ? 'active' : ''; ?>" 
                                        onclick="changeView('list')" title="List View">
                                    <i class="fas fa-list"></i>
                                </button>
                            </div>
                            
                            <!-- Quick Take Items Link -->
                            <a href="take_items.php" class="btn btn-primary">
                                <i class="fas fa-shopping-cart"></i> Take Items
                            </a>
                        </div>
                    </div>

                    <!-- Items Display -->
                    <?php if (empty($items)): ?>
                        <div style="text-align: center; padding: 60px 20px; background: var(--bg-secondary); border-radius: 15px; border: 1px solid var(--border-color);">
                            <i class="fas fa-search" style="font-size: 48px; color: var(--text-muted); margin-bottom: 20px;"></i>
                            <h3 style="color: var(--text-primary); margin-bottom: 10px;">No Items Found</h3>
                            <p style="color: var(--text-muted); margin-bottom: 20px;">
                                <?php if ($search || $category_filter || $type_filter || $availability_filter): ?>
                                    No items match your search criteria. Try adjusting your filters.
                                <?php else: ?>
                                    No items are currently available in the system.
                                <?php endif; ?>
                            </p>
                            <a href="browse_items.php" class="btn btn-primary">
                                <i class="fas fa-refresh"></i> Show All Items
                            </a>
                        </div>
                    <?php else: ?>
                        <?php if ($view_mode === 'grid'): ?>
                            <!-- Grid View -->
                            <div class="item-grid">
                                <?php foreach ($items as $item): ?>
                                    <div class="item-card <?php echo $item['stock_status']; ?>" onclick="showItemModal(<?php echo $item['item_id']; ?>)">
                                        <!-- Stock Indicator -->
                                        <div class="stock-indicator stock-<?php echo str_replace('_', '-', $item['stock_status']); ?>">
                                            <?php echo str_replace('_', ' ', $item['stock_status']); ?>
                                        </div>
                                        
                                        <!-- Item Image -->
                                        <?php if ($item['image_path']): ?>
                                            <img src="../assets/images/<?php echo htmlspecialchars($item['image_path']); ?>" 
                                                 alt="Item image" class="item-image">
                                        <?php else: ?>
                                            <div class="item-placeholder">
                                                <i class="fas fa-box"></i>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <!-- Item Details -->
                                        <div>
                                            <h4 style="color: var(--text-primary); margin-bottom: 8px;">
                                                <?php echo htmlspecialchars($item['item_name']); ?>
                                            </h4>
                                            
                                            <div style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 10px;">
                                                <strong><?php echo htmlspecialchars($item['item_code']); ?></strong>
                                            </div>
                                            
                                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                                                <span style="font-size: 0.8rem; color: var(--text-secondary);">
                                                    <?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?>
                                                </span>
                                                <span style="padding: 3px 6px; background: var(--<?php echo $item['item_type'] === 'supplies' ? 'success' : 'primary'; ?>); color: white; border-radius: 3px; font-size: 0.7rem; text-transform: capitalize;">
                                                    <?php echo $item['item_type']; ?>
                                                </span>
                                            </div>
                                            
                                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                                <div>
                                                    <div style="font-size: 1.2rem; font-weight: bold; color: var(--<?php echo $item['stock_status'] === 'out_of_stock' ? 'danger' : ($item['stock_status'] === 'low_stock' ? 'warning' : 'success'); ?>);">
                                                        <?php echo number_format($item['current_stock']); ?>
                                                    </div>
                                                    <div style="font-size: 0.8rem; color: var(--text-muted);">
                                                        <?php echo htmlspecialchars($item['unit']); ?> available
                                                    </div>
                                                </div>
                                                
                                                <?php if ($item['unit_price'] > 0): ?>
                                                    <div style="text-align: right;">
                                                        <div style="font-weight: bold; color: var(--primary);">
                                                            <?php echo formatCurrency($item['unit_price']); ?>
                                                        </div>
                                                        <div style="font-size: 0.8rem; color: var(--text-muted);">
                                                            per <?php echo htmlspecialchars($item['unit']); ?>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <?php if ($item['description']): ?>
                                                <div style="margin-top: 10px; font-size: 0.8rem; color: var(--text-secondary); height: 40px; overflow: hidden;">
                                                    <?php echo htmlspecialchars(substr($item['description'], 0, 100) . (strlen($item['description']) > 100 ? '...' : '')); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <!-- List View -->
                            <div class="item-list">
                                <?php foreach ($items as $item): ?>
                                    <div class="item-list-card" onclick="showItemModal(<?php echo $item['item_id']; ?>)">
                                        <!-- Item Image -->
                                        <?php if ($item['image_path']): ?>
                                            <img src="../assets/images/<?php echo htmlspecialchars($item['image_path']); ?>" 
                                                 alt="Item image" class="item-list-image">
                                        <?php else: ?>
                                            <div class="item-list-placeholder">
                                                <i class="fas fa-box"></i>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <!-- Item Info -->
                                        <div style="flex: 1;">
                                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                                                <div>
                                                    <h4 style="color: var(--text-primary); margin-bottom: 5px;">
                                                        <?php echo htmlspecialchars($item['item_name']); ?>
                                                    </h4>
                                                    <div style="font-size: 0.9rem; color: var(--text-muted);">
                                                        <strong><?php echo htmlspecialchars($item['item_code']); ?></strong> • 
                                                        <?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?>
                                                    </div>
                                                </div>
                                                
                                                <div class="stock-indicator stock-<?php echo str_replace('_', '-', $item['stock_status']); ?>">
                                                    <?php echo str_replace('_', ' ', $item['stock_status']); ?>
                                                </div>
                                            </div>
                                            
                                            <?php if ($item['description']): ?>
                                                <div style="font-size: 0.9rem; color: var(--text-secondary); margin-bottom: 10px;">
                                                    <?php echo htmlspecialchars(substr($item['description'], 0, 150) . (strlen($item['description']) > 150 ? '...' : '')); ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                                <div style="display: flex; gap: 20px;">
                                                    <div>
                                                        <span style="font-size: 0.8rem; color: var(--text-secondary);">Available:</span>
                                                        <strong style="color: var(--<?php echo $item['stock_status'] === 'out_of_stock' ? 'danger' : ($item['stock_status'] === 'low_stock' ? 'warning' : 'success'); ?>);">
                                                            <?php echo number_format($item['current_stock']); ?> <?php echo htmlspecialchars($item['unit']); ?>
                                                        </strong>
                                                    </div>
                                                    
                                                    <div>
                                                        <span style="font-size: 0.8rem; color: var(--text-secondary);">Type:</span>
                                                        <span style="text-transform: capitalize; color: var(--text-primary);">
                                                            <?php echo $item['item_type']; ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                
                                                <?php if ($item['unit_price'] > 0): ?>
                                                    <div style="text-align: right;">
                                                        <div style="font-weight: bold; color: var(--primary);">
                                                            <?php echo formatCurrency($item['unit_price']); ?>
                                                        </div>
                                                        <div style="font-size: 0.8rem; color: var(--text-muted);">
                                                            per <?php echo htmlspecialchars($item['unit']); ?>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                            <div class="pagination" style="margin-top: 30px;">
                                <?php
                                $base_url = "browse_items.php?search=" . urlencode($search) . 
                                           "&category=" . urlencode($category_filter) . 
                                           "&type=" . urlencode($type_filter) . 
                                           "&availability=" . urlencode($availability_filter) . 
                                           "&sort=" . urlencode($sort_by) . 
                                           "&order=" . urlencode($sort_order) . 
                                           "&view=" . urlencode($view_mode);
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
                </div>
            </div>
        </div>
    </main>
</div>

<!-- Item Detail Modal -->
<div class="item-modal" id="itemModal">
    <div class="modal-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="color: var(--text-primary);">Item Details</h3>
            <button onclick="closeItemModal()" style="background: none; border: none; font-size: 24px; color: var(--text-secondary); cursor: pointer;">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div id="modalContent">
            <!-- Content will be loaded here -->
        </div>
    </div>
</div>

<!-- Footer -->
<?php include '../includes/footer.php'; ?>

<script src="../assets/js/script.js"></script>
<script>
    let itemsData = <?php echo json_encode($items); ?>;
    
    document.addEventListener('DOMContentLoaded', function() {
        initializeTheme();
        setupNavigation();
        setActiveNav('browse-items');
        
        // Auto-submit form on filter changes
        const filterInputs = document.querySelectorAll('#filtersForm select, #filtersForm input[type="text"]');
        filterInputs.forEach(input => {
            if (input.name === 'search') {
                // Debounce search input
                let searchTimeout;
                input.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(() => {
                        document.getElementById('filtersForm').submit();
                    }, 500);
                });
            } else {
                input.addEventListener('change', function() {
                    document.getElementById('filtersForm').submit();
                });
            }
        });
    });
    
    function changeView(viewMode) {
        const url = new URL(window.location);
        url.searchParams.set('view', viewMode);
        url.searchParams.set('page', '1'); // Reset to first page when changing view
        window.location.href = url.toString();
    }
    
    function showItemModal(itemId) {
        const item = itemsData.find(i => i.item_id == itemId);
        if (!item) return;
        
        const stockStatus = item.stock_status;
        const stockColor = stockStatus === 'out_of_stock' ? 'var(--danger)' : 
                          (stockStatus === 'low_stock' ? 'var(--warning)' : 'var(--success)');
        
        const modalContent = `
            <div style="display: grid; grid-template-columns: 200px 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    ${item.image_path ? 
                        `<img src="../assets/images/${item.image_path}" alt="Item image" style="width: 100%; border-radius: 10px; object-fit: cover;">` :
                        `<div style="width: 100%; height: 200px; background: var(--bg-accent); border-radius: 10px; display: flex; align-items: center; justify-content: center; color: var(--text-muted); font-size: 48px;"><i class="fas fa-box"></i></div>`
                    }
                </div>
                
                <div>
                    <h2 style="color: var(--text-primary); margin-bottom: 10px;">${item.item_name}</h2>
                    
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 20px;">
                        <div>
                            <label style="font-size: 0.8rem; color: var(--text-secondary); text-transform: uppercase;">Item Code</label>
                            <div style="font-family: monospace; font-weight: bold; color: var(--text-primary);">${item.item_code}</div>
                        </div>
                        
                        <div>
                            <label style="font-size: 0.8rem; color: var(--text-secondary); text-transform: uppercase;">Category</label>
                            <div style="color: var(--text-primary);">${item.category_name || 'No Category'}</div>
                        </div>
                        
                        <div>
                            <label style="font-size: 0.8rem; color: var(--text-secondary); text-transform: uppercase;">Type</label>
                            <div style="text-transform: capitalize; color: var(--text-primary);">${item.item_type}</div>
                        </div>
                        
                        <div>
                            <label style="font-size: 0.8rem; color: var(--text-secondary); text-transform: uppercase;">Location</label>
                            <div style="color: var(--text-primary);">${item.location || 'Not specified'}</div>
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div style="text-align: center; padding: 20px; background: var(--bg-primary); border-radius: 10px;">
                            <div style="font-size: 2rem; font-weight: bold; color: ${stockColor}; margin-bottom: 5px;">
                                ${parseInt(item.current_stock).toLocaleString()}
                            </div>
                            <div style="color: var(--text-secondary); font-size: 0.9rem;">Available ${item.unit}</div>
                        </div>
                        
                        ${item.unit_price > 0 ? `
                            <div style="text-align: center; padding: 20px; background: var(--bg-primary); border-radius: 10px;">
                                <div style="font-size: 1.5rem; font-weight: bold; color: var(--primary); margin-bottom: 5px;">
                                    RM ${parseFloat(item.unit_price).toFixed(2)}
                                </div>
                                <div style="color: var(--text-secondary); font-size: 0.9rem;">per ${item.unit}</div>
                            </div>
                        ` : ''}
                    </div>
                    
                    <div style="padding: 15px; background: var(--bg-primary); border-radius: 10px; border-left: 4px solid ${stockColor};">
                        <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 5px;">
                            <i class="fas fa-info-circle"></i> Availability Status
                        </div>
                        <div style="color: ${stockColor}; font-weight: 600; text-transform: capitalize;">
                            ${stockStatus.replace('_', ' ')}
                            ${stockStatus === 'low_stock' ? ` (Minimum: ${item.minimum_stock} ${item.unit})` : ''}
                        </div>
                    </div>
                </div>
            </div>
            
            ${item.description ? `
                <div style="margin-bottom: 20px;">
                    <h4 style="color: var(--text-primary); margin-bottom: 10px;">Description</h4>
                    <div style="background: var(--bg-primary); padding: 15px; border-radius: 10px; color: var(--text-primary); line-height: 1.6;">
                        ${item.description}
                    </div>
                </div>
            ` : ''}
            
            <div style="display: flex; gap: 15px; justify-content: flex-end;">
                <button onclick="closeItemModal()" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                    <i class="fas fa-times"></i> Close
                </button>
                
                ${item.current_stock > 0 ? `
                    <a href="take_items.php?search=${encodeURIComponent(item.item_name)}" class="btn btn-primary">
                        <i class="fas fa-shopping-cart"></i> Take This Item
                    </a>
                ` : `
                    <button class="btn" style="background: var(--danger); color: white; cursor: not-allowed;" disabled>
                        <i class="fas fa-times-circle"></i> Out of Stock
                    </button>
                `}
            </div>
        `;
        
        document.getElementById('modalContent').innerHTML = modalContent;
        document.getElementById('itemModal').classList.add('show');
    }
    
    function closeItemModal() {
        document.getElementById('itemModal').classList.remove('show');
    }
    
    // Close modal when clicking outside
    document.getElementById('itemModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeItemModal();
        }
    });
    
    // Keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeItemModal();
        }
    });
</script>

</body>
</html>
                