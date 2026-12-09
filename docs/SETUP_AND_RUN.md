# Cara Menjalankan

Diuji di Windows 11 dengan Laragon (MySQL 8.0.30, user `root` tanpa password), PHP 8.2,
Pentaho Data Integration 9.4, dan Schema Workbench.

## 1. Software

| Software | Catatan |
|---|---|
| Laragon | MySQL, PHP, dan Composer |
| Java | Diuji Java 21. Kalau Spoon tidak mau terbuka, pakai Java 11 |
| Pentaho Data Integration 9.4 | misalnya di `C:\pentaho\data-integration` |
| Schema Workbench | misalnya di `C:\schema-workbench` |
| HeidiSQL | untuk menjalankan berkas SQL dan melihat isi tabel |

## 2. Database

1. Nyalakan MySQL di Laragon (**Start All**).
2. Di HeidiSQL, buka **File > Run SQL file**, lalu jalankan dua berkas ini. Keduanya langsung membuat database:
   * `database/dump/umkm_pakaian_oltp.sql`
   * `database/dump/umkm_dw.sql`

Kalau ingin membangun data warehouse sendiri dari awal, cukup impor dump OLTP, lalu ikuti langkah ETL di bawah.

## 3. Website Laravel

```powershell
composer install
```

```powershell
copy .env.example .env
```

```powershell
php artisan key:generate
```

```powershell
php artisan serve
```

Buka `http://127.0.0.1:8000/login`. Akun contoh ada di README. Urutan demo ada di [PANDUAN_DEMO.md](PANDUAN_DEMO.md).
Kalau MySQL memakai password, isi `DB_PASSWORD` dan `DB_DW_PASSWORD` di `.env`.

## 4. ETL Pentaho

1. Salin `ETL/driver/mysql-connector-j-26.7.0.jar` ke `C:\pentaho\data-integration\lib\`, lalu buka Spoon.
2. Kalau database `umkm_dw` belum ada, jalankan `ETL/sql/00_buat_tabel_dw.sql` di HeidiSQL.
3. Buka dan jalankan (F9) transformasi satu per satu: `dimensi/01` sampai `06`, lalu `fakta/07` sampai `09`.

Rinciannya ada di `ETL/PANDUAN.md`. Setelah ada transaksi baru di website, jalankan lagi transformasi
yang datanya berubah (penjualan baru: `01_dim_waktu` dan `07_fact_penjualan`; daftar lengkap di [PANDUAN_DEMO.md](PANDUAN_DEMO.md)), lalu muat ulang dashboard.

## 5. OLAP Mondrian

1. Salin `OLAP/driver/mysql-connector-java-5.1.7-bin.jar` ke `C:\schema-workbench\drivers\`.
2. Buka Schema Workbench, atur **Options > Connection** ke database `umkm_dw` (localhost, 3306, root).
3. Buka `OLAP/forma_umkm_dw.xml`, lalu jalankan query dari `OLAP/query_olap.mdx` di **File > New > MDX Query**.

## Error yang sering muncul

| Pesan | Penyebab | Solusi |
|---|---|---|
| `Driver class ... could not be found` | driver belum disalin | salin jar ke folder `lib` (Pentaho) atau `drivers` (Workbench), buka ulang aplikasinya |
| `Communications link failure` atau `SQLSTATE[HY000] [2002]` | MySQL belum menyala | Start All di Laragon |
| `Table 'umkm_pakaian.sessions' doesn't exist` | `.env` lama memakai `SESSION_DRIVER=database` | isi `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, lalu `php artisan optimize:clear` |
| `Access denied for user 'root'` | MySQL memakai password | isi password di koneksi Spoon, Workbench, dan `.env` |
| `Unknown database 'umkm_dw'` | tabel DW belum dibuat | jalankan `ETL/sql/00_buat_tabel_dw.sql` |
| `Column 'tanggal_key' cannot be null` saat transformasi fakta | dimensi belum dimuat | jalankan transformasi 01 sampai 06 dulu |
