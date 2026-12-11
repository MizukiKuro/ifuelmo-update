-- ============================================================
-- File: database/schema.sql - MySQL database structure
-- ============================================================
-- Create database
CREATE DATABASE IF NOT EXISTS fuel_finder;
USE fuel_finder;

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    active_session_token VARCHAR(128) NULL DEFAULT NULL,
    session_last_activity DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert a demo user (password: demo123)
INSERT INTO users (name, email, password) 
VALUES ('Demo User', 'demo@fuel.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
-- Note: The hash above is for 'demo123' (from PHP's password_hash)