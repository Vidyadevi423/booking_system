-- ============================================================
-- booking.sql — Appointment Booking System Database
-- Project: TechForge Solutions — Booking Manager
-- Instructions: Import this file in phpMyAdmin
-- ============================================================

CREATE DATABASE IF NOT EXISTS booking_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE booking_db;

-- -------------------------------------------------------
-- Table: services
-- Stores available appointment service types
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS services (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(150)   NOT NULL,
    duration_min INT            NOT NULL DEFAULT 30,  -- duration in minutes
    price        DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    description  VARCHAR(255),
    is_active    TINYINT(1)     NOT NULL DEFAULT 1,
    created_at   DATETIME       DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------
-- Table: bookings
-- Stores all appointment booking records
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS bookings (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    booking_ref     VARCHAR(20)    NOT NULL UNIQUE,
    customer_name   VARCHAR(150)   NOT NULL,
    customer_email  VARCHAR(200),
    customer_phone  VARCHAR(20)    NOT NULL,
    service_id      INT            NOT NULL,
    booking_date    DATE           NOT NULL,
    booking_time    TIME           NOT NULL,
    end_time        TIME           NOT NULL,
    status          ENUM('pending','approved','cancelled','completed')
                                   NOT NULL DEFAULT 'pending',
    notes           TEXT,
    admin_note      TEXT,
    created_at      DATETIME       DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME       DEFAULT CURRENT_TIMESTAMP
                                   ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES services(id),
    -- Unique constraint prevents double-booking same slot
    UNIQUE KEY no_double_booking (booking_date, booking_time)
) ENGINE=InnoDB;

-- -------------------------------------------------------
-- Table: admin_users
-- Admin login accounts
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(100) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,   -- bcrypt hashed
    full_name  VARCHAR(150),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------
-- Table: blocked_slots
-- Admin can block specific dates/times (holidays, breaks)
-- -------------------------------------------------------
CREATE TABLE IF NOT EXISTS blocked_slots (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    block_date   DATE        NOT NULL,
    block_time   TIME,                  -- NULL = whole day blocked
    reason       VARCHAR(255),
    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------
-- Default admin user
-- Username: admin | Password: Admin@123
-- IMPORTANT: Change this password after setup!
-- -------------------------------------------------------
INSERT INTO admin_users (username, password, full_name) VALUES
('admin', '$2y$10$8K1p/a0dR1xqM7oBc.VF1.FjzJHkGsV6VXRXw9q8vQFLmK2yGgGGe', 'Admin User')
ON DUPLICATE KEY UPDATE
    password  = VALUES(password),
    full_name = VALUES(full_name);

-- -------------------------------------------------------
-- Sample services
-- -------------------------------------------------------
INSERT INTO services (name, duration_min, price, description) VALUES
('General Consultation',  30, 500.00,  'Standard 30-minute consultation session'),
('Health Check-up',       60, 1200.00, 'Complete health assessment (1 hour)'),
('Follow-up Visit',       20, 300.00,  'Quick follow-up for existing patients'),
('Specialist Review',     45, 900.00,  'In-depth review with specialist'),
('Document Verification', 15, 200.00,  'ID and document verification service')
ON DUPLICATE KEY UPDATE name = name;

-- -------------------------------------------------------
-- Sample bookings for testing
-- -------------------------------------------------------
INSERT INTO bookings
    (booking_ref, customer_name, customer_email, customer_phone,
     service_id, booking_date, booking_time, end_time, status, notes)
VALUES
    ('BK-000001', 'Rajesh Kumar',  'rajesh@email.com',  '9876543210',
     1, CURDATE() + INTERVAL 1 DAY, '10:00:00', '10:30:00', 'approved',
     'First visit'),
    ('BK-000002', 'Priya Sharma',  'priya@email.com',   '9988776655',
     2, CURDATE() + INTERVAL 2 DAY, '11:00:00', '12:00:00', 'pending',
     'Annual check-up'),
    ('BK-000003', 'Arun Selvam',   'arun@email.com',    '9765432198',
     3, CURDATE() + INTERVAL 3 DAY, '14:00:00', '14:20:00', 'cancelled',
     'Follow-up required');
