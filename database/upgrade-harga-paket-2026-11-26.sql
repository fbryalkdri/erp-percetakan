-- Contoh ERP: harga paket berulang dan sisa satuan, 26 November 2026.
-- Backup database, lalu pilih database Contoh yang aktif di phpMyAdmin.
-- Kolom baru nullable; data harga, order, dan pembayaran lama dipertahankan.

SET @contoh_package_product_sql = (
  SELECT IF(COUNT(*) = 0, 'ALTER TABLE `products` ADD COLUMN `package_pricing` JSON NULL',
    'SELECT ''KOLOM_PAKET_PRODUK_SUDAH_ADA'' AS `hasil_kolom`')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'package_pricing'
);
PREPARE contoh_package_upgrade FROM @contoh_package_product_sql;
EXECUTE contoh_package_upgrade;
DEALLOCATE PREPARE contoh_package_upgrade;

SET @contoh_package_order_sql = (
  SELECT IF(COUNT(*) = 0, 'ALTER TABLE `orders` ADD COLUMN `package_pricing` JSON NULL',
    'SELECT ''KOLOM_PAKET_ORDER_SUDAH_ADA'' AS `hasil_kolom`')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'package_pricing'
);
PREPARE contoh_package_upgrade FROM @contoh_package_order_sql;
EXECUTE contoh_package_upgrade;
DEALLOCATE PREPARE contoh_package_upgrade;

SET @contoh_package_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_145503_add_package_pricing_to_products_and_orders_tables', @contoh_package_batch
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_145503_add_package_pricing_to_products_and_orders_tables'
);
SELECT 'UPGRADE_HARGA_PAKET_SELESAI' AS `hasil_upgrade`;
