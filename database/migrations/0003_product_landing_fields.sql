-- ============================================================================
-- IR PARFUM / IR COLLECTIONS — MIGRATION 0003: PRODUCT LANDING FIELDS (ADDITIVE)
-- Adds four nullable columns to `products` for the public landing page:
--   image_path      : validated asset path (assets/...) or media_public.php?id=N
--   kategori_aroma  : aroma category label shown on product cards
--   karakter_aroma  : olfactory notes composition (Top/Heart/Base)
--   label_produk    : badge label (e.g. "Signature Pure Extrait")
--
-- NON-DESTRUCTIVE: only ADD COLUMN. No DROP/TRUNCATE/UPDATE.
-- Partial-failure safe: apply via install.php (fresh installs) or
-- database/apply_product_landing_fields.php (existing databases); both
-- check information_schema per column and skip columns that already exist.
-- ============================================================================

ALTER TABLE `products` ADD COLUMN `image_path` varchar(255) DEFAULT NULL AFTER `deskripsi`;

ALTER TABLE `products` ADD COLUMN `kategori_aroma` varchar(100) DEFAULT NULL AFTER `image_path`;

ALTER TABLE `products` ADD COLUMN `karakter_aroma` text DEFAULT NULL AFTER `kategori_aroma`;

ALTER TABLE `products` ADD COLUMN `label_produk` varchar(100) DEFAULT NULL AFTER `karakter_aroma`;
