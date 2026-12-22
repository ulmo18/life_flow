CREATE TABLE IF NOT EXISTS login_rate_limits (
  bucket_key TEXT NOT NULL PRIMARY KEY,
  attempt_count INTEGER NOT NULL,
  window_started INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_login_rate_limits_started ON login_rate_limits(window_started);
