-- iRepairShopSystem MySQL Dump
-- Generated: 2026-08-21 06:42:19
-- Import this file via phpMyAdmin

SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET NAMES utf8mb4;

-- Table: appointments
DROP TABLE IF EXISTS `appointments`;
CREATE TABLE `appointments` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`customer_name` TEXT NOT NULL,
`phone` TEXT NOT NULL,
`email` TEXT NULL DEFAULT NULL,
`device_type` TEXT NOT NULL,
`reported_issue` TEXT NOT NULL,
`preferred_date` DATETIME NOT NULL,
`status` VARCHAR(500) NOT NULL DEFAULT 'pending',
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `appointments` (`id`, `customer_name`, `phone`, `email`, `device_type`, `reported_issue`, `preferred_date`, `status`, `created_at`, `updated_at`) VALUES
('1', 'Sarah Connor', '+1 (555) 901-2345', 'sarah.c@example.com', 'iPhone 15 Pro Max', 'Rear glass cracked, needs back glass laser replacement.', '2026-08-16 14:00:46', 'confirmed', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: attachments
DROP TABLE IF EXISTS `attachments`;
CREATE TABLE `attachments` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`attachable_type` TEXT NOT NULL,
`attachable_id` BIGINT NOT NULL,
`type` TEXT NOT NULL,
`file_path` TEXT NOT NULL,
`file_name` TEXT NOT NULL,
`file_size` BIGINT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
`metadata` TEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: audit_logs
DROP TABLE IF EXISTS `audit_logs`;
CREATE TABLE `audit_logs` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`user_id` BIGINT NULL DEFAULT NULL,
`user_name` TEXT NULL DEFAULT NULL,
`action` TEXT NOT NULL,
`module` TEXT NOT NULL,
`description` TEXT NOT NULL,
`ip_address` TEXT NULL DEFAULT NULL,
`user_agent` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `audit_logs` (`id`, `user_id`, `user_name`, `action`, `module`, `description`, `ip_address`, `user_agent`, `created_at`, `updated_at`) VALUES
('1', '1', 'System Admin', 'login', 'Security', 'User logged in successfully', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64)', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', NULL, 'Marcus Vance', 'status_change', 'JobOrders', 'Updated ticket JO-2026-0001 status from Diagnosing to Under Repair', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64)', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', '1', 'System Admin', 'login', 'Security', 'User admin@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:22:34', '2026-08-15 14:22:34'),
('4', '1', 'System Admin', 'logout', 'Security', 'User admin@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:24:29', '2026-08-15 14:24:29'),
('5', NULL, 'Yass', 'login', 'Security', 'User ypasaulan@gmail.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:24:42', '2026-08-15 14:24:42'),
('6', NULL, 'Yass', 'logout', 'Security', 'User ypasaulan@gmail.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:25:58', '2026-08-15 14:25:58'),
('7', NULL, 'Alex Rivera', 'login', 'Security', 'User inventory@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:26:10', '2026-08-15 14:26:10'),
('8', NULL, 'Alex Rivera', 'logout', 'Security', 'User inventory@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:26:48', '2026-08-15 14:26:48'),
('9', NULL, 'Emily Davis', 'login', 'Security', 'User cashier@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:26:54', '2026-08-15 14:26:54'),
('10', NULL, 'Emily Davis', 'logout', 'Security', 'User cashier@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:27:09', '2026-08-15 14:27:09'),
('11', NULL, 'Elena Rostova', 'login', 'Security', 'User manager@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:27:16', '2026-08-15 14:27:16'),
('12', NULL, 'Elena Rostova', 'logout', 'Security', 'User manager@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:27:49', '2026-08-15 14:27:49'),
('13', NULL, 'Alex Rivera', 'login', 'Security', 'User inventory@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:27:58', '2026-08-15 14:27:58'),
('14', NULL, 'Alex Rivera', 'logout', 'Security', 'User inventory@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:28:04', '2026-08-15 14:28:04'),
('15', '1', 'System Admin', 'login', 'Security', 'User admin@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:28:08', '2026-08-15 14:28:08'),
('16', '1', 'System Admin', 'update', 'Users', 'Updated user pasaulan@gmail.com role to inventory_staff', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:29:13', '2026-08-15 14:29:13'),
('17', '1', 'System Admin', 'logout', 'Security', 'User admin@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:29:38', '2026-08-15 14:29:38'),
('18', NULL, 'Yassy', 'login', 'Security', 'User pasaulan@gmail.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:29:50', '2026-08-15 14:29:50'),
('19', NULL, 'Yassy', 'logout', 'Security', 'User pasaulan@gmail.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 14:54:15', '2026-08-15 14:54:15'),
('20', '1', 'System Admin', 'login', 'Security', 'User admin@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:10:38', '2026-08-15 15:10:38'),
('21', '1', 'System Admin', 'logout', 'Security', 'User admin@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:10:59', '2026-08-15 15:10:59'),
('22', NULL, 'Marcus Vance', 'login', 'Security', 'User tech1@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:11:23', '2026-08-15 15:11:23'),
('23', NULL, 'Marcus Vance', 'logout', 'Security', 'User tech1@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:12:08', '2026-08-15 15:12:08'),
('24', '1', 'System Admin', 'login', 'Security', 'User admin@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:16:42', '2026-08-15 15:16:42'),
('25', '1', 'System Admin', 'logout', 'Security', 'User admin@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:17:45', '2026-08-15 15:17:45'),
('26', NULL, 'Marcus Vance', 'login', 'Security', 'User tech1@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:17:49', '2026-08-15 15:17:49'),
('27', NULL, 'Marcus Vance', 'logout', 'Security', 'User tech1@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:19:17', '2026-08-15 15:19:17'),
('28', NULL, 'Emily Davis', 'login', 'Security', 'User cashier@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-15 15:19:21', '2026-08-15 15:19:21'),
('29', '1', 'System Admin', 'login', 'Security', 'User admin@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:02:11', '2026-08-21 02:02:11'),
('30', '1', 'System Admin', 'delete', 'Users', 'Deleted user account inventory@irepair.com (Alex Rivera)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:12:49', '2026-08-21 02:12:49'),
('31', '1', 'System Admin', 'delete', 'Users', 'Deleted user account manager@irepair.com (Elena Rostova)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:12:55', '2026-08-21 02:12:55'),
('32', '1', 'System Admin', 'delete', 'Users', 'Deleted user account cashier@irepair.com (Emily Davis)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:13:02', '2026-08-21 02:13:02'),
('33', '1', 'System Admin', 'delete', 'Users', 'Deleted user account tech2@irepair.com (Sarah Lin)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:13:06', '2026-08-21 02:13:06'),
('34', '1', 'System Admin', 'delete', 'Users', 'Deleted user account tech1@irepair.com (Marcus Vance)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:13:10', '2026-08-21 02:13:10'),
('35', '1', 'System Admin', 'delete', 'Users', 'Deleted user account ypasaulan@gmail.com (Yass)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:13:14', '2026-08-21 02:13:14'),
('36', '1', 'System Admin', 'delete', 'Users', 'Deleted user account pasaulan@gmail.com (Yassy)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:13:20', '2026-08-21 02:13:20'),
('37', '1', 'System Admin', 'logout', 'Security', 'User admin@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:13:28', '2026-08-21 02:13:28'),
('38', '1', 'System Admin', 'login', 'Security', 'User admin@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:16:07', '2026-08-21 02:16:07'),
('39', '1', 'System Admin', 'create', 'Users', 'Created user pasaulan@gmail.com with role cashier', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:17:01', '2026-08-21 02:17:01'),
('40', '1', 'System Admin', 'create', 'Users', 'Created user kaiden@gmai.com with role admin', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:17:59', '2026-08-21 02:17:59'),
('41', '1', 'System Admin', 'delete', 'Users', 'Deleted user account kaiden@gmai.com (Yasser)', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:18:18', '2026-08-21 02:18:18'),
('42', '1', 'System Admin', 'create', 'Users', 'Created user yasser@gmail.com with role technician', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:19:05', '2026-08-21 02:19:05'),
('43', '1', 'System Admin', 'create', 'Users', 'Created user yazid@gmail.com with role admin', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:19:47', '2026-08-21 02:19:47'),
('44', '1', 'System Admin', 'logout', 'Security', 'User admin@irepair.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:20:06', '2026-08-21 02:20:06'),
('45', '9', 'Yassy', 'login', 'Security', 'User pasaulan@gmail.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:20:24', '2026-08-21 02:20:24'),
('46', '9', 'Yassy', 'status_change', 'JobOrders', 'Updated ticket #JO-2026-0002 status to Received', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:23:00', '2026-08-21 02:23:00'),
('47', '9', 'Yassy', 'logout', 'Security', 'User pasaulan@gmail.com logged out', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 02:23:47', '2026-08-21 02:23:47'),
('48', '1', 'System Admin', 'login', 'Security', 'User admin@irepair.com logged in', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 04:58:00', '2026-08-21 04:58:00'),
('49', NULL, 'John Doe', 'approval_response', 'JobOrders', 'Customer approved request ''FPC Display Connector Micro-soldering Repair'' for Ticket #JO-2026-0001', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', '2026-08-21 04:58:42', '2026-08-21 04:58:42');

-- Table: backups
DROP TABLE IF EXISTS `backups`;
CREATE TABLE `backups` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`filename` TEXT NOT NULL,
`file_path` TEXT NOT NULL,
`file_size` BIGINT NOT NULL DEFAULT '0',
`type` VARCHAR(500) NOT NULL DEFAULT 'manual',
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: cache
DROP TABLE IF EXISTS `cache`;
CREATE TABLE `cache` (
  `key` BIGINT NOT NULL AUTO_INCREMENT,
`value` TEXT NOT NULL,
`expiration` BIGINT NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `cache` (`key`, `value`, `expiration`) VALUES
('irepairshopsystem-cache-spatie.permission.cache', 'a:3:{s:5:"alias";a:4:{s:1:"a";s:2:"id";s:1:"b";s:4:"name";s:1:"c";s:10:"guard_name";s:1:"r";s:5:"roles";}s:11:"permissions";a:43:{i:0;a:4:{s:1:"a";i:1;s:1:"b";s:18:"dashboard.view.own";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:3;}}i:1;a:4:{s:1:"a";i:2;s:1:"b";s:18:"dashboard.view.all";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:2;a:4:{s:1:"a";i:3;s:1:"b";s:24:"dashboard.view.inventory";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:4;}}i:3;a:4:{s:1:"a";i:4;s:1:"b";s:20:"dashboard.view.sales";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:4;a:4:{s:1:"a";i:5;s:1:"b";s:14:"customers.view";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:5;a:4:{s:1:"a";i:6;s:1:"b";s:21:"customers.view.scoped";s:1:"c";s:3:"web";s:1:"r";a:3:{i:0;i:2;i:1;i:3;i:2;i:5;}}i:6;a:4:{s:1:"a";i:7;s:1:"b";s:16:"customers.manage";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:7;a:4:{s:1:"a";i:8;s:1:"b";s:14:"devices.create";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:8;a:4:{s:1:"a";i:9;s:1:"b";s:16:"repairs.view.own";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:3;}}i:9;a:4:{s:1:"a";i:10;s:1:"b";s:19:"repairs.view.status";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:10;a:4:{s:1:"a";i:11;s:1:"b";s:14:"repairs.manage";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:3;}}i:11;a:4:{s:1:"a";i:12;s:1:"b";s:14:"repairs.assign";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:12;a:4:{s:1:"a";i:13;s:1:"b";s:16:"diagnosis.manage";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:3;}}i:13;a:4:{s:1:"a";i:14;s:1:"b";s:22:"estimation.manage.full";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:14;a:4:{s:1:"a";i:15;s:1:"b";s:25:"estimation.manage.limited";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:3;}}i:15;a:4:{s:1:"a";i:16;s:1:"b";s:15:"estimation.view";s:1:"c";s:3:"web";s:1:"r";a:3:{i:0;i:2;i:1;i:3;i:2;i:5;}}i:16;a:4:{s:1:"a";i:17;s:1:"b";s:20:"technicians.view.own";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:3;}}i:17;a:4:{s:1:"a";i:18;s:1:"b";s:29:"technicians.view.availability";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:18;a:4:{s:1:"a";i:19;s:1:"b";s:28:"technicians.view.assignments";s:1:"c";s:3:"web";s:1:"r";a:3:{i:0;i:2;i:1;i:3;i:2;i:5;}}i:19;a:4:{s:1:"a";i:20;s:1:"b";s:18:"technicians.manage";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:20;a:4:{s:1:"a";i:21;s:1:"b";s:11:"jobs.create";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:21;a:4:{s:1:"a";i:22;s:1:"b";s:16:"jobs.manage.full";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:22;a:4:{s:1:"a";i:23;s:1:"b";s:15:"invoices.manage";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:23;a:4:{s:1:"a";i:24;s:1:"b";s:14:"inventory.view";s:1:"c";s:3:"web";s:1:"r";a:3:{i:0;i:2;i:1;i:3;i:2;i:4;}}i:24;a:4:{s:1:"a";i:25;s:1:"b";s:20:"parts.catalog.manage";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:4;}}i:25;a:4:{s:1:"a";i:26;s:1:"b";s:18:"parts.usage.create";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:3;}}i:26;a:4:{s:1:"a";i:27;s:1:"b";s:16:"parts.usage.view";s:1:"c";s:3:"web";s:1:"r";a:3:{i:0;i:2;i:1;i:3;i:2;i:4;}}i:27;a:4:{s:1:"a";i:28;s:1:"b";s:16:"suppliers.manage";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:4;}}i:28;a:4:{s:1:"a";i:29;s:1:"b";s:14:"suppliers.view";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:4;}}i:29;a:4:{s:1:"a";i:30;s:1:"b";s:15:"warranty.manage";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:30;a:4:{s:1:"a";i:31;s:1:"b";s:14:"warranty.claim";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:31;a:4:{s:1:"a";i:32;s:1:"b";s:13:"warranty.view";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:32;a:4:{s:1:"a";i:33;s:1:"b";s:20:"warranty.view.scoped";s:1:"c";s:3:"web";s:1:"r";a:3:{i:0;i:2;i:1;i:3;i:2;i:5;}}i:33;a:4:{s:1:"a";i:34;s:1:"b";s:31:"notifications.trigger.inventory";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:4;}}i:34;a:4:{s:1:"a";i:35;s:1:"b";s:30:"notifications.trigger.customer";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:35;a:4:{s:1:"a";i:36;s:1:"b";s:16:"reports.view.own";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:3;}}i:36;a:4:{s:1:"a";i:37;s:1:"b";s:22:"reports.view.financial";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:37;a:4:{s:1:"a";i:38;s:1:"b";s:22:"reports.view.inventory";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:4;}}i:38;a:4:{s:1:"a";i:39;s:1:"b";s:18:"reports.view.sales";s:1:"c";s:3:"web";s:1:"r";a:2:{i:0;i:2;i:1;i:5;}}i:39;a:3:{s:1:"a";i:40;s:1:"b";s:17:"users.manage.full";s:1:"c";s:3:"web";}i:40;a:4:{s:1:"a";i:41;s:1:"b";s:20:"users.manage.limited";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:41;a:4:{s:1:"a";i:42;s:1:"b";s:10:"audit.view";s:1:"c";s:3:"web";s:1:"r";a:1:{i:0;i:2;}}i:42;a:3:{s:1:"a";i:43;s:1:"b";s:13:"backup.manage";s:1:"c";s:3:"web";}}s:5:"roles";a:4:{i:0;a:3:{s:1:"a";i:3;s:1:"b";s:10:"technician";s:1:"c";s:3:"web";}i:1;a:3:{s:1:"a";i:2;s:1:"b";s:12:"shop_manager";s:1:"c";s:3:"web";}i:2;a:3:{s:1:"a";i:4;s:1:"b";s:15:"inventory_staff";s:1:"c";s:3:"web";}i:3;a:3:{s:1:"a";i:5;s:1:"b";s:7:"cashier";s:1:"c";s:3:"web";}}}', '1787364132');

-- Table: cache_locks
DROP TABLE IF EXISTS `cache_locks`;
CREATE TABLE `cache_locks` (
  `key` BIGINT NOT NULL AUTO_INCREMENT,
`owner` TEXT NOT NULL,
`expiration` BIGINT NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: customers
DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`customer_code` TEXT NOT NULL,
`name` TEXT NOT NULL,
`email` TEXT NULL DEFAULT NULL,
`phone` TEXT NOT NULL,
`address` TEXT NULL DEFAULT NULL,
`notes` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `customers` (`id`, `customer_code`, `name`, `email`, `phone`, `address`, `notes`, `created_at`, `updated_at`) VALUES
('1', 'CUST-1001', 'John Doe', 'john.doe@example.com', '+1 (555) 234-5678', '742 Evergreen Terrace, Springfield', 'VIP Customer - Frequent phone repairs', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', 'CUST-1002', 'Alice Smith', 'alice.smith@example.com', '+1 (555) 345-6789', '1048 Ocean Drive, Miami, FL', NULL, '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', 'CUST-1003', 'Robert Johnson', 'rjohnson@example.com', '+1 (555) 456-7890', '302 Sunset Blvd, Los Angeles, CA', NULL, '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('4', 'CUST-1004', 'Clara Oswald', 'clara.o@example.com', '+1 (555) 567-8901', '15 Baker Street, London, UK', NULL, '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: devices
DROP TABLE IF EXISTS `devices`;
CREATE TABLE `devices` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`customer_id` BIGINT NOT NULL,
`device_type` TEXT NOT NULL,
`brand` TEXT NOT NULL,
`model` TEXT NOT NULL,
`serial_number` TEXT NULL DEFAULT NULL,
`color` TEXT NULL DEFAULT NULL,
`passcode_pattern` TEXT NULL DEFAULT NULL,
`notes` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `devices` (`id`, `customer_id`, `device_type`, `brand`, `model`, `serial_number`, `color`, `passcode_pattern`, `notes`, `created_at`, `updated_at`) VALUES
('1', '1', 'Mobile', 'Apple', 'iPhone 14 Pro', 'DNPGX9910L', 'Deep Purple', '123456', 'Cracked screen from fall, touch unresponsive', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', '2', 'Laptop', 'Apple', 'MacBook Pro 16" M1 Max', 'C02G4112MD', 'Space Gray', 'macbook2026', 'Liquid spill near keyboard. No power.', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', '3', 'Mobile', 'Samsung', 'Galaxy S23 Ultra', 'RF8N3001XX', 'Phantom Black', 'Pattern L-shape', 'Battery drains within 2 hours.', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('4', '4', 'Laptop', 'Lenovo', 'ThinkPad X1 Carbon Gen 10', 'PF2990AX', 'Black', 'thinkpad99', 'Sluggish system, requests 1TB NVMe SSD storage upgrade', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: diagnoses
DROP TABLE IF EXISTS `diagnoses`;
CREATE TABLE `diagnoses` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`job_order_id` BIGINT NOT NULL,
`technician_id` BIGINT NULL DEFAULT NULL,
`checklist` TEXT NULL DEFAULT NULL,
`identified_issues` TEXT NULL DEFAULT NULL,
`recommended_repairs` TEXT NULL DEFAULT NULL,
`estimated_cost` DECIMAL(15,2) NOT NULL DEFAULT '0',
`technician_remarks` TEXT NULL DEFAULT NULL,
`ai_suggestions` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `diagnoses` (`id`, `job_order_id`, `technician_id`, `checklist`, `identified_issues`, `recommended_repairs`, `estimated_cost`, `technician_remarks`, `ai_suggestions`, `created_at`, `updated_at`) VALUES
('1', '1', NULL, '{"power":"Pass","display":"Fail (Shattered)","touch":"Fail","cameras":"Pass","wifi":"Pass","speaker":"Pass","mic":"Pass","ports":"Pass"}', 'Shattered OLED screen and faulty touch digitizer.', 'Full OEM OLED display assembly replacement.', '264.99', 'Frame is straight with no corner dents. Safe for screen drop-in.', '{"diagnosis":"Display Assembly Failure","confidence":0.96,"recommended_actions":["Replace front screen with OEM OLED panel","Calibrate TrueTone sensor","Apply new IP68 waterproof display seal"],"estimated_time_hours":1.5,"suggested_parts":["DISP-IP14P-OLED"]}', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: failed_jobs
DROP TABLE IF EXISTS `failed_jobs`;
CREATE TABLE `failed_jobs` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`uuid` TEXT NOT NULL,
`connection` TEXT NOT NULL,
`queue` TEXT NOT NULL,
`payload` TEXT NOT NULL,
`exception` TEXT NOT NULL,
`failed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: invoice_items
DROP TABLE IF EXISTS `invoice_items`;
CREATE TABLE `invoice_items` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`invoice_id` BIGINT NOT NULL,
`item_type` TEXT NOT NULL,
`description` TEXT NOT NULL,
`quantity` BIGINT NOT NULL DEFAULT '1',
`unit_price` DECIMAL(15,2) NOT NULL,
`total_price` DECIMAL(15,2) NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `invoice_items` (`id`, `invoice_id`, `item_type`, `description`, `quantity`, `unit_price`, `total_price`, `created_at`, `updated_at`) VALUES
('1', '1', 'labor', 'Logic Board Ultrasonic Clean & Micro-soldering', '1', '120', '120', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', '1', 'part', 'MacBook Pro 16" Liquid Retina Assembly', '1', '380', '380', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', '1', 'fee', 'Diagnostic & Rush Fee', '1', '20', '20', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: invoices
DROP TABLE IF EXISTS `invoices`;
CREATE TABLE `invoices` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`invoice_number` TEXT NOT NULL,
`job_order_id` BIGINT NOT NULL,
`customer_id` BIGINT NOT NULL,
`issue_date` DATE NOT NULL,
`due_date` DATE NULL DEFAULT NULL,
`subtotal` DECIMAL(15,2) NOT NULL DEFAULT '0',
`tax_amount` DECIMAL(15,2) NOT NULL DEFAULT '0',
`discount_amount` DECIMAL(15,2) NOT NULL DEFAULT '0',
`total_amount` DECIMAL(15,2) NOT NULL DEFAULT '0',
`paid_amount` DECIMAL(15,2) NOT NULL DEFAULT '0',
`payment_status` VARCHAR(500) NOT NULL DEFAULT 'unpaid',
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `invoices` (`id`, `invoice_number`, `job_order_id`, `customer_id`, `issue_date`, `due_date`, `subtotal`, `tax_amount`, `discount_amount`, `total_amount`, `paid_amount`, `payment_status`, `created_at`, `updated_at`) VALUES
('1', 'INV-2026-0002', '2', '2', '2026-08-15 14:21:46', '2026-08-22 14:21:46', '520', '0', '20', '500', '500', 'paid', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: job_batches
DROP TABLE IF EXISTS `job_batches`;
CREATE TABLE `job_batches` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`name` TEXT NOT NULL,
`total_jobs` BIGINT NOT NULL,
`pending_jobs` BIGINT NOT NULL,
`failed_jobs` BIGINT NOT NULL,
`failed_job_ids` TEXT NOT NULL,
`options` TEXT NULL DEFAULT NULL,
`cancelled_at` BIGINT NULL DEFAULT NULL,
`created_at` BIGINT NOT NULL,
`finished_at` BIGINT NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: job_order_parts
DROP TABLE IF EXISTS `job_order_parts`;
CREATE TABLE `job_order_parts` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`job_order_id` BIGINT NOT NULL,
`part_id` BIGINT NOT NULL,
`quantity` BIGINT NOT NULL DEFAULT '1',
`unit_price` DECIMAL(15,2) NOT NULL,
`total_price` DECIMAL(15,2) NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `job_order_parts` (`id`, `job_order_id`, `part_id`, `quantity`, `unit_price`, `total_price`, `created_at`, `updated_at`) VALUES
('1', '1', '1', '1', '199.99', '199.99', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: job_order_status_histories
DROP TABLE IF EXISTS `job_order_status_histories`;
CREATE TABLE `job_order_status_histories` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`job_order_id` BIGINT NOT NULL,
`user_id` BIGINT NULL DEFAULT NULL,
`status_from` TEXT NULL DEFAULT NULL,
`status_to` TEXT NOT NULL,
`remarks` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `job_order_status_histories` (`id`, `job_order_id`, `user_id`, `status_from`, `status_to`, `remarks`, `created_at`, `updated_at`) VALUES
('1', '1', '1', NULL, 'Received', 'Intake registered', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', '1', NULL, 'Received', 'Diagnosing', 'Visual inspection complete', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', '1', NULL, 'Diagnosing', 'Under Repair', 'Part reserved. Assembly underway.', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('4', '2', '1', NULL, 'Received', 'Intake registered', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('5', '2', NULL, 'Received', 'Diagnosing', 'Microscope inspection', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('6', '2', NULL, 'Diagnosing', 'Under Repair', 'Cleaning corroded ICs', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('7', '2', NULL, 'Under Repair', 'Testing', 'Stress test passed', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('8', '2', NULL, 'Testing', 'Ready for Pickup', 'SMS notification sent to customer', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('9', '2', '9', 'Ready for Pickup', 'Received', 'Status updated to Received', '2026-08-21 02:23:00', '2026-08-21 02:23:00');

-- Table: job_orders
DROP TABLE IF EXISTS `job_orders`;
CREATE TABLE `job_orders` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`ticket_number` TEXT NOT NULL,
`customer_id` BIGINT NOT NULL,
`device_id` BIGINT NOT NULL,
`technician_id` BIGINT NULL DEFAULT NULL,
`status` VARCHAR(500) NOT NULL DEFAULT 'Received',
`priority` VARCHAR(500) NOT NULL DEFAULT 'Normal',
`reported_issue` TEXT NOT NULL,
`estimated_completion_date` DATE NULL DEFAULT NULL,
`labor_cost` DECIMAL(15,2) NOT NULL DEFAULT '0',
`parts_cost` DECIMAL(15,2) NOT NULL DEFAULT '0',
`service_fee` DECIMAL(15,2) NOT NULL DEFAULT '0',
`discount_type` VARCHAR(500) NOT NULL DEFAULT 'fixed',
`discount_value` DECIMAL(15,2) NOT NULL DEFAULT '0',
`total_cost` DECIMAL(15,2) NOT NULL DEFAULT '0',
`customer_notes` TEXT NULL DEFAULT NULL,
`internal_notes` TEXT NULL DEFAULT NULL,
`qr_code` TEXT NULL DEFAULT NULL,
`released_at` DATETIME NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
`current_percentage` BIGINT NOT NULL DEFAULT '0',
`tracking_token` TEXT NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `job_orders` (`id`, `ticket_number`, `customer_id`, `device_id`, `technician_id`, `status`, `priority`, `reported_issue`, `estimated_completion_date`, `labor_cost`, `parts_cost`, `service_fee`, `discount_type`, `discount_value`, `total_cost`, `customer_notes`, `internal_notes`, `qr_code`, `released_at`, `created_at`, `updated_at`, `current_percentage`, `tracking_token`) VALUES
('1', 'JO-2026-0001', '1', '1', NULL, 'Under Repair', 'High', 'Shattered front glass screen, touch digitizer glitching', '2026-08-17 00:00:00', '50', '199.99', '50', 'percentage', '10', '269.991', 'Customer requested TrueTone data transfer to new OLED screen', 'Original display adhesive cleaned. Tested replacement OLED panel.', 'JO-2026-0001', NULL, '2026-08-15 14:21:46', '2026-08-21 04:58:42', '60', '9c93f49d-3dae-44cb-8a44-162047d01d54'),
('2', 'JO-2026-0002', '2', '2', NULL, 'Received', 'Urgent', 'Liquid spill near keyboard. No power on attempt.', '2026-08-15 14:21:46', '120', '380', '20', 'fixed', '20', '500', 'Please save documents on desktop if possible.', 'Ultrasonic board cleaning performed. Corrosion around USB-C power rail fixed.', 'JO-2026-0002', NULL, '2026-08-15 14:21:46', '2026-08-21 02:23:00', '0', 'fefe5771-2e5f-4075-81ce-a3dc7f53d287'),
('3', 'JO-2026-0003', '3', '3', NULL, 'Diagnosing', 'Normal', 'Battery drains within 2 hours and device gets extremely hot during charging', '2026-08-17 14:21:46', '30', '0', '10', 'fixed', '0', '40', NULL, 'Current draw testing on power supply.', 'JO-2026-0003', NULL, '2026-08-15 14:21:46', '2026-08-15 14:21:46', '0', '7a8e5c45-5093-40da-9470-5c5356f7ce34'),
('4', 'JO-2026-0004', '4', '4', NULL, 'Released', 'Normal', 'SSD Upgrade to 1TB NVMe + OS Reinstallation', '2026-08-12 14:21:46', '45', '89.99', '0', 'fixed', '0', '134.99', 'Customer requested dual-boot configuration.', 'Crucial 1TB SSD installed. Benchmarked at 4800MB/s.', 'JO-2026-0004', '2026-08-13 14:21:46', '2026-08-15 14:21:46', '2026-08-15 14:21:46', '0', '023cad8c-892b-4756-a719-0f9cf1be74c7');

-- Table: jobs
DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`queue` TEXT NOT NULL,
`payload` TEXT NOT NULL,
`attempts` BIGINT NOT NULL,
`reserved_at` BIGINT NULL DEFAULT NULL,
`available_at` BIGINT NOT NULL,
`created_at` BIGINT NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: migrations
DROP TABLE IF EXISTS `migrations`;
CREATE TABLE `migrations` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`migration` TEXT NOT NULL,
`batch` BIGINT NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
('1', '0001_01_01_000000_create_users_table', '1'),
('2', '0001_01_01_000001_create_cache_table', '1'),
('3', '0001_01_01_000002_create_jobs_table', '1'),
('4', '2026_08_02_221331_create_permission_tables', '1'),
('5', '2026_08_02_230000_create_repair_shop_tables', '1'),
('6', '2026_08_03_000000_create_live_repair_tracker_tables', '1'),
('7', '2026_08_04_000000_create_photo_comments_table', '1'),
('8', '2026_08_07_142457_add_metadata_to_attachments_table', '1');

-- Table: model_has_permissions
DROP TABLE IF EXISTS `model_has_permissions`;
CREATE TABLE `model_has_permissions` (
`permission_id` BIGINT NOT NULL,
`model_type` TEXT NOT NULL,
`model_id` BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: model_has_roles
DROP TABLE IF EXISTS `model_has_roles`;
CREATE TABLE `model_has_roles` (
`role_id` BIGINT NOT NULL,
`model_type` TEXT NOT NULL,
`model_id` BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `model_has_roles` (`role_id`, `model_type`, `model_id`) VALUES
('1', 'App\Models\User', '1'),
('5', 'App\Models\User', '9'),
('3', 'App\Models\User', '11'),
('1', 'App\Models\User', '12');

-- Table: notifications_log
DROP TABLE IF EXISTS `notifications_log`;
CREATE TABLE `notifications_log` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`type` TEXT NOT NULL,
`recipient` TEXT NOT NULL,
`subject` TEXT NULL DEFAULT NULL,
`message` TEXT NOT NULL,
`status` VARCHAR(500) NOT NULL DEFAULT 'sent',
`triggered_by` TEXT NULL DEFAULT NULL,
`reference_type` TEXT NULL DEFAULT NULL,
`reference_id` BIGINT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `notifications_log` (`id`, `type`, `recipient`, `subject`, `message`, `status`, `triggered_by`, `reference_type`, `reference_id`, `created_at`, `updated_at`) VALUES
('1', 'SMS', '+1 (555) 345-6789', 'Repair Ready', 'Your MacBook Pro (Ticket #JO-2026-0002) is ready for pickup at iRepairShop! Total balance: ₱500.00.', 'sent', 'Status Change', 'JobOrder', '2', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', 'SMS', '+1 (555) 345-6789', 'Status Alert: Received', 'iRepairShop Alert: Ticket #JO-2026-0002 status updated to [Received].', 'sent', 'Status Change', 'JobOrder', '2', '2026-08-21 02:23:00', '2026-08-21 02:23:00'),
('3', 'Email', 'staff@irepair.com', 'Customer Responded: Approval Request approved', 'Customer John Doe has approved approval request ''FPC Display Connector Micro-soldering Repair'' for Ticket #JO-2026-0001.', 'sent', 'Customer Approval Response', 'JobOrder', '1', '2026-08-21 04:58:42', '2026-08-21 04:58:42');

-- Table: part_categories
DROP TABLE IF EXISTS `part_categories`;
CREATE TABLE `part_categories` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`name` TEXT NOT NULL,
`slug` TEXT NOT NULL,
`description` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `part_categories` (`id`, `name`, `slug`, `description`, `created_at`, `updated_at`) VALUES
('1', 'Displays & Glass', 'displays-glass', 'OLED, LCD, and Touchscreen panels', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', 'Batteries', 'batteries', 'OEM and High-Capacity battery replacements', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', 'Charging & Power', 'charging-power', 'USB-C, Lightning ports, and power ICs', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('4', 'Logic Boards & Microchips', 'logic-boards', 'Connectors, capacitors, power ICs', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('5', 'RAM & Storage SSD', 'storage-ram', 'NVMe SSDs, Memory modules', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('6', 'Housing & Cameras', 'housing-cameras', 'Rear glass, camera modules, chassis', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: parts
DROP TABLE IF EXISTS `parts`;
CREATE TABLE `parts` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`category_id` BIGINT NULL DEFAULT NULL,
`supplier_id` BIGINT NULL DEFAULT NULL,
`sku` TEXT NOT NULL,
`barcode` TEXT NOT NULL,
`name` TEXT NOT NULL,
`description` TEXT NULL DEFAULT NULL,
`cost_price` DECIMAL(15,2) NOT NULL DEFAULT '0',
`selling_price` DECIMAL(15,2) NOT NULL DEFAULT '0',
`stock_quantity` BIGINT NOT NULL DEFAULT '0',
`reorder_level` BIGINT NOT NULL DEFAULT '5',
`location_rack` TEXT NULL DEFAULT NULL,
`compatible_models` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `parts` (`id`, `category_id`, `supplier_id`, `sku`, `barcode`, `name`, `description`, `cost_price`, `selling_price`, `stock_quantity`, `reorder_level`, `location_rack`, `compatible_models`, `created_at`, `updated_at`) VALUES
('1', '1', '3', 'DISP-IP14P-OLED', '890123450001', 'iPhone 14 Pro OLED Display Assembly (OEM Grade)', 'Original quality Super Retina XDR OLED screen assembly with TrueTone chip.', '110', '199.99', '14', '5', 'Shelf A-1', 'iPhone 14 Pro', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', '2', '1', 'BATT-IP13-OEM', '890123450002', 'iPhone 13 High-Capacity Battery (3240mAh)', 'Zero-cycle battery replacement with adhesive kit.', '18.5', '49.99', '22', '8', 'Shelf B-2', 'iPhone 13', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', '1', '3', 'DISP-MBP16-M1', '890123450003', 'MacBook Pro 16" M1 Max Liquid Retina XDR Display (Space Gray)', 'Complete top assembly panel in Space Gray.', '380', '650', '3', '4', 'Shelf A-4', 'MacBook Pro 16" A2485', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('4', '2', '1', 'BATT-MBP13-A1708', '890123450004', 'MacBook Pro 13" A1708/A1706 Replacement Battery', 'OEM A1819 Li-ion battery pack with removal tools.', '42', '99', '2', '5', 'Shelf B-1', 'MacBook Pro 13" 2016-2017', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('5', '3', '2', 'PORT-SGS23-USBC', '890123450005', 'Samsung Galaxy S23 USB-C Charging Port Board', 'Flex cable assembly with microphone and cellular antenna port.', '12', '34.99', '18', '5', 'Shelf C-1', 'Samsung Galaxy S23 (SM-S911B)', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('6', '1', '3', 'DISP-SGS23U-AMOL', '890123450006', 'Samsung Galaxy S23 Ultra Dynamic AMOLED 2X Display (Black Frame)', 'Full curved display with digitizer and aluminum side frame.', '185', '299', '7', '3', 'Shelf A-2', 'Samsung Galaxy S23 Ultra', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('7', '5', '2', 'SSD-NVME-1TB', '890123450007', 'Crucial P3 1TB PCIe 4.0 NVMe M.2 SSD', 'High-performance laptop upgrade storage drive (Read up to 5000MB/s).', '55', '89.99', '10', '4', 'Shelf D-3', 'Universal M.2 NVMe Laptops', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('8', '6', '1', 'CAM-IP13P-REAR', '890123450008', 'iPhone 13 Pro Triple Rear Camera Module', 'Original replacement rear camera unit with OIS stabilization.', '68', '129.99', '1', '3', 'Shelf E-1', 'iPhone 13 Pro / 13 Pro Max', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: password_reset_tokens
DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE `password_reset_tokens` (
  `email` BIGINT NOT NULL AUTO_INCREMENT,
`token` TEXT NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: payments
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`payment_number` TEXT NOT NULL,
`invoice_id` BIGINT NOT NULL,
`amount` DECIMAL(15,2) NOT NULL,
`payment_method` TEXT NOT NULL,
`payment_date` DATETIME NOT NULL,
`reference_number` TEXT NULL DEFAULT NULL,
`user_id` BIGINT NULL DEFAULT NULL,
`notes` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `payments` (`id`, `payment_number`, `invoice_id`, `amount`, `payment_method`, `payment_date`, `reference_number`, `user_id`, `notes`, `created_at`, `updated_at`) VALUES
('1', 'PAY-2026-0001', '1', '500', 'Credit Card', '2026-08-15 14:21:46', 'TXN-99882211', NULL, 'Paid in full via Visa card', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: permissions
DROP TABLE IF EXISTS `permissions`;
CREATE TABLE `permissions` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`name` TEXT NOT NULL,
`guard_name` TEXT NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `permissions` (`id`, `name`, `guard_name`, `created_at`, `updated_at`) VALUES
('1', 'dashboard.view.own', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('2', 'dashboard.view.all', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('3', 'dashboard.view.inventory', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('4', 'dashboard.view.sales', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('5', 'customers.view', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('6', 'customers.view.scoped', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('7', 'customers.manage', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('8', 'devices.create', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('9', 'repairs.view.own', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('10', 'repairs.view.status', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('11', 'repairs.manage', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('12', 'repairs.assign', 'web', '2026-08-15 14:21:44', '2026-08-15 14:21:44'),
('13', 'diagnosis.manage', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('14', 'estimation.manage.full', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('15', 'estimation.manage.limited', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('16', 'estimation.view', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('17', 'technicians.view.own', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('18', 'technicians.view.availability', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('19', 'technicians.view.assignments', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('20', 'technicians.manage', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('21', 'jobs.create', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('22', 'jobs.manage.full', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('23', 'invoices.manage', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('24', 'inventory.view', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('25', 'parts.catalog.manage', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('26', 'parts.usage.create', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('27', 'parts.usage.view', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('28', 'suppliers.manage', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('29', 'suppliers.view', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('30', 'warranty.manage', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('31', 'warranty.claim', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('32', 'warranty.view', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('33', 'warranty.view.scoped', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('34', 'notifications.trigger.inventory', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('35', 'notifications.trigger.customer', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('36', 'reports.view.own', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('37', 'reports.view.financial', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('38', 'reports.view.inventory', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('39', 'reports.view.sales', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('40', 'users.manage.full', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('41', 'users.manage.limited', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('42', 'audit.view', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('43', 'backup.manage', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45');

-- Table: photo_comments
DROP TABLE IF EXISTS `photo_comments`;
CREATE TABLE `photo_comments` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`job_order_id` BIGINT NOT NULL,
`photo_type` TEXT NOT NULL,
`photo_id` BIGINT NOT NULL,
`parent_id` BIGINT NULL DEFAULT NULL,
`user_id` BIGINT NULL DEFAULT NULL,
`author_name` TEXT NOT NULL,
`author_type` VARCHAR(500) NOT NULL DEFAULT 'customer',
`comment` TEXT NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: purchase_order_items
DROP TABLE IF EXISTS `purchase_order_items`;
CREATE TABLE `purchase_order_items` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`purchase_order_id` BIGINT NOT NULL,
`part_id` BIGINT NOT NULL,
`quantity` BIGINT NOT NULL,
`unit_cost` DECIMAL(15,2) NOT NULL,
`total_cost` DECIMAL(15,2) NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: purchase_orders
DROP TABLE IF EXISTS `purchase_orders`;
CREATE TABLE `purchase_orders` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`po_number` TEXT NOT NULL,
`supplier_id` BIGINT NOT NULL,
`status` VARCHAR(500) NOT NULL DEFAULT 'pending',
`total_amount` DECIMAL(15,2) NOT NULL DEFAULT '0',
`expected_date` DATE NULL DEFAULT NULL,
`notes` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: repair_approval_requests
DROP TABLE IF EXISTS `repair_approval_requests`;
CREATE TABLE `repair_approval_requests` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`job_order_id` BIGINT NOT NULL,
`repair_progress_update_id` BIGINT NULL DEFAULT NULL,
`requested_by` BIGINT NULL DEFAULT NULL,
`title` TEXT NOT NULL,
`description` TEXT NOT NULL,
`additional_cost` DECIMAL(15,2) NULL DEFAULT NULL,
`additional_time_days` BIGINT NULL DEFAULT NULL,
`status` VARCHAR(500) NOT NULL DEFAULT 'pending',
`responded_at` DATETIME NULL DEFAULT NULL,
`response_note` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `repair_approval_requests` (`id`, `job_order_id`, `repair_progress_update_id`, `requested_by`, `title`, `description`, `additional_cost`, `additional_time_days`, `status`, `responded_at`, `response_note`, `created_at`, `updated_at`) VALUES
('1', '1', '2', NULL, 'FPC Display Connector Micro-soldering Repair', 'Found minor pin corrosion on motherboard display connector FPC socket. Recommended micro-soldering cleanup to prevent display flickering.', '35', '1', 'approved', '2026-08-21 04:58:42', NULL, '2026-08-15 14:21:46', '2026-08-21 04:58:42');

-- Table: repair_progress_photos
DROP TABLE IF EXISTS `repair_progress_photos`;
CREATE TABLE `repair_progress_photos` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`repair_progress_update_id` BIGINT NOT NULL,
`file_path` TEXT NOT NULL,
`thumbnail_path` TEXT NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: repair_progress_updates
DROP TABLE IF EXISTS `repair_progress_updates`;
CREATE TABLE `repair_progress_updates` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`job_order_id` BIGINT NOT NULL,
`posted_by` BIGINT NULL DEFAULT NULL,
`pipeline_stage` TEXT NOT NULL,
`percentage` BIGINT NOT NULL,
`description` TEXT NOT NULL,
`is_customer_visible` BIGINT NOT NULL DEFAULT '1',
`is_rework` BIGINT NOT NULL DEFAULT '0',
`rework_reason` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `repair_progress_updates` (`id`, `job_order_id`, `posted_by`, `pipeline_stage`, `percentage`, `description`, `is_customer_visible`, `is_rework`, `rework_reason`, `created_at`, `updated_at`) VALUES
('1', '1', NULL, 'Diagnosing', '20', 'Initial device teardown complete. Screen removed and TrueTone sensor read.', '1', '0', NULL, '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', '1', NULL, 'Under Repair', '60', 'OEM Display panel mounted. Additional corroded display FPC connector discovered during teardown.', '1', '0', NULL, '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: role_has_permissions
DROP TABLE IF EXISTS `role_has_permissions`;
CREATE TABLE `role_has_permissions` (
`permission_id` BIGINT NOT NULL,
`role_id` BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `role_has_permissions` (`permission_id`, `role_id`) VALUES
('2', '2'),
('3', '2'),
('4', '2'),
('5', '2'),
('6', '2'),
('7', '2'),
('8', '2'),
('9', '2'),
('10', '2'),
('11', '2'),
('12', '2'),
('13', '2'),
('14', '2'),
('16', '2'),
('17', '2'),
('18', '2'),
('19', '2'),
('20', '2'),
('21', '2'),
('22', '2'),
('23', '2'),
('24', '2'),
('25', '2'),
('26', '2'),
('27', '2'),
('29', '2'),
('30', '2'),
('31', '2'),
('32', '2'),
('33', '2'),
('34', '2'),
('35', '2'),
('36', '2'),
('37', '2'),
('38', '2'),
('39', '2'),
('41', '2'),
('42', '2'),
('1', '3'),
('6', '3'),
('24', '3'),
('9', '3'),
('11', '3'),
('13', '3'),
('15', '3'),
('16', '3'),
('17', '3'),
('19', '3'),
('26', '3'),
('27', '3');
INSERT INTO `role_has_permissions` (`permission_id`, `role_id`) VALUES
('33', '3'),
('36', '3'),
('3', '4'),
('24', '4'),
('25', '4'),
('27', '4'),
('28', '4'),
('29', '4'),
('34', '4'),
('38', '4'),
('4', '5'),
('5', '5'),
('6', '5'),
('7', '5'),
('8', '5'),
('10', '5'),
('12', '5'),
('16', '5'),
('18', '5'),
('19', '5'),
('21', '5'),
('22', '5'),
('23', '5'),
('32', '5'),
('33', '5'),
('35', '5'),
('39', '5');

-- Table: roles
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`name` TEXT NOT NULL,
`guard_name` TEXT NOT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `roles` (`id`, `name`, `guard_name`, `created_at`, `updated_at`) VALUES
('1', 'admin', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('2', 'shop_manager', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('3', 'technician', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('4', 'inventory_staff', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('5', 'cashier', 'web', '2026-08-15 14:21:45', '2026-08-15 14:21:45');

-- Table: sessions
DROP TABLE IF EXISTS `sessions`;
CREATE TABLE `sessions` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`user_id` BIGINT NULL DEFAULT NULL,
`ip_address` TEXT NULL DEFAULT NULL,
`user_agent` TEXT NULL DEFAULT NULL,
`payload` TEXT NOT NULL,
`last_activity` BIGINT NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `sessions` (`id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`) VALUES
('rneyolQevrBQcvI5byvCjKyHU3MWlMzayEAKulN8', NULL, '127.0.0.1', 'Go-http-client/1.1', 'eyJfdG9rZW4iOiJGTVFHUjlBWHVUcFNpM2lLMHhhQml4REU2QlY1OVdENTlYY1VUdnJRIiwiX2ZsYXNoIjp7Im9sZCI6W10sIm5ldyI6W119fQ==', '1787288198'),
('JqdtN4IIrBlFFVpfJh3t7O6Q6py4eoKIFTfs1Mum', NULL, '127.0.0.1', 'Go-http-client/1.1', 'eyJfdG9rZW4iOiJnbWJlT2xiUlpiSlE5SFFXOHBxbDRHU1gwbWk0NDZiSG1CdHlIdk9iIiwidXJsIjp7ImludGVuZGVkIjoiaHR0cDpcL1wvbG9jYWxob3N0OjgwMDAifSwiX2ZsYXNoIjp7Im9sZCI6W10sIm5ldyI6W119fQ==', '1787288198'),
('hFitvFNRn1EKKf7PjuH9c4CZKwT9zMMKJAtbmX0d', NULL, '127.0.0.1', 'Go-http-client/1.1', 'eyJfdG9rZW4iOiI1TkF0WU53TTNIRXNkeWNqamVMdEZqV2dQaDJrVHNlaVJGeXRZcnJZIiwiX2ZsYXNoIjp7Im9sZCI6W10sIm5ldyI6W119fQ==', '1787288198'),
('ebcNG1FqTVZ8pI3jXGW0jXE1zUwCRljvIac9RSG4', NULL, '127.0.0.1', 'Go-http-client/1.1', 'eyJfdG9rZW4iOiJiUFp3T2hRZ0xVQlA2WTE3RVQ2S0FSN1hhSzNCdVcwSERjT1p5WDgwIiwiX3ByZXZpb3VzIjp7InVybCI6Imh0dHA6XC9cL2xvY2FsaG9zdDo4MDAwIiwicm91dGUiOm51bGx9LCJfZmxhc2giOnsib2xkIjpbXSwibmV3IjpbXX19', '1787288198'),
('u0fFoFRQvZygkHmzBFy4YpTgPFMvf23ybEQInAvt', NULL, '127.0.0.1', 'Go-http-client/1.1', 'eyJfdG9rZW4iOiJSeERtdTdFRFhia3NXbmVVZVhQZjRMVTU0T0VramNudzZvaFBOTFZmIiwidXJsIjp7ImludGVuZGVkIjoiaHR0cDpcL1wvbG9jYWxob3N0OjgwMDBcL2Rhc2hib2FyZCJ9LCJfcHJldmlvdXMiOnsidXJsIjoiaHR0cDpcL1wvbG9jYWxob3N0OjgwMDBcL2Rhc2hib2FyZCIsInJvdXRlIjoiZGFzaGJvYXJkIn0sIl9mbGFzaCI6eyJvbGQiOltdLCJuZXciOltdfX0=', '1787288198'),
('gcfAeu2Q6iBxPqvs9fcpuy9phjRqrMYZxYlBo4eh', NULL, '127.0.0.1', 'Go-http-client/1.1', 'eyJfdG9rZW4iOiJMY3J5VWxJUU1RcVZRek9hSE1Ga3h0MVhVeEFOU3hWT1JiQWFjSDdzIiwiX3ByZXZpb3VzIjp7InVybCI6Imh0dHA6XC9cL2xvY2FsaG9zdDo4MDAwXC9sb2dpbiIsInJvdXRlIjoibG9naW4ifSwiX2ZsYXNoIjp7Im9sZCI6W10sIm5ldyI6W119fQ==', '1787288198'),
('RXLyfimjVlUKhxyAsNV4kklF58YPaAaSuN3BMkXO', '1', '127.0.0.1', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36', 'eyJfdG9rZW4iOiJVeXd6T2FkSTdDdEtFZXVCQ09wWGpEMDdENUhlbHUzaTZpbDY4dnplIiwiX2ZsYXNoIjp7Im9sZCI6W10sIm5ldyI6W119LCJfcHJldmlvdXMiOnsidXJsIjoiaHR0cDpcL1wvbG9jYWxob3N0OjgwMDBcL3RyYWNrXC85YzkzZjQ5ZC0zZGFlLTQ0Y2ItOGE0NC0xNjIwNDdkMDFkNTRcL3Byb2dyZXNzLWRhdGEiLCJyb3V0ZSI6InRyYWNrLnByb2dyZXNzX3VwZGF0ZXMifSwidXJsIjpbXSwibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiOjF9', '1787291222');

-- Table: stock_movements
DROP TABLE IF EXISTS `stock_movements`;
CREATE TABLE `stock_movements` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`part_id` BIGINT NOT NULL,
`type` TEXT NOT NULL,
`quantity` BIGINT NOT NULL,
`unit_cost` DECIMAL(15,2) NOT NULL DEFAULT '0',
`reference_type` TEXT NULL DEFAULT NULL,
`reference_id` BIGINT NULL DEFAULT NULL,
`user_id` BIGINT NULL DEFAULT NULL,
`notes` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: suppliers
DROP TABLE IF EXISTS `suppliers`;
CREATE TABLE `suppliers` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`name` TEXT NOT NULL,
`contact_person` TEXT NULL DEFAULT NULL,
`email` TEXT NULL DEFAULT NULL,
`phone` TEXT NULL DEFAULT NULL,
`address` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `suppliers` (`id`, `name`, `contact_person`, `email`, `phone`, `address`, `created_at`, `updated_at`) VALUES
('1', 'iTech Parts Global', 'Robert Thorne', 'sales@itechparts.com', '+1 (800) 555-0100', '450 Tech Way, San Jose, CA', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('2', 'ChipSource Direct', 'Lisa Wong', 'support@chipsource.com', '+1 (800) 555-0199', '12 Commerce Blvd, Austin, TX', '2026-08-15 14:21:46', '2026-08-15 14:21:46'),
('3', 'Apex Screen Supplies', 'David Miller', 'orders@apexscreens.com', '+1 (800) 555-0144', '88 Innovation Dr, Seattle, WA', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: technicians
DROP TABLE IF EXISTS `technicians`;
CREATE TABLE `technicians` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`user_id` BIGINT NULL DEFAULT NULL,
`name` TEXT NOT NULL,
`email` TEXT NULL DEFAULT NULL,
`phone` TEXT NULL DEFAULT NULL,
`specialty` VARCHAR(500) NOT NULL DEFAULT 'General Repair',
`active_jobs_count` BIGINT NOT NULL DEFAULT '0',
`rating` DECIMAL(15,2) NOT NULL DEFAULT '5',
`is_active` BIGINT NOT NULL DEFAULT '1',
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: users
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`name` TEXT NOT NULL,
`email` TEXT NOT NULL,
`email_verified_at` DATETIME NULL DEFAULT NULL,
`password` TEXT NOT NULL,
`phone` TEXT NULL DEFAULT NULL,
`avatar` TEXT NULL DEFAULT NULL,
`is_active` BIGINT NOT NULL DEFAULT '1',
`remember_token` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `phone`, `avatar`, `is_active`, `remember_token`, `created_at`, `updated_at`) VALUES
('1', 'System Admin', 'admin@irepair.com', NULL, '$2y$12$CK5671/2vw81K0Z1KtNBReu6ggvGaVr1XmQn8xot0k.FzNnJ824HS', '+1 (555) 019-2831', NULL, '1', NULL, '2026-08-15 14:21:45', '2026-08-15 14:21:45'),
('9', 'Yassy', 'pasaulan@gmail.com', NULL, '$2y$12$bji5NzGsMg4eO/KYUy.v0O315tsmUt034vlSWp7/Ck6KFSilx.Gke', '099372836718', NULL, '1', NULL, '2026-08-21 02:17:01', '2026-08-21 02:17:01'),
('11', 'Yasser', 'yasser@gmail.com', NULL, '$2y$12$xE7VBgtNCS3h2ctuoa2mMeZShYseBJccnErRokZAJyT.pR6CvLf7a', '09877923637', NULL, '1', NULL, '2026-08-21 02:19:05', '2026-08-21 02:19:05'),
('12', 'yazid', 'yazid@gmail.com', NULL, '$2y$12$DVkD8S0QJVc.lijbPAhKuuurp81vWDblqhaDtuPslJAztjXVnsipi', '098438283', NULL, '1', NULL, '2026-08-21 02:19:47', '2026-08-21 02:19:47');

-- Table: warranties
DROP TABLE IF EXISTS `warranties`;
CREATE TABLE `warranties` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`job_order_id` BIGINT NOT NULL,
`customer_id` BIGINT NOT NULL,
`device_id` BIGINT NOT NULL,
`warranty_period_days` BIGINT NOT NULL DEFAULT '90',
`start_date` DATE NOT NULL,
`end_date` DATE NOT NULL,
`coverage_details` TEXT NULL DEFAULT NULL,
`status` VARCHAR(500) NOT NULL DEFAULT 'active',
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `warranties` (`id`, `job_order_id`, `customer_id`, `device_id`, `warranty_period_days`, `start_date`, `end_date`, `coverage_details`, `status`, `created_at`, `updated_at`) VALUES
('1', '4', '4', '4', '90', '2026-08-13 14:21:46', '2026-11-11 14:21:46', '90-Day Parts & Labor Warranty for SSD storage upgrade.', 'active', '2026-08-15 14:21:46', '2026-08-15 14:21:46');

-- Table: warranty_claims
DROP TABLE IF EXISTS `warranty_claims`;
CREATE TABLE `warranty_claims` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
`claim_number` TEXT NOT NULL,
`warranty_id` BIGINT NOT NULL,
`job_order_id` BIGINT NULL DEFAULT NULL,
`claim_date` DATE NOT NULL,
`issue_description` TEXT NOT NULL,
`resolution_status` VARCHAR(500) NOT NULL DEFAULT 'pending',
`resolution_notes` TEXT NULL DEFAULT NULL,
`created_at` DATETIME NULL DEFAULT NULL,
`updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS=1;