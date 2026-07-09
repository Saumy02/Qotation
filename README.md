# Setup Instructions - Quotation Management System

Follow these steps to set up and run the Quotation Management System on your local server.

## Prerequisites
- Apache / Nginx Server
- PHP 7.4 or higher
- MySQL / MariaDB Database

## Installation Steps

1. **Database Setup**:
    - Open your database management tool (like phpMyAdmin).
    - Create a new database named `quotation_db`.
    - Import the `database/schema.sql` file into this database.

2. **Configuration**:
    - Open `config/db.php`.
    - Update the database credentials (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) to match your local setup.
    - Open `config/app.php`.
    - Update `BASE_URL` to match your local path (e.g., `http://localhost/Qotation/`).

3. **Logo Upload**:
    - Ensure the `uploads/` directory has write permissions.

## Login Credentials

### Admin User
- **Email**: `admin@example.com`
- **Password**: `admin123`

### Sales User (Initial)
- You can create your first Sales User from the **Admin Panel** under the "Sales Users" section.

## Features Usage

- **Admin Module**: Manage Products, Sales Persons, Sales Users, and Company Settings.
- **Sales Module**: Create professional quotations. Use the "Add Item" button to add multiple products. GST and totals are calculated automatically.
- **PDF Generation**: View any quotation and use the "Print / Save as PDF" button. This uses a print-optimized layout for professional corporate standards.
- **Excel Export**: Admins can export the quotation list to Excel from the "Quotations" section.

## Security Features
- Prepared statements using PDO (SQL Injection Protection).
- Password hashing using `password_hash()`.
- CSRF Protection on all forms.
- Role-based Access Control (RBAC).
- Session management with secure flags.
