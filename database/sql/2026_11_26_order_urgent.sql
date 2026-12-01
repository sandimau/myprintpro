-- Instalasi penanda urgent untuk order marketplace dan offline (MySQL/MariaDB).
-- Pilih database aplikasi di phpMyAdmin, lalu impor file ini melalui tab Import.
-- Prasyarat: tabel project_mps, orders, dan pemproses sudah ada.
-- Aman diimpor ulang: tidak menghapus tanda urgent yang sudah diubah pengguna.
-- Database lokal yang sudah menjalankan migrasi PHP urgent tidak perlu mengimpor ulang.

SET @project_urgent_new := (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_mps' AND COLUMN_NAME = 'is_urgent'
);
SET @urgent_sql := IF(@project_urgent_new,
    'ALTER TABLE `project_mps` ADD COLUMN `is_urgent` TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT 1');
PREPARE urgent_stmt FROM @urgent_sql;
EXECUTE urgent_stmt;
DEALLOCATE PREPARE urgent_stmt;

-- Migrasikan status lama URG hanya saat kolom baru pertama kali dibuat.
SET @urgent_sql := IF(@project_urgent_new AND
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_mps' AND COLUMN_NAME = 'pemproses_id') > 0,
    'UPDATE `project_mps` SET `is_urgent` = 1 WHERE `pemproses_id` IN (SELECT `id` FROM `pemproses` WHERE UPPER(TRIM(`nama`)) = ''URG'')',
    'SELECT 1');
PREPARE urgent_stmt FROM @urgent_sql;
EXECUTE urgent_stmt;
DEALLOCATE PREPARE urgent_stmt;

SET @order_urgent_new := (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'is_urgent'
);
SET @urgent_sql := IF(@order_urgent_new,
    'ALTER TABLE `orders` ADD COLUMN `is_urgent` TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT 1');
PREPARE urgent_stmt FROM @urgent_sql;
EXECUTE urgent_stmt;
DEALLOCATE PREPARE urgent_stmt;

SET @urgent_sql := IF(@order_urgent_new AND
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pemproses_id') > 0,
    'UPDATE `orders` SET `is_urgent` = 1 WHERE `pemproses_id` IN (SELECT `id` FROM `pemproses` WHERE UPPER(TRIM(`nama`)) = ''URG'')',
    'SELECT 1');
PREPARE urgent_stmt FROM @urgent_sql;
EXECUTE urgent_stmt;
DEALLOCATE PREPARE urgent_stmt;
