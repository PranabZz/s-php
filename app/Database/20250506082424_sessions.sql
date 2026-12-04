CREATE TABLE sessions (
  id VARCHAR(255) PRIMARY KEY,
  user_id INT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent TEXT NULL,
  payload TEXT NOT NULL,
  last_activity INT NOT NULL,
  INDEX idx_sessions_user_id (user_id),
  INDEX idx_sessions_last_activity (last_activity)
);
