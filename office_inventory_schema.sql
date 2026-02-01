-- Office Inventory Management System Database Schema
-- Compatible with MySQL 8.0.3+
-- Created for PHP 8.1 Laragon Environment

-- Create database
CREATE DATABASE IF NOT EXISTS office_inventory;
USE office_inventory;

-- =====================================
-- 1. USERS TABLE
-- =====================================
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    staff_no VARCHAR(20) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'user') DEFAULT 'user',
    department VARCHAR(50),
    phone VARCHAR(20),
    status ENUM('active', 'inactive') DEFAULT 'active',
    password_hash VARCHAR(255) NOT NULL, -- For web login if needed
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_staff_no (staff_no),
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status)
);

-- =====================================
-- 2. ITEM CATEGORIES TABLE
-- =====================================
CREATE TABLE item_categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(50) NOT NULL,
    category_type ENUM('supplies', 'equipment') NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    UNIQUE KEY unique_category (category_name, category_type)
);

-- =====================================
-- 3. ITEMS TABLE
-- =====================================
CREATE TABLE items (
    item_id INT AUTO_INCREMENT PRIMARY KEY,
    item_code VARCHAR(20) UNIQUE NOT NULL,
    item_name VARCHAR(100) NOT NULL,
    category_id INT,
    item_type ENUM('supplies', 'equipment') NOT NULL,
    description TEXT,
    unit VARCHAR(20) DEFAULT 'pcs', -- pcs, box, pack, etc.
    current_stock INT DEFAULT 0,
    minimum_stock INT DEFAULT 0, -- For low stock alerts
    maximum_stock INT DEFAULT NULL, -- Optional limit
    unit_price DECIMAL(10,2) DEFAULT 0.00, -- Optional for reporting
    location VARCHAR(100), -- Storage location
    status ENUM('active', 'inactive', 'discontinued') DEFAULT 'active',
    image_path VARCHAR(255), -- Store in \images folder
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (category_id) REFERENCES item_categories(category_id) ON DELETE SET NULL,
    
    INDEX idx_item_code (item_code),
    INDEX idx_item_type (item_type),
    INDEX idx_category (category_id),
    INDEX idx_status (status),
    INDEX idx_current_stock (current_stock)
);

-- =====================================
-- 4. TRANSACTIONS TABLE
-- =====================================
CREATE TABLE transactions (
    transaction_id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_code VARCHAR(30) UNIQUE NOT NULL, -- Format: TXN-YYYYMMDD-XXXX
    user_id INT NOT NULL,
    transaction_type ENUM('take', 'return') DEFAULT 'take',
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    total_items INT DEFAULT 0, -- Number of different items
    notes TEXT,
    status ENUM('completed', 'pending', 'cancelled') DEFAULT 'completed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    
    INDEX idx_transaction_code (transaction_code),
    INDEX idx_user_id (user_id),
    INDEX idx_transaction_date (transaction_date),
    INDEX idx_status (status),
    INDEX idx_transaction_type (transaction_type)
);

-- =====================================
-- 5. TRANSACTION DETAILS TABLE
-- =====================================
CREATE TABLE transaction_details (
    detail_id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) DEFAULT 0.00, -- Snapshot of price at transaction time
    total_value DECIMAL(10,2) GENERATED ALWAYS AS (quantity * unit_price) STORED,
    notes VARCHAR(255), -- Item-specific notes
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (transaction_id) REFERENCES transactions(transaction_id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE CASCADE,
    
    INDEX idx_transaction_id (transaction_id),
    INDEX idx_item_id (item_id),
    
    UNIQUE KEY unique_transaction_item (transaction_id, item_id)
);

-- =====================================
-- 6. NOTIFICATIONS TABLE
-- =====================================
CREATE TABLE notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT, -- Who will receive notification (admin)
    transaction_id INT, -- Related transaction
    notification_type ENUM('transaction', 'low_stock', 'system') DEFAULT 'transaction',
    title VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (transaction_id) REFERENCES transactions(transaction_id) ON DELETE SET NULL,
    
    INDEX idx_user_id (user_id),
    INDEX idx_is_read (is_read),
    INDEX idx_created_at (created_at),
    INDEX idx_notification_type (notification_type)
);

-- =====================================
-- 7. STOCK MOVEMENTS TABLE (Audit Trail)
-- =====================================
CREATE TABLE stock_movements (
    movement_id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    transaction_id INT, -- NULL for manual adjustments
    movement_type ENUM('in', 'out', 'adjustment') NOT NULL,
    quantity INT NOT NULL, -- Positive for IN, Negative for OUT
    stock_before INT NOT NULL,
    stock_after INT NOT NULL,
    reason VARCHAR(100), -- 'transaction', 'manual_adjustment', 'initial_stock'
    notes TEXT,
    created_by INT, -- User who made the change
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE CASCADE,
    FOREIGN KEY (transaction_id) REFERENCES transactions(transaction_id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL,
    
    INDEX idx_item_id (item_id),
    INDEX idx_movement_type (movement_type),
    INDEX idx_created_at (created_at),
    INDEX idx_transaction_id (transaction_id)
);

-- =====================================
-- 8. SYSTEM LOGS TABLE (Optional)
-- =====================================
CREATE TABLE system_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL, -- 'login', 'create_item', 'update_stock', etc.
    table_affected VARCHAR(50), -- Which table was affected
    record_id INT, -- ID of affected record
    old_values JSON, -- Previous values (for updates)
    new_values JSON, -- New values (for inserts/updates)
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    
    INDEX idx_user_id (user_id),
    INDEX idx_action (action),
    INDEX idx_created_at (created_at),
    INDEX idx_table_affected (table_affected)
);

-- =====================================
-- TRIGGERS FOR AUTOMATIC OPERATIONS
-- =====================================

-- Trigger: Update stock after transaction
DELIMITER $$
CREATE TRIGGER update_stock_after_transaction 
AFTER INSERT ON transaction_details
FOR EACH ROW
BEGIN
    DECLARE current_qty INT;
    DECLARE new_qty INT;
    
    -- Get current stock
    SELECT current_stock INTO current_qty FROM items WHERE item_id = NEW.item_id;
    
    -- Calculate new stock (subtract quantity taken)
    SET new_qty = current_qty - NEW.quantity;
    
    -- Update item stock
    UPDATE items SET current_stock = new_qty WHERE item_id = NEW.item_id;
    
    -- Insert stock movement record
    INSERT INTO stock_movements (item_id, transaction_id, movement_type, quantity, stock_before, stock_after, reason, created_at)
    VALUES (NEW.item_id, NEW.transaction_id, 'out', -NEW.quantity, current_qty, new_qty, 'transaction', NOW());
    
    -- Check for low stock and create notification
    IF new_qty <= (SELECT minimum_stock FROM items WHERE item_id = NEW.item_id) THEN
        INSERT INTO notifications (user_id, notification_type, title, message, priority, created_at)
        SELECT u.user_id, 'low_stock', 
               CONCAT('Low Stock Alert: ', i.item_name),
               CONCAT('Item "', i.item_name, '" is running low. Current stock: ', new_qty, ', Minimum: ', i.minimum_stock),
               'high',
               NOW()
        FROM items i, users u 
        WHERE i.item_id = NEW.item_id AND u.role = 'admin';
    END IF;
    
END$$
DELIMITER ;

-- Trigger: Create notification for new transaction
DELIMITER $$
CREATE TRIGGER create_transaction_notification 
AFTER INSERT ON transactions
FOR EACH ROW
BEGIN
    INSERT INTO notifications (user_id, transaction_id, notification_type, title, message, created_at)
    SELECT u.user_id, NEW.transaction_id, 'transaction',
           CONCAT('New Transaction: ', NEW.transaction_code),
           CONCAT('User ', staff.full_name, ' (', staff.staff_no, ') took items. Transaction ID: ', NEW.transaction_code),
           NOW()
    FROM users u 
    JOIN users staff ON staff.user_id = NEW.user_id
    WHERE u.role = 'admin';
END$$
DELIMITER ;

-- =====================================
-- INSERT SAMPLE DATA
-- =====================================

-- Insert admin user
INSERT INTO users (staff_no, email, full_name, role, department, phone, password_hash) VALUES
('ADM001', 'admin@company.com', 'System Administrator', 'admin', 'IT', '012-3456789', '$2y$10$example_hash_here'),
('STF001', 'user1@company.com', 'John Doe', 'user', 'Finance', '012-9876543', '$2y$10$example_hash_here');

-- Insert categories
INSERT INTO item_categories (category_name, category_type, description) VALUES
('Stationery', 'supplies', 'Basic office stationery items'),
('Files & Folders', 'supplies', 'Filing and organization supplies'),
('Computer Accessories', 'equipment', 'Computer related equipment'),
('Office Furniture', 'equipment', 'Chairs, tables, and furniture');

-- Insert sample items
INSERT INTO items (item_code, item_name, category_id, item_type, description, unit, current_stock, minimum_stock, unit_price, location) VALUES
('PEN001', 'Ballpoint Pen (Blue)', 1, 'supplies', 'Standard blue ballpoint pen', 'pcs', 100, 20, 2.50, 'Storage Room A1'),
('PPR001', 'A4 Paper (White)', 1, 'supplies', 'A4 size white paper 80gsm', 'ream', 50, 10, 15.00, 'Storage Room A2'),
('FIL001', 'Hardcover File', 2, 'supplies', 'A4 hardcover file folder', 'pcs', 25, 5, 8.00, 'Storage Room B1'),
('STP001', 'Heavy Duty Stapler', 1, 'supplies', 'Metal heavy duty stapler', 'pcs', 8, 2, 35.00, 'Storage Room A1'),
('SCR001', 'Scissors (8 inch)', 1, 'supplies', 'Stainless steel scissors', 'pcs', 15, 3, 12.00, 'Storage Room A1'),
('LAP001', 'Laptop Bag', 3, 'equipment', 'Protective laptop carrying bag', 'pcs', 5, 1, 80.00, 'Equipment Room');

-- =====================================
-- USEFUL VIEWS FOR REPORTING
-- =====================================

-- View: Current inventory status
CREATE VIEW v_inventory_status AS
SELECT 
    i.item_id,
    i.item_code,
    i.item_name,
    ic.category_name,
    i.item_type,
    i.current_stock,
    i.minimum_stock,
    CASE 
        WHEN i.current_stock <= i.minimum_stock THEN 'Low Stock'
        WHEN i.current_stock = 0 THEN 'Out of Stock'
        ELSE 'Normal'
    END as stock_status,
    i.unit_price,
    (i.current_stock * i.unit_price) as total_value,
    i.location,
    i.status
FROM items i
LEFT JOIN item_categories ic ON i.category_id = ic.category_id
WHERE i.status = 'active';

-- View: Transaction summary
CREATE VIEW v_transaction_summary AS
SELECT 
    t.transaction_id,
    t.transaction_code,
    u.staff_no,
    u.full_name,
    u.department,
    t.transaction_date,
    t.total_items,
    SUM(td.quantity) as total_quantity,
    SUM(td.total_value) as total_value,
    t.status
FROM transactions t
JOIN users u ON t.user_id = u.user_id
LEFT JOIN transaction_details td ON t.transaction_id = td.transaction_id
GROUP BY t.transaction_id, t.transaction_code, u.staff_no, u.full_name, u.department, t.transaction_date, t.total_items, t.status;

-- =====================================
-- STORED PROCEDURES (Optional)
-- =====================================

-- Procedure to manually adjust stock
DELIMITER $$
CREATE PROCEDURE AdjustStock(
    IN p_item_id INT,
    IN p_new_quantity INT,
    IN p_reason VARCHAR(100),
    IN p_notes TEXT,
    IN p_user_id INT
)
BEGIN
    DECLARE current_qty INT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    
    START TRANSACTION;
    
    -- Get current stock
    SELECT current_stock INTO current_qty FROM items WHERE item_id = p_item_id;
    
    -- Update stock
    UPDATE items SET current_stock = p_new_quantity WHERE item_id = p_item_id;
    
    -- Log the movement
    INSERT INTO stock_movements (item_id, movement_type, quantity, stock_before, stock_after, reason, notes, created_by)
    VALUES (p_item_id, 'adjustment', p_new_quantity - current_qty, current_qty, p_new_quantity, p_reason, p_notes, p_user_id);
    
    COMMIT;
END$$
DELIMITER ;

-- Show table structure summary
SELECT 'Database schema created successfully!' as status;