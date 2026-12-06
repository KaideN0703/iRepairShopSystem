-- iRepairLink incremental schema update for MySQL 8.4
-- Select the existing iRepairLink database in phpMyAdmin before importing.
-- Baseline: 127_0_0_1.sql, 6 December 2026. Apply during a quiet period.
-- DDL only. No seed data, backfills, permission changes or migration ledger entries.
-- The hosted Laravel migration uses this same file. Use either entry point.
-- Each statement ends with a semicolon followed by a newline.
-- Verify the selected schema has the expected application tables before adding anything.
SET @irepairlink_baseline = (SELECT COUNT(*) FROM `repair_tickets`, `invoices`, `warranties`, `repair_quotations`
    WHERE FALSE AND `repair_tickets`.`ticket_number` = `invoices`.`invoice_number`
    AND `warranties`.`repair_ticket_id` = `repair_quotations`.`repair_ticket_id`);

CREATE TABLE IF NOT EXISTS `customer_addresses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `label` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Home',
  `address` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_addresses_customer_id_foreign` (`customer_id`),
  CONSTRAINT `customer_addresses_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_reviews` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `repair_ticket_id` bigint unsigned NOT NULL,
  `rating` tinyint unsigned NOT NULL,
  `feedback` text COLLATE utf8mb4_unicode_ci,
  `publication_consent` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `moderation_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `moderated_by` bigint unsigned DEFAULT NULL,
  `moderated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_reviews_repair_ticket_id_unique` (`repair_ticket_id`),
  KEY `customer_reviews_customer_id_foreign` (`customer_id`),
  KEY `customer_reviews_moderated_by_foreign` (`moderated_by`),
  KEY `customer_reviews_status_index` (`status`),
  CONSTRAINT `customer_reviews_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_reviews_moderated_by_foreign` FOREIGN KEY (`moderated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_reviews_repair_ticket_id_foreign` FOREIGN KEY (`repair_ticket_id`) REFERENCES `repair_tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_reads` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `system_notification_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `read_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_reads_unique` (`system_notification_id`,`user_id`),
  KEY `notification_reads_user_idx` (`user_id`),
  CONSTRAINT `notification_reads_system_notification_id_foreign` FOREIGN KEY (`system_notification_id`) REFERENCES `system_notifications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notification_reads_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `psgc_regions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `psgc_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `short_name` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `region_code_label` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `search_keywords` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `psgc_regions_psgc_code_unique` (`psgc_code`),
  KEY `psgc_regions_name_index` (`name`),
  KEY `psgc_regions_short_name_index` (`short_name`),
  KEY `psgc_regions_region_code_label_index` (`region_code_label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `psgc_sync_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dataset_version` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `regions_count` int unsigned NOT NULL DEFAULT '0',
  `provinces_count` int unsigned NOT NULL DEFAULT '0',
  `cities_municipalities_count` int unsigned NOT NULL DEFAULT '0',
  `barangays_count` int unsigned NOT NULL DEFAULT '0',
  `imported_at` timestamp NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `repair_orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `reference_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `intake_key` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `received_by_user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `intake_receipt` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `repair_orders_reference_number_unique` (`reference_number`),
  UNIQUE KEY `repair_orders_intake_key_unique` (`intake_key`),
  KEY `repair_orders_customer_id_foreign` (`customer_id`),
  KEY `repair_orders_received_by_user_id_foreign` (`received_by_user_id`),
  CONSTRAINT `repair_orders_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `repair_orders_received_by_user_id_foreign` FOREIGN KEY (`received_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `repair_ticket_devices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `repair_ticket_id` bigint unsigned NOT NULL,
  `device_id` bigint unsigned NOT NULL,
  `problem_description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `physical_condition` text COLLATE utf8mb4_unicode_ci,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Received',
  `findings` text COLLATE utf8mb4_unicode_ci,
  `recommended_repair` text COLLATE utf8mb4_unicode_ci,
  `work_performed` text COLLATE utf8mb4_unicode_ci,
  `estimated_cost` decimal(10,2) DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `repair_ticket_devices_repair_ticket_id_foreign` (`repair_ticket_id`),
  KEY `repair_ticket_devices_device_id_foreign` (`device_id`),
  KEY `repair_ticket_devices_status_index` (`status`),
  CONSTRAINT `repair_ticket_devices_device_id_foreign` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `repair_ticket_devices_repair_ticket_id_foreign` FOREIGN KEY (`repair_ticket_id`) REFERENCES `repair_tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `services` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Repair',
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `estimated_price` decimal(10,2) DEFAULT NULL,
  `is_popular` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `services_category_index` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `warranty_claim_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `warranty_claim_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `actor_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `previous_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_status` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `event_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `warranty_claim_logs_user_id_foreign` (`user_id`),
  KEY `warranty_claim_logs_warranty_claim_id_index` (`warranty_claim_id`),
  CONSTRAINT `warranty_claim_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `warranty_claim_logs_warranty_claim_id_foreign` FOREIGN KEY (`warranty_claim_id`) REFERENCES `warranty_claims` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `warranty_claim_parts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `warranty_claim_id` bigint unsigned NOT NULL,
  `part_id` bigint unsigned DEFAULT NULL,
  `part_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `part_code` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity` int unsigned NOT NULL DEFAULT '1',
  `unit_cost` decimal(10,2) NOT NULL DEFAULT '0.00',
  `unit_price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `used_by_user_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `warranty_claim_parts_part_id_foreign` (`part_id`),
  KEY `warranty_claim_parts_used_by_user_id_foreign` (`used_by_user_id`),
  KEY `warranty_claim_parts_warranty_claim_id_part_id_index` (`warranty_claim_id`,`part_id`),
  CONSTRAINT `warranty_claim_parts_part_id_foreign` FOREIGN KEY (`part_id`) REFERENCES `parts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `warranty_claim_parts_used_by_user_id_foreign` FOREIGN KEY (`used_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `warranty_claim_parts_warranty_claim_id_foreign` FOREIGN KEY (`warranty_claim_id`) REFERENCES `warranty_claims` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `psgc_provinces` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `psgc_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `region_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `psgc_provinces_psgc_code_unique` (`psgc_code`),
  KEY `psgc_provinces_region_name_idx` (`region_id`,`name`),
  KEY `psgc_provinces_name_index` (`name`),
  CONSTRAINT `psgc_provinces_region_id_foreign` FOREIGN KEY (`region_id`) REFERENCES `psgc_regions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `repair_order_payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `repair_order_id` bigint unsigned NOT NULL,
  `processed_by_user_id` bigint unsigned DEFAULT NULL,
  `payment_method` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_reference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount_received` decimal(12,2) NOT NULL,
  `change_given` decimal(12,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `repair_order_payments_repair_order_id_foreign` (`repair_order_id`),
  KEY `repair_order_payments_processed_by_user_id_foreign` (`processed_by_user_id`),
  CONSTRAINT `repair_order_payments_processed_by_user_id_foreign` FOREIGN KEY (`processed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `repair_order_payments_repair_order_id_foreign` FOREIGN KEY (`repair_order_id`) REFERENCES `repair_orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `repair_order_releases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `repair_order_id` bigint unsigned NOT NULL,
  `released_by_user_id` bigint unsigned DEFAULT NULL,
  `recipient` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `device_receipt` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `repair_order_releases_repair_order_id_foreign` (`repair_order_id`),
  KEY `repair_order_releases_released_by_user_id_foreign` (`released_by_user_id`),
  CONSTRAINT `repair_order_releases_released_by_user_id_foreign` FOREIGN KEY (`released_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `repair_order_releases_repair_order_id_foreign` FOREIGN KEY (`repair_order_id`) REFERENCES `repair_orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `review_images` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_review_id` bigint unsigned NOT NULL,
  `image_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `review_images_customer_review_id_foreign` (`customer_review_id`),
  CONSTRAINT `review_images_customer_review_id_foreign` FOREIGN KEY (`customer_review_id`) REFERENCES `customer_reviews` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `psgc_cities_municipalities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `psgc_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `official_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `classification` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_independent` tinyint(1) NOT NULL DEFAULT '0',
  `zip_code` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `region_id` bigint unsigned NOT NULL,
  `province_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `psgc_cities_municipalities_psgc_code_unique` (`psgc_code`),
  KEY `psgc_cities_municipalities_province_id_foreign` (`province_id`),
  KEY `psgc_cities_region_prov_name_idx` (`region_id`,`province_id`,`name`),
  KEY `psgc_cities_region_indep_name_idx` (`region_id`,`is_independent`,`name`),
  KEY `psgc_cities_municipalities_name_index` (`name`),
  KEY `psgc_cities_municipalities_official_name_index` (`official_name`),
  KEY `psgc_cities_municipalities_classification_index` (`classification`),
  KEY `psgc_cities_municipalities_is_independent_index` (`is_independent`),
  CONSTRAINT `psgc_cities_municipalities_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `psgc_provinces` (`id`) ON DELETE SET NULL,
  CONSTRAINT `psgc_cities_municipalities_region_id_foreign` FOREIGN KEY (`region_id`) REFERENCES `psgc_regions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `psgc_barangays` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `psgc_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `city_municipality_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `psgc_barangays_psgc_code_unique` (`psgc_code`),
  KEY `psgc_barangays_city_name_idx` (`city_municipality_id`,`name`),
  KEY `psgc_barangays_name_index` (`name`),
  CONSTRAINT `psgc_barangays_city_municipality_id_foreign` FOREIGN KEY (`city_municipality_id`) REFERENCES `psgc_cities_municipalities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add missing structures to audit_logs.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'audit_logs' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'ticket_number'), NULL,
       'ADD KEY `audit_logs_ticket_number_idx` (`ticket_number`)')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `audit_logs` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to customers.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'mobile_normalized'), NULL,
       'ADD `mobile_normalized` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'region_id'), NULL,
       'ADD `region_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'province_id'), NULL,
       'ADD `province_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'city_municipality_id'), NULL,
       'ADD `city_municipality_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'barangay_id'), NULL,
       'ADD `barangay_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'street_address'), NULL,
       'ADD `street_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'address_needs_review'), NULL,
       'ADD `address_needs_review` tinyint(1) NOT NULL DEFAULT ''0'''),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'customers' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'region_id'), NULL,
       'ADD KEY `customers_region_id_foreign` (`region_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'customers' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'province_id'), NULL,
       'ADD KEY `customers_province_id_foreign` (`province_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'customers' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'city_municipality_id'), NULL,
       'ADD KEY `customers_city_municipality_id_foreign` (`city_municipality_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'customers' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'barangay_id'), NULL,
       'ADD KEY `customers_barangay_id_foreign` (`barangay_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'customers' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'mobile_normalized'), NULL,
       'ADD KEY `customers_mobile_normalized_idx` (`mobile_normalized`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'customers' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'email'), NULL,
       'ADD KEY `customers_email_idx` (`email`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'barangay_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'psgc_barangays' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `customers_barangay_id_foreign` FOREIGN KEY (`barangay_id`) REFERENCES `psgc_barangays` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'city_municipality_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'psgc_cities_municipalities' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `customers_city_municipality_id_foreign` FOREIGN KEY (`city_municipality_id`) REFERENCES `psgc_cities_municipalities` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'province_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'psgc_provinces' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `customers_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `psgc_provinces` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'region_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'psgc_regions' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `customers_region_id_foreign` FOREIGN KEY (`region_id`) REFERENCES `psgc_regions` (`id`) ON DELETE SET NULL')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `customers` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to devices.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'devices' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'serial_imei'), NULL,
       'ADD KEY `devices_serial_imei_idx` (`serial_imei`)')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `devices` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to inquiries.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'inquiries' AND column_name = 'access_token_expires_at'), NULL,
       'ADD `access_token_expires_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'inquiries' AND column_name = 'otp_attempts'), NULL,
       'ADD `otp_attempts` tinyint unsigned NOT NULL DEFAULT ''0''')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `inquiries` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to invoices.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'invoices' AND column_name = 'repair_order_payment_id'), NULL,
       'ADD `repair_order_payment_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'invoices' AND column_name = 'paid_device_label'), NULL,
       'ADD `paid_device_label` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'invoices' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'repair_order_payment_id'), NULL,
       'ADD KEY `invoices_repair_order_payment_id_index` (`repair_order_payment_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'invoices' AND column_name = 'repair_order_payment_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'repair_order_payments' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `invoices_repair_order_payment_id_foreign` FOREIGN KEY (`repair_order_payment_id`) REFERENCES `repair_order_payments` (`id`) ON DELETE RESTRICT')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `invoices` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to repair_quotations.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_quotations' AND column_name = 'estimated_parts'), NULL,
       'ADD `estimated_parts` json DEFAULT NULL')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `repair_quotations` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to repair_ticket_logs.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_ticket_logs' AND column_name = 'previous_status'), NULL,
       'ADD `previous_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_ticket_logs' AND column_name = 'new_status'), NULL,
       'ADD `new_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `repair_ticket_logs` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to repair_tickets.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'repair_order_id'), NULL,
       'ADD `repair_order_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'intake_accessories'), NULL,
       'ADD `intake_accessories` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'repair_order_release_id'), NULL,
       'ADD `repair_order_release_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'quality_checked_at'), NULL,
       'ADD `quality_checked_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'intake_color'), NULL,
       'ADD `intake_color` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'intake_notes'), NULL,
       'ADD `intake_notes` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'inspection_results'), NULL,
       'ADD `inspection_results` json DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 2) = 'repair_order_id,status'), NULL,
       'ADD KEY `repair_tickets_repair_order_id_status_index` (`repair_order_id`,`status`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'repair_order_release_id'), NULL,
       'ADD KEY `repair_tickets_repair_order_release_id_index` (`repair_order_release_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'released_at'), NULL,
       'ADD KEY `repair_tickets_released_at_index` (`released_at`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'repair_order_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'repair_orders' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `repair_tickets_repair_order_id_foreign` FOREIGN KEY (`repair_order_id`) REFERENCES `repair_orders` (`id`) ON DELETE RESTRICT'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'repair_tickets' AND column_name = 'repair_order_release_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'repair_order_releases' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `repair_tickets_repair_order_release_id_foreign` FOREIGN KEY (`repair_order_release_id`) REFERENCES `repair_order_releases` (`id`) ON DELETE RESTRICT')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `repair_tickets` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to stock_movements.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'stock_movements' AND column_name = 'warranty_claim_id'), NULL,
       'ADD `warranty_claim_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'stock_movements' AND column_name = 'repair_operation_key'), NULL,
       'ADD `repair_operation_key` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'stock_movements' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND GROUP_CONCAT(column_name ORDER BY seq_in_index) = 'repair_operation_key' AND MAX(non_unique) = 0), NULL,
       'ADD UNIQUE KEY `stock_movements_repair_operation_key_unique` (`repair_operation_key`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'stock_movements' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'warranty_claim_id'), NULL,
       'ADD KEY `stock_movements_warranty_claim_id_index` (`warranty_claim_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'stock_movements' AND column_name = 'warranty_claim_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'warranty_claims' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `stock_movements_warranty_claim_id_foreign` FOREIGN KEY (`warranty_claim_id`) REFERENCES `warranty_claims` (`id`) ON DELETE SET NULL')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `stock_movements` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to supplier_purchases.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'supplier_purchases' AND column_name = 'receipt_reference'), NULL,
       'ADD `receipt_reference` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'supplier_purchases' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND GROUP_CONCAT(column_name ORDER BY seq_in_index) = 'supplier_id,part_id,receipt_reference' AND MAX(non_unique) = 0), NULL,
       'ADD UNIQUE KEY `supplier_part_receipt_unique` (`supplier_id`,`part_id`,`receipt_reference`)')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `supplier_purchases` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to users.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'deleted_at'), NULL,
       'ADD `deleted_at` timestamp NULL DEFAULT NULL')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `users` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to warranties.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranties' AND column_name = 'device_id'), NULL,
       'ADD `device_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranties' AND column_name = 'duration_days'), NULL,
       'ADD `duration_days` smallint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranties' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'device_id'), NULL,
       'ADD KEY `warranties_device_id_foreign` (`device_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranties' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'expires_at'), NULL,
       'ADD KEY `warranties_expires_at_idx` (`expires_at`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranties' AND column_name = 'device_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'devices' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranties_device_id_foreign` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE SET NULL')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `warranties` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;

-- Add missing structures to warranty_claims.
SET @irepairlink_additions = CONCAT_WS(', ',
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'device_id'), NULL,
       'ADD `device_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'submitted_at'), NULL,
       'ADD `submitted_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'submitted_by_user_id'), NULL,
       'ADD `submitted_by_user_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'is_within_warranty'), NULL,
       'ADD `is_within_warranty` tinyint(1) NOT NULL DEFAULT ''1'''),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'remaining_days_at_submission'), NULL,
       'ADD `remaining_days_at_submission` int NOT NULL DEFAULT ''0'''),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'is_expired_exception'), NULL,
       'ADD `is_expired_exception` tinyint(1) NOT NULL DEFAULT ''0'''),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'physical_condition'), NULL,
       'ADD `physical_condition` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'received_accessories'), NULL,
       'ADD `received_accessories` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'assigned_technician_id'), NULL,
       'ADD `assigned_technician_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'inspected_by_user_id'), NULL,
       'ADD `inspected_by_user_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'inspected_at'), NULL,
       'ADD `inspected_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'inspection_findings'), NULL,
       'ADD `inspection_findings` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'eligibility_decision'), NULL,
       'ADD `eligibility_decision` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'rejection_reason'), NULL,
       'ADD `rejection_reason` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'manager_decision'), NULL,
       'ADD `manager_decision` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'manager_notes'), NULL,
       'ADD `manager_notes` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'manager_decided_by_user_id'), NULL,
       'ADD `manager_decided_by_user_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'manager_decided_at'), NULL,
       'ADD `manager_decided_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'work_performed'), NULL,
       'ADD `work_performed` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'qc_passed'), NULL,
       'ADD `qc_passed` tinyint(1) DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'qc_notes'), NULL,
       'ADD `qc_notes` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'qc_checked_by_user_id'), NULL,
       'ADD `qc_checked_by_user_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'qc_checked_at'), NULL,
       'ADD `qc_checked_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'amount_due'), NULL,
       'ADD `amount_due` decimal(10,2) NOT NULL DEFAULT ''0.00'''),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'released_to_name'), NULL,
       'ADD `released_to_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'identity_verified'), NULL,
       'ADD `identity_verified` tinyint(1) NOT NULL DEFAULT ''0'''),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'accessories_returned'), NULL,
       'ADD `accessories_returned` tinyint(1) NOT NULL DEFAULT ''0'''),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'customer_acknowledged'), NULL,
       'ADD `customer_acknowledged` tinyint(1) NOT NULL DEFAULT ''0'''),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'release_notes'), NULL,
       'ADD `release_notes` text COLLATE utf8mb4_unicode_ci'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'released_by_user_id'), NULL,
       'ADD `released_by_user_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'released_at'), NULL,
       'ADD `released_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'closed_at'), NULL,
       'ADD `closed_at` timestamp NULL DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'converted_repair_order_id'), NULL,
       'ADD `converted_repair_order_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'converted_repair_ticket_id'), NULL,
       'ADD `converted_repair_ticket_id` bigint unsigned DEFAULT NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'device_id'), NULL,
       'ADD KEY `warranty_claims_device_id_foreign` (`device_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'submitted_by_user_id'), NULL,
       'ADD KEY `warranty_claims_submitted_by_user_id_foreign` (`submitted_by_user_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'inspected_by_user_id'), NULL,
       'ADD KEY `warranty_claims_inspected_by_user_id_foreign` (`inspected_by_user_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'manager_decided_by_user_id'), NULL,
       'ADD KEY `warranty_claims_manager_decided_by_user_id_foreign` (`manager_decided_by_user_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'qc_checked_by_user_id'), NULL,
       'ADD KEY `warranty_claims_qc_checked_by_user_id_foreign` (`qc_checked_by_user_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'released_by_user_id'), NULL,
       'ADD KEY `warranty_claims_released_by_user_id_foreign` (`released_by_user_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'converted_repair_order_id'), NULL,
       'ADD KEY `warranty_claims_converted_repair_order_id_foreign` (`converted_repair_order_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'converted_repair_ticket_id'), NULL,
       'ADD KEY `warranty_claims_converted_repair_ticket_id_foreign` (`converted_repair_ticket_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 2) = 'warranty_id,status'), NULL,
       'ADD KEY `warranty_claims_warranty_id_status_index` (`warranty_id`,`status`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 2) = 'repair_ticket_id,status'), NULL,
       'ADD KEY `warranty_claims_repair_ticket_id_status_index` (`repair_ticket_id`,`status`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND is_visible = 'YES' GROUP BY index_name HAVING COUNT(sub_part) = 0 AND SUBSTRING_INDEX(GROUP_CONCAT(column_name ORDER BY seq_in_index), ',', 1) = 'assigned_technician_id'), NULL,
       'ADD KEY `warranty_claims_assigned_technician_id_index` (`assigned_technician_id`)'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'assigned_technician_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'users' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_assigned_technician_id_foreign` FOREIGN KEY (`assigned_technician_id`) REFERENCES `users` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'converted_repair_order_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'repair_orders' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_converted_repair_order_id_foreign` FOREIGN KEY (`converted_repair_order_id`) REFERENCES `repair_orders` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'converted_repair_ticket_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'repair_tickets' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_converted_repair_ticket_id_foreign` FOREIGN KEY (`converted_repair_ticket_id`) REFERENCES `repair_tickets` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'device_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'devices' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_device_id_foreign` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'inspected_by_user_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'users' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_inspected_by_user_id_foreign` FOREIGN KEY (`inspected_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'manager_decided_by_user_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'users' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_manager_decided_by_user_id_foreign` FOREIGN KEY (`manager_decided_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'qc_checked_by_user_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'users' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_qc_checked_by_user_id_foreign` FOREIGN KEY (`qc_checked_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'released_by_user_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'users' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_released_by_user_id_foreign` FOREIGN KEY (`released_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL'),
    IF(EXISTS (SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'warranty_claims' AND column_name = 'submitted_by_user_id' AND referenced_table_schema = DATABASE() AND referenced_table_name = 'users' AND referenced_column_name = 'id'), NULL,
       'ADD CONSTRAINT `warranty_claims_submitted_by_user_id_foreign` FOREIGN KEY (`submitted_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL')
);
SET @irepairlink_ddl = IF(@irepairlink_additions = '', 'DO 0', CONCAT('ALTER TABLE `warranty_claims` ', @irepairlink_additions));
PREPARE irepairlink_upgrade FROM @irepairlink_ddl;
EXECUTE irepairlink_upgrade;
DEALLOCATE PREPARE irepairlink_upgrade;
