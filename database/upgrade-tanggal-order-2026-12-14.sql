-- Contoh ERP: tanggal order untuk input order lama, 14 Desember 2026.
-- Backup database, lalu pilih database Contoh yang aktif di phpMyAdmin.
-- Order yang sudah ada diberi tanggal order sesuai tanggal input; data lain tidak diubah.

SET @contoh_order_date_sql = (
  SELECT IF(COUNT(*) = 0, 'ALTER TABLE `orders` ADD COLUMN `order_date` DATE NULL AFTER `invoice_number`',
    'SELECT ''KOLOM_TANGGAL_ORDER_SUDAH_ADA'' AS `hasil_kolom`')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'order_date'
);
PREPARE contoh_order_date_upgrade FROM @contoh_order_date_sql;
EXECUTE contoh_order_date_upgrade;
DEALLOCATE PREPARE contoh_order_date_upgrade;

UPDATE `orders` SET `order_date` = DATE(`created_at`) WHERE `order_date` IS NULL;

SET @contoh_order_date_index_sql = (
  SELECT IF(COUNT(*) = 0, 'ALTER TABLE `orders` ADD INDEX `orders_order_date_index` (`order_date`)',
    'SELECT ''INDEKS_TANGGAL_ORDER_SUDAH_ADA'' AS `hasil_indeks`')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'orders_order_date_index'
);
PREPARE contoh_order_date_upgrade FROM @contoh_order_date_index_sql;
EXECUTE contoh_order_date_upgrade;
DEALLOCATE PREPARE contoh_order_date_upgrade;

SET @contoh_order_date_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_14_110610_add_order_date_to_orders_table', @contoh_order_date_batch
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_14_110610_add_order_date_to_orders_table'
);
SELECT 'UPGRADE_TANGGAL_ORDER_SELESAI' AS `hasil_upgrade`;
