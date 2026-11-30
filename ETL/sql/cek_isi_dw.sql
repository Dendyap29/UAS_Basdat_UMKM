-- Jumlah baris pasti tiap tabel DW (jalankan di HeidiSQL, database umkm_dw).
-- Kolom "Rows" di daftar tabel HeidiSQL hanya perkiraan MySQL, jadi pakai query ini.
SELECT 'dim_waktu' AS tabel, COUNT(*) AS jumlah_baris FROM umkm_dw.dim_waktu
UNION ALL SELECT 'dim_produk', COUNT(*) FROM umkm_dw.dim_produk
UNION ALL SELECT 'dim_promo', COUNT(*) FROM umkm_dw.dim_promo
UNION ALL SELECT 'dim_transaksi', COUNT(*) FROM umkm_dw.dim_transaksi
UNION ALL SELECT 'dim_supplier', COUNT(*) FROM umkm_dw.dim_supplier
UNION ALL SELECT 'dim_jenis_pengeluaran', COUNT(*) FROM umkm_dw.dim_jenis_pengeluaran
UNION ALL SELECT 'fact_penjualan', COUNT(*) FROM umkm_dw.fact_penjualan
UNION ALL SELECT 'fact_pembelian', COUNT(*) FROM umkm_dw.fact_pembelian
UNION ALL SELECT 'fact_biaya_operasional', COUNT(*) FROM umkm_dw.fact_biaya_operasional;
