CREATE TABLE IF NOT EXISTS login_rate_limits (
  bucket_key CHAR(64) NOT NULL PRIMARY KEY,
  attempt_count INT NOT NULL,
  window_started BIGINT NOT NULL,
  KEY idx_login_rate_limits_started (window_started)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
