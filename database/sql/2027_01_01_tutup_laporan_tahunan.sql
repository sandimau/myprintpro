-- Versi MySQL/MariaDB untuk dua migrasi arsip tutup laporan tahunan.
-- Pilih database MyPrintPro di phpMyAdmin, lalu impor file ini.
-- Prasyarat: tabel akun_details dan migrations dari database aplikasi sudah ada.
-- Aman diimpor ulang. File ini tidak menutup buku atau mengubah saldo dan transaksi.

CREATE TABLE IF NOT EXISTS `tutup_laporan_tahunans` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tahun` SMALLINT UNSIGNED NOT NULL,
    `laporan` JSON NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `akun_modal_id` BIGINT UNSIGNED NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `tutup_laporan_tahunans_tahun_unique` (`tahun`),
    CONSTRAINT `tutup_laporan_tahunans_akun_modal_id_foreign`
        FOREIGN KEY (`akun_modal_id`) REFERENCES `akun_details` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lengkapi juga database yang baru menjalankan migrasi pertama.
SET @tutup_laporan_sql := IF(
    EXISTS (
        SELECT 1 FROM `information_schema`.`COLUMNS`
        WHERE `TABLE_SCHEMA` = DATABASE()
          AND `TABLE_NAME` = 'tutup_laporan_tahunans'
          AND `COLUMN_NAME` = 'akun_modal_id'
    ),
    'DO 0',
    'ALTER TABLE `tutup_laporan_tahunans` ADD COLUMN `akun_modal_id` BIGINT UNSIGNED NULL'
);
PREPARE tutup_laporan_stmt FROM @tutup_laporan_sql;
EXECUTE tutup_laporan_stmt;
DEALLOCATE PREPARE tutup_laporan_stmt;

SET @tutup_laporan_sql := IF(
    EXISTS (
        SELECT 1 FROM `information_schema`.`REFERENTIAL_CONSTRAINTS`
        WHERE `CONSTRAINT_SCHEMA` = DATABASE()
          AND `TABLE_NAME` = 'tutup_laporan_tahunans'
          AND `CONSTRAINT_NAME` = 'tutup_laporan_tahunans_akun_modal_id_foreign'
    ),
    'DO 0',
    'ALTER TABLE `tutup_laporan_tahunans`
     ADD CONSTRAINT `tutup_laporan_tahunans_akun_modal_id_foreign`
     FOREIGN KEY (`akun_modal_id`) REFERENCES `akun_details` (`id`) ON DELETE RESTRICT'
);
PREPARE tutup_laporan_stmt FROM @tutup_laporan_sql;
EXECUTE tutup_laporan_stmt;
DEALLOCATE PREPARE tutup_laporan_stmt;

START TRANSACTION;

SET @tutup_laporan_batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2027_01_01_000001_create_tutup_laporan_tahunans_table', @tutup_laporan_batch
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2027_01_01_000001_create_tutup_laporan_tahunans_table'
);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2027_01_01_000002_add_akun_modal_to_tutup_laporan_tahunans_table', @tutup_laporan_batch
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2027_01_01_000002_add_akun_modal_to_tutup_laporan_tahunans_table'
);

COMMIT;
