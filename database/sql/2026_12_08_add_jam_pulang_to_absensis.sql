-- Kolom jam pulang absensi (MySQL/MariaDB).
-- Pilih database aplikasi di phpMyAdmin, lalu impor file ini.
-- Aman diimpor ulang: kolom hanya ditambahkan jika belum ada.
-- Setara migrasi 2026_12_08_000001_add_jam_pulang_to_absensis_table.php.

SET @kolom_ada = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'absensis'
      AND COLUMN_NAME = 'jam_pulang'
);

SET @posisi = (
    SELECT IF(COUNT(*) > 0, ' AFTER `jam_masuk`', '')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'absensis'
      AND COLUMN_NAME = 'jam_masuk'
);

SET @sql = IF(
    @kolom_ada = 0,
    CONCAT('ALTER TABLE `absensis` ADD COLUMN `jam_pulang` TIME NULL', @posisi),
    'SELECT ''Kolom jam_pulang sudah ada, tidak ada perubahan.'''
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
