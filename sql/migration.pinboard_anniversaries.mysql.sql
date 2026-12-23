CREATE TABLE IF NOT EXISTS personal_anniversaries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(80) NOT NULL,
    anniversary_date DATE NOT NULL,
    repeats_yearly TINYINT NOT NULL DEFAULT 0,
    INDEX idx_anniversaries_user_date (user_id, anniversary_date),
    FOREIGN KEY (user_id) REFERENCES `user`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pinboard_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    content VARCHAR(1000) NOT NULL,
    captured_at DATETIME NOT NULL,
    captured_timezone VARCHAR(64) NOT NULL,
    processed_at DATETIME NULL,
    INDEX idx_pinboard_user_pending (user_id, processed_at, id),
    FOREIGN KEY (user_id) REFERENCES `user`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
