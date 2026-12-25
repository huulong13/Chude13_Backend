CREATE DATABASE IF NOT EXISTS chude13_pagination CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE chude13_pagination;
CREATE TABLE IF NOT EXISTS ai_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME NOT NULL,
    level VARCHAR(10) NOT NULL,
    model VARCHAR(50) NOT NULL,
    message VARCHAR(255) NOT NULL,
    tokens INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_feed (created_at, id),
    INDEX idx_level_feed (level, created_at, id)
) ENGINE=InnoDB;
