CREATE TABLE jobs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  queue VARCHAR(255) NOT NULL DEFAULT 'default',
  payload TEXT NOT NULL,
  attempts INT DEFAULT 0,
  reserved_at INT NULL,
  available_at INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
