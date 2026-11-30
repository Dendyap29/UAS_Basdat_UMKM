USE umkm_dw;

-- 1. Roll-up: omzet dan laba per tahun
SELECT w.tahun, SUM(f.omzet) AS omzet, SUM(f.laba_kotor) AS laba_kotor,
       ROUND(SUM(f.laba_kotor) / SUM(f.omzet) * 100, 1) AS margin_persen
FROM fact_penjualan f JOIN dim_waktu w USING (tanggal_key)
GROUP BY w.tahun;

-- 2. Drill-down: kuartal 4 tahun 2026 per bulan
SELECT w.nama_bulan, SUM(f.omzet) AS omzet, COUNT(DISTINCT f.no_nota) AS transaksi,
       ROUND(SUM(f.omzet) / COUNT(DISTINCT f.no_nota)) AS rata_rata
FROM fact_penjualan f JOIN dim_waktu w USING (tanggal_key)
WHERE w.tahun = 2026 AND w.kuartal = 4
GROUP BY w.bulan, w.nama_bulan ORDER BY w.bulan;

-- 3. Drill-down: kategori Jaket per produk
SELECT p.nama_produk, SUM(f.qty) AS unit, SUM(f.omzet) AS omzet,
       ROUND(SUM(f.laba_kotor) / SUM(f.omzet) * 100, 1) AS margin_persen
FROM fact_penjualan f JOIN dim_produk p USING (produk_key)
WHERE p.kategori = 'Jaket'
GROUP BY p.id_produk, p.nama_produk ORDER BY p.id_produk;

-- 4. Slice: per kategori, tahun 2026
SELECT p.kategori, SUM(f.omzet) AS omzet, SUM(f.qty) AS unit
FROM fact_penjualan f JOIN dim_produk p USING (produk_key) JOIN dim_waktu w USING (tanggal_key)
WHERE w.tahun = 2026
GROUP BY p.kategori ORDER BY p.kategori;

-- 5. Dice: Jaket dan Celana, per kanal, tahun 2026
SELECT p.kategori,
       SUM(CASE WHEN t.kanal = 'Online' THEN f.omzet END) AS online,
       SUM(CASE WHEN t.kanal = 'Offline' THEN f.omzet END) AS offline
FROM fact_penjualan f JOIN dim_produk p USING (produk_key)
JOIN dim_transaksi t USING (transaksi_key) JOIN dim_waktu w USING (tanggal_key)
WHERE w.tahun = 2026 AND p.kategori IN ('Jaket', 'Celana')
GROUP BY p.kategori;

-- 6. Pivot: unit terjual ukuran x warna
SELECT p.ukuran,
       SUM(CASE WHEN p.warna = 'abu-abu' THEN f.qty END) AS abu_abu,
       SUM(CASE WHEN p.warna = 'hitam' THEN f.qty END) AS hitam,
       SUM(CASE WHEN p.warna = 'khaki' THEN f.qty END) AS khaki,
       SUM(CASE WHEN p.warna = 'navy' THEN f.qty END) AS navy,
       SUM(CASE WHEN p.warna = 'olive' THEN f.qty END) AS olive,
       SUM(CASE WHEN p.warna = 'putih' THEN f.qty END) AS putih
FROM fact_penjualan f JOIN dim_produk p USING (produk_key)
GROUP BY p.ukuran ORDER BY p.ukuran;

-- 7. Drill-across: tiap fakta diringkas dulu per kuartal, baru digabung
WITH jual AS (
  SELECT w.tahun, w.kuartal, SUM(f.omzet) AS omzet, SUM(f.laba_kotor) AS laba_kotor
  FROM fact_penjualan f JOIN dim_waktu w USING (tanggal_key) GROUP BY w.tahun, w.kuartal
), beli AS (
  SELECT w.tahun, w.kuartal, SUM(f.nilai_pembelian) AS pembelian
  FROM fact_pembelian f JOIN dim_waktu w USING (tanggal_key) GROUP BY w.tahun, w.kuartal
), biaya AS (
  SELECT w.tahun, w.kuartal, SUM(f.nominal) AS biaya
  FROM fact_biaya_operasional f JOIN dim_waktu w USING (tanggal_key) GROUP BY w.tahun, w.kuartal
)
SELECT tahun, kuartal, omzet, pembelian, biaya,
       laba_kotor - biaya AS laba_operasional, omzet - pembelian - biaya AS arus_kas
FROM jual JOIN beli USING (tahun, kuartal) JOIN biaya USING (tahun, kuartal)
ORDER BY tahun, kuartal;

-- 8. Pembelian per supplier
SELECT s.nama_supplier, SUM(f.nilai_pembelian) AS nilai, SUM(f.qty_beli) AS unit
FROM fact_pembelian f JOIN dim_supplier s USING (supplier_key)
GROUP BY s.supplier_key, s.nama_supplier ORDER BY nilai DESC;

-- 9. Biaya per kelompok dan jenis
SELECT j.kelompok_biaya, j.nama_jenis, SUM(f.nominal) AS biaya
FROM fact_biaya_operasional f JOIN dim_jenis_pengeluaran j USING (jenis_pengeluaran_key)
GROUP BY j.kelompok_biaya, j.nama_jenis WITH ROLLUP;
