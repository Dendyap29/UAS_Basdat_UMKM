# ETL Data Warehouse FORMA UMKM

`umkm_pakaian` (OLTP) -> `umkm_dw` (6 dimensi, 3 fakta)

## Menjalankan

1. Laragon: **Start All**.
2. Spoon (`C:\pentaho\data-integration\Spoon.bat`): buka `job_etl_umkm_dw.kjb`.
3. **F9** > **Run**. Semua langkah bercentang hijau.

Cadangan tanpa Spoon: `jalankan_etl.bat` (ubah `PDI_HOME` di dalamnya kalau Pentaho tidak ada di `C:\pentaho\data-integration`).

## Alur

```
Buat tabel DW > Kosongkan DW > Muat 6 dimensi > Muat 3 fakta > Validasi > Perbarui statistik
```

## Isi folder

| Berkas | Isi | Baris (5 Des 2026) |
|---|---|---|
| `job_etl_umkm_dw.kjb` | job utama | |
| `dimensi/job_dimensi.kjb` | menjalankan 6 transformasi dimensi | |
| `dimensi/01_dim_waktu.ktr` | satu baris per tanggal | 365 |
| `dimensi/02_dim_produk.ktr` | varian + produk + kategori | 319 |
| `dimensi/03_dim_promo.ktr` | promo + baris "Tanpa promo" | 11 |
| `dimensi/04_dim_transaksi.ktr` | kanal x metode x tipe pelanggan | 5 |
| `dimensi/05_dim_supplier.ktr` | supplier dan kota | 6 |
| `dimensi/06_dim_jenis_pengeluaran.ktr` | jenis biaya, Tetap/Variabel | 6 |
| `fakta/job_fakta.kjb` | menjalankan 3 transformasi fakta | |
| `fakta/07_fact_penjualan.ktr` | 1 barang per nota valid | 6.816 |
| `fakta/08_fact_pembelian.ktr` | 1 barang per pembelian diterima | 2.496 |
| `fakta/09_fact_biaya_operasional.ktr` | 1 tagihan biaya | 66 |
| `validasi/10_validasi_etl.ktr` | 16 pemeriksaan DW vs OLTP | |
| `sql/` | DDL, query validasi, `cek_isi_dw.sql` | |
| `koneksi/` | contoh `jdbc.properties` dan driver MySQL | |

Membuka isi satu langkah job: klik kanan > **Open Referenced Object**.
Melihat hasil validasi: buka `10_validasi_etl`, klik dua kali langkah pertama > **Preview**,
lalu **Close** dan **Cancel**.

Kolom "Rows" di HeidiSQL hanya perkiraan. Jumlah pasti: jalankan `sql/cek_isi_dw.sql`.

## Koneksi

Job memakai dua koneksi JNDI: `UMKM_OLTP` (database `umkm_pakaian`) dan `UMKM_DW` (database `umkm_dw`).
Di komputer baru:

1. Salin `koneksi/driver/mysql-connector-j-26.7.0.jar` ke `C:\pentaho\data-integration\lib\`.
2. Tambahkan isi `koneksi/jdbc.properties.contoh` ke `C:\pentaho\data-integration\simple-jndi\jdbc.properties`.
   Kalau MySQL memakai password atau port lain, sesuaikan di situ.
3. Buka ulang Spoon.

Nama database harus `umkm_pakaian` dan `umkm_dw`, karena validasi membandingkan kedua database itu
secara langsung. Langkah lengkap dan daftar error: `docs/SETUP_AND_RUN.md`.
