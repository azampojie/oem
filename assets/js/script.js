// Global variables
let sidebarCollapsed = false;

// Initialize theme
function initializeTheme() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
    
    // Update all theme toggle buttons
    updateThemeToggleIcons(savedTheme);
}

// Update theme toggle icons
function updateThemeToggleIcons(theme) {
    document.querySelectorAll('.theme-toggle i').forEach(icon => {
        icon.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
    });
}

// Toggle theme
function toggleTheme() {
    const currentTheme = document.documentElement.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    
    console.log('Toggling theme from', currentTheme, 'to', newTheme); // Debug log
    
    document.documentElement.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    
    // Update theme toggle icons
    updateThemeToggleIcons(newTheme);
    
    // Show notification
    showNotification(`Switched to ${newTheme} mode`, 'success', 1000);
}

// Toggle sidebar
function toggleSidebar(sidebarId = 'sidebar') {
    const sidebar = document.getElementById(sidebarId);
    if (sidebar) {
        sidebar.classList.toggle('collapsed');
        sidebarCollapsed = !sidebarCollapsed;
    }
}

// Setup navigation
function setupNavigation() {
    // Handle main navigation links with submenu
    document.querySelectorAll('.nav-link[data-submenu]').forEach(link => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            
            const parentItem = link.closest('.nav-item');
            const submenu = parentItem.querySelector('.sub-menu');
            
            console.log('Submenu clicked:', link.getAttribute('data-submenu')); // Debug
            
            // Close other expanded menus first
            document.querySelectorAll('.nav-item.expanded').forEach(item => {
                if (item !== parentItem) {
                    item.classList.remove('expanded');
                }
            });
            
            // Toggle current menu
            parentItem.classList.toggle('expanded');
            
            console.log('Menu expanded:', parentItem.classList.contains('expanded')); // Debug
        });
    });
    
    // Handle regular navigation links (without submenu)
    document.querySelectorAll('.nav-link:not([data-submenu])').forEach(link => {
        link.addEventListener('click', (e) => {
            // Don't prevent default if it's a real link
            if (link.getAttribute('href') !== '#') {
                return; // Let it navigate normally
            }
            
            e.preventDefault();
            
            // Remove active class from all links
            document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
            
            // Add active class to clicked link
            link.classList.add('active');
            
            // Handle page navigation for data-page
            const page = link.getAttribute('data-page');
            if (page) {
                navigateToPage(page);
            }
        });
    });
    
    // Handle sub-navigation links
    document.querySelectorAll('.sub-nav-link').forEach(link => {
        link.addEventListener('click', (e) => {
            // Don't prevent default if it's a real link
            if (link.getAttribute('href') !== '#') {
                return; // Let it navigate normally
            }
            
            e.preventDefault();
            
            const page = link.getAttribute('data-page');
            if (page) {
                // Remove active from main nav, keep submenu expanded
                document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
                navigateToPage(page);
            }
        });
    });
    
    // Setup sidebar toggle
    const sidebarToggle = document.getElementById('sidebarToggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            const sidebar = document.getElementById('sidebar') || document.getElementById('userSidebar');
            if (sidebar) {
                toggleSidebar(sidebar.id);
            }
        });
    }
    
    // Setup theme toggle
    const themeToggle = document.getElementById('themeToggle');
    if (themeToggle) {
        themeToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            console.log('Theme toggle clicked'); // Debug log
            toggleTheme();
        });
    }
}

// Navigate to page (placeholder for AJAX loading)
function navigateToPage(page) {
    // Update page title in topbar
    const pageTitle = document.querySelector('#pageTitle, .topbar h2');
    if (pageTitle) {
        pageTitle.textContent = getPageTitle(page);
    }
    
    // In production, you would:
    // 1. Load content via AJAX from respective PHP files
    // 2. Update the main content area
    // 3. Handle browser history with pushState
    
    console.log('Navigating to:', page);
}

// Get page title based on page identifier
function getPageTitle(page) {
    const titles = {
        'dashboard': 'Dashboard',
        'items': 'All Items',
        'categories': 'Categories', 
        'stock-adjustment': 'Stock Adjustment',
        'all-transactions': 'All Transactions',
        'pending-transactions': 'Pending Transactions',
        'users': 'User Management',
        'announcements': 'Announcements',
        'inventory-report': 'Inventory Report',
        'transaction-report': 'Transaction Report',
        'user-dashboard': 'Dashboard',
        'take-items': 'Take Items',
        'my-transactions': 'My Transactions',
        'browse-items': 'Browse Items'
    };
    
    return titles[page] || 'Dashboard';
}

// Set active navigation based on current page
function setActiveNav(pageId) {
    // Remove all active classes
    document.querySelectorAll('.nav-link, .sub-nav-link').forEach(link => {
        link.classList.remove('active');
    });
    
    // Set active based on current page
    const activeLink = document.querySelector(`[data-page="${pageId}"]`);
    if (activeLink) {
        activeLink.classList.add('active');
        
        // If it's a sub-nav link, expand parent menu
        if (activeLink.classList.contains('sub-nav-link')) {
            const parentNavItem = activeLink.closest('.nav-item');
            if (parentNavItem) {
                parentNavItem.classList.add('expanded');
            }
        }
    }
    
    // Special handling for items page - expand inventory submenu
    if (pageId === 'items' || pageId === 'categories' || pageId === 'stock-adjustment') {
        const inventorySubmenu = document.querySelector('[data-submenu="inventory"]');
        if (inventorySubmenu) {
            const parentNavItem = inventorySubmenu.closest('.nav-item');
            if (parentNavItem) {
                parentNavItem.classList.add('expanded');
            }
        }
    }
    
    // Special handling for transaction pages - expand transactions submenu
    if (pageId === 'all-transactions' || pageId === 'pending-transactions') {
        const transactionSubmenu = document.querySelector('[data-submenu="transactions"]');
        if (transactionSubmenu) {
            const parentNavItem = transactionSubmenu.closest('.nav-item');
            if (parentNavItem) {
                parentNavItem.classList.add('expanded');
            }
        }
    }
    
    // Special handling for reports - expand reports submenu
    if (pageId === 'inventory-report' || pageId === 'transaction-report') {
        const reportsSubmenu = document.querySelector('[data-submenu="reports"]');
        if (reportsSubmenu) {
            const parentNavItem = reportsSubmenu.closest('.nav-item');
            if (parentNavItem) {
                parentNavItem.classList.add('expanded');
            }
        }
    }
}

// Show notification
function showNotification(message, type = 'info', duration = 3000) {
    const notification = document.createElement('div');
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        background: var(--${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'primary'});
        color: white;
        padding: 15px 20px;
        border-radius: 10px;
        box-shadow: var(--shadow-lg);
        z-index: 9999;
        transform: translateX(100%);
        transition: transform 0.3s ease;
        max-width: 350px;
        display: flex;
        align-items: center;
        gap: 10px;
    `;
    
    // Add icon based on type
    const iconClass = type === 'success' ? 'fa-check-circle' : 
                     type === 'error' ? 'fa-exclamation-circle' : 
                     type === 'warning' ? 'fa-exclamation-triangle' : 
                     'fa-info-circle';
                     
    notification.innerHTML = `<i class="fas ${iconClass}"></i><span>${message}</span>`;
    
    document.body.appendChild(notification);
    
    // Animate in
    setTimeout(() => {
        notification.style.transform = 'translateX(0)';
    }, 100);
    
    // Remove after specified duration
    setTimeout(() => {
        notification.style.transform = 'translateX(100%)';
        setTimeout(() => {
            if (document.body.contains(notification)) {
                document.body.removeChild(notification);
            }
        }, 300);
    }, duration);
}

// Confirm dialog
function showConfirm(message, callback) {
    if (confirm(message)) {
        if (typeof callback === 'function') {
            callback();
        }
        return true;
    }
    return false;
}

// Loading spinner
function showLoading(element) {
    if (typeof element === 'string') {
        element = document.querySelector(element);
    }
    
    if (element) {
        element.innerHTML = '<div class="spinner"></div>';
    }
}

// AJAX helper function
function makeRequest(url, options = {}) {
    const defaults = {
        method: 'GET',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    };
    
    const config = { ...defaults, ...options };
    
    return fetch(url, config)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .catch(error => {
            console.error('Request failed:', error);
            showNotification('Request failed. Please try again.', 'error');
            throw error;
        });
}

// Form validation helper
function validateForm(formElement) {
    const requiredFields = formElement.querySelectorAll('[required]');
    let isValid = true;
    
    requiredFields.forEach(field => {
        const value = field.value.trim();
        const fieldGroup = field.closest('.form-group');
        
        // Remove previous error styling
        field.classList.remove('error');
        const existingError = fieldGroup?.querySelector('.error-message');
        if (existingError) {
            existingError.remove();
        }
        
        if (!value) {
            isValid = false;
            field.classList.add('error');
            
            // Add error message
            if (fieldGroup) {
                const errorDiv = document.createElement('div');
                errorDiv.className = 'error-message';
                errorDiv.style.cssText = 'color: var(--danger); font-size: 0.8rem; margin-top: 5px;';
                errorDiv.textContent = `${field.previousElementSibling?.textContent || 'This field'} is required`;
                fieldGroup.appendChild(errorDiv);
            }
        }
    });
    
    return isValid;
}

// Format currency
function formatCurrency(amount) {
    return new Intl.NumberFormat('ms-MY', {
        style: 'currency',
        currency: 'MYR'
    }).format(amount);
}

// Format date
function formatDate(dateString, options = {}) {
    const defaults = {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    };
    
    const config = { ...defaults, ...options };
    return new Date(dateString).toLocaleDateString('en-MY', config);
}

// Debounce function for search
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, initializing...'); // Debug
    initializeTheme();
    setupNavigation();
    
    // Debug: Check if submenu elements exist
    const submenuLinks = document.querySelectorAll('.nav-link[data-submenu]');
    console.log('Found submenu links:', submenuLinks.length); // Debug
    submenuLinks.forEach((link, index) => {
        console.log(`Submenu ${index}:`, link.getAttribute('data-submenu')); // Debug
    });
    
    // Auto-hide notifications after page load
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
});

// Handle responsive sidebar on window resize
window.addEventListener('resize', function() {
    const sidebar = document.querySelector('.sidebar');
    if (sidebar && window.innerWidth <= 768) {
        sidebar.classList.add('collapsed');
        sidebarCollapsed = true;
    }
});

// Manual test function for debugging (call from browser console)
function testSidebar() {
    console.log('=== Sidebar Debug Test ===');
    
    // Check if elements exist
    const submenuLinks = document.querySelectorAll('.nav-link[data-submenu]');
    const submenus = document.querySelectorAll('.sub-menu');
    const navItems = document.querySelectorAll('.nav-item');
    
    console.log('Submenu links found:', submenuLinks.length);
    console.log('Submenus found:', submenus.length);
    console.log('Nav items found:', navItems.length);
    
    // Test inventory submenu specifically
    const inventoryLink = document.querySelector('[data-submenu="inventory"]');
    if (inventoryLink) {
        console.log('Inventory link found:', inventoryLink);
        console.log('Parent nav-item:', inventoryLink.closest('.nav-item'));
        
        // Manually toggle
        const parentItem = inventoryLink.closest('.nav-item');
        parentItem.classList.toggle('expanded');
        console.log('Manually toggled, expanded:', parentItem.classList.contains('expanded'));
    } else {
        console.log('Inventory link NOT found');
    }
}

// Expose function globally for testing
window.testSidebar = testSidebar;