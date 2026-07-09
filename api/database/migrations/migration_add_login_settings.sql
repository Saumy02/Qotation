SET @db := DATABASE();

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_bg_path'
        ),
        'SELECT "settings.login_bg_path already exists";',
        'ALTER TABLE settings ADD COLUMN login_bg_path VARCHAR(255) NULL AFTER logo_path;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_card_align'
        ),
        'SELECT "settings.login_card_align already exists";',
        'ALTER TABLE settings ADD COLUMN login_card_align VARCHAR(10) NULL DEFAULT "left" AFTER login_bg_path;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
