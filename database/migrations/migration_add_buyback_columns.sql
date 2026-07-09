SET @db := DATABASE();

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'buy_back_enabled'
        ),
        'SELECT "quotations.buy_back_enabled already exists";',
        'ALTER TABLE quotations ADD COLUMN buy_back_enabled TINYINT NOT NULL DEFAULT 0 AFTER grand_total;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'buy_back_percent'
        ),
        'SELECT "quotations.buy_back_percent already exists";',
        'ALTER TABLE quotations ADD COLUMN buy_back_percent DECIMAL(6,2) NOT NULL DEFAULT 0 AFTER buy_back_enabled;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'quotations' AND COLUMN_NAME = 'buy_back_cost'
        ),
        'SELECT "quotations.buy_back_cost already exists";',
        'ALTER TABLE quotations ADD COLUMN buy_back_cost DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER buy_back_percent;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Data hygiene
UPDATE quotations
SET buy_back_enabled = 0
WHERE buy_back_enabled IS NULL OR buy_back_enabled NOT IN (0, 1);

UPDATE quotations
SET buy_back_percent = 0
WHERE buy_back_percent IS NULL OR buy_back_percent < 0;

UPDATE quotations
SET buy_back_cost = 0
WHERE buy_back_cost IS NULL OR buy_back_cost < 0;

