-- Contoh ERP: alur Undangan Produksi, 15 Desember 2026.
-- Cadangkan database, hentikan penggunaan aplikasi sementara, lalu pilih database Contoh di phpMyAdmin.
-- Jalankan sebelum memakai kode baru jika migrasi Artisan belum diterapkan.

SET @contoh_production_migration = '2026_12_15_082446_add_production_workflow_to_orders_table';

-- Tambahkan hanya kolom yang belum ada agar impor dapat diulang setelah kegagalan parsial.
SET @contoh_production_columns = (
  SELECT GROUP_CONCAT(CONCAT('ADD COLUMN `', wanted.column_name, '` ', wanted.column_type)
    ORDER BY wanted.position SEPARATOR ', ')
  FROM (
    SELECT 1 AS position, 'design_owner' AS column_name, 'VARCHAR(150) NULL' AS column_type
    UNION ALL SELECT 2, 'design_activity_at', 'TIMESTAMP NULL'
    UNION ALL SELECT 3, 'production_vendor', 'VARCHAR(50) NULL'
    UNION ALL SELECT 4, 'design_review', 'JSON NULL'
    UNION ALL SELECT 5, 'approved_design_path', 'VARCHAR(255) NULL'
    UNION ALL SELECT 6, 'cost_lines', 'JSON NULL'
  ) AS wanted
  LEFT JOIN information_schema.COLUMNS AS existing
    ON existing.TABLE_SCHEMA = DATABASE()
    AND existing.TABLE_NAME = 'orders'
    AND existing.COLUMN_NAME = wanted.column_name
  WHERE existing.COLUMN_NAME IS NULL
);
SET @contoh_production_ddl = COALESCE(
  CONCAT('ALTER TABLE `orders` ', @contoh_production_columns),
  'SELECT ''KOLOM_ALUR_PRODUKSI_SUDAH_ADA'' AS `hasil_kolom`'
);
PREPARE contoh_production_upgrade FROM @contoh_production_ddl;
EXECUTE contoh_production_upgrade;
DEALLOCATE PREPARE contoh_production_upgrade;

-- DDL MySQL mengakhiri transaksi. Mulai transaksi baru untuk data order dan riwayat migrasi.
START TRANSACTION;
SET @contoh_production_pending = NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = @contoh_production_migration
);

UPDATE `orders`
SET `current_stage` = CASE `current_stage`
    WHEN 'DP Diterima' THEN 'Order Masuk'
    WHEN 'ACC Design' THEN 'ACC'
    WHEN 'Produksi' THEN 'Produksi dan Finishing'
    WHEN 'Finishing' THEN 'Produksi dan Finishing'
    WHEN 'Pelunasan' THEN 'Pelunasan dan Pengiriman'
  END,
  `version` = `version` + 1
WHERE @contoh_production_pending
  AND `type` = 'undangan_produksi'
  AND `current_stage` IN ('DP Diterima', 'ACC Design', 'Produksi', 'Finishing', 'Pelunasan');

SET @contoh_production_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT @contoh_production_migration, @contoh_production_batch
WHERE @contoh_production_pending;

COMMIT;
SELECT 'UPGRADE_ALUR_PRODUKSI_SELESAI' AS `hasil_upgrade`;
