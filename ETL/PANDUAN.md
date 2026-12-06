# ETL Data Warehouse FORMA UMKM

Sumber: `umkm_pakaian` (OLTP). Tujuan: `umkm_dw` (6 dimensi, 3 fakta).

## Persiapan (sekali saja)

1. Salin `driver/mysql-connector-j-26.7.0.jar` ke `C:\pentaho\data-integration\lib\`, lalu buka ulang Spoon.
2. Nyalakan MySQL di Laragon.
3. Buka HeidiSQL, jalankan `sql/00_buat_tabel_dw.sql`. Database `umkm_dw` dan 9 tabelnya akan dibuat.

Koneksi di setiap transformasi: MySQL, host `localhost`, port `3306`, user `root`, password kosong.
Kalau MySQL di komputer kamu memakai password, ubah di Spoon: klik dua kali koneksi di tab **View** > **Database connections**.

## Menjalankan

Buka transformasi di Spoon, klik **Run** (F9), lalu tunggu sampai semua langkah bercentang hijau.
Jalankan berurutan, dimensi dulu baru fakta, karena fakta mengambil kunci dari dimensi.

| No | Transformasi | Isi | Baris |
|---|---|---|---|
| 1 | `dimensi/01_dim_waktu.ktr` | satu baris per tanggal | 365 |
| 2 | `dimensi/02_dim_produk.ktr` | varian + produk + kategori | 319 |
| 3 | `dimensi/03_dim_promo.ktr` | promo + baris "Tanpa promo" | 11 |
| 4 | `dimensi/04_dim_transaksi.ktr` | kanal, metode bayar, tipe pelanggan | 5 |
| 5 | `dimensi/05_dim_supplier.ktr` | supplier dan kota | 6 |
| 6 | `dimensi/06_dim_jenis_pengeluaran.ktr` | jenis biaya, Tetap/Variabel | 6 |
| 7 | `fakta/07_fact_penjualan.ktr` | 1 barang per nota selesai | 6.816 |
| 8 | `fakta/08_fact_pembelian.ktr` | 1 barang per pembelian diterima | 2.496 |
| 9 | `fakta/09_fact_biaya_operasional.ktr` | 1 tagihan biaya operasional | 66 |

Dimensi disimpan dengan langkah Insert/Update. Tabel fakta dikosongkan dulu (opsi Truncate table) lalu diisi ulang,
jadi transformasi boleh dijalankan lagi tanpa membuat data dobel.

Jumlah baris bisa dilihat di tab **Step Metrics** atau dengan `SELECT COUNT(*)` di HeidiSQL.
Kolom "Rows" di daftar tabel HeidiSQL hanya perkiraan.
