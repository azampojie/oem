<?php
session_start();
require_once '../config/db.php';
require_once '../config/config.php';

// Check admin access
checkAdminLogin();

$message = '';
$error = '';
$action = $_GET['action'] ?? 'list';
$announcement_id = $_GET['id'] ?? null;

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_action = $_POST['action'] ?? '';

    try {
        switch ($post_action) {
            case 'create':
                // Create new announcement
                $title = trim($_POST['title']);
                $content = trim($_POST['content']);
                $announcement_type = $_POST['announcement_type'];
                $priority = $_POST['priority'];
                $target_audience = $_POST['target_audience'];
                $start_date = $_POST['start_date'] ?: null;
                $end_date = $_POST['end_date'] ?: null;
                $is_active = isset($_POST['is_active']) ? 1 : 0;

                if (empty($title) || empty($content)) {
                    throw new Exception("Title and content are required");
                }

                if ($end_date && $start_date && $end_date < $start_date) {
                    throw new Exception("End date cannot be before start date");
                }

                $stmt = $pdo->prepare("
                    INSERT INTO announcements (title, content, announcement_type, priority, target_audience,
                                             start_date, end_date, is_active, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $title, $content, $announcement_type, $priority, $target_audience,
                    $start_date, $end_date, $is_active, $_SESSION['user_id']
                ]);

                logActivity($_SESSION['user_id'], 'create_announcement', 'announcements', $pdo->lastInsertId());
                $message = "Announcement created successfully!";
                break;

            case 'update':
                // Update existing announcement
                $announcement_id = $_POST['announcement_id'];
                $title = trim($_POST['title']);
                $content = trim($_POST['content']);
                $announcement_type = $_POST['announcement_type'];
                $priority = $_POST['priority'];
                $target_audience = $_POST['target_audience'];
                $start_date = $_POST['start_date'] ?: null;
                $end_date = $_POST['end_date'] ?: null;
                $is_active = isset($_POST['is_active']) ? 1 : 0;

                if (empty($title) || empty($content)) {
                    throw new Exception("Title and content are required");
                }

                if ($end_date && $start_date && $end_date < $start_date) {
                    throw new Exception("End date cannot be before start date");
                }

                // Get current announcement data for logging
                $current_stmt = $pdo->prepare("SELECT * FROM announcements WHERE announcement_id = ?");
                $current_stmt->execute([$announcement_id]);
                $current_announcement = $current_stmt->fetch();

                $stmt = $pdo->prepare("
                    UPDATE announcements
                    SET title = ?, content = ?, announcement_type = ?, priority = ?, target_audience = ?,
                        start_date = ?, end_date = ?, is_active = ?
                    WHERE announcement_id = ?
                ");

                $stmt->execute([
                    $title, $content, $announcement_type, $priority, $target_audience,
                    $start_date, $end_date, $is_active, $announcement_id
                ]);

                logActivity($_SESSION['user_id'], 'update_announcement', 'announcements', $announcement_id, $current_announcement);
                $message = "Announcement updated successfully!";
                break;

            case 'delete':
                // Soft delete (deactivate)
                $announcement_id = $_POST['announcement_id'];

                $stmt = $pdo->prepare("UPDATE announcements SET is_active = 0 WHERE announcement_id = ?");
                $stmt->execute([$announcement_id]);

                logActivity($_SESSION['user_id'], 'delete_announcement', 'announcements', $announcement_id);
                $message = "Announcement deactivated successfully!";
                break;

            case 'toggle_status':
                // Toggle active/inactive status
                $announcement_id = $_POST['announcement_id'];
                $new_status = $_POST['new_status'];

                $stmt = $pdo->prepare("UPDATE announcements SET is_active = ? WHERE announcement_id = ?");
                $stmt->execute([$new_status, $announcement_id]);

                $status_text = $new_status ? 'activated' : 'deactivated';
                logActivity($_SESSION['user_id'], 'toggle_announcement_status', 'announcements', $announcement_id);
                $message = "Announcement {$status_text} successfully!";
                break;
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }

    // Redirect to avoid resubmission
    if (!$error) {
        header("Location: announcements.php?message=" . urlencode($message));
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
        // Get announcement data for edit
        $announcement = null;
        if ($action === 'edit' && $announcement_id) {
            $stmt = $pdo->prepare("SELECT * FROM announcements WHERE announcement_id = ?");
            $stmt->execute([$announcement_id]);
            $announcement = $stmt->fetch();

            if (!$announcement) {
                header("Location: announcements.php?error=" . urlencode("Announcement not found"));
                exit;
            }
        }
        break;

    case 'view':
        // Get announcement details
        if ($announcement_id) {
            $stmt = $pdo->prepare("
                SELECT a.*, u.full_name as created_by_name
                FROM announcements a
                JOIN users u ON a.created_by = u.user_id
                WHERE a.announcement_id = ?
            ");
            $stmt->execute([$announcement_id]);
            $announcement = $stmt->fetch();

            if (!$announcement) {
                header("Location: announcements.php?error=" . urlencode("Announcement not found"));
                exit;
            }
        }
        break;

    default:
        // List all announcements with pagination and search
        $search = $_GET['search'] ?? '';
        $type_filter = $_GET['type'] ?? '';
        $priority_filter = $_GET['priority'] ?? '';
        $audience_filter = $_GET['audience'] ?? '';
        $status_filter = $_GET['status'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $limit = ITEMS_PER_PAGE;
        $offset = ($page - 1) * $limit;

        // Build query
        $where_conditions = [];
        $params = [];

        if ($search) {
            $where_conditions[] = "(a.title LIKE ? OR a.content LIKE ?)";
            $search_term = "%$search%";
            $params = array_merge($params, [$search_term, $search_term]);
        }

        if ($type_filter) {
            $where_conditions[] = "a.announcement_type = ?";
            $params[] = $type_filter;
        }

        if ($priority_filter) {
            $where_conditions[] = "a.priority = ?";
            $params[] = $priority_filter;
        }

        if ($audience_filter) {
            $where_conditions[] = "a.target_audience = ?";
            $params[] = $audience_filter;
        }

        if ($status_filter !== '') {
            if ($status_filter === 'active') {
                $where_conditions[] = "a.is_active = 1";
            } elseif ($status_filter === 'inactive') {
                $where_conditions[] = "a.is_active = 0";
            } elseif ($status_filter === 'expired') {
                $where_conditions[] = "a.end_date IS NOT NULL AND a.end_date < CURDATE()";
            } elseif ($status_filter === 'scheduled') {
                $where_conditions[] = "a.start_date IS NOT NULL AND a.start_date > CURDATE()";
            }
        }

        $where_clause = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";

        // Get total count
        $count_query = "
            SELECT COUNT(*)
            FROM announcements a
            JOIN users u ON a.created_by = u.user_id
            $where_clause
        ";
        $count_stmt = $pdo->prepare($count_query);
        $count_stmt->execute($params);
        $total_announcements = $count_stmt->fetchColumn();
        $total_pages = ceil($total_announcements / $limit);

        // Get announcements
        $announcements_query = "
            SELECT a.*, u.full_name as created_by_name,
                   CASE
                       WHEN a.is_active = 0 THEN 'inactive'
                       WHEN a.start_date IS NOT NULL AND a.start_date > CURDATE() THEN 'scheduled'
                       WHEN a.end_date IS NOT NULL AND a.end_date < CURDATE() THEN 'expired'
                       ELSE 'active'
                   END as display_status
            FROM announcements a
            JOIN users u ON a.created_by = u.user_id
            $where_clause
            ORDER BY
                CASE a.priority
                    WHEN 'high' THEN 1
                    WHEN 'medium' THEN 2
                    WHEN 'low' THEN 3
                END,
                a.created_at DESC
            LIMIT $limit OFFSET $offset
        ";
        $announcements_stmt = $pdo->prepare($announcements_query);
        $announcements_stmt->execute($params);
        $announcements = $announcements_stmt->fetchAll();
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
        echo $action === 'add' ? 'Add New Announcement' :
             ($action === 'edit' ? 'Edit Announcement' :
             ($action === 'view' ? 'View Announcement' : 'Announcement Management'));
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
                <!-- ANNOUNCEMENT LIST VIEW -->
                <div class="page-title">
                    <h1>Announcement Management</h1>
                    <p>Create and manage system announcements</p>
                </div>

                <!-- Controls -->
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
                    <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                        <!-- Search -->
                        <form method="GET" style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <input type="text" name="search" placeholder="Search announcements..."
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   class="form-input" style="width: 200px;">

                            <select name="type" class="form-select" style="width: 120px;">
                                <option value="">All Types</option>
                                <option value="general" <?php echo $type_filter === 'general' ? 'selected' : ''; ?>>General</option>
                                <option value="urgent" <?php echo $type_filter === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                                <option value="maintenance" <?php echo $type_filter === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                            </select>

                            <select name="priority" class="form-select" style="width: 120px;">
                                <option value="">All Priorities</option>
                                <option value="high" <?php echo $priority_filter === 'high' ? 'selected' : ''; ?>>High</option>
                                <option value="medium" <?php echo $priority_filter === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                <option value="low" <?php echo $priority_filter === 'low' ? 'selected' : ''; ?>>Low</option>
                            </select>

                            <select name="audience" class="form-select" style="width: 120px;">
                                <option value="">All Audiences</option>
                                <option value="all" <?php echo $audience_filter === 'all' ? 'selected' : ''; ?>>All Users</option>
                                <option value="admin_only" <?php echo $audience_filter === 'admin_only' ? 'selected' : ''; ?>>Admin Only</option>
                                <option value="users_only" <?php echo $audience_filter === 'users_only' ? 'selected' : ''; ?>>Users Only</option>
                            </select>

                            <select name="status" class="form-select" style="width: 120px;">
                                <option value="">All Status</option>
                                <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                <option value="scheduled" <?php echo $status_filter === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                <option value="expired" <?php echo $status_filter === 'expired' ? 'selected' : ''; ?>>Expired</option>
                            </select>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Search
                            </button>

                            <?php if ($search || $type_filter || $priority_filter || $audience_filter || $status_filter !== ''): ?>
                                <a href="announcements.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                    <i class="fas fa-times"></i> Clear
                                </a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <a href="announcements.php?action=add" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add New Announcement
                    </a>
                </div>

                <!-- Announcements Table -->
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Priority</th>
                                <th>Audience</th>
                                <th>Status</th>
                                <th>Dates</th>
                                <th>Created By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($announcements)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 40px;">
                                        <i class="fas fa-bullhorn" style="font-size: 48px; color: var(--text-muted); margin-bottom: 15px;"></i>
                                        <div>No announcements found</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($announcements as $ann): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 600; margin-bottom: 3px;"><?php echo htmlspecialchars($ann['title']); ?></div>
                                            <div style="font-size: 0.8rem; color: var(--text-muted); max-width: 300px; overflow: hidden; text-overflow: ellipsis;">
                                                <?php echo htmlspecialchars(substr($ann['content'], 0, 100)) . (strlen($ann['content']) > 100 ? '...' : ''); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php
                                                            echo $ann['announcement_type'] === 'urgent' ? 'var(--danger)' :
                                                                ($ann['announcement_type'] === 'maintenance' ? 'var(--warning)' : 'var(--primary)');
                                                         ?>;">
                                                <?php echo ucfirst($ann['announcement_type']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php
                                                            echo $ann['priority'] === 'high' ? 'var(--danger)' :
                                                                ($ann['priority'] === 'medium' ? 'var(--warning)' : 'var(--success)');
                                                         ?>;">
                                                <?php echo ucfirst($ann['priority']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                            $audience_text = $ann['target_audience'] === 'admin_only' ? 'Admin Only' :
                                                           ($ann['target_audience'] === 'users_only' ? 'Users Only' : 'All Users');
                                            echo $audience_text;
                                            ?>
                                        </td>
                                        <td>
                                            <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                         background: <?php
                                                            echo $ann['display_status'] === 'active' ? 'var(--success)' :
                                                                ($ann['display_status'] === 'scheduled' ? 'var(--primary)' :
                                                                ($ann['display_status'] === 'expired' ? 'var(--warning)' : 'var(--danger)'));
                                                         ?>;">
                                                <?php echo ucfirst($ann['display_status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-size: 0.8rem;">
                                            <?php if ($ann['start_date']): ?>
                                                <div><strong>From:</strong> <?php echo date('M j, Y', strtotime($ann['start_date'])); ?></div>
                                            <?php endif; ?>
                                            <?php if ($ann['end_date']): ?>
                                                <div><strong>To:</strong> <?php echo date('M j, Y', strtotime($ann['end_date'])); ?></div>
                                            <?php endif; ?>
                                            <?php if (!$ann['start_date'] && !$ann['end_date']): ?>
                                                <span style="color: var(--text-muted);">No date limits</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($ann['created_by_name']); ?></td>
                                        <td>
                                            <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                                <a href="announcements.php?action=view&id=<?php echo $ann['announcement_id']; ?>"
                                                   class="btn" style="padding: 5px 10px; background: var(--primary); color: white; font-size: 0.8rem;"
                                                   title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="announcements.php?action=edit&id=<?php echo $ann['announcement_id']; ?>"
                                                   class="btn" style="padding: 5px 10px; background: var(--warning); color: white; font-size: 0.8rem;"
                                                   title="Edit Announcement">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="announcement_id" value="<?php echo $ann['announcement_id']; ?>">
                                                    <input type="hidden" name="new_status" value="<?php echo $ann['is_active'] ? '0' : '1'; ?>">
                                                    <button type="submit" class="btn" style="padding: 5px 10px; background: <?php echo $ann['is_active'] ? 'var(--danger)' : 'var(--success)'; ?>; color: white; font-size: 0.8rem;"
                                                            title="<?php echo $ann['is_active'] ? 'Deactivate' : 'Activate'; ?> Announcement">
                                                        <i class="fas fa-<?php echo $ann['is_active'] ? 'eye-slash' : 'check'; ?>"></i>
                                                    </button>
                                                </form>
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
                                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&type=<?php echo $type_filter; ?>&priority=<?php echo $priority_filter; ?>&audience=<?php echo $audience_filter; ?>&status=<?php echo $status_filter; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>

            <?php elseif ($action === 'add' || $action === 'edit'): ?>
                <!-- ADD/EDIT FORM -->
                <div class="page-title">
                    <h1><?php echo $action === 'add' ? 'Add New Announcement' : 'Edit Announcement'; ?></h1>
                    <p><?php echo $action === 'add' ? 'Create a new system announcement' : 'Update announcement information'; ?></p>
                </div>

                <div class="card" style="max-width: 800px;">
                    <form method="POST">
                        <input type="hidden" name="action" value="<?php echo $action === 'add' ? 'create' : 'update'; ?>">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="announcement_id" value="<?php echo $announcement['announcement_id']; ?>">
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="title">Title *</label>
                            <input type="text" id="title" name="title" class="form-input" required maxlength="200"
                                   value="<?php echo htmlspecialchars($announcement['title'] ?? ''); ?>"
                                   placeholder="Enter announcement title">
                        </div>

                        <div class="form-group">
                            <label for="content">Content *</label>
                            <textarea id="content" name="content" class="form-input" rows="5" required
                                      placeholder="Enter announcement content..."><?php echo htmlspecialchars($announcement['content'] ?? ''); ?></textarea>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="announcement_type">Type *</label>
                                <select id="announcement_type" name="announcement_type" class="form-select" required>
                                    <option value="general" <?php echo ($announcement['announcement_type'] ?? '') === 'general' ? 'selected' : ''; ?>>General</option>
                                    <option value="urgent" <?php echo ($announcement['announcement_type'] ?? '') === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                                    <option value="maintenance" <?php echo ($announcement['announcement_type'] ?? '') === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="priority">Priority *</label>
                                <select id="priority" name="priority" class="form-select" required>
                                    <option value="low" <?php echo ($announcement['priority'] ?? '') === 'low' ? 'selected' : ''; ?>>Low</option>
                                    <option value="medium" <?php echo ($announcement['priority'] ?? 'medium') === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                    <option value="high" <?php echo ($announcement['priority'] ?? '') === 'high' ? 'selected' : ''; ?>>High</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="target_audience">Target Audience *</label>
                            <select id="target_audience" name="target_audience" class="form-select" required>
                                <option value="all" <?php echo ($announcement['target_audience'] ?? 'all') === 'all' ? 'selected' : ''; ?>>All Users</option>
                                <option value="admin_only" <?php echo ($announcement['target_audience'] ?? '') === 'admin_only' ? 'selected' : ''; ?>>Admin Only</option>
                                <option value="users_only" <?php echo ($announcement['target_audience'] ?? '') === 'users_only' ? 'selected' : ''; ?>>Users Only</option>
                            </select>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="start_date">Start Date</label>
                                <input type="date" id="start_date" name="start_date" class="form-input"
                                       value="<?php echo $announcement['start_date'] ?? ''; ?>">
                                <small style="color: var(--text-muted);">Leave empty for immediate display</small>
                            </div>

                            <div class="form-group">
                                <label for="end_date">End Date</label>
                                <input type="date" id="end_date" name="end_date" class="form-input"
                                       value="<?php echo $announcement['end_date'] ?? ''; ?>">
                                <small style="color: var(--text-muted);">Leave empty for no expiration</small>
                            </div>
                        </div>

                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                <input type="checkbox" name="is_active" id="is_active" <?php echo ($announcement['is_active'] ?? 1) ? 'checked' : ''; ?>>
                                <span>Active (announcement will be visible)</span>
                            </label>
                        </div>

                        <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 30px;">
                            <a href="announcements.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> <?php echo $action === 'add' ? 'Create Announcement' : 'Update Announcement'; ?>
                            </button>
                        </div>
                    </form>
                </div>

            <?php elseif ($action === 'view' && $announcement): ?>
                <!-- VIEW ANNOUNCEMENT DETAILS -->
                <div class="page-title">
                    <h1><?php echo htmlspecialchars($announcement['title']); ?></h1>
                    <p>Announcement Details</p>
                </div>

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
                    <!-- Main Content -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Content</h3>
                        <div style="line-height: 1.6; font-size: 1rem; color: var(--text-primary);">
                            <?php echo nl2br(htmlspecialchars($announcement['content'])); ?>
                        </div>
                    </div>

                    <!-- Announcement Details -->
                    <div class="card">
                        <h3 style="margin-bottom: 20px; color: var(--text-primary);">Details</h3>

                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Type:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php
                                                    echo $announcement['announcement_type'] === 'urgent' ? 'var(--danger)' :
                                                        ($announcement['announcement_type'] === 'maintenance' ? 'var(--warning)' : 'var(--primary)');
                                                 ?>;">
                                        <?php echo ucfirst($announcement['announcement_type']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Priority:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php
                                                    echo $announcement['priority'] === 'high' ? 'var(--danger)' :
                                                        ($announcement['priority'] === 'medium' ? 'var(--warning)' : 'var(--success)');
                                                 ?>;">
                                        <?php echo ucfirst($announcement['priority']); ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Audience:</td>
                                <td style="padding: 8px 0;">
                                    <?php
                                    $audience_text = $announcement['target_audience'] === 'admin_only' ? 'Admin Only' :
                                                   ($announcement['target_audience'] === 'users_only' ? 'Users Only' : 'All Users');
                                    echo $audience_text;
                                    ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Status:</td>
                                <td style="padding: 8px 0;">
                                    <span style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; color: white;
                                                 background: <?php echo $announcement['is_active'] ? 'var(--success)' : 'var(--danger)'; ?>;">
                                        <?php echo $announcement['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Start Date:</td>
                                <td style="padding: 8px 0;">
                                    <?php echo $announcement['start_date'] ? date('M j, Y', strtotime($announcement['start_date'])) : 'Immediate'; ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">End Date:</td>
                                <td style="padding: 8px 0;">
                                    <?php echo $announcement['end_date'] ? date('M j, Y', strtotime($announcement['end_date'])) : 'No expiration'; ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Created By:</td>
                                <td style="padding: 8px 0;"><?php echo htmlspecialchars($announcement['created_by_name']); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Created:</td>
                                <td style="padding: 8px 0;"><?php echo date('M j, Y g:i A', strtotime($announcement['created_at'])); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 8px 0; font-weight: 600; color: var(--text-secondary);">Last Updated:</td>
                                <td style="padding: 8px 0;"><?php echo date('M j, Y g:i A', strtotime($announcement['updated_at'])); ?></td>
                            </tr>
                        </table>

                        <div style="margin-top: 20px; display: flex; gap: 10px; flex-direction: column;">
                            <a href="announcements.php?action=edit&id=<?php echo $announcement['announcement_id']; ?>"
                               class="btn" style="background: var(--warning); color: white; justify-content: center;">
                                <i class="fas fa-edit"></i> Edit Announcement
                            </a>
                            <form method="POST">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="announcement_id" value="<?php echo $announcement['announcement_id']; ?>">
                                <input type="hidden" name="new_status" value="<?php echo $announcement['is_active'] ? '0' : '1'; ?>">
                                <button type="submit" class="btn" style="width: 100%; background: <?php echo $announcement['is_active'] ? 'var(--danger)' : 'var(--success)'; ?>; color: white;">
                                    <i class="fas fa-<?php echo $announcement['is_active'] ? 'eye-slash' : 'check'; ?>"></i>
                                    <?php echo $announcement['is_active'] ? 'Deactivate' : 'Activate'; ?> Announcement
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div style="margin-top: 20px;">
                    <a href="announcements.php" class="btn" style="background: var(--bg-accent); color: var(--text-primary);">
                        <i class="fas fa-arrow-left"></i> Back to Announcements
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
    setActiveNav('announcements');

    // Form validation for dates
    const startDate = document.getElementById('start_date');
    const endDate = document.getElementById('end_date');

    if (startDate && endDate) {
        function validateDates() {
            if (startDate.value && endDate.value) {
                if (new Date(endDate.value) < new Date(startDate.value)) {
                    endDate.setCustomValidity('End date must be after start date');
                } else {
                    endDate.setCustomValidity('');
                }
            } else {
                endDate.setCustomValidity('');
            }
        }

        startDate.addEventListener('change', validateDates);
        endDate.addEventListener('change', validateDates);
    }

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

    // Character counter for title
    const titleInput = document.getElementById('title');
    if (titleInput) {
        const maxLength = titleInput.getAttribute('maxlength');
        const counter = document.createElement('div');
        counter.style.cssText = 'font-size: 0.8rem; color: var(--text-muted); margin-top: 5px; text-align: right;';
        titleInput.parentNode.appendChild(counter);

        function updateCounter() {
            const remaining = maxLength - titleInput.value.length;
            counter.textContent = `${remaining} characters remaining`;
            counter.style.color = remaining < 20 ? 'var(--warning)' : 'var(--text-muted)';
        }

        titleInput.addEventListener('input', updateCounter);
        updateCounter();
    }
});
</script>

</body>
</html>