SET @db := DATABASE();
SET @ddl := (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'website_queries'
        ),
        'SELECT "website_queries table already exists";',
        'CREATE TABLE website_queries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_name VARCHAR(150) NOT NULL,
            email VARCHAR(150),
            phone VARCHAR(20),
            subject VARCHAR(255),
            message TEXT,
            status ENUM("New", "Contacted", "Qualified", "Won", "Lost", "Spam") DEFAULT "New",
            assigned_to INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;'
    )
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
