-- ============================================================================
-- IR PARFUM / IR COLLECTIONS — MIGRATION 0001: CORE SCHEMA (22 TABLES)
-- Canonical source of truth: database/migrations/*.sql
-- Collation: utf8mb4_unicode_ci (consistent across all tables)
-- Idempotent: CREATE TABLE IF NOT EXISTS, no DROP statements.
-- No hardcoded admin credentials: the bootstrap Owner account is created by
-- install.php from environment variables (BOOTSTRAP_ADMIN_*).
-- Seeds below (materials, pengaturan) are installation master data, not
-- transaction/test data.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- kategori_barang (legacy POS module, kept: kategori.php depends on it)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `kategori_barang` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(100) NOT NULL,
  `deskripsi` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- barang (legacy POS module, kept: Barang model depends on it)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `barang` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kode_barang` varchar(20) NOT NULL,
  `nama_barang` varchar(200) NOT NULL,
  `kategori_id` int DEFAULT NULL,
  `satuan` varchar(20) NOT NULL,
  `harga_beli` decimal(10,2) NOT NULL,
  `harga_jual` decimal(10,2) NOT NULL,
  `diskon` decimal(10,2) DEFAULT '0.00',
  `stok` int DEFAULT '0',
  `stok_minimum` int DEFAULT '0',
  `tanggal_expired` date DEFAULT NULL,
  `deskripsi` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_barang` (`kode_barang`),
  KEY `kategori_id` (`kategori_id`),
  CONSTRAINT `barang_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori_barang` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- customer (legacy POS module, kept: Customer model depends on it)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_customer` varchar(200) NOT NULL,
  `alamat` text,
  `telepon` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- vendor (legacy POS module, kept: Vendor model depends on it)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `vendor` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_vendor` varchar(200) NOT NULL,
  `alamat` text,
  `telepon` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- users (role enum extended to 'reseller' by 20261129_reseller_module.sql)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `role` enum('admin','kasir','gudang') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- materials (perfumery master data)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `materials` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `category` enum('Bibit','Solvent','Fixative','Botol','Label','Packaging') NOT NULL DEFAULT 'Bibit',
  `unit` enum('ml','gram','pcs') NOT NULL DEFAULT 'ml',
  `stock` decimal(12,2) NOT NULL DEFAULT '0.00',
  `min_stock` decimal(12,2) NOT NULL DEFAULT '0.00',
  `harga_beli` decimal(12,2) DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- formulas / bulk_liquids / formula_items / bulk_productions (BOM & production)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `formulas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `notes` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bulk_liquids` (
  `formula_id` int NOT NULL,
  `volume_ml` decimal(12,2) NOT NULL DEFAULT '0.00',
  `min_ml` decimal(12,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`formula_id`),
  CONSTRAINT `bulk_liquids_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `formula_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `formula_id` int NOT NULL,
  `material_id` int NOT NULL,
  `qty_per_100ml` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `formula_id` (`formula_id`),
  KEY `material_id` (`material_id`),
  CONSTRAINT `formula_items_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `formula_items_ibfk_2` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bulk_productions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `formula_id` int NOT NULL,
  `volume_ml` decimal(12,2) NOT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `formula_id` (`formula_id`),
  CONSTRAINT `bulk_productions_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- products / repacks / purchases (finished goods & restock)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `formula_id` int NOT NULL,
  `bottle_material_id` int DEFAULT NULL,
  `size_ml` decimal(10,2) NOT NULL DEFAULT '50.00',
  `stock` int NOT NULL DEFAULT '0',
  `min_stock` int NOT NULL DEFAULT '0',
  `harga_jual` decimal(12,2) NOT NULL DEFAULT '0.00',
  `deskripsi` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `formula_id` (`formula_id`),
  KEY `bottle_material_id` (`bottle_material_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `products_ibfk_2` FOREIGN KEY (`bottle_material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `repacks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `qty` int NOT NULL,
  `bulk_used_ml` decimal(12,2) NOT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `repacks_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchases` (
  `id` int NOT NULL AUTO_INCREMENT,
  `material_id` int NOT NULL,
  `qty` decimal(12,2) NOT NULL,
  `harga_satuan` decimal(12,2) DEFAULT '0.00',
  `total_harga` decimal(12,2) DEFAULT '0.00',
  `supplier` varchar(200) DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `material_id` (`material_id`),
  CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- sales_orders / sales_items (modern POS)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sales_orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_no` varchar(50) NOT NULL,
  `channel` varchar(50) NOT NULL DEFAULT 'Offline Store',
  `status` enum('paid','pending','cancelled') NOT NULL DEFAULT 'paid',
  `customer` varchar(200) DEFAULT 'Pelanggan Umum',
  `total_harga` decimal(12,2) NOT NULL DEFAULT '0.00',
  `catatan` text,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_no` (`order_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sales_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `product_id` int NOT NULL,
  `qty` int NOT NULL,
  `harga_satuan` decimal(12,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(12,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `sales_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `sales_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sales_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- pembelian / detail_pembelian / penjualan / detail_penjualan (legacy POS)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `no_faktur` varchar(50) NOT NULL,
  `vendor_id` int DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `total_harga` decimal(12,2) NOT NULL,
  `tanggal_pembelian` date NOT NULL,
  `status` enum('pending','completed') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `no_faktur` (`no_faktur`),
  KEY `vendor_id` (`vendor_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `pembelian_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE SET NULL,
  CONSTRAINT `pembelian_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `detail_pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pembelian_id` int DEFAULT NULL,
  `barang_id` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `harga_satuan` decimal(10,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `pembelian_id` (`pembelian_id`),
  KEY `barang_id` (`barang_id`),
  CONSTRAINT `detail_pembelian_ibfk_1` FOREIGN KEY (`pembelian_id`) REFERENCES `pembelian` (`id`) ON DELETE CASCADE,
  CONSTRAINT `detail_pembelian_ibfk_2` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `no_transaksi` varchar(50) NOT NULL,
  `user_id` int DEFAULT NULL,
  `customer_id` int DEFAULT NULL,
  `diskon` decimal(12,2) NOT NULL,
  `ppn` decimal(12,2) NOT NULL,
  `total_harga` decimal(12,2) NOT NULL,
  `total_bayar` decimal(12,2) NOT NULL,
  `kembalian` decimal(12,2) NOT NULL,
  `note` text,
  `tanggal_penjualan` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `no_transaksi` (`no_transaksi`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `penjualan_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `detail_penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `penjualan_id` int DEFAULT NULL,
  `barang_id` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `harga_satuan` decimal(10,2) NOT NULL,
  `diskon` decimal(10,2) DEFAULT '0.00',
  `subtotal` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `penjualan_id` (`penjualan_id`),
  KEY `barang_id` (`barang_id`),
  CONSTRAINT `detail_penjualan_ibfk_1` FOREIGN KEY (`penjualan_id`) REFERENCES `penjualan` (`id`) ON DELETE CASCADE,
  CONSTRAINT `detail_penjualan_ibfk_2` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- assets (lab & store equipment)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `qty` int NOT NULL DEFAULT '1',
  `location` varchar(100) DEFAULT 'Laboratorium',
  `condition_status` varchar(50) NOT NULL DEFAULT 'Baik',
  `notes` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- audit_logs (activity audit trail)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action` varchar(100) NOT NULL,
  `detail` text,
  `user_email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- pengaturan (key-value shop settings)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pengaturan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kunci` varchar(100) NOT NULL,
  `nilai` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kunci` (`kunci`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED: MASTER MATERIAL (installation master data)
-- ============================================================================
INSERT INTO `materials` (`id`, `name`, `category`, `unit`, `stock`, `min_stock`, `harga_beli`) VALUES
  (1, 'Bibit Vanilla Bourbon Pure', 'Bibit', 'ml', 450.00, 100.00, 1500.00),
  (2, 'Bibit Royal Oud Wood Grade A', 'Bibit', 'ml', 320.00, 80.00, 2200.00),
  (3, 'Bibit Calabrian Bergamot', 'Bibit', 'ml', 80.00, 100.00, 1200.00),
  (4, 'Bibit Damask Rose Extract', 'Bibit', 'ml', 15.00, 50.00, 3000.00),
  (5, 'Alkohol 96% Perfume Grade Deodorized', 'Solvent', 'ml', 4500.00, 1000.00, 60.00),
  (6, 'Fixative DPG (Dipropylene Glycol)', 'Fixative', 'ml', 850.00, 200.00, 250.00),
  (7, 'Botol Kaca Amber 50ml + Atomizer Gold', 'Botol', 'pcs', 120.00, 30.00, 8500.00),
  (8, 'Botol Kaca Clear Luxury 30ml + Atomizer Black', 'Botol', 'pcs', 95.00, 25.00, 7500.00),
  (9, 'Label Metallic Gold IR Signature', 'Label', 'pcs', 250.00, 50.00, 1200.00),
  (10, 'Hardbox Luxury Gift IR 50ml', 'Packaging', 'pcs', 45.00, 20.00, 15000.00),
  (16, 'Bulgary Jasmine', 'Bibit', 'ml', 1000.00, 100.00, 150.00);

-- ============================================================================
-- SEED: PENGATURAN (installation defaults, editable by Admin)
-- ============================================================================
INSERT INTO `pengaturan` (`id`, `kunci`, `nilai`) VALUES
  (1, 'nama_toko', 'IR Parfum'),
  (2, 'alamat_toko', 'Karawang, Jawa Barat'),
  (3, 'telepon_toko', '089675680364'),
  (4, 'email_toko', 'ircollections025@gmail.com'),
  (5, 'ppn_persen', '10'),
  (6, 'footer_struk', 'Terima kasih atas kunjungan Anda!'),
  (7, 'warna_primary', '#C6A64B'),
  (8, 'warna_secondary', '#9E8235'),
  (9, 'warna_sidebar', '#111111'),
  (10, 'warna_sidebar_header', '#0B0B0B'),
  (11, 'warna_success', '#22c55e'),
  (12, 'warna_danger', '#ef4444'),
  (13, 'warna_warning', '#f59e0b'),
  (14, 'warna_info', '#3b82f6'),
  (16, 'deskripsi_toko', 'Haute Parfumerie & Signature Pure Extrait'),
  (20, 'catatan_struk', 'Terima kasih telah berbelanja di IR Parfum.');
