CREATE TABLE `cache` (
  `key` VARCHAR(255) PRIMARY KEY,
  `value` TEXT NOT NULL,
  `expiration` INT NOT NULL
);
