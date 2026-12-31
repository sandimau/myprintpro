-- Pilih database MyPrintPro di phpMyAdmin, lalu impor file ini.
-- Prasyarat: struktur jurnal sudah terpasang (lihat fitur_aset_tetap.sql).
-- Bisa dijalankan ulang tanpa menimpa kontrak, saldo, atau akun yang sudah ada.

CREATE TABLE IF NOT EXISTS `produk_sewas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cabang_id` BIGINT UNSIGNED DEFAULT NULL,
  `produk_id` BIGINT UNSIGNED NOT NULL,
  `kontak_id` BIGINT UNSIGNED NOT NULL,
  `tanggal_mulai` DATE NOT NULL,
  `waktu_sewa` SMALLINT UNSIGNED NOT NULL,
  `harga` BIGINT UNSIGNED NOT NULL,
  `saldo` BIGINT UNSIGNED NOT NULL,
  `keterangan` VARCHAR(255) DEFAULT NULL,
  `akun_detail_id` BIGINT UNSIGNED DEFAULT NULL,
  `akun_dimuka_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `produk_sewas_saldo_tanggal_mulai_index` (`saldo`, `tanggal_mulai`),
  CONSTRAINT `produk_sewas_cabang_id_foreign`
    FOREIGN KEY (`cabang_id`) REFERENCES `cabangs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `produk_sewas_produk_id_foreign`
    FOREIGN KEY (`produk_id`) REFERENCES `produks` (`id`),
  CONSTRAINT `produk_sewas_kontak_id_foreign`
    FOREIGN KEY (`kontak_id`) REFERENCES `kontaks` (`id`),
  CONSTRAINT `produk_sewas_akun_detail_id_foreign`
    FOREIGN KEY (`akun_detail_id`) REFERENCES `akun_details` (`id`),
  CONSTRAINT `produk_sewas_akun_dimuka_id_foreign`
    FOREIGN KEY (`akun_dimuka_id`) REFERENCES `akun_details` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `produk_sewa_details` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sewa_id` BIGINT UNSIGNED NOT NULL,
  `tanggal` DATE NOT NULL,
  `kode` CHAR(3) NOT NULL,
  `debet` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `kredit` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `jurnal_id` BIGINT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `produk_sewa_details_sewa_id_kode_tanggal_unique` (`sewa_id`, `kode`, `tanggal`),
  CONSTRAINT `produk_sewa_details_sewa_id_foreign`
    FOREIGN KEY (`sewa_id`) REFERENCES `produk_sewas` (`id`),
  CONSTRAINT `produk_sewa_details_jurnal_id_foreign`
    FOREIGN KEY (`jurnal_id`) REFERENCES `akun_jurnals` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

-- Kategori aset lancar memakai induk akun yang sama dengan aset tetap.
INSERT INTO `akun_kategoris` (`nama`, `akun_id`, `created_at`, `updated_at`)
SELECT 'aset lancar', `akun_id`, NOW(), NOW()
FROM `akun_kategoris`
WHERE `nama` = 'aset tetap' AND `deleted_at` IS NULL AND `akun_id` IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM `akun_kategoris` WHERE `nama` = 'aset lancar' AND `deleted_at` IS NULL
  )
ORDER BY `id`
LIMIT 1;

INSERT INTO `akun_details` (`nama`, `saldo`, `akun_kategori_id`, `created_at`, `updated_at`)
SELECT '11501 Sewa Dibayar Dimuka', 0, `id`, NOW(), NOW()
FROM `akun_kategoris`
WHERE `nama` = 'aset lancar' AND `deleted_at` IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM `akun_details` WHERE `nama` LIKE '11501 %' AND `deleted_at` IS NULL
  )
ORDER BY `id`
LIMIT 1;

INSERT INTO `akun_details` (`nama`, `saldo`, `akun_kategori_id`, `created_at`, `updated_at`)
SELECT '52204 Beban Sewa', 0, `id`, NOW(), NOW()
FROM `akun_kategoris`
WHERE `nama` = 'operasional' AND `deleted_at` IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM `akun_details` WHERE `nama` LIKE '52204 %' AND `deleted_at` IS NULL
  )
ORDER BY `id`
LIMIT 1;

-- Tandai migrasi agar Laravel tidak mencoba membuat ulang tabel setelah impor.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_31_000001_create_produk_sewa_tables', `batch_baru`
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS `batch_baru` FROM `migrations`) AS `batch_terakhir`
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_31_000001_create_produk_sewa_tables'
  )
  AND EXISTS (SELECT 1 FROM `akun_details` WHERE `nama` LIKE '11501 %' AND `deleted_at` IS NULL)
  AND EXISTS (SELECT 1 FROM `akun_details` WHERE `nama` LIKE '52204 %' AND `deleted_at` IS NULL);

COMMIT;

SELECT CASE WHEN EXISTS (
  SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_31_000001_create_produk_sewa_tables'
) AND EXISTS (SELECT 1 FROM `akun_details` WHERE `nama` LIKE '11501 %' AND `deleted_at` IS NULL)
  AND EXISTS (SELECT 1 FROM `akun_details` WHERE `nama` LIKE '52204 %' AND `deleted_at` IS NULL)
  THEN 'Fitur sewa siap'
  ELSE 'Akun sewa belum lengkap. Periksa kategori aset lancar/aset tetap dan operasional, lalu ulangi impor.'
END AS `status_impor`;
