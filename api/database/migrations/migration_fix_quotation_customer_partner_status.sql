-- Fix customers table status enum
ALTER TABLE customers MODIFY COLUMN status VARCHAR(30) DEFAULT 'pending';

-- Fix partners table status enum
ALTER TABLE partners MODIFY COLUMN status VARCHAR(30) DEFAULT 'pending';

-- Make customer_name and customer_address optional in quotations
ALTER TABLE quotations MODIFY COLUMN customer_name VARCHAR(150) NULL;
ALTER TABLE quotations MODIFY COLUMN customer_address TEXT NULL;
