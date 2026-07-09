-- Database Schema for Quotation Management System

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'sales') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(100) NOT NULL UNIQUE,
    hsn VARCHAR(20) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(15, 2) NOT NULL,
    warranty VARCHAR(100),
    suggested_users TEXT,
    default_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sales_persons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS quotations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quotation_no VARCHAR(50) NOT NULL UNIQUE,
    customer_name VARCHAR(150) NOT NULL,
    customer_address TEXT NOT NULL,
    partner_name VARCHAR(150),
    partner_address TEXT,
    partner_phone VARCHAR(20),
    partner_email VARCHAR(100),
    partner_gstin VARCHAR(20),
    remark TEXT,
    status VARCHAR(30) DEFAULT 'New',
    sales_person_id INT,
    user_id INT,
    subtotal DECIMAL(15, 2) NOT NULL,
    gst_percent DECIMAL(5, 2) DEFAULT 18.00,
    gst_amount DECIMAL(15, 2) NOT NULL,
    grand_total DECIMAL(15, 2) NOT NULL,
    validity_days INT DEFAULT 15,
    payment_terms TEXT,
    delivery_timeline VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sales_person_id) REFERENCES sales_persons(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS quotation_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quotation_id INT NOT NULL,
    product_id INT NOT NULL,
    qty INT NOT NULL,
    unit_price DECIMAL(15, 2) NOT NULL,
    total DECIMAL(15, 2) NOT NULL,
    code VARCHAR(100),
    description TEXT,
    hsn VARCHAR(50),
    warranty VARCHAR(255),
    FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- Add item detail columns if they don't exist (for existing installations)
ALTER TABLE quotation_items 
ADD COLUMN IF NOT EXISTS code VARCHAR(100) AFTER total,
ADD COLUMN IF NOT EXISTS description TEXT AFTER code,
ADD COLUMN IF NOT EXISTS hsn VARCHAR(50) AFTER description,
ADD COLUMN IF NOT EXISTS warranty VARCHAR(255) AFTER hsn;

CREATE TABLE IF NOT EXISTS settings (
    id INT PRIMARY KEY DEFAULT 1,
    company_name VARCHAR(200) DEFAULT 'TACTITINE',
    company_address TEXT,
    gst_number VARCHAR(20),
    pan VARCHAR(20),
    cin VARCHAR(30),
    bank_details TEXT,
    company_phone VARCHAR(50),
    company_email VARCHAR(255),
    bank_name VARCHAR(100),
    bank_account_no VARCHAR(50),
    bank_branch_ifsc VARCHAR(100),
    show_company_phone TINYINT(1) DEFAULT 1,
    show_company_email TINYINT(1) DEFAULT 1,
    show_bank_details TINYINT(1) DEFAULT 1,
    show_gstin TINYINT(1) DEFAULT 1,
    show_pan TINYINT(1) DEFAULT 1,
    show_cin TINYINT(1) DEFAULT 0,
    logo_path VARCHAR(255),
    validity_days INT DEFAULT 15,
    tax_percent DECIMAL(5, 2) DEFAULT 18.00,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Add new columns for existing installations
ALTER TABLE settings
ADD COLUMN IF NOT EXISTS company_phone VARCHAR(50) AFTER bank_details,
ADD COLUMN IF NOT EXISTS company_email VARCHAR(255) AFTER company_phone,
ADD COLUMN IF NOT EXISTS bank_name VARCHAR(100) AFTER company_email,
ADD COLUMN IF NOT EXISTS bank_account_no VARCHAR(50) AFTER bank_name,
ADD COLUMN IF NOT EXISTS bank_branch_ifsc VARCHAR(100) AFTER bank_account_no,
ADD COLUMN IF NOT EXISTS show_company_phone TINYINT(1) DEFAULT 1 AFTER bank_branch_ifsc,
ADD COLUMN IF NOT EXISTS show_company_email TINYINT(1) DEFAULT 1 AFTER show_company_phone,
ADD COLUMN IF NOT EXISTS show_bank_details TINYINT(1) DEFAULT 1 AFTER show_company_email,
ADD COLUMN IF NOT EXISTS show_gstin TINYINT(1) DEFAULT 1 AFTER show_bank_details,
ADD COLUMN IF NOT EXISTS show_pan TINYINT(1) DEFAULT 1 AFTER show_gstin,
ADD COLUMN IF NOT EXISTS show_cin TINYINT(1) DEFAULT 0 AFTER show_pan;

-- Seed Initial Admin User (Password: admin123)
INSERT INTO users (name, email, password, role) 
VALUES ('Super Admin', 'admin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin')
ON DUPLICATE KEY UPDATE id=id;

-- Seed Default Settings
INSERT INTO settings (id, company_name) VALUES (1, 'TACTITINE') ON DUPLICATE KEY UPDATE id=id;

-- Create technical_persons table
CREATE TABLE IF NOT EXISTS technical_persons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Add CRM columns to quotations if not exists
ALTER TABLE quotations 
ADD COLUMN IF NOT EXISTS crm_stage VARCHAR(50) DEFAULT 'Lead',
ADD COLUMN IF NOT EXISTS probability INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS expected_close_date DATE,
ADD COLUMN IF NOT EXISTS last_interacted_at DATETIME,
ADD COLUMN IF NOT EXISTS next_step VARCHAR(255),
ADD COLUMN IF NOT EXISTS contact_name VARCHAR(255),
ADD COLUMN IF NOT EXISTS contact_email VARCHAR(255),
ADD COLUMN IF NOT EXISTS technical_person VARCHAR(255),
ADD COLUMN IF NOT EXISTS customer_company_name VARCHAR(255),
ADD COLUMN IF NOT EXISTS customer_phone VARCHAR(20),
ADD COLUMN IF NOT EXISTS customer_alt_phone VARCHAR(20),
ADD COLUMN IF NOT EXISTS customer_email VARCHAR(100),
ADD COLUMN IF NOT EXISTS customer_gstin VARCHAR(20),
ADD COLUMN IF NOT EXISTS customer_lead_source VARCHAR(100),
ADD COLUMN IF NOT EXISTS customer_product_phase VARCHAR(100),
ADD COLUMN IF NOT EXISTS customer_follow_up_date DATE,
ADD COLUMN IF NOT EXISTS customer_next_action VARCHAR(255),
ADD COLUMN IF NOT EXISTS customer_last_contacted_date DATE,
ADD COLUMN IF NOT EXISTS partner_company_name VARCHAR(255),
ADD COLUMN IF NOT EXISTS partner_alt_phone VARCHAR(20),
ADD COLUMN IF NOT EXISTS partner_lead_source VARCHAR(100),
ADD COLUMN IF NOT EXISTS partner_product_phase VARCHAR(100),
ADD COLUMN IF NOT EXISTS partner_follow_up_date DATE,
ADD COLUMN IF NOT EXISTS partner_next_action VARCHAR(255),
ADD COLUMN IF NOT EXISTS partner_last_contacted_date DATE,
ADD COLUMN IF NOT EXISTS buy_back_enabled TINYINT DEFAULT 0,
ADD COLUMN IF NOT EXISTS buy_back_percent DECIMAL(5,2) DEFAULT 0,
ADD COLUMN IF NOT EXISTS buy_back_cost DECIMAL(15,2) DEFAULT 0;

-- Create customers table for CRM
CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    company_name VARCHAR(255),
    address TEXT,
    phone VARCHAR(20),
    alt_phone VARCHAR(20),
    email VARCHAR(100),
    gstin VARCHAR(20),
    lead_source VARCHAR(100),
    product_phase VARCHAR(100),
    status VARCHAR(50),
    follow_up_date DATE,
    next_action VARCHAR(255),
    last_contacted_date DATE,
    sales_person_id INT,
    user_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sales_person_id) REFERENCES sales_persons(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Create partners table for CRM
CREATE TABLE IF NOT EXISTS partners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    company_name VARCHAR(255),
    address TEXT,
    phone VARCHAR(20),
    alt_phone VARCHAR(20),
    email VARCHAR(100),
    gstin VARCHAR(20),
    lead_source VARCHAR(100),
    product_phase VARCHAR(100),
    status VARCHAR(50),
    follow_up_date DATE,
    next_action VARCHAR(255),
    last_contacted_date DATE,
    sales_person_id INT,
    user_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sales_person_id) REFERENCES sales_persons(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);
