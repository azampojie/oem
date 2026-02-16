# Office Equipment Management (OEM) System

## Project Overview
Office Equipment Management System adalah sistem web-based untuk menguruskan inventori pejabat, terutamanya untuk memantau pengambilan barang oleh staff.

## Technology Stack
- **Backend**: PHP 8.x
- **Database**: MySQL/MariaDB
- **Frontend**: HTML5, CSS3, JavaScript (Vanilla)
- **Icons**: Font Awesome 6.4.0
- **Server**: Laragon (Apache)

## Directory Structure
```
oem/
   admin/              # Admin pages
      dashboard.php   # Admin dashboard dengan statistik
      users.php       # User management dengan pagination
      inventory.php   # Inventory management
      transactions.php # Transaction management
      reports/        # Reporting modules
   user/               # User pages
      dashboard.php   # User dashboard
      take_item.php   # Take items interface
      history.php     # Transaction history
   config/             # Configuration files
      db.php          # Database connection & helper functions
      config.php      # System configuration
   assets/             # Static assets
      css/
         style.css   # Main stylesheet dengan dark mode
      js/
          script.js   # Main JavaScript
   includes/           # Reusable components
      sidebar_admin.php
      sidebar_user.php
      topbar.php
      footer.php
   auth/               # Authentication
      login.php
      logout.php
   index.php           # Landing page

```

## Database Schema

### Main Tables
1. **users** - Staff accounts
   - user_id (PK)
   - staff_no (UNIQUE)
   - email (UNIQUE)
   - full_name
   - password_hash
   - role (admin/user)
   - department
   - phone
   - status (active/inactive)
   - created_at

2. **items** - Inventory items
   - item_id (PK)
   - item_code (UNIQUE)
   - item_name
   - category
   - quantity_available
   - min_quantity
   - location
   - status (available/out_of_stock)
   - created_at

3. **transactions** - Take item records
   - transaction_id (PK)
   - transaction_code (UNIQUE)
   - user_id (FK)
   - transaction_date
   - status (pending/completed/cancelled)
   - approved_by (FK → users.user_id, NULL)
   - approved_at (TIMESTAMP, NULL)
   - notes

4. **transaction_details** - Items dalam transaction
   - detail_id (PK)
   - transaction_id (FK)
   - item_id (FK)
   - quantity
   - taken_at

5. **activity_logs** - Audit trail
   - log_id (PK)
   - user_id (FK)
   - action
   - table_name
   - record_id
   - old_values (JSON)
   - new_values (JSON)
   - created_at

## Key Features

### Admin Module
1. **Dashboard**
   - Total users, items, transactions statistics
   - Monthly transaction chart
   - Low stock alerts
   - Recent activities

2. **User Management** ( LATEST UPDATE
   - CRUD operations for users
   - **Pagination**: 10 users per page dengan navigation
   - Search & filter (role, status, department)
   - Password reset functionality
   - User activity tracking
   - Status toggle (active/inactive)
   - Avatar placeholders

3. **Inventory Management**
   - CRUD operations for items
   - Stock level monitoring
   - Low stock alerts
   - Category filtering
   - Barcode/QR code support

4. **Transaction Management**
   - View all transactions
   - Filter by status, date range, user
   - Transaction details dengan items list
   - Export capabilities

5. **Reporting**
   - User activity reports
   - Inventory reports
   - Transaction history reports
   - Low stock reports

### User Module
1. **Dashboard**
   - Personal statistics
   - Recent transactions
   - Quick take item access

2. **Take Item**
   - Multi-item selection
   - Real-time quantity validation
   - Transaction code generation
   - Print receipt

3. **Transaction History**
   - Personal transaction list
   - Filter by date range
   - View transaction details

## Authentication & Authorization

### Roles
- **Admin**: Full access to all modules
- **User**: Limited to dashboard, take items, and personal history

### Security Features
- Password hashing (PASSWORD_DEFAULT)
- Session management
- Role-based access control
- SQL injection prevention (prepared statements)
- XSS protection (htmlspecialchars)
- Activity logging

## Helper Functions (config/db.php)

### checkAdminLogin()
Validates admin session and redirects if unauthorized.

### checkUserLogin()
Validates user session and redirects if unauthorized.

### logActivity($user_id, $action, $table_name, $record_id, $old_values = null)
Records user actions to activity_logs table.

### generateCode($prefix, $table, $column)
Generates unique codes for transactions and items.

## Recent Updates

### Version 1.3 (2026-02-16)
**Transaction Approval Workflow**
- Transactions now default to 'pending' status when user takes items
- Admin/officer must approve transactions to mark as 'completed'
- New "Pending Approval" stat card on admin dashboard (clickable, links to filtered list)
- Approve button with manual date picker in transaction detail view
- Edit transaction modal: change status, approved date, and notes
- New DB columns: `approved_by` (FK), `approved_at` (TIMESTAMP) on transactions table
- Stock is deducted immediately on take; approval is for officer acknowledgement only

**Technical Details:**
- File: `user/take_items.php:34` (status changed from 'completed' to 'pending')
- File: `admin/dashboard_admin.php` (pending count query + stat card)
- File: `admin/transactions.php` (approve + edit POST handlers, edit modal UI)
- SQL migration: `ALTER TABLE transactions ADD approved_by INT NULL, ADD approved_at TIMESTAMP NULL`

### Version 1.2 (2025-10-28)
( **User Management Pagination**
- Added pagination to user list (10 records per page)
- Smart page navigation dengan ellipsis
- Previous/Next buttons dengan disable states
- Maintains search & filter parameters across pages
- Shows "X to Y of Z users" counter
- Responsive pagination controls

**Technical Details:**
- File: `admin/users.php:268-326` (Pagination logic)
- File: `admin/users.php:530-615` (Pagination UI)
- Query optimization dengan LIMIT/OFFSET
- Total count query untuk calculate pages
- Dynamic URL building untuk maintain filters

### Version 1.1 (Previous)
- Dark mode theme support
- Password reset modal for admins
- Enhanced user interface
- Activity logging system
- Low stock notifications

## Configuration

### Database Connection (config/db.php)
```php
$host = "localhost";
$dbname = "oem_system";
$username = "root";
$password = "";
```

### System Settings (config/config.php)
- Session configuration
- Error reporting
- Timezone settings
- Path constants

## UI/UX Features

### Theme System
- Light/Dark mode toggle
- CSS variables untuk easy customization
- Persistent theme preference (localStorage)
- Smooth transitions

### Responsive Design
- Mobile-friendly layouts
- Flex/Grid based design
- Touch-friendly buttons
- Adaptive tables

### Color Scheme
```css
--primary: #2563eb
--secondary: #64748b
--success: #10b981
--warning: #f59e0b
--danger: #ef4444
```

## Installation Guide

1. **Setup Database**
   ```sql
   CREATE DATABASE oem_system;
   USE oem_system;
   -- Run schema.sql
   ```

2. **Configure Connection**
   - Update `config/db.php` with your credentials

3. **Default Admin**
   - Staff No: ADMIN001
   - Email: admin@company.com
   - Password: admin123

4. **Web Server**
   - Point to project root folder
   - Ensure mod_rewrite enabled (if using .htaccess)

## Best Practices

### Code Standards
- Use prepared statements untuk database queries
- Sanitize all user inputs
- Use htmlspecialchars untuk output
- Log important actions
- Validate on both client & server side

### Security
- Never store plain text passwords
- Validate session on every protected page
- Implement CSRF protection (if needed)
- Regular backup database
- Keep error messages generic untuk users

### Performance
- Use pagination untuk large datasets
- Index frequently queried columns
- Optimize JOIN queries
- Cache static assets
- Minimize database queries

## Future Enhancements

### Planned Features
- [ ] Email notifications for low stock
- [ ] Advanced reporting dengan charts
- [ ] Export to PDF/Excel
- [ ] Item image uploads
- [ ] Barcode scanner integration
- [ ] API untuk mobile app
- [ ] Multi-language support
- [ ] Two-factor authentication

### Improvements
- [ ] Add pagination to other lists (items, transactions)
- [ ] Implement caching mechanism
- [ ] Add data import/export tools
- [ ] Enhanced search with autocomplete
- [ ] Real-time notifications
- [ ] Bulk operations

## Maintenance

### Database Backup
```bash
mysqldump -u root -p oem_system > backup_$(date +%Y%m%d).sql
```

### Log Rotation
- Activity logs should be archived periodically
- Consider retention policy (e.g., 90 days)

### Updates
- Regularly update dependencies
- Test in development before production
- Maintain changelog
- Document database schema changes

## Troubleshooting

### Common Issues

1. **Cannot login**
   - Check database connection
   - Verify user credentials
   - Check session configuration

2. **Page not loading**
   - Check PHP error logs
   - Verify file permissions
   - Ensure database connection

3. **Pagination not working**
   - Clear browser cache
   - Check JavaScript console
   - Verify query parameters

## Contact & Support

For issues or questions regarding this system, please contact:
- System Administrator
- IT Department

---

**Last Updated**: 2026-02-16
**Version**: 1.3.0
**Maintained by**: Development Team
