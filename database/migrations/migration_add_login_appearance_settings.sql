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
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_bg_color'
        ),
        'SELECT "settings.login_bg_color already exists";',
        'ALTER TABLE settings ADD COLUMN login_bg_color VARCHAR(32) NULL AFTER login_bg_path;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_bg_overlay'
        ),
        'SELECT "settings.login_bg_overlay already exists";',
        'ALTER TABLE settings ADD COLUMN login_bg_overlay VARCHAR(32) NULL AFTER login_bg_color;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_card_bg'
        ),
        'SELECT "settings.login_card_bg already exists";',
        'ALTER TABLE settings ADD COLUMN login_card_bg VARCHAR(32) NULL AFTER login_bg_overlay;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_card_border'
        ),
        'SELECT "settings.login_card_border already exists";',
        'ALTER TABLE settings ADD COLUMN login_card_border VARCHAR(32) NULL AFTER login_card_bg;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_card_blur'
        ),
        'SELECT "settings.login_card_blur already exists";',
        'ALTER TABLE settings ADD COLUMN login_card_blur INT NULL AFTER login_card_border;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'login_card_shadow'
        ),
        'SELECT "settings.login_card_shadow already exists";',
        'ALTER TABLE settings ADD COLUMN login_card_shadow VARCHAR(32) NULL AFTER login_card_blur;'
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
        'ALTER TABLE settings ADD COLUMN login_card_align VARCHAR(10) NULL DEFAULT "left" AFTER login_card_shadow;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
