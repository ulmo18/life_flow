CREATE TABLE IF NOT EXISTS personal_anniversaries (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES user(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    anniversary_date TEXT NOT NULL,
    repeats_yearly INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_anniversaries_user_date ON personal_anniversaries(user_id, anniversary_date);

CREATE TABLE IF NOT EXISTS pinboard_entries (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES user(id) ON DELETE CASCADE,
    content TEXT NOT NULL,
    captured_at TEXT NOT NULL,
    captured_timezone TEXT NOT NULL,
    processed_at TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_pinboard_user_pending ON pinboard_entries(user_id, processed_at, id);
