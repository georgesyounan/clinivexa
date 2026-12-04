CREATE DATABASE IF NOT EXISTS clinivexa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE clinivexa;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS password_reset_tokens,login_attempts,booking_blackouts,professional_locations,professional_services,contract_signatures,contract_links,booking_requests,booking_links,waiting_list,notifications,staff_schedules,rooms,locations,email_queue,saas_payment_requests,saas_transactions,saas_settings,package_redemptions,patient_packages,packages,refunds,online_payment_requests,payments,sale_items,sales,audit_logs,patient_photos,consent_forms,consultations,medical_profiles,appointments,services,professionals,patients,users,clinics,plans;

CREATE TABLE plans (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(60) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL,
 description TEXT NULL, features TEXT NULL, monthly_price DECIMAL(12,2) NOT NULL DEFAULT 0, annual_price DECIMAL(12,2) NOT NULL DEFAULT 0, max_users INT NOT NULL DEFAULT 5, storage_mb INT NOT NULL DEFAULT 5120,
 max_locations INT NOT NULL DEFAULT 1, trial_days INT NOT NULL DEFAULT 30, featured TINYINT(1) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NULL
) ENGINE=InnoDB;
CREATE TABLE clinics (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, plan_id INT UNSIGNED NULL,
 name VARCHAR(190) NOT NULL, slug VARCHAR(120) NOT NULL UNIQUE, phone VARCHAR(50) NULL, email VARCHAR(190) NULL, address VARCHAR(255) NULL,
 country_code VARCHAR(2) NOT NULL DEFAULT 'CA', currency VARCHAR(10) NOT NULL DEFAULT 'CAD', locale VARCHAR(10) NOT NULL DEFAULT 'en',
 timezone VARCHAR(80) NOT NULL DEFAULT 'America/Toronto', date_format VARCHAR(20) NOT NULL DEFAULT 'Y-m-d', time_format VARCHAR(4) NOT NULL DEFAULT '24',
 tax_label VARCHAR(50) NOT NULL DEFAULT 'Tax', tax_number VARCHAR(100) NULL, default_tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0, invoice_prefix VARCHAR(30) NOT NULL DEFAULT 'INV',
 privacy_contact_email VARCHAR(190) NULL, privacy_policy_url VARCHAR(500) NULL, terms_url VARCHAR(500) NULL, data_retention_days INT NOT NULL DEFAULT 0,
 status VARCHAR(30) NOT NULL DEFAULT 'active',
 subscription_status VARCHAR(30) NOT NULL DEFAULT 'trial', trial_ends_at DATE NULL, current_period_end DATE NULL,
 stripe_customer_id VARCHAR(190) NULL, stripe_subscription_id VARCHAR(190) NULL,
 stripe_connected_account_id VARCHAR(190) NULL UNIQUE, stripe_connected_email VARCHAR(190) NULL, stripe_connect_livemode TINYINT(1) NOT NULL DEFAULT 0, stripe_charges_enabled TINYINT(1) NOT NULL DEFAULT 0, stripe_payouts_enabled TINYINT(1) NOT NULL DEFAULT 0, stripe_details_submitted TINYINT(1) NOT NULL DEFAULT 0, stripe_connected_at DATETIME NULL, stripe_status_checked_at DATETIME NULL,
 billing_cycle VARCHAR(20) NOT NULL DEFAULT 'monthly', cancel_at_period_end TINYINT(1) NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 CONSTRAINT fk_clinics_plan FOREIGN KEY(plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;

CREATE TABLE saas_settings (setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT NULL,updated_at DATETIME NOT NULL) ENGINE=InnoDB;
INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES
('company_name','Clinivexa',NOW()),
('support_email','support@clinivexa.com',NOW()),
('default_country','CA',NOW()),
('default_currency','USD',NOW()),
('default_timezone','America/Toronto',NOW()),
('default_language','en',NOW()),
('default_trial_days','30',NOW()),
('grace_period_days','7',NOW()),
('invoice_prefix','CX',NOW());
CREATE TABLE saas_transactions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,type VARCHAR(30) NOT NULL DEFAULT 'payment',status VARCHAR(30) NOT NULL DEFAULT 'paid',amount DECIMAL(12,2) NOT NULL DEFAULT 0,currency VARCHAR(10) NOT NULL DEFAULT 'CAD',reference VARCHAR(190) NULL,description TEXT NULL,paid_at DATETIME NULL,created_at DATETIME NOT NULL,INDEX idx_saas_tx_date(paid_at),FOREIGN KEY(clinic_id) REFERENCES clinics(id)) ENGINE=InnoDB;
CREATE TABLE saas_payment_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, clinic_id INT UNSIGNED NOT NULL, plan_id INT UNSIGNED NULL, billing_cycle VARCHAR(20) NOT NULL DEFAULT 'monthly', amount DECIMAL(12,2) NOT NULL DEFAULT 0, currency VARCHAR(10) NOT NULL DEFAULT 'USD', status VARCHAR(30) NOT NULL DEFAULT 'pending', stripe_session_id VARCHAR(190) NULL, stripe_customer_id VARCHAR(190) NULL, stripe_subscription_id VARCHAR(190) NULL, payment_url TEXT NULL, failure_message TEXT NULL, expires_at DATETIME NULL, paid_at DATETIME NULL, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_saas_req_clinic(clinic_id,status), INDEX idx_saas_req_session(stripe_session_id), FOREIGN KEY(clinic_id) REFERENCES clinics(id), FOREIGN KEY(plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;

CREATE TABLE users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, clinic_id INT UNSIGNED NULL,
 name VARCHAR(190) NOT NULL, username VARCHAR(100) NOT NULL UNIQUE, email VARCHAR(190) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL, role VARCHAR(50) NOT NULL DEFAULT 'receptionist', language VARCHAR(10) NOT NULL DEFAULT 'en', active TINYINT(1) NOT NULL DEFAULT 1,
 must_change_password TINYINT(1) NOT NULL DEFAULT 0, last_login_at DATETIME NULL, created_at DATETIME NOT NULL,
 CONSTRAINT fk_users_clinic FOREIGN KEY(clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;

CREATE TABLE email_queue (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, clinic_id INT UNSIGNED NULL, user_id INT UNSIGNED NULL, dedupe_key VARCHAR(190) NULL UNIQUE, recipient VARCHAR(190) NOT NULL, subject VARCHAR(255) NOT NULL, html_body LONGTEXT NOT NULL, text_body LONGTEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', attempts INT NOT NULL DEFAULT 0, next_attempt_at DATETIME NOT NULL, last_error VARCHAR(500) NULL, sent_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_email_queue_due(status,next_attempt_at), INDEX idx_email_queue_clinic(clinic_id), INDEX idx_email_queue_user(user_id), CONSTRAINT fk_email_queue_clinic FOREIGN KEY(clinic_id) REFERENCES clinics(id) ON DELETE CASCADE, CONSTRAINT fk_email_queue_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE patients (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, clinic_id INT UNSIGNED NOT NULL, first_name VARCHAR(120) NOT NULL,last_name VARCHAR(120) NOT NULL,email VARCHAR(190) NULL,phone VARCHAR(50) NULL,preferred_language VARCHAR(10) NOT NULL DEFAULT 'en',date_of_birth DATE NULL,gender VARCHAR(50) NULL,allergies TEXT NULL,medical_alerts TEXT NULL,notes TEXT NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,
 INDEX idx_patients_clinic(clinic_id), CONSTRAINT fk_patients_clinic FOREIGN KEY(clinic_id) REFERENCES clinics(id)
) ENGINE=InnoDB;
CREATE TABLE professionals (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NULL,name VARCHAR(190) NOT NULL,title VARCHAR(120) NULL,email VARCHAR(190) NULL,phone VARCHAR(50) NULL,specialty VARCHAR(190) NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL,CONSTRAINT fk_prof_clinic FOREIGN KEY(clinic_id) REFERENCES clinics(id)) ENGINE=InnoDB;
CREATE TABLE services (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,name VARCHAR(190) NOT NULL,category VARCHAR(120) NULL,duration_minutes INT NOT NULL DEFAULT 30,price DECIMAL(12,2) NOT NULL DEFAULT 0,tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL,CONSTRAINT fk_services_clinic FOREIGN KEY(clinic_id) REFERENCES clinics(id)) ENGINE=InnoDB;
CREATE TABLE appointments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,patient_id INT UNSIGNED NOT NULL,professional_id INT UNSIGNED NOT NULL,service_id INT UNSIGNED NOT NULL,starts_at DATETIME NOT NULL,ends_at DATETIME NOT NULL,status VARCHAR(40) NOT NULL DEFAULT 'pending',room VARCHAR(120) NULL,notes TEXT NULL,created_by INT UNSIGNED NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,INDEX idx_appt_date(clinic_id,starts_at),FOREIGN KEY(clinic_id) REFERENCES clinics(id),FOREIGN KEY(patient_id) REFERENCES patients(id),FOREIGN KEY(professional_id) REFERENCES professionals(id),FOREIGN KEY(service_id) REFERENCES services(id),FOREIGN KEY(created_by) REFERENCES users(id)) ENGINE=InnoDB;
CREATE TABLE medical_profiles (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,patient_id INT UNSIGNED NOT NULL UNIQUE,blood_type VARCHAR(20) NULL,conditions TEXT NULL,medications TEXT NULL,surgeries TEXT NULL,family_history TEXT NULL,emergency_name VARCHAR(190) NULL,emergency_phone VARCHAR(50) NULL,updated_at DATETIME NOT NULL,FOREIGN KEY(patient_id) REFERENCES patients(id) ON DELETE CASCADE) ENGINE=InnoDB;
CREATE TABLE consultations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,patient_id INT UNSIGNED NOT NULL,appointment_id INT UNSIGNED NULL,professional_id INT UNSIGNED NOT NULL,reason TEXT NULL,assessment LONGTEXT NULL,treatment LONGTEXT NULL,recommendations LONGTEXT NULL,follow_up_date DATE NULL,status VARCHAR(30) NOT NULL DEFAULT 'draft',signed_at DATETIME NULL,created_by INT UNSIGNED NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,FOREIGN KEY(patient_id) REFERENCES patients(id),FOREIGN KEY(appointment_id) REFERENCES appointments(id),FOREIGN KEY(professional_id) REFERENCES professionals(id)) ENGINE=InnoDB;
CREATE TABLE consent_forms (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,patient_id INT UNSIGNED NOT NULL,consultation_id INT UNSIGNED NULL,title VARCHAR(190) NOT NULL,content LONGTEXT NOT NULL,signer_name VARCHAR(190) NULL,signature_text VARCHAR(255) NULL,signed_at DATETIME NULL,created_at DATETIME NOT NULL,FOREIGN KEY(patient_id) REFERENCES patients(id),FOREIGN KEY(consultation_id) REFERENCES consultations(id)) ENGINE=InnoDB;
CREATE TABLE patient_photos (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,patient_id INT UNSIGNED NOT NULL,consultation_id INT UNSIGNED NULL,category VARCHAR(40) NOT NULL DEFAULT 'before',body_area VARCHAR(120) NULL,filename VARCHAR(255) NOT NULL,original_name VARCHAR(255) NULL,notes TEXT NULL,file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,uploaded_by INT UNSIGNED NULL,created_at DATETIME NOT NULL,FOREIGN KEY(patient_id) REFERENCES patients(id),FOREIGN KEY(consultation_id) REFERENCES consultations(id)) ENGINE=InnoDB;
CREATE TABLE audit_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NULL,user_id INT UNSIGNED NULL,action VARCHAR(100) NOT NULL,entity_type VARCHAR(100) NULL,entity_id INT UNSIGNED NULL,details TEXT NULL,created_at DATETIME NOT NULL,INDEX idx_audit_clinic_created(clinic_id,created_at),INDEX idx_audit_created(created_at),FOREIGN KEY(clinic_id) REFERENCES clinics(id),FOREIGN KEY(user_id) REFERENCES users(id)) ENGINE=InnoDB;
CREATE TABLE sales (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,patient_id INT UNSIGNED NOT NULL,appointment_id INT UNSIGNED NULL,professional_id INT UNSIGNED NULL,invoice_number VARCHAR(80) NOT NULL UNIQUE,currency VARCHAR(10) NOT NULL DEFAULT 'CAD',status VARCHAR(40) NOT NULL DEFAULT 'open',subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,tax_total DECIMAL(12,2) NOT NULL DEFAULT 0,discount_total DECIMAL(12,2) NOT NULL DEFAULT 0,total DECIMAL(12,2) NOT NULL DEFAULT 0,notes TEXT NULL,created_by INT UNSIGNED NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,FOREIGN KEY(patient_id) REFERENCES patients(id),FOREIGN KEY(appointment_id) REFERENCES appointments(id),FOREIGN KEY(professional_id) REFERENCES professionals(id)) ENGINE=InnoDB;
CREATE TABLE sale_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sale_id INT UNSIGNED NOT NULL,item_type VARCHAR(40) NOT NULL DEFAULT 'service',service_id INT UNSIGNED NULL,description VARCHAR(255) NOT NULL,quantity DECIMAL(10,2) NOT NULL DEFAULT 1,unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0,line_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,line_tax DECIMAL(12,2) NOT NULL DEFAULT 0,line_total DECIMAL(12,2) NOT NULL DEFAULT 0,FOREIGN KEY(sale_id) REFERENCES sales(id) ON DELETE CASCADE,FOREIGN KEY(service_id) REFERENCES services(id)) ENGINE=InnoDB;
CREATE TABLE payments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,sale_id INT UNSIGNED NOT NULL,amount DECIMAL(12,2) NOT NULL,method VARCHAR(50) NOT NULL,reference VARCHAR(190) NULL,notes TEXT NULL,status VARCHAR(40) NOT NULL DEFAULT 'completed',received_by INT UNSIGNED NULL,stripe_account_id VARCHAR(190) NULL,created_at DATETIME NOT NULL,FOREIGN KEY(sale_id) REFERENCES sales(id)) ENGINE=InnoDB;
CREATE TABLE online_payment_requests (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,sale_id INT UNSIGNED NOT NULL,amount DECIMAL(12,2) NOT NULL,currency VARCHAR(10) NOT NULL DEFAULT 'CAD',status VARCHAR(30) NOT NULL DEFAULT 'pending',stripe_account_id VARCHAR(190) NULL,stripe_session_id VARCHAR(255) NULL,stripe_payment_intent VARCHAR(255) NULL,payment_url TEXT NULL,failure_message TEXT NULL,expires_at DATETIME NULL,paid_at DATETIME NULL,created_by INT UNSIGNED NULL,created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,INDEX idx_online_payment_sale(sale_id),INDEX idx_online_payment_session(stripe_session_id),FOREIGN KEY(sale_id) REFERENCES sales(id) ON DELETE CASCADE) ENGINE=InnoDB;
CREATE TABLE refunds (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,payment_id INT UNSIGNED NOT NULL,amount DECIMAL(12,2) NOT NULL,reason TEXT NOT NULL,created_by INT UNSIGNED NULL,created_at DATETIME NOT NULL,FOREIGN KEY(payment_id) REFERENCES payments(id)) ENGINE=InnoDB;
CREATE TABLE packages (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,name VARCHAR(190) NOT NULL,service_id INT UNSIGNED NOT NULL,sessions INT NOT NULL,price DECIMAL(12,2) NOT NULL,validity_days INT NOT NULL DEFAULT 365,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL,FOREIGN KEY(service_id) REFERENCES services(id)) ENGINE=InnoDB;
CREATE TABLE patient_packages (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,clinic_id INT UNSIGNED NOT NULL,patient_id INT UNSIGNED NOT NULL,package_id INT UNSIGNED NOT NULL,sale_id INT UNSIGNED NULL,sessions_total INT NOT NULL,sessions_used INT NOT NULL DEFAULT 0,purchased_at DATE NOT NULL,expires_at DATE NULL,status VARCHAR(40) NOT NULL DEFAULT 'active',FOREIGN KEY(patient_id) REFERENCES patients(id),FOREIGN KEY(package_id) REFERENCES packages(id),FOREIGN KEY(sale_id) REFERENCES sales(id)) ENGINE=InnoDB;
CREATE TABLE package_redemptions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,patient_package_id INT UNSIGNED NOT NULL,appointment_id INT UNSIGNED NULL,consultation_id INT UNSIGNED NULL,redeemed_by INT UNSIGNED NULL,redeemed_at DATETIME NOT NULL,notes TEXT NULL,FOREIGN KEY(patient_package_id) REFERENCES patient_packages(id)) ENGINE=InnoDB;

INSERT INTO plans(code,name,description,features,monthly_price,annual_price,max_users,storage_mb,max_locations,trial_days,featured,active,created_at,updated_at) VALUES
('starter','Starter','For small clinics getting started','Appointments\nOnline booking\nPatients\nInvoices\nEmail support',59,590,5,5120,1,30,0,1,NOW(),NOW()),('professional','Professional','For growing clinics and teams','Everything in Starter\nClinical records\nPackages\nFinancial reports\nPriority support',119,1190,15,20480,3,30,1,1,NOW(),NOW()),('enterprise','Enterprise','For multi-location clinic groups','Everything in Professional\nUp to 20 locations\nUp to 100 team members\nAdvanced multi-location management\nPriority onboarding & support',249,2490,100,102400,20,30,0,1,NOW(),NOW());
-- Production install intentionally contains no demo clinics or default passwords.
SET FOREIGN_KEY_CHECKS=1;

-- V7 enterprise schema
-- Clinivexa v7.1 Enterprise upgrade
-- Safe to run more than once after backing up the database.
-- Existing tables, columns and seed records are skipped automatically.

CREATE TABLE IF NOT EXISTS locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    code VARCHAR(30),
    address VARCHAR(255),
    city VARCHAR(100),
    province VARCHAR(100),
    postal_code VARCHAR(30),
    country VARCHAR(100),
    phone VARCHAR(50),
    email VARCHAR(190),
    timezone VARCHAR(100) DEFAULT 'America/Toronto',
    currency VARCHAR(10) DEFAULT 'CAD',
    invoice_prefix VARCHAR(30),
    opening_hours TEXT,
    active TINYINT(1) DEFAULT 1,
    created_at DATETIME,
    updated_at DATETIME,
    INDEX idx_locations_clinic (clinic_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT NOT NULL,
    location_id INT NOT NULL,
    name VARCHAR(120) NOT NULL,
    room_type VARCHAR(100),
    capacity INT DEFAULT 1,
    equipment TEXT,
    active TINYINT(1) DEFAULT 1,
    created_at DATETIME,
    INDEX idx_rooms_clinic (clinic_id),
    INDEX idx_rooms_location (location_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT NOT NULL,
    user_id INT NOT NULL,
    location_id INT NOT NULL,
    day_of_week TINYINT NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    break_start TIME NULL,
    break_end TIME NULL,
    max_appointments INT DEFAULT 12,
    created_at DATETIME,
    UNIQUE KEY uq_staff_day (user_id, location_id, day_of_week),
    INDEX idx_staff_schedules_clinic (clinic_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT NOT NULL,
    user_id INT NULL,
    type VARCHAR(50) DEFAULT 'info',
    title VARCHAR(190) NOT NULL,
    message TEXT,
    action_url VARCHAR(255),
    read_at DATETIME NULL,
    created_at DATETIME,
    INDEX idx_notifications_clinic (clinic_id),
    INDEX idx_notifications_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS waiting_list (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT NOT NULL,
    location_id INT NULL,
    patient_id INT NOT NULL,
    service_id INT NULL,
    professional_id INT NULL,
    preferred_from DATETIME NULL,
    preferred_to DATETIME NULL,
    status VARCHAR(30) DEFAULT 'waiting',
    notes TEXT,
    created_at DATETIME,
    INDEX idx_waiting_list_clinic (clinic_id)
) ENGINE=InnoDB;

-- Add appointment columns only when they are missing.
DROP PROCEDURE IF EXISTS clinivexa_add_column_if_missing;
DELIMITER $$
CREATE PROCEDURE clinivexa_add_column_if_missing(
    IN p_table_name VARCHAR(64),
    IN p_column_name VARCHAR(64),
    IN p_column_definition TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table_name
          AND COLUMN_NAME = p_column_name
    ) THEN
        SET @clinivexa_sql = CONCAT(
            'ALTER TABLE `', REPLACE(p_table_name, '`', '``'),
            '` ADD COLUMN `', REPLACE(p_column_name, '`', '``'),
            '` ', p_column_definition
        );
        PREPARE clinivexa_stmt FROM @clinivexa_sql;
        EXECUTE clinivexa_stmt;
        DEALLOCATE PREPARE clinivexa_stmt;
    END IF;
END$$
DELIMITER ;

CALL clinivexa_add_column_if_missing('appointments', 'location_id', 'INT NULL AFTER `service_id`');
CALL clinivexa_add_column_if_missing('appointments', 'room_id', 'INT NULL AFTER `location_id`');
DROP PROCEDURE IF EXISTS clinivexa_add_column_if_missing;

-- Create one default location for clinics that do not have one yet.
INSERT INTO locations (
    clinic_id, name, code, address, city, province, country,
    timezone, currency, active, created_at, updated_at
)
SELECT
    c.id, c.name, 'MAIN', c.address, '', '', c.country_code,
    c.timezone, c.currency, 1, NOW(), NOW()
FROM clinics c
WHERE NOT EXISTS (
    SELECT 1 FROM locations l WHERE l.clinic_id = c.id
);

-- Add the welcome notification once per clinic only.
INSERT INTO notifications (clinic_id, user_id, type, title, message, created_at)
SELECT
    c.id,
    NULL,
    'success',
    'Welcome to Clinivexa v7',
    'Multi-location management, rooms and staff schedules are ready to configure.',
    NOW()
FROM clinics c
WHERE NOT EXISTS (
    SELECT 1
    FROM notifications n
    WHERE n.clinic_id = c.id
      AND n.title = 'Welcome to Clinivexa v7'
);


-- Clinivexa v8.1 booking links
-- Clinivexa v8.1: secure public booking links
-- Safe to import through phpMyAdmin on XAMPP.

CREATE TABLE IF NOT EXISTS booking_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT UNSIGNED NOT NULL,
    token VARCHAR(80) NOT NULL,
    title VARCHAR(190) NOT NULL,
    service_id INT UNSIGNED NULL,
    professional_id INT UNSIGNED NULL,
    location_id INT NULL,
    message TEXT NULL,
    expires_at DATETIME NULL,
    max_bookings INT UNSIGNED NOT NULL DEFAULT 0,
    bookings_count INT UNSIGNED NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1,
    allow_patient_choice TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_booking_link_token (token),
    KEY idx_booking_links_clinic (clinic_id),
    KEY idx_booking_links_active (clinic_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_link_id INT UNSIGNED NOT NULL,
    clinic_id INT UNSIGNED NOT NULL,
    appointment_id INT UNSIGNED NULL,
    patient_name VARCHAR(190) NOT NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(60) NULL,
    created_at DATETIME NOT NULL,
    KEY idx_booking_requests_link (booking_link_id),
    KEY idx_booking_requests_clinic (clinic_id),
    KEY idx_booking_requests_appointment (appointment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Clinivexa v8.2 - PDF contracts and electronic signatures
CREATE TABLE IF NOT EXISTS contract_links (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clinic_id INT NOT NULL,
  patient_id INT NULL,
  token VARCHAR(96) NOT NULL UNIQUE,
  title VARCHAR(190) NOT NULL,
  message TEXT NULL,
  recipient_name VARCHAR(190) NULL,
  recipient_email VARCHAR(190) NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(255) NOT NULL,
  file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  file_hash CHAR(64) NOT NULL,
  expires_at DATETIME NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_contract_clinic (clinic_id),
  INDEX idx_contract_patient (patient_id),
  INDEX idx_contract_active (clinic_id,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS contract_signatures (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  contract_link_id INT UNSIGNED NOT NULL,
  clinic_id INT NOT NULL,
  patient_id INT NULL,
  signer_name VARCHAR(190) NOT NULL,
  signer_email VARCHAR(190) NOT NULL,
  signature_image LONGTEXT NOT NULL,
  consent_text TEXT NOT NULL,
  file_hash CHAR(64) NOT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(500) NULL,
  signed_at DATETIME NOT NULL,
  INDEX idx_signature_contract (contract_link_id),
  INDEX idx_signature_clinic (clinic_id),
  CONSTRAINT fk_signature_contract FOREIGN KEY (contract_link_id) REFERENCES contract_links(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Clinivexa v11 production hardening
-- Safe to run repeatedly. Existing data is preserved.
DROP PROCEDURE IF EXISTS clinivexa_add_column_if_missing;
DELIMITER $$
CREATE PROCEDURE clinivexa_add_column_if_missing(
    IN p_table_name VARCHAR(64), IN p_column_name VARCHAR(64), IN p_column_definition TEXT
)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=p_table_name AND COLUMN_NAME=p_column_name) THEN
        SET @clinivexa_sql=CONCAT('ALTER TABLE `',REPLACE(p_table_name,'`','``'),'` ADD COLUMN `',REPLACE(p_column_name,'`','``'),'` ',p_column_definition);
        PREPARE clinivexa_stmt FROM @clinivexa_sql; EXECUTE clinivexa_stmt; DEALLOCATE PREPARE clinivexa_stmt;
    END IF;
END$$
DELIMITER ;
CALL clinivexa_add_column_if_missing('professionals','user_id','INT UNSIGNED NULL AFTER `clinic_id`');
DROP PROCEDURE IF EXISTS clinivexa_add_column_if_missing;

CREATE TABLE IF NOT EXISTS professional_services (
 clinic_id INT UNSIGNED NOT NULL, professional_id INT UNSIGNED NOT NULL, service_id INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
 PRIMARY KEY(professional_id,service_id), KEY idx_prof_services_clinic(clinic_id,service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS professional_locations (
 clinic_id INT UNSIGNED NOT NULL, professional_id INT UNSIGNED NOT NULL, location_id INT NOT NULL, created_at DATETIME NOT NULL,
 PRIMARY KEY(professional_id,location_id), KEY idx_prof_locations_clinic(clinic_id,location_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS booking_blackouts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, clinic_id INT UNSIGNED NOT NULL, professional_id INT UNSIGNED NULL, location_id INT NULL,
 starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, reason VARCHAR(190) NULL, active TINYINT(1) NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL,
 KEY idx_blackout_clinic_time(clinic_id,starts_at,ends_at), KEY idx_blackout_prof(professional_id), KEY idx_blackout_location(location_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS password_reset_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE,
 expires_at DATETIME NOT NULL, used_at DATETIME NULL, ip_address VARCHAR(45) NULL, created_at DATETIME NOT NULL,
 KEY idx_password_reset_user(user_id,expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS login_attempts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, login_hash CHAR(64) NOT NULL, ip_address VARCHAR(45) NOT NULL,
 success TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
 KEY idx_login_attempt_window(login_hash,ip_address,created_at), KEY idx_login_attempt_ip(ip_address,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO professional_services(clinic_id,professional_id,service_id,created_at)
SELECT p.clinic_id,p.id,s.id,NOW() FROM professionals p JOIN services s ON s.clinic_id=p.clinic_id AND s.active=1 WHERE p.active=1;
INSERT IGNORE INTO professional_locations(clinic_id,professional_id,location_id,created_at)
SELECT p.clinic_id,p.id,l.id,NOW() FROM professionals p JOIN locations l ON l.clinic_id=p.clinic_id AND l.active=1 WHERE p.active=1;

UPDATE plans SET monthly_price=59,annual_price=590,trial_days=30,updated_at=NOW() WHERE code='starter';
UPDATE plans SET monthly_price=119,annual_price=1190,trial_days=30,updated_at=NOW() WHERE code='professional';
UPDATE plans SET monthly_price=249,annual_price=2490,trial_days=30,updated_at=NOW() WHERE code='enterprise';
INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES('default_trial_days','30',NOW())
ON DUPLICATE KEY UPDATE setting_value='30',updated_at=NOW();


-- Clinivexa public demo / consultation requests
CREATE TABLE IF NOT EXISTS consultation_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(190) NOT NULL,
  clinic_name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(80) NULL,
  country VARCHAR(100) NOT NULL,
  team_size VARCHAR(50) NOT NULL,
  preferred_date DATE NOT NULL,
  preferred_time VARCHAR(20) NOT NULL,
  timezone VARCHAR(100) NOT NULL,
  current_software VARCHAR(190) NULL,
  message TEXT NULL,
  plan_hint VARCHAR(50) NULL,
  language VARCHAR(10) NOT NULL DEFAULT 'en',
  status VARCHAR(30) NOT NULL DEFAULT 'new',
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_consultation_created(created_at),
  KEY idx_consultation_status(status),
  KEY idx_consultation_email(email),
  KEY idx_consultation_ip_created(ip_address,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
