-- Contoh ERP: barang tambahan dalam satu order dan invoice, 26 November 2026.
-- Pilih database Contoh yang sedang digunakan di phpMyAdmin terlebih dahulu.
-- Backup database sebelum menjalankan. Data order dan pembayaran tetap dipertahankan.

SET @contoh_items_ddl = (
  SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `orders` ADD COLUMN `additional_items` JSON NULL AFTER `product_name`',
    'SELECT ''KOLOM_BARANG_TAMBAHAN_SUDAH_ADA'' AS `hasil_kolom`'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'additional_items'
);

PREPARE contoh_items_upgrade FROM @contoh_items_ddl;
EXECUTE contoh_items_upgrade;
DEALLOCATE PREPARE contoh_items_upgrade;

SET @contoh_items_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_105316_add_additional_items_to_orders_table', @contoh_items_batch
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_105316_add_additional_items_to_orders_table'
);

SELECT 'UPGRADE_BARANG_TAMBAHAN_SELESAI' AS `hasil_upgrade`;
