SET @db := DATABASE();

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'crm_stage'
        ),
        'SELECT "quotations.crm_stage already exists";',
        'ALTER TABLE quotations ADD COLUMN crm_stage VARCHAR(30) NULL DEFAULT "Lead" AFTER status;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'probability'
        ),
        'SELECT "quotations.probability already exists";',
        'ALTER TABLE quotations ADD COLUMN probability INT NULL DEFAULT 0 AFTER crm_stage;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'expected_close_date'
        ),
        'SELECT "quotations.expected_close_date already exists";',
        'ALTER TABLE quotations ADD COLUMN expected_close_date DATE NULL AFTER probability;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'last_interacted_at'
        ),
        'SELECT "quotations.last_interacted_at already exists";',
        'ALTER TABLE quotations ADD COLUMN last_interacted_at DATETIME NULL AFTER expected_close_date;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'next_step'
        ),
        'SELECT "quotations.next_step already exists";',
        'ALTER TABLE quotations ADD COLUMN next_step VARCHAR(255) NULL AFTER last_interacted_at;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'contact_name'
        ),
        'SELECT "quotations.contact_name already exists";',
        'ALTER TABLE quotations ADD COLUMN contact_name VARCHAR(150) NULL AFTER next_step;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'contact_email'
        ),
        'SELECT "quotations.contact_email already exists";',
        'ALTER TABLE quotations ADD COLUMN contact_email VARCHAR(150) NULL AFTER contact_name;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'sales_persons' AND COLUMN_NAME = 'target_amount'
        ),
        'SELECT "sales_persons.target_amount already exists";',
        'ALTER TABLE sales_persons ADD COLUMN target_amount DECIMAL(15,2) NULL DEFAULT 0 AFTER phone;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE quotations
SET crm_stage = COALESCE(NULLIF(TRIM(crm_stage), ''), 'Lead');

UPDATE quotations
SET probability = 0
WHERE probability IS NULL OR probability < 0;

UPDATE sales_persons
SET target_amount = 0
WHERE target_amount IS NULL OR target_amount < 0;
