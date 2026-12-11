# Kelompok F - UAS Basis Data (SD-A1)

## Identitas kelompok

Nomor kelompok: F

| No | Nama | NIM |
|---|---|---|
| 1 | Aditya Saputra | 164241035 |
| 2 | Mutiara Salsabila | 164241066 |
| 3 | Dendy Agus Prasdiansyah | 164241098 |
| 4 | Tresnaldi Galih Pratama | 164231031 |

Judul project: Perancangan Data Warehouse, ETL, dan OLAP pada Sistem Monitoring Transaksi Keuangan
dan Persediaan UMKM Pakaian Berbasis Website

## Library dan software yang digunakan

- PHP 8.2
- Laravel 12 (laravel/framework) dan laravel/tinker
- PHPUnit 11 untuk tes otomatis
- Composer
- MySQL 8.0.30 (Laragon) dan HeidiSQL
- Pentaho Data Integration 9.4 (Spoon) untuk ETL
- Mondrian Schema Workbench untuk OLAP
- Java 21 (kalau Spoon tidak mau terbuka, pakai Java 11)
- Driver MySQL: `mysql-connector-j-26.7.0.jar` (folder `ETL/driver`) dan `mysql-connector-java-5.1.7-bin.jar` (folder `OLAP/driver`)
- Grafik dashboard dibuat dengan SVG dan JavaScript biasa, tanpa library grafik

## Tata cara penggunaan code

### 1. Database

1. Nyalakan MySQL di Laragon (Start All).
2. Buka HeidiSQL, pilih File > Run SQL file, lalu jalankan `database/dump/umkm_pakaian_oltp.sql`
   dan `database/dump/umkm_dw.sql`. Kedua file langsung membuat database `umkm_pakaian` dan `umkm_dw` beserta isinya.

### 2. Website

```
composer install
copy .env.example .env
php artisan key:generate
php artisan serve
```

Buka http://127.0.0.1:8000/login. Kalau MySQL memakai password, isi `DB_PASSWORD` dan `DB_DW_PASSWORD` di file `.env`.

| Peran | Username | Password |
|---|---|---|
| Admin (dashboard data warehouse ada di halaman awal admin) | admin | admin123 |
| Kasir | siti | kasir123 |
| Customer | budi | budi123 |

### 3. ETL (kalau ingin mengisi data warehouse sendiri, bukan dari dump)

1. Salin `ETL/driver/mysql-connector-j-26.7.0.jar` ke folder `lib` Pentaho (misalnya `C:\pentaho\data-integration\lib`), lalu buka Spoon.
2. Jalankan `ETL/sql/00_buat_tabel_dw.sql` di HeidiSQL kalau `umkm_dw` belum ada.
3. Di Spoon, buka lalu Run (F9) satu per satu `ETL/dimensi/01_dim_waktu.ktr` sampai `06_dim_jenis_pengeluaran.ktr`,
   lalu `ETL/fakta/07_fact_penjualan.ktr` sampai `09_fact_biaya_operasional.ktr`.
   Dimensi dijalankan dulu karena fakta mengambil key dari dimensi.
4. Muat ulang dashboard admin.

Transaksi baru di website baru muncul di dashboard setelah ETL dijalankan lagi.
Untuk penjualan baru cukup `01_dim_waktu` lalu `07_fact_penjualan`.
Kalau MySQL memakai password, ubah juga di koneksi Spoon (View > Database connections).

### 4. OLAP

1. Salin `OLAP/driver/mysql-connector-java-5.1.7-bin.jar` ke folder `drivers` Schema Workbench.
2. Buka Schema Workbench, Options > Connection: MySQL, localhost, port 3306, database `umkm_dw`, user root.
3. File > Open: `OLAP/forma_umkm_dw.xml`.
4. File > New > MDX Query, tempel salah satu query dari `OLAP/query_olap.mdx`, lalu Execute.

Hasilnya bisa dicocokkan dengan `OLAP/query_pembanding.sql` di HeidiSQL (nomornya sama).

### 5. Tes otomatis

```
php artisan test
```
