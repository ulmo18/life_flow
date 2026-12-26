CREATE TABLE IF NOT EXISTS pinboard_entry_history (
    entry_id INTEGER PRIMARY KEY REFERENCES pinboard_entries(id) ON DELETE CASCADE,
    outcome TEXT NOT NULL,
    target_type TEXT NULL
);
