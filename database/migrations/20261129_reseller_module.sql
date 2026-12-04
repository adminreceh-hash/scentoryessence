-- =========================================================================
-- MIGRATION: RESELLER & CONSIGNMENT MODULE FOR IR PARFUM (SCENTORY ESSENCE)
-- Date: 2026-11-29
-- =========================================================================

-- 1. Extend user role enum to include 'reseller'
ALTER TABLE `users` 
MODIFY COLUMN `role` ENUM('admin','kasir','gudang','reseller') NOT NULL;

-- 2. Extend stock_movements entity_type to support reseller consignment
ALTER TABLE `stock_movements` 
MODIFY COLUMN `entity_type` ENUM('material','bulk','product','reseller_consignment') NOT NULL;

-- 3. Reseller Profiles
CREATE TABLE IF NOT EXISTS `resellers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL UNIQUE,
  `kode_reseller` VARCHAR(30) NOT NULL UNIQUE,
  `nama_reseller` VARCHAR(150) NOT NULL,
  `telepon` VARCHAR(30) NULL,
  `email` VARCHAR(100) NULL,
  `alamat` TEXT NULL,
  `wilayah` VARCHAR(100) NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `catatan` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_reseller_status` (`status`),
  CONSTRAINT `fk_resellers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Authorized Products & Custom Pricing for Resellers
CREATE TABLE IF NOT EXISTS `reseller_products` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `harga_dasar` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `harga_jual` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_reseller_product` (`reseller_id`, `product_id`),
  INDEX `idx_rp_reseller` (`reseller_id`),
  INDEX `idx_rp_product` (`product_id`),
  CONSTRAINT `fk_rp_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Consignment Stock per Reseller & Product
CREATE TABLE IF NOT EXISTS `reseller_stocks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `stock_allocated` INT NOT NULL DEFAULT 0,
  `stock_consignment` INT NOT NULL DEFAULT 0,
  `stock_sold` INT NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_reseller_stock` (`reseller_id`, `product_id`),
  INDEX `idx_rs_reseller` (`reseller_id`),
  INDEX `idx_rs_product` (`product_id`),
  CONSTRAINT `fk_rs_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rs_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Price Change Proposals
CREATE TABLE IF NOT EXISTS `reseller_price_proposals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `harga_lama` DECIMAL(12,2) NOT NULL,
  `harga_diajukan` DECIMAL(12,2) NOT NULL,
  `alasan` TEXT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `owner_notes` TEXT NULL,
  `approved_by` INT NULL,
  `approved_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_rpp_reseller` (`reseller_id`),
  INDEX `idx_rpp_status` (`status`),
  CONSTRAINT `fk_rpp_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpp_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpp_user` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Purchase Orders (PO) for Consignment Stock
CREATE TABLE IF NOT EXISTS `reseller_purchase_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `po_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `status` ENUM('DRAFT','SUBMITTED','APPROVED','REJECTED','PREPARING','SHIPPED','RECEIVED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `total_items` INT NOT NULL DEFAULT 0,
  `total_estimated_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `catatan` TEXT NULL,
  `approved_by` INT NULL,
  `approved_at` DATETIME NULL,
  `shipped_at` DATETIME NULL,
  `received_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_rpo_reseller` (`reseller_id`),
  INDEX `idx_rpo_status` (`status`),
  CONSTRAINT `fk_rpo_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpo_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reseller_po_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `po_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `qty_requested` INT NOT NULL,
  `qty_approved` INT NOT NULL DEFAULT 0,
  `harga_dasar_snapshot` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  INDEX `idx_rpoi_po` (`po_id`),
  INDEX `idx_rpoi_product` (`product_id`),
  CONSTRAINT `fk_rpoi_po` FOREIGN KEY (`po_id`) REFERENCES `reseller_purchase_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpoi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Reseller Etalase Sales
CREATE TABLE IF NOT EXISTS `reseller_sales` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sale_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `customer_name` VARCHAR(150) NULL DEFAULT 'Pelanggan Reseller',
  `total_omset` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_owner_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_reseller_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('completed','cancelled','returned') NOT NULL DEFAULT 'completed',
  `catatan` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_rsale_reseller` (`reseller_id`),
  INDEX `idx_rsale_status` (`status`),
  CONSTRAINT `fk_rsale_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reseller_sale_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sale_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `qty` INT NOT NULL,
  `harga_dasar_snapshot` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `harga_jual_snapshot` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal_omset` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal_owner_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal_reseller_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  INDEX `idx_rsi_sale` (`sale_id`),
  INDEX `idx_rsi_product` (`product_id`),
  CONSTRAINT `fk_rsi_sale` FOREIGN KEY (`sale_id`) REFERENCES `reseller_sales` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rsi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Reseller Consignment Invoices (Created from Sold Consignment Stock)
CREATE TABLE IF NOT EXISTS `reseller_invoices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `invoice_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `sale_id` INT NOT NULL UNIQUE,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('UNPAID','PARTIALLY_PAID','PAID','CANCELLED') NOT NULL DEFAULT 'UNPAID',
  `due_date` DATE NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_rinv_reseller` (`reseller_id`),
  INDEX `idx_rinv_status` (`status`),
  CONSTRAINT `fk_rinv_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rinv_sale` FOREIGN KEY (`sale_id`) REFERENCES `reseller_sales` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Reseller Payments & Settlement Allocations
CREATE TABLE IF NOT EXISTS `reseller_payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payment_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(50) NOT NULL DEFAULT 'Transfer Bank',
  `reference_no` VARCHAR(100) NULL,
  `catatan` TEXT NULL,
  `payment_date` DATE NOT NULL,
  `created_by` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_rpay_reseller` (`reseller_id`),
  CONSTRAINT `fk_rpay_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpay_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reseller_payment_allocations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT NOT NULL,
  `invoice_id` INT NOT NULL,
  `allocated_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_rpa_payment` (`payment_id`),
  INDEX `idx_rpa_invoice` (`invoice_id`),
  CONSTRAINT `fk_rpa_payment` FOREIGN KEY (`payment_id`) REFERENCES `reseller_payments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpa_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `reseller_invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
