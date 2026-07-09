-- Run this on an existing database to add Partner Details + Status columns safely

SET @db := DATABASE();

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'partner_name'
        ),
        'SELECT "quotations.partner_name already exists";',
        'ALTER TABLE quotations ADD COLUMN partner_name VARCHAR(150) NULL AFTER customer_address;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'partner_address'
        ),
        'SELECT "quotations.partner_address already exists";',
        'ALTER TABLE quotations ADD COLUMN partner_address TEXT NULL AFTER partner_name;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'partner_phone'
        ),
        'SELECT "quotations.partner_phone already exists";',
        'ALTER TABLE quotations ADD COLUMN partner_phone VARCHAR(20) NULL AFTER partner_address;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'partner_email'
        ),
        'SELECT "quotations.partner_email already exists";',
        'ALTER TABLE quotations ADD COLUMN partner_email VARCHAR(100) NULL AFTER partner_phone;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'partner_gstin'
        ),
        'SELECT "quotations.partner_gstin already exists";',
        'ALTER TABLE quotations ADD COLUMN partner_gstin VARCHAR(20) NULL AFTER partner_email;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'status'
        ),
        'SELECT "quotations.status already exists";',
        'ALTER TABLE quotations ADD COLUMN status VARCHAR(30) NULL DEFAULT "New" AFTER partner_gstin;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE quotations SET status = 'New' WHERE status IS NULL OR TRIM(status) = '';
