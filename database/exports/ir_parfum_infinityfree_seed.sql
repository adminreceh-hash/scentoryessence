-- ============================================================================
-- IR PARFUM — SEED INFINITYFREE (data master awal, sumber: migration kanonik
-- 0001_core_schema.sql — BUKAN data hasil pengujian)
-- Isi: 11 bahan master (materials) + 16 pengaturan default (pengaturan).
-- TIDAK berisi: akun Owner/Admin, akun uji, reseller, transaksi, data pribadi,
-- kredensial, atau password default apa pun.
-- Import: phpMyAdmin → Import (setelah schema diimpor lebih dulu).
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- SEED: MASTER MATERIAL (installation master data)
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

-- SEED: PENGATURAN (installation defaults, editable by Admin)
INSERT INTO `pengaturan` (`id`, `kunci`, `nilai`) VALUES
  (1, 'nama_toko', 'IR Parfum'),
  (2, 'alamat_toko', 'Karawang, Jawa Barat'),
  (3, 'telepon_toko', '089675680364'),
  (4, 'email_toko', 'ircollections025@gmail.com'),
  (5, 'ppn_persen', '-'),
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

SET FOREIGN_KEY_CHECKS = 1;
