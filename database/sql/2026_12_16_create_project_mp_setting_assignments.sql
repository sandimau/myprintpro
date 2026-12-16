-- Versi MySQL/MariaDB untuk migrasi project_mp_setting_assignments.
-- Pilih database aplikasi di phpMyAdmin, lalu impor file ini lewat tab Import.
-- Prasyarat: tabel project_mp_details, pemproses, produksis, dan migrations sudah ada.
-- Setelah impor, migrasi Laravel yang sama akan tercatat sebagai sudah dijalankan.

CREATE TABLE IF NOT EXISTS `project_mp_setting_assignments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `project_mp_detail_id` BIGINT UNSIGNED NOT NULL,
    `pemproses_id` BIGINT UNSIGNED NOT NULL,
    `pemproses_nama` VARCHAR(255) NOT NULL,
    `started_at` DATETIME NOT NULL,
    `ended_at` DATETIME DEFAULT NULL,
    `completed` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `mp_setting_detail_end_index` (`project_mp_detail_id`, `ended_at`),
    KEY `mp_setting_period_index` (`ended_at`, `started_at`),
    CONSTRAINT `mp_setting_detail_fk` FOREIGN KEY (`project_mp_detail_id`)
        REFERENCES `project_mp_details` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

SET @mp_setting_migration := '2026_12_16_000001_create_project_mp_setting_assignments_table';

-- Isi hanya pekerjaan yang masih berada di Setting ketika migrasi dijalankan.
INSERT INTO `project_mp_setting_assignments`
    (`project_mp_detail_id`, `pemproses_id`, `pemproses_nama`, `started_at`)
SELECT detail.`id`, p.`id`, p.`nama`, UTC_TIMESTAMP() + INTERVAL 7 HOUR
FROM `project_mp_details` AS detail
JOIN `pemproses` AS p ON p.`id` = detail.`pemproses_id`
JOIN `produksis` AS posisi ON posisi.`id` = detail.`produksi_id`
LEFT JOIN `project_mp_setting_assignments` AS tugas ON tugas.`project_mp_detail_id` = detail.`id`
WHERE p.`kategori` = 'setting'
    AND posisi.`grup` = 'Setting'
    AND posisi.`deleted_at` IS NULL
    AND tugas.`id` IS NULL
    AND NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = @mp_setting_migration);

SET @mp_setting_batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT @mp_setting_migration, @mp_setting_batch
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = @mp_setting_migration);

COMMIT;
