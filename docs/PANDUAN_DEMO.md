# Panduan Demo Presentasi

Urutan ini dipakai saat demo. Cara instalasi lengkap ada di [SETUP_AND_RUN.md](SETUP_AND_RUN.md).

## 1. Sebelum presentasi (di rumah)

1. Ambil versi terbaru dari GitHub:

   ```powershell
   git pull origin main
   ```

2. Pastikan `.env` berisi baris berikut. Kalau `.env` belum ada, salin dari `.env.example`.

   ```
   DB_DATABASE=umkm_pakaian
   DB_DW_DATABASE=umkm_dw
   SESSION_DRIVER=file
   CACHE_STORE=file
   QUEUE_CONNECTION=sync
   ```

3. Jalankan:

   ```powershell
   composer install
   ```

   ```powershell
   php artisan optimize:clear
   ```

4. Laragon **Start All**, lalu impor ulang dua dump di HeidiSQL (**File > Run SQL file**):
   `database/dump/umkm_pakaian_oltp.sql` lalu `database/dump/umkm_dw.sql`.
   Langkah ini membuat data sama dengan laporan (omzet Rp2.320.730.840, 3.423 transaksi).
5. Salin driver kalau belum: `ETL/driver/mysql-connector-j-26.7.0.jar` ke `C:\pentaho\data-integration\lib\`
   dan `OLAP/driver/mysql-connector-java-5.1.7-bin.jar` ke `C:\schema-workbench\drivers\`.
6. Coba sekali semua langkah demo di bawah.

## 2. Saat presentasi (sebelum mulai)

1. Laragon **Start All** (MySQL harus menyala, kalau tidak semua halaman error).
2. Jalankan `php artisan serve`, buka `http://127.0.0.1:8000/login`.
3. Login admin: `admin` / `admin123`.
4. Buka semua jendela sebelum mulai: laporan PDF, `star_schema/1_fact_constellation.png`, Spoon
   (`ETL/fakta/07_fact_penjualan.ktr`), Schema Workbench (`OLAP/forma_umkm_dw.xml`), dan browser.
   Spoon dan Workbench lambat terbuka, jadi dibuka paling awal.
5. Perbesar tampilan browser (Ctrl +) supaya angka terbaca dari proyektor.

## 3. Urutan presentasi (tanpa slide)

Presentasi langsung memakai demo, kurang lebih 10–12 menit.

| No | Yang dibuka | Yang dijelaskan | Poin rubrik |
|---|---|---|---|
| 1 | Laporan PDF, Bab I dan Tabel 3.4 | masalah toko dan KPI yang dipakai | masalah dan KPI |
| 2 | `star_schema/1_fact_constellation.png` | 3 fakta, 6 dimensi, alasan promo dibuat dimensi sendiri | desain skema |
| 3 | Spoon: `07_fact_penjualan.ktr` | alur ETL: hanya nota valid, promo kosong jadi "Tanpa promo", lookup kunci dimensi | ETL |
| 4 | Dashboard admin | urutan demo dashboard di bagian 4 | fungsi dan tampilan |
| 5 | Schema Workbench | satu query MDX, angkanya sama dengan dashboard | OLAP |
| 6 | POS kasir, ETL, dashboard (kalau diminta) | transaksi baru masuk setelah ETL, lihat bagian 5 | akurasi data |

Kalau ada error, lanjut ke bagian berikutnya dulu, lalu cek bagian 6.

## 4. Urutan demo dashboard

| No | Yang diperagakan | Caranya | Hasil yang harus muncul |
|---|---|---|---|
| 1 | KPI | buka `/admin`, periode "Semua periode" | Omzet Rp2.320.730.840, laba kotor Rp926.439.820, transaksi 3.423 |
| 2 | Roll-up | grafik omzet per bulan, klik **Kuartalan** | data bulan digabung jadi kuartal |
| 3 | Slice | pilih Kanal **Offline** | omzet Rp1.318.658.540, transaksi 1.927 |
| 4 | Dice | Periode **Kuartal 1 2026** + Kanal **Offline** | omzet Rp354.034.600, transaksi 535 |
| 5 | Drill-down | dropdown kategori di tabel produk, pilih **Jaket** | 5 produk jaket, heatmap ukuran × warna ikut Jaket |
| 6 | Pivot | heatmap ukuran × warna | ukuran terlaris M, warna terlaris Hitam (semua data) |
| 7 | Drill-across | grafik uang masuk dan keluar, laba rugi | memakai fakta penjualan, pembelian, dan biaya |
| 8 | Reset | klik **Reset** | kembali ke semua periode dan semua kanal |
| 9 | ETL | Spoon: buka `ETL/fakta/07_fact_penjualan.ktr`, Run (F9) | semua langkah hijau, Step Metrics 6.816 baris |
| 10 | OLAP | Schema Workbench: buka `OLAP/forma_umkm_dw.xml`, File > New > MDX Query, tempel query 1 dari `OLAP/query_olap.mdx` | 2025 = 232.973.500, 2026 = 2.087.757.340 |

Kalau dosen minta bukti angka sama dengan data warehouse, jalankan query pembanding di
`OLAP/query_pembanding.sql` lewat HeidiSQL.

## 5. Demo pembaruan data (kalau diminta)

Dashboard dan OLAP membaca `umkm_dw`, bukan `umkm_pakaian`. Transaksi baru di website baru muncul
di dashboard setelah ETL dijalankan.

1. Kasir (`siti` / `kasir123`) membuat transaksi di POS, misalnya 2 pcs, bayar tunai.
2. Buka dashboard: angka **belum berubah** karena data warehouse belum diperbarui.
3. Di Spoon jalankan berurutan `01` sampai `09`. Kalau hanya ada penjualan baru, cukup `01_dim_waktu`
   lalu `07_fact_penjualan`.
4. Muat ulang dashboard: omzet, transaksi, dan unit naik sesuai transaksi tadi.
5. OLAP: jalankan lagi query MDX di Schema Workbench. Kalau angkanya belum berubah, tutup lalu buka lagi skemanya.

| Perubahan di website | Transformasi yang dijalankan |
|---|---|
| penjualan baru | 01, 07 |
| produk atau varian baru | 02 (lalu 07 kalau sudah terjual) |
| pembelian diterima | 01, 08 |
| biaya operasional | 01, 09 |
| promo atau supplier baru | 03 atau 05 |

Kalau transaksinya di bulan baru (misalnya Desember 2026), bulan itu ditandai "(sampai tanggal terakhir)"
dan tidak dibandingkan dengan bulan sebelumnya karena datanya belum lengkap.
Setelah demo, impor ulang kedua dump supaya angka kembali sama dengan laporan.

## 6. Kalau ada error

| Masalah | Solusi |
|---|---|
| Halaman error `SQLSTATE[HY000] [2002]` | MySQL belum menyala, Laragon Start All |
| `Table 'umkm_pakaian.sessions' doesn't exist` | ubah `SESSION_DRIVER=file` di `.env`, lalu `php artisan optimize:clear` |
| `file_put_contents(...storage/framework/sessions...)` | buat folder `storage\framework\sessions`, atau `git pull` lagi |
| Dashboard kosong atau angka nol | `umkm_dw` belum terisi, impor `database/dump/umkm_dw.sql` |
| Angka tidak sama dengan laporan | ada transaksi baru saat uji coba, impor ulang kedua dump |
| Spoon: driver tidak ditemukan | salin jar ke `lib`, tutup lalu buka lagi Spoon |
| Workbench: `org.gjt.mm.mysql.Driver` | salin `mysql-connector-java-5.1.7-bin.jar` ke folder `drivers` |

## 7. Pertanyaan yang mungkin muncul

* **Sell-through lebih dari 100%?** Bisa terjadi saat difilter per kuartal. Barang yang dijual pada kuartal itu
  sebagian dibeli pada kuartal sebelumnya.
* **Kenapa uang masuk − keluar jauh lebih kecil dari laba?** Selisihnya sama dengan pembelian − HPP,
  yaitu nilai stok yang belum terjual.
* **Kenapa Kuartal 4 2026 ditulis (2 bulan)?** Data hanya sampai 30 November 2026, jadi kuartal itu belum lengkap
  dan tidak dibandingkan dengan kuartal lain.
