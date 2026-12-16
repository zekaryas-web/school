CREATE DATABASE IF NOT EXISTS school_gate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE school_gate;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(40) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  grade VARCHAR(30) NOT NULL DEFAULT '',
  photo VARCHAR(60) NULL,
  is_inside TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_name (full_name)
) ENGINE=InnoDB;

CREATE TABLE guardians (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  phone VARCHAR(30) NOT NULL DEFAULT '',
  email VARCHAR(160) NOT NULL DEFAULT '',
  channel ENUM('sms','email','both') NOT NULL DEFAULT 'sms',
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE attendance (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  event_type ENUM('in','out') NOT NULL,
  scanned_at DATETIME NOT NULL,
  device VARCHAR(40) NOT NULL DEFAULT 'gate',
  verified_by INT UNSIGNED NULL,
  KEY idx_student_time (student_id, scanned_at),
  KEY idx_time (scanned_at),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attendance_id BIGINT UNSIGNED NOT NULL,
  guardian_id INT UNSIGNED NULL,
  channel ENUM('sms','email') NOT NULL,
  destination VARCHAR(160) NOT NULL,
  message VARCHAR(500) NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  KEY idx_status (status),
  FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
  FOREIGN KEY (guardian_id) REFERENCES guardians(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Sample students (delete when going live)
INSERT INTO students (code, full_name, grade) VALUES
 ('STU-1001','Abel Tesfaye','Grade 5'),
 ('STU-1002','Selam Girma','Grade 6');
INSERT INTO guardians (student_id, name, phone, email, channel) VALUES
 (1,'Tesfaye Bekele','+251911200101','tesfaye.b@example.com','both'),
 (2,'Meron Alemu','+251922200102','meron.a@example.com','sms');
