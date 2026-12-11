-- ============================================================================
-- BINANCE ADMIN SYSTEM - MySQL 8.0+ Schema
-- Archivo SQL independiente para importacion directa desde phpMyAdmin o CLI
-- Coherente 100% con las migraciones de Laravel 13 en database/migrations/
--
-- ORDEN DE CREACION Y DEPENDENCIAS:
--   1. Tablas base sin dependencias externas:
--      roles, permissions, binance_connections, assets, settings,
--      cache, cache_locks, jobs, job_batches, failed_jobs, password_reset_tokens
--   2. Tablas dependientes de nivel 1:
--      role_permissions (depende de roles, permissions)
--      users (depende de roles)
--      sessions (indice sobre user_id)
--   3. Tablas transaccionales centrales:
--      transactions (depende de binance_connections, assets)
--      account_balances (depende de binance_connections, assets)
--      sync_logs (depende de binance_connections)
--      system_logs (depende de users)
--   4. Tablas de detalle por modulo (1:1 con transactions):
--      p2p_orders (depende de transactions)
--      pay_orders (depende de transactions)
--      spot_orders (depende de transactions)
--      wallet_movements (depende de transactions)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

-- Creacion opcional de la base de datos (descomentar solo si deseas crearla desde cero)
-- CREATE DATABASE IF NOT EXISTS `binance_admin`
--   CHARACTER SET utf8mb4
--   COLLATE utf8mb4_unicode_ci;
--
-- USE `binance_admin`;

-- ----------------------------------------------------------------------------
-- 1. ROLES
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(64) NOT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. PERMISSIONS
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `permissions`;
CREATE TABLE `permissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. ROLE_PERMISSIONS (N:M roles <-> permissions)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `role_permissions`;
CREATE TABLE `role_permissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` BIGINT UNSIGNED NOT NULL,
  `permission_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_permissions_role_perm_unique` (`role_id`, `permission_id`),
  KEY `role_permissions_permission_id_foreign` (`permission_id`),
  CONSTRAINT `role_permissions_role_id_foreign`
    FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_permissions_permission_id_foreign`
    FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. USERS (depende de roles)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `email_verified_at` TIMESTAMP NULL DEFAULT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `remember_token` VARCHAR(100) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_role_active_idx` (`role_id`, `is_active`),
  CONSTRAINT `users_role_id_foreign`
    FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. PASSWORD_RESET_TOKENS & SESSIONS (Laravel Auth / Session driver)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE `password_reset_tokens` (
  `email` VARCHAR(255) NOT NULL,
  `token` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sessions`;
CREATE TABLE `sessions` (
  `id` VARCHAR(255) NOT NULL,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` TEXT NULL DEFAULT NULL,
  `payload` LONGTEXT NOT NULL,
  `last_activity` INT NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. BINANCE_CONNECTIONS (credenciales cifradas mediante Laravel Crypt)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `binance_connections`;
CREATE TABLE `binance_connections` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `name` VARCHAR(100) NOT NULL,
  `api_key` TEXT NULL DEFAULT NULL,
  `api_secret_encrypted` TEXT NULL DEFAULT NULL,
  `pay_api_key` TEXT NULL DEFAULT NULL,
  `pay_api_secret_encrypted` TEXT NULL DEFAULT NULL,
  `environment` VARCHAR(20) NOT NULL DEFAULT 'production',
  `enabled_modules` JSON NULL DEFAULT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `connection_status` VARCHAR(32) NOT NULL DEFAULT 'unconfigured',
  `last_error` TEXT NULL DEFAULT NULL,
  `last_connection_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `binance_connections_user_id_idx` (`user_id`),
  KEY `binance_connections_enabled_env_idx` (`enabled`, `environment`),
  CONSTRAINT `binance_connections_user_id_foreign`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. ASSETS (catalogo de criptoactivos y monedas fiat)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `assets`;
CREATE TABLE `assets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `symbol` VARCHAR(32) NOT NULL,
  `name` VARCHAR(100) NULL DEFAULT NULL,
  `precision` TINYINT UNSIGNED NOT NULL DEFAULT 8,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assets_symbol_unique` (`symbol`),
  KEY `assets_active_idx` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. TRANSACTIONS (tabla central normalizada de movimientos)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `transactions`;
CREATE TABLE `transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binance_connection_id` BIGINT UNSIGNED NOT NULL,
  `asset_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `module` VARCHAR(32) NOT NULL,
  `external_id` VARCHAR(128) NOT NULL,
  `order_number` VARCHAR(128) NULL DEFAULT NULL,
  `transaction_type` VARCHAR(64) NOT NULL,
  `direction` VARCHAR(16) NOT NULL DEFAULT 'IN',
  `amount` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `price` DECIMAL(24,8) NULL DEFAULT NULL,
  `total` DECIMAL(24,8) NULL DEFAULT NULL,
  `fiat_currency` VARCHAR(16) NULL DEFAULT NULL,
  `fiat_amount` DECIMAL(24,8) NULL DEFAULT NULL,
  `fee` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `status` VARCHAR(32) NOT NULL DEFAULT 'PENDING',
  `transaction_date` TIMESTAMP NULL DEFAULT NULL,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `raw_data` JSON NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transactions_conn_module_ext_unique` (`binance_connection_id`, `module`, `external_id`),
  KEY `transactions_mod_status_date_idx` (`module`, `status`, `transaction_date`),
  KEY `transactions_asset_date_idx` (`asset_id`, `transaction_date`),
  KEY `transactions_type_idx` (`transaction_type`),
  KEY `transactions_order_number_idx` (`order_number`),
  KEY `transactions_date_idx` (`transaction_date`),
  CONSTRAINT `transactions_binance_connection_id_foreign`
    FOREIGN KEY (`binance_connection_id`) REFERENCES `binance_connections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `transactions_asset_id_foreign`
    FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. P2P_ORDERS (detalle de ordenes C2C / P2P, 1:1 con transactions)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `p2p_orders`;
CREATE TABLE `p2p_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_id` BIGINT UNSIGNED NOT NULL,
  `order_number` VARCHAR(64) NOT NULL,
  `trade_type` VARCHAR(16) NOT NULL,
  `asset` VARCHAR(32) NOT NULL,
  `fiat` VARCHAR(16) NOT NULL,
  `amount` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `unit_price` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `total_price` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `payment_method` VARCHAR(128) NULL DEFAULT NULL,
  `counterparty_reference` VARCHAR(128) NULL DEFAULT NULL,
  `order_status` VARCHAR(64) NOT NULL,
  `created_at_external` TIMESTAMP NULL DEFAULT NULL,
  `completed_at_external` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `p2p_orders_transaction_id_unique` (`transaction_id`),
  KEY `p2p_orders_order_number_idx` (`order_number`),
  KEY `p2p_orders_type_status_idx` (`trade_type`, `order_status`),
  KEY `p2p_orders_asset_idx` (`asset`),
  KEY `p2p_orders_created_ext_idx` (`created_at_external`),
  CONSTRAINT `p2p_orders_transaction_id_foreign`
    FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. PAY_ORDERS (detalle de ordenes Binance Pay, 1:1 con transactions)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `pay_orders`;
CREATE TABLE `pay_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_id` BIGINT UNSIGNED NOT NULL,
  `merchant_trade_no` VARCHAR(128) NULL DEFAULT NULL,
  `prepay_id` VARCHAR(128) NULL DEFAULT NULL,
  `transaction_id_external` VARCHAR(128) NULL DEFAULT NULL,
  `order_type` VARCHAR(32) NULL DEFAULT NULL,
  `product_name` VARCHAR(255) NULL DEFAULT NULL,
  `payer_name` VARCHAR(255) NULL DEFAULT NULL,
  `payer_identifier` VARCHAR(128) NULL DEFAULT NULL,
  `receiver_name` VARCHAR(255) NULL DEFAULT NULL,
  `receiver_identifier` VARCHAR(128) NULL DEFAULT NULL,
  `currency` VARCHAR(32) NOT NULL,
  `wallet_type` VARCHAR(64) NULL DEFAULT NULL,
  `amount` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `total_payment_fee` DECIMAL(24,8) NULL DEFAULT NULL,
  `note` TEXT NULL DEFAULT NULL,
  `extra_info` JSON NULL DEFAULT NULL,
  `order_status` VARCHAR(64) NULL DEFAULT NULL,
  `paid_at` TIMESTAMP NULL DEFAULT NULL,
  `used_for_order_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `used_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pay_orders_transaction_id_unique` (`transaction_id`),
  UNIQUE KEY `pay_orders_used_for_order_unique` (`used_for_order_id`),
  KEY `pay_orders_merchant_trade_idx` (`merchant_trade_no`),
  KEY `pay_orders_prepay_id_idx` (`prepay_id`),
  KEY `pay_orders_ext_id_idx` (`transaction_id_external`),
  KEY `pay_orders_order_type_idx` (`order_type`),
  KEY `pay_orders_status_idx` (`order_status`),
  KEY `pay_orders_paid_at_idx` (`paid_at`),
  CONSTRAINT `pay_orders_transaction_id_foreign`
    FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pay_orders_used_for_order_id_foreign`
    FOREIGN KEY (`used_for_order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. SPOT_ORDERS (detalle de ordenes y operaciones Spot, 1:1 con transactions)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `spot_orders`;
CREATE TABLE `spot_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_id` BIGINT UNSIGNED NOT NULL,
  `symbol` VARCHAR(32) NOT NULL,
  `order_id_external` VARCHAR(64) NOT NULL,
  `order_type` VARCHAR(32) NOT NULL,
  `side` VARCHAR(16) NOT NULL,
  `price` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `quantity` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `executed_quantity` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `commission` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `order_status` VARCHAR(64) NOT NULL,
  `order_time` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `spot_orders_transaction_id_unique` (`transaction_id`),
  KEY `spot_orders_symbol_idx` (`symbol`),
  KEY `spot_orders_ext_id_idx` (`order_id_external`),
  KEY `spot_orders_side_status_idx` (`side`, `order_status`),
  KEY `spot_orders_time_idx` (`order_time`),
  CONSTRAINT `spot_orders_transaction_id_foreign`
    FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. WALLET_MOVEMENTS (depositos, retiros y transferencias, 1:1 con transactions)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `wallet_movements`;
CREATE TABLE `wallet_movements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_id` BIGINT UNSIGNED NOT NULL,
  `movement_type` VARCHAR(32) NOT NULL,
  `coin` VARCHAR(32) NOT NULL,
  `amount` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `network` VARCHAR(64) NULL DEFAULT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `txid` VARCHAR(255) NULL DEFAULT NULL,
  `wallet_type` VARCHAR(64) NULL DEFAULT NULL,
  `movement_status` VARCHAR(64) NOT NULL,
  `created_at_external` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wallet_movements_transaction_id_unique` (`transaction_id`),
  KEY `wallet_movements_type_status_idx` (`movement_type`, `movement_status`),
  KEY `wallet_movements_coin_idx` (`coin`),
  KEY `wallet_movements_txid_idx` (`txid`),
  KEY `wallet_movements_created_ext_idx` (`created_at_external`),
  CONSTRAINT `wallet_movements_transaction_id_foreign`
    FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. ACCOUNT_BALANCES (instantaneas historicas de balances por activo)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `account_balances`;
CREATE TABLE `account_balances` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binance_connection_id` BIGINT UNSIGNED NOT NULL,
  `asset_id` BIGINT UNSIGNED NOT NULL,
  `free_balance` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `locked_balance` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `total_balance` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `snapshot_at` TIMESTAMP NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `account_balances_conn_asset_snap_idx` (`binance_connection_id`, `asset_id`, `snapshot_at`),
  KEY `account_balances_snapshot_idx` (`snapshot_at`),
  KEY `account_balances_asset_id_foreign` (`asset_id`),
  CONSTRAINT `account_balances_binance_connection_id_foreign`
    FOREIGN KEY (`binance_connection_id`) REFERENCES `binance_connections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `account_balances_asset_id_foreign`
    FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. SYNC_LOGS (registro de ejecuciones de sincronizacion)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `sync_logs`;
CREATE TABLE `sync_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binance_connection_id` BIGINT UNSIGNED NOT NULL,
  `module` VARCHAR(32) NOT NULL,
  `started_at` TIMESTAMP NOT NULL,
  `finished_at` TIMESTAMP NULL DEFAULT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'running',
  `records_found` INT UNSIGNED NOT NULL DEFAULT 0,
  `records_inserted` INT UNSIGNED NOT NULL DEFAULT 0,
  `records_updated` INT UNSIGNED NOT NULL DEFAULT 0,
  `records_skipped` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sync_logs_conn_mod_start_idx` (`binance_connection_id`, `module`, `started_at`),
  KEY `sync_logs_status_idx` (`status`),
  CONSTRAINT `sync_logs_binance_connection_id_foreign`
    FOREIGN KEY (`binance_connection_id`) REFERENCES `binance_connections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. SYSTEM_LOGS (auditoria de acciones administrativas)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `system_logs`;
CREATE TABLE `system_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `module` VARCHAR(64) NOT NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` TEXT NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `system_logs_mod_action_idx` (`module`, `action`),
  KEY `system_logs_created_at_idx` (`created_at`),
  KEY `system_logs_user_id_foreign` (`user_id`),
  CONSTRAINT `system_logs_user_id_foreign`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. SETTINGS (configuraciones globales de la aplicacion)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key` VARCHAR(100) NOT NULL,
  `value` TEXT NULL DEFAULT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `settings_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. CACHE, JOBS & FAILED_JOBS (soporte de colas y locks de Laravel)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `cache`;
CREATE TABLE `cache` (
  `key` VARCHAR(255) NOT NULL,
  `value` MEDIUMTEXT NOT NULL,
  `expiration` BIGINT NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cache_locks`;
CREATE TABLE `cache_locks` (
  `key` VARCHAR(255) NOT NULL,
  `owner` VARCHAR(255) NOT NULL,
  `expiration` BIGINT NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `queue` VARCHAR(255) NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `attempts` SMALLINT UNSIGNED NOT NULL,
  `reserved_at` INT UNSIGNED NULL DEFAULT NULL,
  `available_at` INT UNSIGNED NOT NULL,
  `created_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `job_batches`;
CREATE TABLE `job_batches` (
  `id` VARCHAR(255) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `total_jobs` INT NOT NULL,
  `pending_jobs` INT NOT NULL,
  `failed_jobs` INT NOT NULL,
  `failed_job_ids` LONGTEXT NOT NULL,
  `options` MEDIUMTEXT NULL DEFAULT NULL,
  `cancelled_at` INT NULL DEFAULT NULL,
  `created_at` INT NOT NULL,
  `finished_at` INT NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `failed_jobs`;
CREATE TABLE `failed_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` VARCHAR(255) NOT NULL,
  `connection` TEXT NOT NULL,
  `queue` TEXT NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `exception` LONGTEXT NOT NULL,
  `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. MODULO DE COMPRAS Y VERIFICACION BINANCE PAY
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `slug` VARCHAR(160) NOT NULL,
  `description` TEXT NULL DEFAULT NULL,
  `price_usdt` DECIMAL(24,8) NOT NULL DEFAULT 1.00000000,
  `currency` VARCHAR(16) NOT NULL DEFAULT 'USDT',
  `image_path` VARCHAR(255) NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `products_slug_unique` (`slug`),
  KEY `products_active_idx` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `payment_settings`;
CREATE TABLE `payment_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `binance_pay_id` VARCHAR(64) NULL DEFAULT NULL,
  `qr_image_path` VARCHAR(255) NULL DEFAULT NULL,
  `instructions` TEXT NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_settings_user_id_unique` (`user_id`),
  KEY `payment_settings_updated_by_foreign` (`updated_by`),
  CONSTRAINT `payment_settings_user_id_foreign`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_settings_updated_by_foreign`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `orders`;
CREATE TABLE `orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(40) NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `total_usdt` DECIMAL(24,8) NOT NULL DEFAULT 0.00000000,
  `currency` VARCHAR(16) NOT NULL DEFAULT 'USDT',
  `status` VARCHAR(40) NOT NULL DEFAULT 'PENDIENTE DE PAGO',
  `submitted_transaction_code` VARCHAR(128) NULL DEFAULT NULL,
  `pay_transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `paid_at` TIMESTAMP NULL DEFAULT NULL,
  `verified_at` TIMESTAMP NULL DEFAULT NULL,
  `verification_notes` TEXT NULL DEFAULT NULL,
  `admin_result_modal_shown` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `orders_order_number_unique` (`order_number`),
  UNIQUE KEY `orders_pay_transaction_id_unique` (`pay_transaction_id`),
  KEY `orders_user_status_idx` (`user_id`, `status`),
  KEY `orders_submitted_code_idx` (`submitted_transaction_code`),
  KEY `orders_status_idx` (`status`),
  KEY `orders_created_at_idx` (`created_at`),
  CONSTRAINT `orders_user_id_foreign`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `orders_pay_transaction_id_foreign`
    FOREIGN KEY (`pay_transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `order_items`;
CREATE TABLE `order_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `product_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `product_name` VARCHAR(150) NOT NULL,
  `unit_price_usdt` DECIMAL(24,8) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `subtotal_usdt` DECIMAL(24,8) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_items_order_idx` (`order_id`),
  KEY `order_items_product_id_foreign` (`product_id`),
  CONSTRAINT `order_items_order_id_foreign`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_product_id_foreign`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `payment_verification_requests`;
CREATE TABLE `payment_verification_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `submitted_code` VARCHAR(128) NOT NULL,
  `attempt_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `status` VARCHAR(40) NOT NULL DEFAULT 'PENDIENTE',
  `verification_outcome` VARCHAR(32) NULL DEFAULT NULL,
  `matched_transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `matched_pay_order_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `binance_order_id` VARCHAR(128) NULL DEFAULT NULL,
  `binance_transaction_id` VARCHAR(128) NULL DEFAULT NULL,
  `verified_amount` DECIMAL(24,8) NULL DEFAULT NULL,
  `verified_currency` VARCHAR(16) NULL DEFAULT NULL,
  `verified_receiver_id` VARCHAR(128) NULL DEFAULT NULL,
  `failure_reason` TEXT NULL DEFAULT NULL,
  `verification_payload` JSON NULL DEFAULT NULL,
  `checked_at` TIMESTAMP NULL DEFAULT NULL,
  `verified_at` TIMESTAMP NULL DEFAULT NULL,
  `admin_toast_seen_at` TIMESTAMP NULL DEFAULT NULL,
  `admin_modal_seen_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pvr_status_created_idx` (`status`, `created_at`),
  KEY `pvr_submitted_code_idx` (`submitted_code`),
  KEY `pvr_order_status_idx` (`order_id`, `status`),
  KEY `pvr_outcome_idx` (`verification_outcome`),
  KEY `pvr_admin_toast_idx` (`admin_toast_seen_at`),
  KEY `pvr_user_id_foreign` (`user_id`),
  KEY `pvr_matched_transaction_id_foreign` (`matched_transaction_id`),
  KEY `pvr_matched_pay_order_id_foreign` (`matched_pay_order_id`),
  CONSTRAINT `pvr_order_id_foreign`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pvr_user_id_foreign`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pvr_matched_transaction_id_foreign`
    FOREIGN KEY (`matched_transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `pvr_matched_pay_order_id_foreign`
    FOREIGN KEY (`matched_pay_order_id`) REFERENCES `pay_orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `binance_internal_transfers`;
CREATE TABLE `binance_internal_transfers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binance_connection_id` BIGINT UNSIGNED NOT NULL,
  `binance_deposit_id` VARCHAR(128) NOT NULL,
  `tx_id` VARCHAR(255) NULL DEFAULT NULL,
  `verifiable_reference` VARCHAR(128) NULL DEFAULT NULL,
  `transfer_type` TINYINT UNSIGNED NULL DEFAULT NULL,
  `is_internal` TINYINT(1) NOT NULL DEFAULT 1,
  `coin` VARCHAR(24) NOT NULL,
  `amount` DECIMAL(24,8) NOT NULL,
  `network` VARCHAR(48) NULL DEFAULT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `address_tag` VARCHAR(128) NULL DEFAULT NULL,
  `source_address` VARCHAR(255) NULL DEFAULT NULL,
  `wallet_type` TINYINT UNSIGNED NULL DEFAULT NULL,
  `status_code` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `status_label` VARCHAR(48) NOT NULL DEFAULT 'PENDING',
  `confirm_times` VARCHAR(32) NULL DEFAULT NULL,
  `transferred_at` TIMESTAMP NULL DEFAULT NULL,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `used_for_order_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `used_at` TIMESTAMP NULL DEFAULT NULL,
  `raw_data` JSON NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bit_conn_dep_id_unique` (`binance_connection_id`, `binance_deposit_id`),
  KEY `bit_coin_idx` (`coin`),
  KEY `bit_status_idx` (`status_label`),
  KEY `bit_transferred_at_idx` (`transferred_at`),
  KEY `bit_verifiable_ref_idx` (`verifiable_reference`),
  KEY `bit_tx_id_idx` (`tx_id`),
  KEY `bit_used_for_order_id_foreign` (`used_for_order_id`),
  CONSTRAINT `bit_binance_connection_id_foreign`
    FOREIGN KEY (`binance_connection_id`) REFERENCES `binance_connections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bit_used_for_order_id_foreign`
    FOREIGN KEY (`used_for_order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
