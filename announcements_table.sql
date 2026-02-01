-- =====================================
-- ANNOUNCEMENTS TABLE
-- =====================================
CREATE TABLE announcements (
    announcement_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    content TEXT NOT NULL,
    announcement_type ENUM('general', 'urgent', 'maintenance') DEFAULT 'general',
    priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
    target_audience ENUM('all', 'admin_only', 'users_only') DEFAULT 'all',
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE CASCADE,

    INDEX idx_is_active (is_active),
    INDEX idx_start_date (start_date),
    INDEX idx_end_date (end_date),
    INDEX idx_target_audience (target_audience),
    INDEX idx_priority (priority),
    INDEX idx_created_by (created_by)
);

-- =====================================
-- CREATE VIEW FOR ACTIVE ANNOUNCEMENTS
-- =====================================
CREATE VIEW v_active_announcements AS
SELECT
    a.*,
    u.full_name as created_by_name
FROM announcements a
JOIN users u ON a.created_by = u.user_id
WHERE a.is_active = TRUE
  AND (a.start_date IS NULL OR a.start_date <= CURDATE())
  AND (a.end_date IS NULL OR a.end_date >= CURDATE())
ORDER BY
    CASE a.priority
        WHEN 'high' THEN 1
        WHEN 'medium' THEN 2
        WHEN 'low' THEN 3
    END,
    a.created_at DESC;

-- =====================================
-- INSERT SAMPLE ANNOUNCEMENTS
-- =====================================
INSERT INTO announcements (title, content, announcement_type, priority, target_audience, created_by) VALUES
('System Maintenance Notice', 'The inventory system will be undergoing maintenance on Sunday from 2:00 AM to 4:00 AM. Please complete your transactions before this time.', 'maintenance', 'high', 'all', 1),
('New Stock Management Features', 'We have added new stock adjustment features for better inventory control. Check out the Stock Management section.', 'general', 'medium', 'all', 1),
('Office Supply Ordering Guidelines', 'Please ensure all office supply requests are submitted before the 15th of each month for processing.', 'general', 'medium', 'users_only', 1);