-- Pemeriksaan hasil ETL (bisa dijalankan di HeidiSQL pada database umkm_dw)
SELECT t.*, IF(t.nilai_seharusnya = t.nilai_dw, 'LULUS', 'GAGAL') AS status
FROM (
SELECT 1 AS no, 'Baris fact_penjualan' AS pemeriksaan,
  (SELECT COUNT(*) FROM umkm_pakaian.detail_penjualan d JOIN umkm_pakaian.penjualan p ON p.id_penjualan = d.id_penjualan WHERE p.status_pembayaran = 'BERHASIL' AND p.status_penjualan = 'SELESAI') AS nilai_seharusnya,
  (SELECT COUNT(*) FROM fact_penjualan) AS nilai_dw
UNION ALL
SELECT 2 AS no, 'Jumlah nota' AS pemeriksaan,
  (SELECT COUNT(*) FROM umkm_pakaian.penjualan p WHERE p.status_pembayaran = 'BERHASIL' AND p.status_penjualan = 'SELESAI') AS nilai_seharusnya,
  (SELECT COUNT(DISTINCT no_nota) FROM fact_penjualan) AS nilai_dw
UNION ALL
SELECT 3 AS no, 'Unit terjual' AS pemeriksaan,
  (SELECT SUM(d.jumlah) FROM umkm_pakaian.detail_penjualan d JOIN umkm_pakaian.penjualan p ON p.id_penjualan = d.id_penjualan WHERE p.status_pembayaran = 'BERHASIL' AND p.status_penjualan = 'SELESAI') AS nilai_seharusnya,
  (SELECT SUM(qty) FROM fact_penjualan) AS nilai_dw
UNION ALL
SELECT 4 AS no, 'Total omzet = nominal bayar' AS pemeriksaan,
  (SELECT SUM(p.nominal_bayar) FROM umkm_pakaian.penjualan p WHERE p.status_pembayaran = 'BERHASIL' AND p.status_penjualan = 'SELESAI') AS nilai_seharusnya,
  (SELECT SUM(omzet) FROM fact_penjualan) AS nilai_dw
UNION ALL
SELECT 5 AS no, 'Nota yang omzetnya selisih' AS pemeriksaan,
  (SELECT 0) AS nilai_seharusnya,
  (SELECT COUNT(*) FROM (SELECT no_nota, SUM(omzet) AS omzet FROM fact_penjualan GROUP BY no_nota) f JOIN umkm_pakaian.penjualan p ON p.id_penjualan = f.no_nota WHERE f.omzet <> p.nominal_bayar) AS nilai_dw
UNION ALL
SELECT 6 AS no, 'Baris laba salah atau HPP kosong' AS pemeriksaan,
  (SELECT 0) AS nilai_seharusnya,
  (SELECT COUNT(*) FROM fact_penjualan WHERE omzet - hpp <> laba_kotor OR hpp = 0 OR omzet < hpp) AS nilai_dw
UNION ALL
SELECT 7 AS no, 'Baris fact_pembelian' AS pemeriksaan,
  (SELECT COUNT(*) FROM umkm_pakaian.detail_pembelian d JOIN umkm_pakaian.pembelian_produk b ON b.id_pembelian = d.id_pembelian WHERE b.status_pembelian = 'DITERIMA') AS nilai_seharusnya,
  (SELECT COUNT(*) FROM fact_pembelian) AS nilai_dw
UNION ALL
SELECT 8 AS no, 'Total nilai pembelian' AS pemeriksaan,
  (SELECT SUM(d.jumlah * d.harga_satuan) FROM umkm_pakaian.detail_pembelian d JOIN umkm_pakaian.pembelian_produk b ON b.id_pembelian = d.id_pembelian WHERE b.status_pembelian = 'DITERIMA') AS nilai_seharusnya,
  (SELECT SUM(nilai_pembelian) FROM fact_pembelian) AS nilai_dw
UNION ALL
SELECT 9 AS no, 'Baris fact_biaya_operasional' AS pemeriksaan,
  (SELECT COUNT(*) FROM umkm_pakaian.pengeluaran WHERE jenis_pengeluaran <> 'PEMBELIAN_PRODUK') AS nilai_seharusnya,
  (SELECT COUNT(*) FROM fact_biaya_operasional) AS nilai_dw
UNION ALL
SELECT 10 AS no, 'Total biaya operasional' AS pemeriksaan,
  (SELECT SUM(nominal) FROM umkm_pakaian.pengeluaran WHERE jenis_pengeluaran <> 'PEMBELIAN_PRODUK') AS nilai_seharusnya,
  (SELECT SUM(nominal) FROM fact_biaya_operasional) AS nilai_dw
UNION ALL
SELECT 11 AS no, 'dim_waktu tanpa tanggal bolong' AS pemeriksaan,
  (SELECT DATEDIFF(MAX(tanggal), MIN(tanggal)) + 1 FROM dim_waktu) AS nilai_seharusnya,
  (SELECT COUNT(*) FROM dim_waktu) AS nilai_dw
UNION ALL
SELECT 12 AS no, 'dim_produk = jumlah varian' AS pemeriksaan,
  (SELECT COUNT(*) FROM umkm_pakaian.varian_produk) AS nilai_seharusnya,
  (SELECT COUNT(*) FROM dim_produk) AS nilai_dw
UNION ALL
SELECT 13 AS no, 'dim_promo = jumlah promo + 1' AS pemeriksaan,
  (SELECT COUNT(*) + 1 FROM umkm_pakaian.promo) AS nilai_seharusnya,
  (SELECT COUNT(*) FROM dim_promo) AS nilai_dw
UNION ALL
SELECT 14 AS no, 'dim_supplier = jumlah supplier' AS pemeriksaan,
  (SELECT COUNT(*) FROM umkm_pakaian.supplier) AS nilai_seharusnya,
  (SELECT COUNT(*) FROM dim_supplier) AS nilai_dw
UNION ALL
SELECT 15 AS no, 'Jenis biaya OLTP tanpa dimensi' AS pemeriksaan,
  (SELECT 0) AS nilai_seharusnya,
  (SELECT COUNT(*) FROM umkm_pakaian.pengeluaran x LEFT JOIN dim_jenis_pengeluaran j ON j.kode_jenis = x.jenis_pengeluaran WHERE x.jenis_pengeluaran <> 'PEMBELIAN_PRODUK' AND j.kode_jenis IS NULL) AS nilai_dw
UNION ALL
SELECT 16 AS no, 'Baris fakta tanpa pasangan dimensi' AS pemeriksaan,
  (SELECT 0) AS nilai_seharusnya,
  (SELECT (SELECT COUNT(*) FROM fact_penjualan f LEFT JOIN dim_waktu w USING (tanggal_key) LEFT JOIN dim_produk p USING (produk_key) LEFT JOIN dim_promo m USING (promo_key) LEFT JOIN dim_transaksi t USING (transaksi_key) WHERE w.tanggal_key IS NULL OR p.produk_key IS NULL OR m.promo_key IS NULL OR t.transaksi_key IS NULL) + (SELECT COUNT(*) FROM fact_pembelian f LEFT JOIN dim_waktu w USING (tanggal_key) LEFT JOIN dim_produk p USING (produk_key) LEFT JOIN dim_supplier s USING (supplier_key) WHERE w.tanggal_key IS NULL OR p.produk_key IS NULL OR s.supplier_key IS NULL) + (SELECT COUNT(*) FROM fact_biaya_operasional f LEFT JOIN dim_waktu w USING (tanggal_key) LEFT JOIN dim_jenis_pengeluaran j USING (jenis_pengeluaran_key) WHERE w.tanggal_key IS NULL OR j.jenis_pengeluaran_key IS NULL)) AS nilai_dw
) t
ORDER BY t.no;
