# Menjalankan FORMA: OLTP → ETL → DW → OLAP → Dashboard

Diuji pada Windows 11, Laragon (MySQL 8.0.30, `root` tanpa password), PHP 8.2, Java 21,
Pentaho Data Integration 9.4, Schema Workbench.

## Demo sehari-hari

1. Laragon: **Start All**.
2. Jalankan aplikasi:

```powershell
php artisan serve
```

3. Buka `http://127.0.0.1:8000/login`, masuk sebagai admin (akun ada di README).
4. ETL: [../ETL/PANDUAN.md](../ETL/PANDUAN.md). OLAP: [../OLAP/PANDUAN.md](../OLAP/PANDUAN.md).
   Dashboard: [DASHBOARD.md](DASHBOARD.md).

## Alur demo

1. Aplikasi: buat satu transaksi di kasir.
2. Spoon: jalankan `ETL/job_etl_umkm_dw.kjb`.
3. Dashboard: muat ulang; omzet bertambah sebesar transaksi tadi, transaksi bertambah 1.
4. Schema Workbench: jalankan query di `OLAP/query_olap.mdx`.

Pesanan online baru masuk DW setelah berstatus SELESAI.

## Pemasangan pertama

```powershell
composer install
```

```powershell
copy .env.example .env
```

```powershell
php artisan key:generate
```

Buat database `umkm_pakaian` dan `umkm_dw` (collation `utf8mb4_unicode_ci`), lalu pilih salah satu:

* **Impor dump:** `database/dump/umkm_pakaian_oltp.sql` ke `umkm_pakaian`,
  `database/dump/umkm_dw.sql` ke `umkm_dw`.
* **Buat dari awal:**

```powershell
php artisan migrate:fresh --seed
```

```powershell
php artisan migrate:fresh --database=dw --path=database/migrations/dw
```

Lalu jalankan job ETL.

Untuk ETL di komputer lain, tambahkan isi `ETL/koneksi/jdbc.properties.contoh` ke
`data-integration\simple-jndi\jdbc.properties`.

## Pemeriksaan

| Pemeriksaan | Cara | Hasil |
|---|---|---|
| Kualitas data OLTP | `database/audit_oltp.sql` di HeidiSQL | 32 PASS |
| ETL | `ETL/sql/10_validasi_etl.sql` | 16 LULUS |
| OLAP | `OLAP/query_pembanding.sql` | sama dengan hasil MDX |
| Aplikasi | `php artisan test` | semua lulus |

Hasil pengujian dan tangkapan layar: [pengujian/HASIL_PENGUJIAN.md](pengujian/HASIL_PENGUJIAN.md).

## Masalah umum

| Gejala | Tindakan |
|---|---|
| Dashboard: "Data Warehouse belum siap" | jalankan job ETL |
| `Communications link failure` | Start All di Laragon; hanya satu MySQL di port 3306 |
| ETL berhenti di Validasi | Preview langkah pertama `10_validasi_etl`, lalu jalankan ulang |
