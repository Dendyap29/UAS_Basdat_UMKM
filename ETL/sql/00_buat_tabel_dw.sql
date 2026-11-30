-- DDL star schema Data Warehouse FORMA (umkm_dw): 6 dimensi + 3 fakta.
-- Setara dengan migrasi database/migrations/dw/2026_11_30_000001_create_star_schema_umkm_dw.php.
-- Dipakai langkah pertama job Pentaho: membuat tabel jika belum ada (isi dimuat ETL).
-- Rancangan: docs/KONSEP_STAR_SCHEMA_DW.md, diagram: star_schema/.

CREATE DATABASE IF NOT EXISTS umkm_dw CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE umkm_dw;

SET FOREIGN_KEY_CHECKS = 0;


CREATE TABLE IF NOT EXISTS `dim_waktu` (
  `tanggal_key` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `hari_ke` tinyint unsigned NOT NULL,
  `nama_hari` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bulan` tinyint unsigned NOT NULL,
  `nama_bulan` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kuartal` tinyint unsigned NOT NULL,
  `tahun` smallint unsigned NOT NULL,
  PRIMARY KEY (`tanggal_key`),
  UNIQUE KEY `dim_waktu_tanggal_unique` (`tanggal`),
  KEY `dim_waktu_tahun_bulan_index` (`tahun`,`bulan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dim_produk` (
  `produk_key` int unsigned NOT NULL AUTO_INCREMENT,
  `id_varian` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_produk` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kategori` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_produk` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ukuran` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `warna` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`produk_key`),
  UNIQUE KEY `dim_produk_id_varian_unique` (`id_varian`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dim_promo` (
  `promo_key` int unsigned NOT NULL,
  `id_promo` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_promo` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `persen_diskon` decimal(5,2) NOT NULL,
  `tanggal_mulai` date DEFAULT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `durasi_hari` int unsigned DEFAULT NULL,
  PRIMARY KEY (`promo_key`),
  UNIQUE KEY `dim_promo_id_promo_unique` (`id_promo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dim_transaksi` (
  `transaksi_key` tinyint unsigned NOT NULL,
  `kanal` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `metode_bayar` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tipe_pelanggan` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`transaksi_key`),
  UNIQUE KEY `dim_transaksi_kanal_metode_bayar_tipe_pelanggan_unique` (`kanal`,`metode_bayar`,`tipe_pelanggan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dim_supplier` (
  `supplier_key` int unsigned NOT NULL AUTO_INCREMENT,
  `id_supplier` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_supplier` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kota` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`supplier_key`),
  UNIQUE KEY `dim_supplier_id_supplier_unique` (`id_supplier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dim_jenis_pengeluaran` (
  `jenis_pengeluaran_key` tinyint unsigned NOT NULL,
  `kode_jenis` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_jenis` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kelompok_biaya` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`jenis_pengeluaran_key`),
  UNIQUE KEY `dim_jenis_pengeluaran_kode_jenis_unique` (`kode_jenis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fact_penjualan` (
  `penjualan_key` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tanggal_key` int unsigned NOT NULL,
  `produk_key` int unsigned NOT NULL,
  `promo_key` int unsigned NOT NULL,
  `transaksi_key` tinyint unsigned NOT NULL,
  `no_nota` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jam` tinyint unsigned NOT NULL,
  `qty` int unsigned NOT NULL,
  `omzet` decimal(15,2) NOT NULL,
  `diskon_promo` decimal(15,2) NOT NULL,
  `hpp` decimal(15,2) NOT NULL,
  `laba_kotor` decimal(15,2) NOT NULL,
  PRIMARY KEY (`penjualan_key`),
  KEY `fact_penjualan_tanggal_key_foreign` (`tanggal_key`),
  KEY `fact_penjualan_produk_key_foreign` (`produk_key`),
  KEY `fact_penjualan_promo_key_foreign` (`promo_key`),
  KEY `fact_penjualan_transaksi_key_foreign` (`transaksi_key`),
  KEY `fact_penjualan_no_nota_index` (`no_nota`),
  CONSTRAINT `fact_penjualan_produk_key_foreign` FOREIGN KEY (`produk_key`) REFERENCES `dim_produk` (`produk_key`),
  CONSTRAINT `fact_penjualan_promo_key_foreign` FOREIGN KEY (`promo_key`) REFERENCES `dim_promo` (`promo_key`),
  CONSTRAINT `fact_penjualan_tanggal_key_foreign` FOREIGN KEY (`tanggal_key`) REFERENCES `dim_waktu` (`tanggal_key`),
  CONSTRAINT `fact_penjualan_transaksi_key_foreign` FOREIGN KEY (`transaksi_key`) REFERENCES `dim_transaksi` (`transaksi_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fact_pembelian` (
  `pembelian_key` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tanggal_key` int unsigned NOT NULL,
  `produk_key` int unsigned NOT NULL,
  `supplier_key` int unsigned NOT NULL,
  `no_pembelian` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `qty_beli` int unsigned NOT NULL,
  `nilai_pembelian` decimal(15,2) NOT NULL,
  PRIMARY KEY (`pembelian_key`),
  KEY `fact_pembelian_tanggal_key_foreign` (`tanggal_key`),
  KEY `fact_pembelian_produk_key_foreign` (`produk_key`),
  KEY `fact_pembelian_supplier_key_foreign` (`supplier_key`),
  CONSTRAINT `fact_pembelian_produk_key_foreign` FOREIGN KEY (`produk_key`) REFERENCES `dim_produk` (`produk_key`),
  CONSTRAINT `fact_pembelian_supplier_key_foreign` FOREIGN KEY (`supplier_key`) REFERENCES `dim_supplier` (`supplier_key`),
  CONSTRAINT `fact_pembelian_tanggal_key_foreign` FOREIGN KEY (`tanggal_key`) REFERENCES `dim_waktu` (`tanggal_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fact_biaya_operasional` (
  `biaya_key` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tanggal_key` int unsigned NOT NULL,
  `jenis_pengeluaran_key` tinyint unsigned NOT NULL,
  `no_pengeluaran` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(15,2) NOT NULL,
  PRIMARY KEY (`biaya_key`),
  KEY `fact_biaya_operasional_tanggal_key_foreign` (`tanggal_key`),
  KEY `fact_biaya_operasional_jenis_pengeluaran_key_foreign` (`jenis_pengeluaran_key`),
  CONSTRAINT `fact_biaya_operasional_jenis_pengeluaran_key_foreign` FOREIGN KEY (`jenis_pengeluaran_key`) REFERENCES `dim_jenis_pengeluaran` (`jenis_pengeluaran_key`),
  CONSTRAINT `fact_biaya_operasional_tanggal_key_foreign` FOREIGN KEY (`tanggal_key`) REFERENCES `dim_waktu` (`tanggal_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
