<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$user_id = $_GET['id'] ?? null;

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_action = $_POST['action'] ?? '';
    
    try {
        switch ($post_action) {
            case 'create':
                $staff_no = strtoupper(trim($_POST['staff_no']));
                $email = trim($_POST['email']);
                $full_name = trim($_POST['full_name']);
                $role = $_POST['role'];
                $department = trim($_POST['department']);
                $phone = trim($_POST['phone']);
                $password = $_POST['password'];
                $status = $_POST['status'];
                
                // Validation
                if (empty($staff_no) || empty($email) || empty($full_name) || empty($password)) {
                    throw new Exception("Please fill in all required fields.");
                }
                
                if (strlen($password) < 6) {
                    throw new Exception("Password must be at least 6 characters long.");
                }
                
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception("Please enter a valid email address.");
                }
                
                // Check if staff number or email already exists
                $check_stmt = $pdo->prepare("SELECT staff_no, email FROM users WHERE staff_no = ? OR email = ?");
                $check_stmt->execute([$staff_no, $email]);
                $existing_user = $check_stmt->fetch();
                
                if ($existing_user) {
                    if ($existing_user['staff_no'] === $staff_no) {
                        throw new Exception("Staff number already exists.");
                    } else {
                        throw new Exception("Email address already exists.");
                    }
                }
                
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO users (staff_no, email, full_name, role, department, phone, password_hash, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $stmt->execute([
                    $staff_no, $email, $full_name, $role, $department, $phone, $password_hash, $status
                ]);
                
                logActivity($_SESSION['user_id'], 'create_user', 'users', $pdo->lastInsertId());
                $message = "User created successfully!";
                break;
                
            case 'update':
                $user_id = $_POST['user_id'];
                $staff_no = strtoupper(trim($_POST['staff_no']));
                $email = trim($_POST['email']);
                $full_name = trim($_POST['full_name']);
                $role = $_POST['role'];
                $department = trim($_POST['department']);
                $phone = trim($_POST['phone']);
                $status = $_POST['status'];
                
                // Get current user data
                $current_stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
                $current_stmt->execute([$user_id]);
                $current_user = $current_stmt->fetch();
                
                if (!$current_user) {
                    throw new Exception("User not found.");
                }
                
                // Check if trying to change staff number or email to existing ones
                $check_stmt = $pdo->prepare("SELECT user_id, staff_no, email FROM users WHERE (staff_no = ? OR email = ?) AND user_id != ?");
                $check_stmt->execute([$staff_no, $email, $user_id]);
                $existing_user = $check_stmt->fetch();
                
                if ($existing_user) {
                    if ($existing_user['staff_no'] === $staff_no) {
                        throw new Exception("Staff number already exists.");
                    } else {
                        throw new Exception("Email address already exists.");
                    }
                }
                
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET staff_no = ?, email = ?, full_name = ?, role = ?, department = ?, phone = ?, status = ?
                    WHERE user_id = ?
                ");
                
                $stmt->execute([
                    $staff_no, $email, $full_name, $role, $department, $phone, $status, $user_id
                ]);
                
                logActivity($_SESSION['user_id'], 'update_user', 'users', $user_id, $current_user);
                $message = "User updated successfully!";
                break;
                
            case 'reset_password':
                $user_id = $_POST['user_id'];
                $new_password = $_POST['new_password'];
                
                if (strlen($new_password) < 6) {
                    throw new Exception("Password must be at least 6 characters long.");
                }
                
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
                $stmt->execute([$password_hash, $user_id]);
                
                logActivity($_SESSION['user_id'], 'reset_user_password', 'users', $user_id);
                $message = "Password reset successfully!";
                break;
                
            case 'toggle_status':
                $user_id = $_POST['user_id'];
                
                // Don't allow disabling self
                if ($user_id == $_SESSION['user_id']) {
                    throw new Exception("You cannot disable your own account.");
                }
                
                // Get current status
                $current_stmt = $pdo->prepare("SELECT status FROM users WHERE user_id = ?");
                $current_stmt->execute([$user_id]);
                $current_status = $current_stmt->fetchColumn();
                
                $new_status = $current_status === 'active' ? 'inactive' : 'active';
                
                $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE user_id = ?");
                $stmt->execute([$new_status, $user_id]);
                
                logActivity($_SESSION['user_id'], 'toggle_user_status', 'users', $user_id);
                $message = "User status updated successfully!";
                break;
                
            case 'delete':
                $user_id = $_POST['user_id'];
                
                // Don't allow deleting self
                if ($user_id == $_SESSION['user_id']) {
                    throw new Exception("You cannot delete your own account.");
                }
                
                // Check if user has transactions
                $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE user_id = ?");
                $check_stmt->execute([$user_id]);
                $transaction_count = $check_stmt->fetchColumn();
                
                if ($transaction_count > 0) {
                    // Soft delete - just mark as inactive
                    $stmt = $pdo->prepare("UPDATE users SET status = 'inactive' WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                    $message = "User deactivated (has transaction history).";
                } else {
                    // Hard delete
                    $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                    $message = "User deleted successfully!";
                }
                
                logActivity($_SESSION['user_id'], 'delete_user', 'users', $user_id);
                break;
        }
    } catch (PDOException $e) {
        if ($e->getCode() == '23000') {
            $error = "Staff number or email already exists.";
        } else {
            $error = "Database error: " . $e->getMessage();
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
    
    // Redirect to avoid resubmission
    if (!$error) {
        header("Location: users.php?message=" . urlencode($message));
        exit;
    }
}

// Get message from URL
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}

// Handle different actions
switch ($action) {
    case 'add':
    case 'edit':
        // Get user data for edit
        $user = null;
        if ($action === 'edit' && $user_id) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
            
            if (!$user) {
                header("Location: users.php?error=" . urlencode("User not found"));
                exit;
            }
        }
        break;
        
    case 'view':
        // Get user details with statistics
        if ($user_id) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
            
            if ($user) {
                // Get user statistics
                $stats_stmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) as total_transactions,
                        COALESCE(SUM(td.quantity), 0) as total_items_taken,
                        MAX(t.transaction_date) as last_transaction
                    FROM transactions t
                    LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
                    WHERE t.user_id = ?
                ");
                $stats_stmt->execute([$user_id]);
                $user_stats = $stats_stmt->fetch();
                
                // Get recent transactions
                $recent_stmt = $pdo->prepare("
                    SELECT t.*, COUNT(td.item_id) as item_count
                    FROM transactions t
                    LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
                    WHERE t.user_id = ?
                    GROUP BY t.transaction_id
                    ORDER BY t.transaction_date DESC
                    LIMIT 10
                ");
                $recent_stmt->execute([$user_id]);
                $recent_transactions = $recent_stmt->fetchAll();
            }
        }
        break;
        
    default:
        // List all users with search and filters
        $search = $_GET['search'] ?? '';
        $role_filter = $_GET['role'] ?? '';
        $status_filter = $_GET['status'] ?? '';
        $department_filter = $_GET['department'] ?? '';

        // Pagination
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $per_page = 10; // Records per page
        $offset = ($page - 1) * $per_page;

        // Build query
        $where_conditions = [];
        $params = [];

        if ($search) {
            $where_conditions[] = "(full_name LIKE ? OR staff_no LIKE ? OR email LIKE ? OR department LIKE ?)";
            $search_term = "%$search%";
            $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
        }

        if ($role_filter) {
            $where_conditions[] = "role = ?";
            $params[] = $role_filter;
        }

        if ($status_filter) {
            $where_conditions[] = "status = ?";
            $params[] = $status_filter;
        }

        if ($department_filter) {
            $where_conditions[] = "department = ?";
            $params[] = $department_filter;
        }

        $where_clause = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";

        // Get total count for pagination
        $count_query = "SELECT COUNT(DISTINCT u.user_id) FROM users u $where_clause";
        $count_stmt = $pdo->prepare($count_query);
        $count_stmt->execute($params);
        $total_records = $count_stmt->fetchColumn();
        $total_pages = ceil($total_records / $per_page);

        // Get users with pagination
        $users_query = "
            SELECT u.*,
                   COUNT(t.transaction_id) as transaction_count,
                   MAX(t.transaction_date) as last_transaction
            FROM users u
            LEFT JOIN transactions t ON u.user_id = t.user_id
            $where_clause
            GROUP BY u.user_id
            ORDER BY u.created_at DESC
            LIMIT $per_page OFFSET $offset
        ";

        $users_stmt = $pdo->prepare($users_query);
        $users_stmt->execute($params);
        $users = $users_stmt->fetchAll();

        // Get unique departments for filter
        $departments = $pdo->query("SELECT DISTINCT department FROM users WHERE department IS NOT NULL AND department != '' ORDER BY department")->fetchAll();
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
        echo $action === 'add' ? 'Add New User' : 
             ($action === 'edit' ? 'Edit User' : 
             ($action === 'view' ? 'User Details' : 'User Management')); 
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
                <!-- USER LIST VIEW -->
                <div class="page-title">
                    <h1>User Management</h1>
                    <p>Manage staff accounts and permissions</p>
                </div>

                <!-- Controls -->
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
                    <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                        <!-- Search and Filters -->
                        <form method="GET" style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <input type="text" name="search" placeholder="Search users..." 
                                   value="<?php echo htmlspecialchars($search); ?>" 
                                   class="form-input" style="width: 200px;">
                            
                            <select name="role" class="form-select" style="width: 120px;">
                                <option value="">All Roles</option>
                                <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                <option value="user" <?php echo $role_filter === 'user' ? 'selected' : ''; ?>>User</option>
                            </select>
                            
                            <select name="status" class="form-select" style="width: 120px;">
                                <option value="">All Status</option>
                                <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                            
                            <select name="department" class="form-select" style="width: 150px;">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo htmlspecialchars($dept['department']); ?>"
                                            <?php echo $department_filter === $dept['department'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept['department']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>
                            
                        </form>
                    </div>
                    <a href="users.php?action=add" class="btn btn-primary">
                        <i class="fas fa-user-plus"></i> Add New User
                    </a>
                </div>

                <!-- Users Table -->
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Avatar</th>
                                <th>Staff Info</th>
                                <th>Contact</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Activity</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-users" style="font-size: 48px; color: var(--text-muted); margin-bottom: 15px;"></i>
                                        <div>No users found</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user_item): ?>
                                    <tr>
                                        <td>
                                            <div style="width: 40px; height: 40px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold;">
                                                <?php echo strtoupper(substr($user_item['full_name'], 0, 2)); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div>
                                                <strong style="color: var(--text-primary);"><?php echo htmlspecialchars($user_item['full_name']); ?></strong>
                                                <div style="font-size: 0.9rem; color: var(--text-secondary);">
                                                    <?php echo htmlspecialchars($user_item['staff_no']); ?>
                                                </div>
                                                <div style="font-size: 0.8rem; color: var(--text-muted);">
                                                    <?php echo htmlspecialchars($user_item['department'] ?: 'No Department'); ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-size: 0.9rem;">
                                                <div style="color: var(--text-primary); margin-bottom: 3px;">
                                                    <i class="fas fa-envelope" style="width: 12px;"></i>
                                                    <?php echo htmlspecialchars($user_item['email']); ?>
                                                </div>
                                                <?php if ($user_item['phone']): ?>
                                                    <div style="color: var(--text-secondary);">
                                                        <i class="fas fa-phone" style="width: 12px;"></i>
                                                        <?php echo htmlspecialchars($user_item['phone']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php echo $user_item['role'] === 'admin' ? 'var(--danger)' : 'var(--primary)'; ?>;">
                                                <?php echo ucfirst($user_item['role']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php echo $user_item['status'] === 'active' ? 'var(--success)' : 'var(--warning)'; ?>;">
                                                <?php echo ucfirst($user_item['status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-size: 0.9rem;">
                                            <div style="color: var(--text-primary); margin-bottom: 3px;">
                                                <?php echo number_format($user_item['transaction_count']); ?> transactions
                                            </div>
                                            <?php if ($user_item['last_transaction']): ?>
                                                <div style="color: var(--text-muted);">
                                                    Last: <?php echo date('M j, Y', strtotime($user_item['last_transaction'])); ?>
                                                </div>
                                            <?php else: ?>
                                                <div style="color: var(--text-muted);">No transactions</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="display: flex; gap: 5px;">
                                                <a href="users.php?action=view&id=<?php echo $user_item['user_id']; ?>" 
                                                   class="btn" style="padding: 5px 8px; background: var(--primary); color: white;"
                                                   title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="users.php?action=edit&id=<?php echo $user_item['user_id']; ?>" 
                                                   class="btn" style="padding: 5px 8px; background: var(--warning); color: white;"
                                                   title="Edit User">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                
                                                <?php if ($user_item['user_id'] != $_SESSION['user_id']): ?>
                                                    <form method="POST" style="display: inline;" 
                                                          onsubmit="return confirm('Are you sure you want to <?php echo $user_item['status'] === 'active' ? 'deactivate' : 'activate'; ?> this user?')">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="user_id" value="<?php echo $user_item['user_id']; ?>">
                                                        <button type="submit" class="btn" style="padding: 5px 8px; background: var(--<?php echo $user_item['status'] === 'active' ? 'warning' : 'success'; ?>); color: white;"
                                                                title="<?php echo $user_item['status'] === 'active' ? 'Deactivate' : 'Activate'; ?> User">
                                                            <i class="fas fa-<?php echo $user_item['status'] === 'active' ? 'user-slash' : 'user-check'; ?>"></i>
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
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px; flex-wrap: wrap; gap: 15px;">
                        <div style="color: var(--text-secondary); font-size: 0.9rem;">
                            Showing <?php echo min($offset + 1, $total_records); ?> to <?php echo min($offset + $per_page, $total_records); ?> of <?php echo $total_records; ?> users
                        </div>

                        <div style="display: flex; gap: 5px;">
                            <?php
                            // Build query string for pagination links
                            $query_params = [];
                            if ($search) $query_params['search'] = $search;
                            if ($role_filter) $query_params['role'] = $role_filter;
                            if ($status_filter) $query_params['status'] = $status_filter;
                            if ($department_filter) $query_params['department'] = $department_filter;

                            // Previous button
                            if ($page > 1):
                                $prev_params = array_merge($query_params, ['page' => $page - 1]);
                                $prev_url = 'users.php?' . http_build_query($prev_params);
                            ?>
                                <a href="<?php echo $prev_url; ?>" class="btn" style="padding: 8px 12px; background: var(--bg-accent); color: var(--text-primary);">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            <?php else: ?>
                                <button class="btn" style="padding: 8px 12px; background: var(--bg-accent); color: var(--text-muted); cursor: not-allowed;" disabled>
                                    <i class="fas fa-chevron-left"></i>
                                </button>
                            <?php endif; ?>

                            <?php
                            // Page numbers
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);

                            // Show first page
                            if ($start_page > 1):
                                $first_params = array_merge($query_params, ['page' => 1]);
                                $first_url = 'users.php?' . http_build_query($first_params);
                            ?>
                                <a href="<?php echo $first_url; ?>" class="btn" style="padding: 8px 12px; background: var(--bg-accent); color: var(--text-primary);">1</a>
                                <?php if ($start_page > 2): ?>
                                    <span style="padding: 8px 12px; color: var(--text-muted);">...</span>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php for ($i = $start_page; $i <= $end_page; $i++):
                                $page_params = array_merge($query_params, ['page' => $i]);
                                $page_url = 'users.php?' . http_build_query($page_params);
                                if ($i == $page):
                            ?>
                                <button class="btn" style="padding: 8px 12px; background: var(--primary); color: white; font-weight: bold;"><?php echo $i; ?></button>
                            <?php else: ?>
                                <a href="<?php echo $page_url; ?>" class="btn" style="padding: 8px 12px; background: var(--bg-accent); color: var(--text-primary);"><?php echo $i; ?></a>
                            <?php endif; endfor; ?>

                            <?php
                            // Show last page
                            if ($end_page < $total_pages):
                                if ($end_page < $total_pages - 1):
                            ?>
                                    <span style="padding: 8px 12px; color: var(--text-muted);">...</span>
                                <?php endif;
                                $last_params = array_merge($query_params, ['page' => $total_pages]);
                                $last_url = 'users.php?' . http_build_query($last_params);
                            ?>
                                <a href="<?php echo $last_url; ?>" class="btn" style="padding: 8px 12px; background: var(--bg-accent); color: var(--text-primary);"><?php echo $total_pages; ?></a>
                            <?php endif; ?>

                            <?php
                            // Next button
                            if ($page < $total_pages):
                                $next_params = array_merge($query_params, ['page' => $page + 1]);
                                $next_url = 'users.php?' . http_build_query($next_params);
                            ?>
                                <a href="<?php echo $next_url; ?>" class="btn" style="padding: 8px 12px; background: var(--bg-accent); color: var(--text-primary);">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php else: ?>
                                <button class="btn" style="padding: 8px 12px; background: var(--bg-accent); color: var(--text-muted); cursor: not-allowed;" disabled>
                                    <i class="fas fa-chevron-right"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

            <?php elseif ($action === 'add' || $action === 'edit'): ?>
                <!-- ADD/EDIT USER FORM -->
                <div class="page-title">
                    <h1><?php echo $action === 'add' ? 'Add New User' : 'Edit User'; ?></h1>
                    <p><?php echo $action === 'add' ? 'Create a new user account' : 'Update user information'; ?></p>
                </div>

                <div class="card" style="max-width: 800px;">
                    <form method="POST">
                        <input type="hidden" name="action" value="<?php echo $action === 'add' ? 'create' : 'update'; ?>">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="staff_no">Staff Number *</label>
                                <input type="text" id="staff_no" name="staff_no" class="form-input" required
                                       value="<?php echo htmlspecialchars($user['staff_no'] ?? ''); ?>"
                                       placeholder="e.g., STF001" style="text-transform: uppercase;">
                            </div>
                            
                            <div class="form-group">
                                <label for="email">Email Address *</label>
                                <input type="email" id="email" name="email" class="form-input" required
                                       value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>"
                                       placeholder="user@company.com">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="full_name">Full Name *</label>
                            <input type="text" id="full_name" name="full_name" class="form-input" required
                                   value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>"
                                   placeholder="Full Name">
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="role">Role *</label>
                                <select id="role" name="role" class="form-select" required>
                                    <option value="user" <?php echo ($user['role'] ?? 'user') === 'user' ? 'selected' : ''; ?>>User</option>
                                    <option value="admin" <?php echo ($user['role'] ?? '') === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="status">Status *</label>
                                <select id="status" name="status" class="form-select" required>
                                    <option value="active" <?php echo ($user['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo ($user['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="department">Department</label>
                                <input type="text" id="department" name="department" class="form-input"
                                       value="<?php echo htmlspecialchars($user['department'] ?? ''); ?>"
                                       placeholder="e.g., Finance, IT, HR">
                            </div>
                            
                            <div class="form-group">
                                <label for="phone">Phone Number</label>
                                <input type="tel" id="phone" name="phone" class="form-input"
                                       value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                                       placeholder="012-345-6789">
                            </div>
                        </div>
                        
                        <?php if ($action === 'add'): ?>
                            <div class="form-group">
                                <label for="password">Password *</label>
                                <input type="password" id="password" name="password" class="form-input" required
                                       placeholder="Minimum 6 characters">
                            </div>
                        <?php endif; ?>
                        
                        <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 30px;">
                            <a href="users.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> <?php echo $action === 'add' ? 'Create User' : 'Update User'; ?>
                            </button>
                        </div>
                    </form>
                </div>

            <?php elseif ($action === 'view' && $user): ?>
                <!-- VIEW USER DETAILS -->
                <div class="page-title">
                    <h1><?php echo htmlspecialchars($user['full_name']); ?></h1>
                    <p>User Details & Activity Summary</p>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                    <!-- User Information -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">User Information</h3>
                        
                        <div style="text-align: center; margin-bottom: 20px;">
                            <div style="width: 80px; height: 80px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 24px; margin: 0 auto;">
                                <?php echo strtoupper(substr($user['full_name'], 0, 2)); ?>
                            </div>
                        </div>
                        
                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Staff Number:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($user['staff_no']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Email:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($user['email']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Role:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php echo $user['role'] === 'admin' ? 'var(--danger)' : 'var(--primary)'; ?>;">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Department:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($user['department'] ?: 'Not specified'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Phone:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($user['phone'] ?: 'Not specified'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Status:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php echo $user['status'] === 'active' ? 'var(--success)' : 'var(--warning)'; ?>;">
                                        <?php echo ucfirst($user['status']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Joined:</td>
                                <td style="padding: 8px 0;"><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                            </tr>
                        </table>
                        
                        <div style="margin-top: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
                            <a href="users.php?action=edit&id=<?php echo $user['user_id']; ?>" 
                               class="btn" style="background: var(--warning); color: white; flex: 1;">
                                <i class="fas fa-edit"></i> Edit User
                            </a>
                            
                            <?php if ($user['user_id'] != $_SESSION['user_id']): ?>
                                <button onclick="showPasswordResetModal(<?php echo $user['user_id']; ?>)" 
                                        class="btn" style="background: var(--primary); color: white; flex: 1;">
                                    <i class="fas fa-key"></i> Reset Password
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Activity Statistics -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Activity Summary</h3>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                            <div style="text-align: center; padding: 20px; background: var(--bg-primary); border-radius: 10px;">
                                <div style="font-size: 2rem; font-weight: bold; color: var(--primary);">
                                    <?php echo number_format($user_stats['total_transactions']); ?>
                                </div>
                                <div style="color: var(--text-secondary); font-size: 0.9rem;">Total Transactions</div>
                            </div>
                            
                            <div style="text-align: center; padding: 20px; background: var(--bg-primary); border-radius: 10px;">
                                <div style="font-size: 2rem; font-weight: bold; color: var(--success);">
                                    <?php echo number_format($user_stats['total_items_taken']); ?>
                                </div>
                                <div style="color: var(--text-secondary); font-size: 0.9rem;">Items Taken</div>
                            </div>
                        </div>
                        
                        <?php if ($user_stats['last_transaction']): ?>
                            <div style="padding: 15px; background: var(--bg-accent); border-radius: 10px; margin-bottom: 20px;">
                                <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 5px;">Last Activity</div>
                                <div style="color: var(--text-secondary);">
                                    <?php echo date('M j, Y g:i A', strtotime($user_stats['last_transaction'])); ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div style="padding: 15px; background: var(--bg-accent); border-radius: 10px; margin-bottom: 20px; text-align: center; color: var(--text-muted);">
                                No transaction activity yet
                            </div>
                        <?php endif; ?>
                        
                        <!-- Quick Actions -->
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                            <a href="../admin/transactions.php?user_id=<?php echo $user['user_id']; ?>" 
                               class="btn" style="background: var(--primary); color: white; text-align: center; text-decoration: none;">
                                <i class="fas fa-history"></i><br>
                                <span style="font-size: 0.8rem;">View Transactions</span>
                            </a>
                            
                            <a href="../admin/reports/user_report.php?user_id=<?php echo $user['user_id']; ?>" 
                               class="btn" style="background: var(--success); color: white; text-align: center; text-decoration: none;">
                                <i class="fas fa-chart-bar"></i><br>
                                <span style="font-size: 0.8rem;">Generate Report</span>
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Transactions -->
                <div class="card">
                    <h3 style="margin-bottom: 20px; color: var(--text-primary);">Recent Transactions (Last 10)</h3>
                    
                    <?php if (empty($recent_transactions)): ?>
                        <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                            <i class="fas fa-history" style="font-size: 48px; margin-bottom: 15px;"></i>
                            <div>No transactions found</div>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Transaction Code</th>
                                        <th>Date</th>
                                        <th>Items</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_transactions as $transaction): ?>
                                        <tr>
                                            <td>
                                                <strong style="color: var(--primary);">
                                                    <?php echo htmlspecialchars($transaction['transaction_code']); ?>
                                                </strong>
                                            </td>
                                            <td><?php echo date('M j, Y g:i A', strtotime($transaction['transaction_date'])); ?></td>
                                            <td>
                                                <span style="background: var(--bg-accent); padding: 4px 8px; border-radius: 4px; font-size: 0.8rem;">
                                                    <?php echo $transaction['item_count']; ?> item(s)
                                                </span>
                                            </td>
                                            <td>
                                                <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                             background: <?php echo $transaction['status'] === 'completed' ? 'var(--success)' : 'var(--warning)'; ?>;">
                                                    <?php echo ucfirst($transaction['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="../admin/transactions.php?id=<?php echo $transaction['transaction_id']; ?>" 
                                                   class="btn" style="padding: 5px 10px; background: var(--primary); color: white;"
                                                   title="View Details">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div style="margin-top: 20px;">
                    <a href="users.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                        <i class="fas fa-arrow-left"></i> Back to Users
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- Password Reset Modal -->
<div class="modal" id="passwordResetModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Reset User Password</h3>
            <button class="modal-close" onclick="closePasswordResetModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <form method="POST" id="passwordResetForm">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="resetUserId">
            
            <div class="form-group">
                <label for="new_password">New Password *</label>
                <input type="password" id="new_password" name="new_password" class="form-input" required
                       placeholder="Minimum 6 characters">
            </div>
            
            <div class="form-group">
                <label for="confirm_new_password">Confirm New Password *</label>
                <input type="password" id="confirm_new_password" class="form-input" required
                       placeholder="Re-enter new password">
            </div>
            
            <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 20px;">
                <button type="button" class="btn" style="background: var(--bg-accent); color: var(--text-primary);" 
                        onclick="closePasswordResetModal()">
                    <i class="fas fa-times"></i> Cancel
                </button>
                <button type="submit" class="btn" style="background: var(--danger); color: white;">
                    <i class="fas fa-key"></i> Reset Password
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Footer -->
<?php include '../includes/footer.php'; ?>

<script src="../assets/js/script.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initializeTheme();
        setupNavigation();
        setActiveNav('users');
        
        // Auto-uppercase staff number
        const staffNoInput = document.getElementById('staff_no');
        if (staffNoInput) {
            staffNoInput.addEventListener('input', function() {
                this.value = this.value.toUpperCase();
            });
        }
        
        // Form validation
        const form = document.querySelector('form');
        if (form && form.id !== 'passwordResetForm') {
            form.addEventListener('submit', function(e) {
                if (!validateForm(this)) {
                    e.preventDefault();
                }
            });
        }
        
        // Password reset form validation
        const passwordResetForm = document.getElementById('passwordResetForm');
        if (passwordResetForm) {
            passwordResetForm.addEventListener('submit', function(e) {
                const newPassword = document.getElementById('new_password').value;
                const confirmPassword = document.getElementById('confirm_new_password').value;
                
                if (newPassword !== confirmPassword) {
                    e.preventDefault();
                    showNotification('Passwords do not match', 'error');
                    return false;
                }
                
                if (newPassword.length < 6) {
                    e.preventDefault();
                    showNotification('Password must be at least 6 characters long', 'error');
                    return false;
                }
                
                if (!confirm('Are you sure you want to reset this user\'s password?')) {
                    e.preventDefault();
                    return false;
                }
            });
        }
    });
    
    function showPasswordResetModal(userId) {
        document.getElementById('resetUserId').value = userId;
        document.getElementById('passwordResetModal').classList.add('show');
        document.getElementById('new_password').focus();
    }
    
    function closePasswordResetModal() {
        document.getElementById('passwordResetModal').classList.remove('show');
        document.getElementById('passwordResetForm').reset();
    }
    
    // Close modal when clicking outside
    document.getElementById('passwordResetModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closePasswordResetModal();
        }
    });
    
    // Role change warning
    const roleSelect = document.getElementById('role');
    if (roleSelect) {
        roleSelect.addEventListener('change', function() {
            if (this.value === 'admin') {
                showNotification('Admin role grants full system access. Use with caution.', 'warning', 3000);
            }
        });
    }
</script>

</body>
</html>