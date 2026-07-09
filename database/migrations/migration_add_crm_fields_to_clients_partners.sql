-- Add new CRM Fields to `customers` table
ALTER TABLE customers 
ADD COLUMN company_name VARCHAR(150) NULL AFTER name,
ADD COLUMN alt_phone VARCHAR(50) NULL AFTER phone,
ADD COLUMN lead_source VARCHAR(100) NULL AFTER status,
ADD COLUMN product_phase VARCHAR(100) NULL AFTER lead_source,
ADD COLUMN follow_up_date DATE NULL AFTER product_phase,
ADD COLUMN next_action VARCHAR(255) NULL AFTER follow_up_date,
ADD COLUMN last_contacted_date DATE NULL AFTER next_action;

-- Add new CRM Fields to `partners` table
ALTER TABLE partners 
ADD COLUMN company_name VARCHAR(150) NULL AFTER name,
ADD COLUMN alt_phone VARCHAR(50) NULL AFTER phone,
ADD COLUMN lead_source VARCHAR(100) NULL AFTER status,
ADD COLUMN product_phase VARCHAR(100) NULL AFTER lead_source,
ADD COLUMN follow_up_date DATE NULL AFTER product_phase,
ADD COLUMN next_action VARCHAR(255) NULL AFTER follow_up_date,
ADD COLUMN last_contacted_date DATE NULL AFTER next_action;
