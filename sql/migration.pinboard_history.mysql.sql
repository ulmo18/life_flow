CREATE TABLE IF NOT EXISTS pinboard_entry_history (
    entry_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    outcome VARCHAR(16) NOT NULL,
    target_type VARCHAR(16) NULL,
    FOREIGN KEY (entry_id) REFERENCES pinboard_entries(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
