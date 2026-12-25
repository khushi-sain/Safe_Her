CREATE DATABASE IF NOT EXISTS safeher
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE safeher;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password VARCHAR(255) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS places (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  city VARCHAR(150) NOT NULL,
  area VARCHAR(200) NOT NULL,
  place_name VARCHAR(255) NOT NULL,
  latitude DECIMAL(10, 7) NULL,
  longitude DECIMAL(10, 7) NULL,
  PRIMARY KEY (id),
  KEY places_city_place_name (city, place_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  place_id INT UNSIGNED NOT NULL,
  night_safety TINYINT UNSIGNED NOT NULL DEFAULT 0,
  lighting TINYINT UNSIGNED NOT NULL DEFAULT 0,
  crowd_behavior TINYINT UNSIGNED NOT NULL DEFAULT 0,
  security_presence TINYINT UNSIGNED NOT NULL DEFAULT 0,
  transport_safety TINYINT UNSIGNED NOT NULL DEFAULT 0,
  hygiene TINYINT UNSIGNED NOT NULL DEFAULT 0,
  comment TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY reviews_place_created (place_id, created_at),
  KEY reviews_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS legal_applications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  phone VARCHAR(50) NOT NULL,
  email VARCHAR(254) NOT NULL,
  issue_type VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  support_type VARCHAR(150) NOT NULL,
  evidence_path VARCHAR(500) NULL,
  audio_path VARCHAR(500) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Pending',
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY legal_applications_status_submitted (status, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alerts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  latitude DECIMAL(10, 7) NOT NULL,
  longitude DECIMAL(10, 7) NOT NULL,
  review TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
