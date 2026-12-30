-- Contoh ERP: upgrade rekening dan tanggal acara opsional, 21 November 2026.
-- Pilih database Contoh yang sudah digunakan di phpMyAdmin sebelum menjalankan.
-- Buat backup database terlebih dahulu. Data akun, order, dan pembayaran dipertahankan.

CREATE TABLE IF NOT EXISTS `bank_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `holder` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bank_accounts_key_unique` (`key`),
  KEY `bank_accounts_active_index` (`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `orders` MODIFY `event_date` date NULL DEFAULT NULL;
ALTER TABLE `rental_bookings` MODIFY `event_date` date NULL DEFAULT NULL;

SET @contoh_upgrade_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_21_115734_make_order_event_dates_nullable', @contoh_upgrade_batch
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_21_115734_make_order_event_dates_nullable'
);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_21_115735_create_bank_accounts_table', @contoh_upgrade_batch
WHERE NOT EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_21_115735_create_bank_accounts_table'
);

SELECT 'UPGRADE_REKENING_TANGGAL_SELESAI' AS `hasil_upgrade`;
