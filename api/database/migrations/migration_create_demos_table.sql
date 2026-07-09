-- Create demos table if not exists with correct columns for partner company and end user
CREATE TABLE IF NOT EXISTS demos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_company VARCHAR(255) DEFAULT NULL,
    end_user_name VARCHAR(255) DEFAULT NULL,
    technical_person VARCHAR(255) NOT NULL,
    demo_date DATE DEFAULT NULL,
    status VARCHAR(50) DEFAULT 'Lead',
    follow_up_date DATE DEFAULT NULL,
    last_interaction_status VARCHAR(255) DEFAULT NULL,
    remark TEXT DEFAULT NULL,
    next_expected_interaction VARCHAR(255) DEFAULT NULL,
    user_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
