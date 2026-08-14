CREATE DATABASE IF NOT EXISTS `t_map`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `t_map`;

CREATE TABLE IF NOT EXISTS `admin_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(80) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_admin_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `places` (
  `id` VARCHAR(80) NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'ประวัติศาสตร์ท้องถิ่น',
  `lat` DECIMAL(10,7) NOT NULL,
  `lng` DECIMAL(10,7) NOT NULL,
  `summary` TEXT NULL,
  `content` MEDIUMTEXT NULL,
  `area` VARCHAR(140) NULL,
  `era` VARCHAR(140) NULL,
  `keywords` VARCHAR(240) NULL,
  `source` VARCHAR(120) NOT NULL DEFAULT 'Back office',
  `status` VARCHAR(40) NOT NULL DEFAULT 'published',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_places_status` (`status`),
  KEY `idx_places_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `place_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `place_id` VARCHAR(80) NOT NULL,
  `image_url` TEXT NOT NULL,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_place_images_place` (`place_id`),
  CONSTRAINT `fk_place_images_place`
    FOREIGN KEY (`place_id`) REFERENCES `places` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `admin_users` (`username`, `password_hash`)
VALUES ('admin', '$2y$12$LKFQIJQm3imCxF05XMWeCuT.bBtSxdWcT3qJPtgUIDwgNsnYJkFri')
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);
