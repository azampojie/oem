# Office Equipment Management (OEM) System

A web-based inventory management system for tracking office equipment and monitoring item distribution to staff members.

## Features

### Admin Module
- **Dashboard** - Statistics overview, monthly charts, low stock alerts, recent activities
- **User Management** - CRUD operations, pagination, search & filter, password reset
- **Inventory Management** - Stock monitoring, categories, low stock alerts, item images
- **Transaction Management** - View all transactions, filter by status/date/user
- **Reports** - Transaction reports, inventory reports with charts

### User Module
- **Dashboard** - Personal statistics and recent transactions
- **Browse Items** - View available inventory items
- **Take Items** - Multi-item selection with real-time validation
- **Transaction History** - Personal transaction records

### Additional Features
- Dark/Light mode theme toggle
- Responsive design for mobile devices
- Role-based access control (Admin/User)
- Activity logging for audit trail
- Secure authentication with password hashing

## Technology Stack

| Component | Technology |
|-----------|------------|
| Backend | PHP 8.x |
| Database | MySQL / MariaDB |
| Frontend | HTML5, CSS3, JavaScript (Vanilla) |
| Icons | Font Awesome 6.4.0 |
| Charts | Chart.js |
| Server | Apache (Laragon) |

## Installation

### Prerequisites
- PHP 8.x
- MySQL/MariaDB
- Apache web server (or Laragon/XAMPP/WAMP)

### Setup Steps

1. **Clone the repository**
   ```bash
   git clone https://github.com/azampojie/oem.git
   ```

2. **Create the database**
   ```sql
   CREATE DATABASE office_inventory;
   ```

3. **Import the database schema**
   ```bash
   mysql -u root -p office_inventory < office_inventory_schema.sql
   ```

4. **Configure database connection**

   Edit `config/db.php` with your credentials:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'office_inventory');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```

5. **Access the application**
   ```
   http://localhost/oem
   ```

## Default Login Credentials

| Role | Staff No | Email | Password |
|------|----------|-------|----------|
| Admin | ADM001 | admin@company.com | admin123 |
| User | STF001 | user@company.com | user123 |

## Project Structure

```
oem/
├── admin/              # Admin pages
├── user/               # User pages
├── config/             # Configuration files
├── assets/             # CSS, JS, images
├── includes/           # Reusable components (sidebar, topbar, footer)
├── login.php           # Login page
├── logout.php          # Logout handler
├── signup.php          # User registration
└── index.php           # Landing page
```

## Screenshots

The system includes:
- Modern dashboard with statistics cards
- Data tables with pagination
- Interactive charts for reports
- Responsive sidebar navigation
- Modal dialogs for forms

## Security Features

- Password hashing using `PASSWORD_DEFAULT`
- Prepared statements for SQL injection prevention
- XSS protection with `htmlspecialchars()`
- Session-based authentication
- Role-based access control

## License

This project is for educational and internal use.

## Author

Developed by azampojie
