-- Instalasi tabel riwayat tutup buku tahunan (MySQL/MariaDB).
-- Pilih database aplikasi di phpMyAdmin, kemudian impor file ini.
-- Prasyarat: migrasi jurnal sudah terpasang (tabel akun_jurnals dan kolom
-- jurnal_id pada buku_besars). File ini HANYA membuat struktur, tidak menutup
-- tahun mana pun dan tidak mengubah saldo/transaksi yang sudah ada.
-- Aman diimpor ulang: CREATE TABLE IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS `tutup_buku_tahunans` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tahun` SMALLINT UNSIGNED NOT NULL,
    `jurnal_id` BIGINT UNSIGNED NOT NULL,
    `akun_modal_id` BIGINT UNSIGNED NOT NULL,
    `laba_buku_besar` BIGINT NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `tutup_buku_tahunans_tahun_unique` (`tahun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
