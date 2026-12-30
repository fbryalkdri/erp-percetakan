-- Terapkan sesudah upgrade-alur-produksi-2026-12-15.sql atau migrasi Artisan setara.
-- Impor ke database Contoh aktif dari phpMyAdmin. Cadangkan database sebelum mulai.
SET @contoh_acc_upgrade_sql = (
  SELECT IF(COUNT(*) = 0, 'ALTER TABLE `orders` ADD COLUMN `acc_workflow` JSON NULL',
    'SELECT ''KOLOM_ACC_SUDAH_ADA'' AS `hasil_kolom`')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'acc_workflow'
);
PREPARE contoh_acc_upgrade FROM @contoh_acc_upgrade_sql;
EXECUTE contoh_acc_upgrade;
DEALLOCATE PREPARE contoh_acc_upgrade;

SET @contoh_acc_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_15_133528_add_acc_workflow_to_orders_table', @contoh_acc_batch
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_15_133528_add_acc_workflow_to_orders_table'
);
SELECT 'UPGRADE_ACC_PIN_HPP_SELESAI' AS `hasil_upgrade`;
