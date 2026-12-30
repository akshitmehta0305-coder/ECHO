CREATE DATABASE IF NOT EXISTS echo_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE echo_db;

CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 email_verified TINYINT(1) NOT NULL DEFAULT 0,
 otp_code VARCHAR(255) NULL,
 otp_expires_at DATETIME NULL,
 deleted_at DATETIME NULL,
 restore_otp VARCHAR(255) NULL,
 restore_otp_expires_at DATETIME NULL,
 restore_otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 restore_otp_sent_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS auth_rate_limits (
 bucket CHAR(64) NOT NULL PRIMARY KEY,
 window_started INT UNSIGNED NOT NULL,
 attempts INT UNSIGNED NOT NULL,
 INDEX idx_auth_rate_window (window_started)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS active_sessions (
 user_id INT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id, token_hash),
 INDEX idx_active_sessions_created (created_at),
 CONSTRAINT fk_active_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS documents (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 file_name VARCHAR(255) NOT NULL,
 file_path VARCHAR(255) NOT NULL,
 file_type VARCHAR(120) NOT NULL,
 file_size BIGINT UNSIGNED NOT NULL,
 category_id INT UNSIGNED NULL,
 extracted_text MEDIUMTEXT NULL,
 summary TEXT NULL,
 deleted_at DATETIME NULL,
 uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_documents_user (user_id),
 INDEX idx_documents_category (category_id),
 CONSTRAINT fk_documents_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_documents_category FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 action VARCHAR(50) NOT NULL,
 document_id INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_activity_user (user_id),
 CONSTRAINT fk_activity_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_activity_document FOREIGN KEY(document_id) REFERENCES documents(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 message TEXT NOT NULL,
 response TEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_chat_user (user_id),
 CONSTRAINT fk_chat_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_settings (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL UNIQUE,
 theme ENUM('light','dark') NOT NULL DEFAULT 'light',
 notifications TINYINT(1) NOT NULL DEFAULT 1,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_settings_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO categories(name) VALUES
('Certificates'),('Identity Documents'),('Education'),('Medical Reports'),
('Financial'),('Personal'),('Other');
