<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

$message = '';
$error = '';

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        switch ($action) {
            case 'create':
                $category_name = trim($_POST['category_name']);
                $category_type = $_POST['category_type'];
                $description = trim($_POST['description']);
                
                $stmt = $pdo->prepare("INSERT INTO item_categories (category_name, category_type, description) VALUES (?, ?, ?)");
                $stmt->execute([$category_name, $category_type, $description]);
                
                logActivity($_SESSION['user_id'], 'create_category', 'item_categories', $pdo->lastInsertId());
                $message = "Category created successfully!";
                break;
                
            case 'update':
                $category_id = $_POST['category_id'];
                $category_name = trim($_POST['category_name']);
                $category_type = $_POST['category_type'];
                $description = trim($_POST['description']);
                
                $stmt = $pdo->prepare("UPDATE item_categories SET category_name = ?, category_type = ?, description = ? WHERE category_id = ?");
                $stmt->execute([$category_name, $category_type, $description, $category_id]);
                
                logActivity($_SESSION['user_id'], 'update_category', 'item_categories', $category_id);
                $message = "Category updated successfully!";
                break;
                
            case 'delete':
                $category_id = $_POST['category_id'];
                
                // Check if category is used by items
                $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM items WHERE category_id = ?");
                $check_stmt->execute([$category_id]);
                $item_count = $check_stmt->fetchColumn();
                
                if ($item_count > 0) {
                    $error = "Cannot delete category. It is being used by $item_count item(s).";
                } else {
                    $stmt = $pdo->prepare("DELETE FROM item_categories WHERE category_id = ?");
                    $stmt->execute([$category_id]);
                    
                    logActivity($_SESSION['user_id'], 'delete_category', 'item_categories', $category_id);
                    $message = "Category deleted successfully!";
                }
                break;
        }
    } catch (PDOException $e) {
        if ($e->getCode() == '23000') {
            $error = "Category name already exists for this type.";
        } else {
            $error = "Database error: " . $e->getMessage();
        }
    }
    
    // Redirect to avoid resubmission
    if (!$error) {
        header("Location: categories.php?message=" . urlencode($message));
        exit;
    }
}

// Get message from URL
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}

// Get all categories with item counts
$categories = $pdo->query("
    SELECT ic.*, COUNT(i.item_id) as item_count
    FROM item_categories ic
    LEFT JOIN items i ON ic.category_id = i.category_id AND i.status = 'active'
    GROUP BY ic.category_id
    ORDER BY ic.category_type, ic.category_name
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Category Management - Office Inventory System</title>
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

            <div class="page-title">
                <h1>Category Management</h1>
                <p>Manage item categories for supplies and equipment</p>
            </div>

            <!-- Add Category Form -->
            <div class="card" style="margin-bottom: 30px;">
                <h3 style="margin-bottom: 20px; color: var(--text-primary);">
                    <i class="fas fa-plus"></i> Add New Category
                </h3>
                
                <form method="POST" id="categoryForm">
                    <input type="hidden" name="action" value="create" id="formAction">
                    <input type="hidden" name="category_id" id="categoryId">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="category_name">Category Name *</label>
                            <input type="text" id="category_name" name="category_name" class="form-input" required
                                   placeholder="e.g., Stationery">
                        </div>
                        
                        <div class="form-group">
                            <label for="category_type">Category Type *</label>
                            <select id="category_type" name="category_type" class="form-select" required>
                                <option value="supplies">Supplies</option>
                                <option value="equipment">Equipment</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" class="form-input" rows="3"
                                  placeholder="Category description..."></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <i class="fas fa-save"></i> <span id="submitText">Add Category</span>
                        </button>
                        <button type="button" class="btn" style="background: var(--bg-accent); color: var(--text-primary);" 
                                id="cancelBtn" onclick="resetForm()" style="display: none;">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>

            <!-- Categories List -->
            <div class="card-grid">
                <?php if (empty($categories)): ?>
                    <div class="card" style="grid-column: 1 / -1; text-align: center; padding: 40px;">
                        <i class="fas fa-tags" style="font-size: 48px; color: var(--text-muted); margin-bottom: 15px;"></i>
                        <div style="color: var(--text-primary); font-size: 1.1rem; margin-bottom: 10px;">No categories found</div>
                        <div style="color: var(--text-muted);">Create your first category to get started</div>
                    </div>
                <?php else: ?>
                    <?php foreach ($categories as $category): ?>
                        <div class="card">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 15px;">
                                <div>
                                    <h4 style="color: var(--text-primary); margin-bottom: 5px;">
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </h4>
                                    <span style="padding: 3px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php echo $category['category_type'] === 'supplies' ? 'var(--success)' : 'var(--primary)'; ?>;">
                                        <?php echo ucfirst($category['category_type']); ?>
                                    </span>
                                </div>
                                
                                <div style="display: flex; gap: 5px;">
                                    <button class="btn" style="padding: 5px 8px; background: var(--warning); color: white;" 
                                            onclick="editCategory(<?php echo htmlspecialchars(json_encode($category)); ?>)"
                                            title="Edit Category">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    
                                    <?php if ($category['item_count'] == 0): ?>
                                        <form method="POST" style="display: inline;" 
                                              onsubmit="return confirm('Are you sure you want to delete this category?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="category_id" value="<?php echo $category['category_id']; ?>">
                                            <button type="submit" class="btn" style="padding: 5px 8px; background: var(--danger); color: white;"
                                                    title="Delete Category">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button class="btn" style="padding: 5px 8px; background: var(--text-muted); color: white; cursor: not-allowed;" 
                                                disabled title="Cannot delete - category has items">
                                            <i class="fas fa-lock"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div style="color: var(--text-secondary); margin-bottom: 15px; min-height: 40px;">
                                <?php echo htmlspecialchars($category['description'] ?: 'No description provided'); ?>
                            </div>
                            
                            <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 15px; border-top: 1px solid var(--border-color);">
                                <div style="display: flex; align-items: center; gap: 8px; color: var(--text-secondary);">
                                    <i class="fas fa-box"></i>
                                    <span style="font-size: 0.9rem;">
                                        <?php echo $category['item_count']; ?> item(s)
                                    </span>
                                </div>
                                
                                <?php if ($category['item_count'] > 0): ?>
                                    <a href="items.php?category=<?php echo $category['category_id']; ?>" 
                                       style="color: var(--primary); text-decoration: none; font-size: 0.9rem;">
                                        <i class="fas fa-external-link-alt"></i> View Items
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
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
        setActiveNav('categories');
    });
    
    function editCategory(category) {
        // Populate form with category data
        document.getElementById('formAction').value = 'update';
        document.getElementById('categoryId').value = category.category_id;
        document.getElementById('category_name').value = category.category_name;
        document.getElementById('category_type').value = category.category_type;
        document.getElementById('description').value = category.description || '';
        
        // Update form appearance
        document.getElementById('submitText').textContent = 'Update Category';
        document.getElementById('cancelBtn').style.display = 'inline-flex';
        
        // Scroll to form
        document.getElementById('categoryForm').scrollIntoView({ behavior: 'smooth' });
        document.getElementById('category_name').focus();
        
        showNotification('Editing category: ' + category.category_name, 'info');
    }
    
    function resetForm() {
        // Reset form
        document.getElementById('categoryForm').reset();
        document.getElementById('formAction').value = 'create';
        document.getElementById('categoryId').value = '';
        
        // Update form appearance
        document.getElementById('submitText').textContent = 'Add Category';
        document.getElementById('cancelBtn').style.display = 'none';
        
        showNotification('Form reset', 'info');
    }
    
    // Form validation
    document.getElementById('categoryForm').addEventListener('submit', function(e) {
        const categoryName = document.getElementById('category_name').value.trim();
        
        if (!categoryName) {
            e.preventDefault();
            showNotification('Category name is required', 'error');
            return;
        }
        
        if (categoryName.length < 2) {
            e.preventDefault();
            showNotification('Category name must be at least 2 characters long', 'error');
            return;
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