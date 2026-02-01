<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="logo">OIS</div>
        <div class="logo-text">
            <h3 style="color: var(--text-primary);">Inventory System</h3>
            <p style="color: var(--text-muted); font-size: 0.8rem;">Admin Panel</p>
        </div>
    </div>
    
    <nav class="sidebar-nav">
        <div class="nav-item">
            <a href="dashboard_admin.php" class="nav-link" data-page="dashboard">
                <i class="fas fa-tachometer-alt"></i>
                <span class="nav-text">Dashboard</span>
            </a>
        </div>
        
        <div class="nav-item">
            <a href="#" class="nav-link" data-submenu="inventory">
                <i class="fas fa-boxes"></i>
                <span class="nav-text">Inventory</span>
                <i class="fas fa-chevron-right nav-arrow"></i>
            </a>
            <div class="sub-menu">
                <a href="items.php" class="sub-nav-link" data-page="items">
                    <i class="fas fa-list"></i>
                    <span class="nav-text">All Items</span>
                </a>
                <a href="categories.php" class="sub-nav-link" data-page="categories">
                    <i class="fas fa-tags"></i>
                    <span class="nav-text">Categories</span>
                </a>
                <a href="stock_adjustment.php" class="sub-nav-link" data-page="stock-adjustment">
                    <i class="fas fa-edit"></i>
                    <span class="nav-text">Stock Adjustment</span>
                </a>
            </div>
        </div>
        
        <div class="nav-item">
            <a href="#" class="nav-link" data-submenu="transactions">
                <i class="fas fa-exchange-alt"></i>
                <span class="nav-text">Transactions</span>
                <i class="fas fa-chevron-right nav-arrow"></i>
            </a>
            <div class="sub-menu">
                <a href="transactions.php" class="sub-nav-link" data-page="all-transactions">
                    <i class="fas fa-history"></i>
                    <span class="nav-text">All Transactions</span>
                </a>
                <a href="transactions.php?status=pending" class="sub-nav-link" data-page="pending-transactions">
                    <i class="fas fa-clock"></i>
                    <span class="nav-text">Pending</span>
                </a>
            </div>
        </div>
        
        <div class="nav-item">
            <a href="users.php" class="nav-link" data-page="users">
                <i class="fas fa-users"></i>
                <span class="nav-text">User Management</span>
            </a>
        </div>
        
        <div class="nav-item">
            <a href="announcements.php" class="nav-link" data-page="announcements">
                <i class="fas fa-bullhorn"></i>
                <span class="nav-text">Announcements</span>
            </a>
        </div>
        
        <div class="nav-item">
            <a href="#" class="nav-link" data-submenu="reports">
                <i class="fas fa-chart-bar"></i>
                <span class="nav-text">Reports</span>
                <i class="fas fa-chevron-right nav-arrow"></i>
            </a>
            <div class="sub-menu">
                <a href="inventory_report.php" class="sub-nav-link" data-page="inventory-report">
                    <i class="fas fa-warehouse"></i>
                    <span class="nav-text">Inventory Report</span>
                </a>
                <a href="transaction_report.php" class="sub-nav-link" data-page="transaction-report">
                    <i class="fas fa-file-alt"></i>
                    <span class="nav-text">Transaction Report</span>
                </a>
            </div>
        </div>
    </nav>
</aside>