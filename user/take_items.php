<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check if user is logged in
checkLogin();

$message = '';
$error = '';

// Handle item taking process
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action === 'take_items') {
            $selected_items = $_POST['items'] ?? [];
            $notes = trim($_POST['notes'] ?? '');
            
            if (empty($selected_items)) {
                throw new Exception("Please select at least one item to take.");
            }
            
            // Start transaction
            $pdo->beginTransaction();
            
            // Generate transaction code
            $transaction_code = generateTransactionCode();
            
            // Create transaction record (pending until admin approves)
            $transaction_stmt = $pdo->prepare("
                INSERT INTO transactions (transaction_code, user_id, transaction_type, total_items, notes, status)
                VALUES (?, ?, 'take', ?, ?, 'pending')
            ");
            $transaction_stmt->execute([
                $transaction_code, 
                $_SESSION['user_id'], 
                count($selected_items), 
                $notes
            ]);
            
            $transaction_id = $pdo->lastInsertId();
            $total_value = 0;
            
            // Process each selected item
            foreach ($selected_items as $item_id => $quantity) {
                $quantity = (int)$quantity;
                if ($quantity <= 0) continue;
                
                // Get item details and current stock
                $item_stmt = $pdo->prepare("SELECT * FROM items WHERE item_id = ? AND status = 'active'");
                $item_stmt->execute([$item_id]);
                $item = $item_stmt->fetch();
                
                if (!$item) {
                    throw new Exception("Item not found or inactive.");
                }
                
                // Check stock availability
                if ($item['current_stock'] < $quantity) {
                    throw new Exception("Insufficient stock for {$item['item_name']}. Available: {$item['current_stock']}, Requested: {$quantity}");
                }
                
                // Insert transaction details
                $detail_stmt = $pdo->prepare("
                    INSERT INTO transaction_details (transaction_id, item_id, quantity, unit_price) 
                    VALUES (?, ?, ?, ?)
                ");
                $detail_stmt->execute([$transaction_id, $item_id, $quantity, $item['unit_price']]);
                
                $total_value += ($quantity * $item['unit_price']);
            }
            
            // Log activity
            logActivity($_SESSION['user_id'], 'take_items', 'transactions', $transaction_id);
            
            // Create notification for admins
            $admin_stmt = $pdo->prepare("SELECT user_id FROM users WHERE role = 'admin'");
            $admin_stmt->execute();
            $admins = $admin_stmt->fetchAll();
            
            foreach ($admins as $admin) {
                createNotification(
                    $admin['user_id'],
                    $transaction_id,
                    'transaction',
                    'New Item Transaction',
                    "User {$_SESSION['full_name']} ({$_SESSION['staff_no']}) took " . count($selected_items) . " different item(s). Transaction: {$transaction_code}",
                    'medium'
                );
            }
            
            $pdo->commit();
            
            // Redirect to success page
            header("Location: take_items.php?success=1&transaction_code=" . urlencode($transaction_code));
            exit;
            
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// Get success message
$success = $_GET['success'] ?? false;
$transaction_code = $_GET['transaction_code'] ?? '';

// Get available items with search and category filter
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$type_filter = $_GET['type'] ?? '';

// Build query
$where_conditions = ["i.status = 'active'", "i.current_stock > 0"];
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

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Get available items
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
";

$items_stmt = $pdo->prepare($items_query);
$items_stmt->execute($params);
$available_items = $items_stmt->fetchAll();

// Get categories for filter
$categories = $pdo->query("SELECT * FROM item_categories ORDER BY category_name")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Take Items - Office Inventory System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .item-card {
            background: var(--bg-secondary);
            border: 2px solid var(--border-color);
            border-radius: 15px;
            padding: 20px;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
        }
        
        .item-card:hover {
            border-color: var(--primary);
            box-shadow: var(--shadow-lg);
            transform: translateY(-2px);
        }
        
        .item-card.selected {
            border-color: var(--primary);
            background: rgba(59, 130, 246, 0.1);
        }
        
        .item-image {
            width: 80px;
            height: 80px;
            border-radius: 10px;
            object-fit: cover;
            margin-bottom: 15px;
        }
        
        .item-placeholder {
            width: 80px;
            height: 80px;
            background: var(--bg-accent);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
        }
        
        .stock-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            color: white;
        }
        
        .stock-normal { background: var(--success); }
        .stock-low { background: var(--warning); }
        .stock-out { background: var(--danger); }
        
        .quantity-input {
            width: 80px;
            padding: 8px;
            border: 2px solid var(--border-color);
            border-radius: 8px;
            text-align: center;
            font-weight: 600;
        }
        
        .cart-summary {
            position: sticky;
            top: 20px;
            background: var(--bg-secondary);
            border: 2px solid var(--primary);
            border-radius: 15px;
            padding: 20px;
            box-shadow: var(--shadow-lg);
        }
        
        .cart-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid var(--border-color);
        }
        
        .cart-item:last-child {
            border-bottom: none;
        }
        
        .success-container {
            text-align: center;
            max-width: 600px;
            margin: 0 auto;
            padding: 40px 20px;
        }
        
        .success-icon {
            width: 80px;
            height: 80px;
            background: var(--success);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 40px;
            color: white;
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
            <!-- Messages -->
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($success && $transaction_code): ?>
                <!-- SUCCESS VIEW -->
                <div class="success-container">
                    <div class="success-icon">
                        <i class="fas fa-check"></i>
                    </div>
                    
                    <h1 style="color: var(--success); margin-bottom: 15px;">Transaction Submitted!</h1>
                    <p style="color: var(--text-secondary); margin-bottom: 20px;">Your request is pending approval from the officer in-charge.</p>
                    
                    <div style="background: var(--bg-secondary); border-radius: 15px; padding: 30px; margin-bottom: 30px; border: 1px solid var(--border-color);">
                        <h3 style="color: var(--text-primary); margin-bottom: 20px;">Transaction Details</h3>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; text-align: left;">
                            <div>
                                <strong style="color: var(--text-secondary);">Transaction Code:</strong><br>
                                <span style="font-size: 1.2rem; color: var(--primary); font-weight: 600;"><?php echo htmlspecialchars($transaction_code); ?></span>
                            </div>
                            
                            <div>
                                <strong style="color: var(--text-secondary);">Date & Time:</strong><br>
                                <span><?php echo date('M j, Y g:i A'); ?></span>
                            </div>
                            
                            <div>
                                <strong style="color: var(--text-secondary);">Taken By:</strong><br>
                                <span><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                            </div>
                            
                            <div>
                                <strong style="color: var(--text-secondary);">Staff ID:</strong><br>
                                <span><?php echo htmlspecialchars($_SESSION['staff_no']); ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 15px; justify-content: center;">
                        <a href="take_items.php" class="btn btn-primary">
                            <i class="fas fa-shopping-cart"></i> Take More Items
                        </a>
                        
                        <a href="my_transactions.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                            <i class="fas fa-history"></i> View My Transactions
                        </a>
                    </div>
                </div>

            <?php else: ?>
                <!-- MAIN TAKE ITEMS VIEW -->
                <div class="page-title">
                    <h1>Take Items</h1>
                    <p>Select items you need from the inventory</p>
                </div>

                <form method="POST" id="takeItemsForm">
                    <input type="hidden" name="action" value="take_items">
                    
                    <div style="display: grid; grid-template-columns: 1fr 350px; gap: 30px;">
                        <!-- Items Selection -->
                        <div>
                            <!-- Search and Filters -->
                            <div style="background: var(--bg-secondary); padding: 20px; border-radius: 15px; margin-bottom: 20px; border: 1px solid var(--border-color);">
                                <div style="display: grid; grid-template-columns: 1fr auto auto auto; gap: 15px; align-items: center;">
                                    <input type="text" name="search" placeholder="Search items..." 
                                           value="<?php echo htmlspecialchars($search); ?>" 
                                           class="form-input" id="searchInput">
                                    
                                    <select name="category" class="form-select" id="categoryFilter">
                                        <option value="">All Categories</option>
                                        <?php foreach ($categories as $category): ?>
                                            <option value="<?php echo $category['category_id']; ?>"
                                                    <?php echo $category_filter == $category['category_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($category['category_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    
                                    <select name="type" class="form-select" id="typeFilter">
                                        <option value="">All Types</option>
                                        <option value="supplies" <?php echo $type_filter === 'supplies' ? 'selected' : ''; ?>>Supplies</option>
                                        <option value="equipment" <?php echo $type_filter === 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                                    </select>
                                    
                                    <button type="button" class="btn btn-primary" onclick="applyFilters()">
                                        <i class="fas fa-search"></i> Filter
                                    </button>
                                </div>
                            </div>

                            <!-- Items Grid -->
                            <?php if (empty($available_items)): ?>
                                <div style="text-align: center; padding: 60px 20px; background: var(--bg-secondary); border-radius: 15px; border: 1px solid var(--border-color);">
                                    <i class="fas fa-box-open" style="font-size: 48px; color: var(--text-muted); margin-bottom: 20px;"></i>
                                    <h3 style="color: var(--text-primary); margin-bottom: 10px;">No Items Available</h3>
                                    <p style="color: var(--text-muted);">No items match your search criteria or all items are out of stock.</p>
                                </div>
                            <?php else: ?>
                                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px;">
                                    <?php foreach ($available_items as $item): ?>
                                        <div class="item-card" data-item-id="<?php echo $item['item_id']; ?>" onclick="toggleItem(<?php echo $item['item_id']; ?>)">
                                            <!-- Stock Badge -->
                                            <div class="stock-badge stock-<?php echo $item['stock_status'] === 'low_stock' ? 'low' : 'normal'; ?>">
                                                <?php echo number_format($item['current_stock']); ?> <?php echo htmlspecialchars($item['unit']); ?>
                                            </div>
                                            
                                            <!-- Item Image -->
                                            <?php if ($item['image_path']): ?>
                                                <img src="../assets/images/<?php echo htmlspecialchars($item['image_path']); ?>" 
                                                     alt="Item image" class="item-image">
                                            <?php else: ?>
                                                <div class="item-placeholder">
                                                    <i class="fas fa-image" style="color: var(--text-muted); font-size: 24px;"></i>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Item Details -->
                                            <div>
                                                <h4 style="color: var(--text-primary); margin-bottom: 5px;">
                                                    <?php echo htmlspecialchars($item['item_name']); ?>
                                                </h4>
                                                
                                                <div style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 8px;">
                                                    <strong><?php echo htmlspecialchars($item['item_code']); ?></strong>
                                                </div>
                                                
                                                <div style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 10px;">
                                                    <?php echo htmlspecialchars($item['category_name'] ?? 'No Category'); ?> • 
                                                    <span style="text-transform: capitalize;"><?php echo $item['item_type']; ?></span>
                                                </div>
                                                
                                                <?php if ($item['description']): ?>
                                                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 15px; height: 40px; overflow: hidden;">
                                                        <?php echo htmlspecialchars(substr($item['description'], 0, 80) . (strlen($item['description']) > 80 ? '...' : '')); ?>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <!-- Quantity Input -->
                                                <div style="display: flex; align-items: center; gap: 10px;">
                                                    <label style="font-size: 0.9rem; color: var(--text-secondary);">Qty:</label>
                                                    <input type="number" 
                                                           name="items[<?php echo $item['item_id']; ?>]" 
                                                           class="quantity-input" 
                                                           min="0" 
                                                           max="<?php echo $item['current_stock']; ?>"
                                                           value="0"
                                                           onchange="updateCart(<?php echo $item['item_id']; ?>, this.value)"
                                                           onclick="event.stopPropagation()">
                                                    <span style="font-size: 0.8rem; color: var(--text-muted);">
                                                        (Max: <?php echo $item['current_stock']; ?>)
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Cart Summary -->
                        <div>
                            <div class="cart-summary">
                                <h3 style="color: var(--text-primary); margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                                    <i class="fas fa-shopping-cart"></i> 
                                    Selected Items (<span id="cartCount">0</span>)
                                </h3>
                                
                                <div id="cartItems">
                                    <div style="text-align: center; color: var(--text-muted); padding: 20px;">
                                        <i class="fas fa-shopping-cart" style="font-size: 24px; margin-bottom: 10px;"></i>
                                        <div>No items selected</div>
                                    </div>
                                </div>
                                
                                <div style="border-top: 2px solid var(--border-color); padding-top: 15px; margin-top: 15px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; font-weight: 600;">
                                        <span>Total Value:</span>
                                        <span id="totalValue" style="color: var(--primary); font-size: 1.1rem;">RM 0.00</span>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="notes">Notes (Optional)</label>
                                        <textarea name="notes" id="notes" class="form-input" rows="3" 
                                                  placeholder="Add any notes about this transaction..."></textarea>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-primary" style="width: 100%;" id="submitBtn" disabled>
                                        <i class="fas fa-check"></i> Take Selected Items
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- Footer -->
<?php include '../includes/footer.php'; ?>

<script src="../assets/js/script.js"></script>
<script>
    let cart = {};
    let itemData = {};
    
    // Store item data for calculations
    <?php foreach ($available_items as $item): ?>
        itemData[<?php echo $item['item_id']; ?>] = {
            name: <?php echo json_encode($item['item_name']); ?>,
            code: <?php echo json_encode($item['item_code']); ?>,
            unit: <?php echo json_encode($item['unit']); ?>,
            price: <?php echo $item['unit_price']; ?>,
            stock: <?php echo $item['current_stock']; ?>
        };
    <?php endforeach; ?>
    
    document.addEventListener('DOMContentLoaded', function() {
        initializeTheme();
        setupNavigation();
        setActiveNav('take-items');
        
        // Form validation
        document.getElementById('takeItemsForm').addEventListener('submit', function(e) {
            if (Object.keys(cart).length === 0) {
                e.preventDefault();
                showNotification('Please select at least one item', 'error');
                return false;
            }
            
            // Confirm submission
            const itemCount = Object.keys(cart).length;
            const totalQty = Object.values(cart).reduce((sum, qty) => sum + qty, 0);
            
            if (!confirm(`Are you sure you want to take ${itemCount} different item(s) with total quantity of ${totalQty}?`)) {
                e.preventDefault();
                return false;
            }
        });
    });
    
    function toggleItem(itemId) {
        const card = document.querySelector(`[data-item-id="${itemId}"]`);
        const input = card.querySelector('.quantity-input');
        
        if (cart[itemId]) {
            // Remove from cart
            delete cart[itemId];
            input.value = 0;
            card.classList.remove('selected');
        } else {
            // Add to cart with quantity 1
            const maxStock = itemData[itemId].stock;
            const quantity = Math.min(1, maxStock);
            cart[itemId] = quantity;
            input.value = quantity;
            card.classList.add('selected');
        }
        
        updateCartDisplay();
    }
    
    function updateCart(itemId, quantity) {
        quantity = parseInt(quantity) || 0;
        const card = document.querySelector(`[data-item-id="${itemId}"]`);
        
        if (quantity > 0) {
            cart[itemId] = quantity;
            card.classList.add('selected');
        } else {
            delete cart[itemId];
            card.classList.remove('selected');
        }
        
        updateCartDisplay();
    }
    
    function updateCartDisplay() {
        const cartItems = document.getElementById('cartItems');
        const cartCount = document.getElementById('cartCount');
        const totalValue = document.getElementById('totalValue');
        const submitBtn = document.getElementById('submitBtn');
        
        const itemCount = Object.keys(cart).length;
        cartCount.textContent = itemCount;
        
        if (itemCount === 0) {
            cartItems.innerHTML = `
                <div style="text-align: center; color: var(--text-muted); padding: 20px;">
                    <i class="fas fa-shopping-cart" style="font-size: 24px; margin-bottom: 10px;"></i>
                    <div>No items selected</div>
                </div>
            `;
            totalValue.textContent = 'RM 0.00';
            submitBtn.disabled = true;
        } else {
            let html = '';
            let total = 0;
            
            for (const [itemId, quantity] of Object.entries(cart)) {
                const item = itemData[itemId];
                const itemTotal = quantity * item.price;
                total += itemTotal;
                
                html += `
                    <div class="cart-item">
                        <div>
                            <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 3px;">
                                ${item.name}
                            </div>
                            <div style="font-size: 0.8rem; color: var(--text-secondary);">
                                ${item.code} • ${quantity} ${item.unit}
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-weight: 600; color: var(--primary);">
                                RM ${itemTotal.toFixed(2)}
                            </div>
                            <button type="button" onclick="removeFromCart(${itemId})" 
                                    style="background: none; border: none; color: var(--danger); cursor: pointer; font-size: 0.8rem;"
                                    title="Remove item">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                `;
            }
            
            cartItems.innerHTML = html;
            totalValue.textContent = `RM ${total.toFixed(2)}`;
            submitBtn.disabled = false;
        }
    }
    
    function removeFromCart(itemId) {
        const card = document.querySelector(`[data-item-id="${itemId}"]`);
        const input = card.querySelector('.quantity-input');
        
        delete cart[itemId];
        input.value = 0;
        card.classList.remove('selected');
        
        updateCartDisplay();
        showNotification('Item removed from cart', 'info', 1500);
    }
    
    function applyFilters() {
        const search = document.getElementById('searchInput').value;
        const category = document.getElementById('categoryFilter').value;
        const type = document.getElementById('typeFilter').value;
        
        const params = new URLSearchParams();
        if (search) params.append('search', search);
        if (category) params.append('category', category);
        if (type) params.append('type', type);
        
        window.location.href = 'take_items.php?' + params.toString();
    }
    
    // Auto-apply filters on Enter key
    document.getElementById('searchInput').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            applyFilters();
        }
    });
</script>

</body>
</html>