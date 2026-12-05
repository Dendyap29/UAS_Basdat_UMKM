# Cara menjalankan FORMA dari nol (Laravel, ETL, OLAP)

Diuji 5 Des 2026 di Windows 11 dengan: Laragon (MySQL 8.0.30, user `root` tanpa password), PHP 8.2,
Composer, Java 21, Pentaho Data Integration 9.4 di `C:\pentaho\data-integration`, Schema Workbench di
`C:\schema-workbench`.

Ada tiga tempat yang menyimpan koneksi database. Kalau salah satu beda, ETL atau OLAP akan error:

| Bagian | Berkas | Isi yang harus benar |
|---|---|---|
| Laravel | `.env` di folder proyek | `DB_DATABASE=umkm_pakaian`, `DB_DW_DATABASE=umkm_dw`, user, password |
| Pentaho (ETL) | `data-integration\simple-jndi\jdbc.properties` | koneksi JNDI `UMKM_OLTP` dan `UMKM_DW` |
| Schema Workbench (OLAP) | Options > Connection | URL `jdbc:mysql://localhost:3306/umkm_dw`, driver, user, password |

Nama database **harus** `umkm_pakaian` dan `umkm_dw`. Job ETL dan query validasinya memanggil nama
itu langsung, jadi kalau database diberi nama lain (misalnya `umkm` atau `forma`), ETL pasti gagal.

## 1. Yang perlu dipasang

| Software | Catatan |
|---|---|
| Laragon atau XAMPP | Diuji di Laragon (MySQL 8.0.30). Pastikan hanya satu MySQL yang jalan di port 3306. |
| PHP 8.2 ke atas dan Composer | Sudah ada di Laragon. |
| Java | Diuji Java 21. Pentaho 9.4 resminya Java 11; kalau Spoon tidak mau terbuka, pakai Java 11. Cek dengan `java -version`. |
| Pentaho Data Integration 9.4 | Ekstrak, misalnya ke `C:\pentaho\data-integration`. |
| Schema Workbench | Ekstrak, misalnya ke `C:\schema-workbench`. |
| Driver MySQL | Sudah disertakan di `ETL/koneksi/driver/`: `mysql-connector-j-26.7.0.jar` (untuk Pentaho) dan `mysql-connector-java-5.1.7-bin.jar` (untuk Schema Workbench). |
| HeidiSQL (opsional) | Untuk melihat isi tabel dan menjalankan berkas SQL. |

## 2. Database

1. Nyalakan MySQL (Laragon: **Start All**).
2. Impor dua berkas dump. Keduanya sudah berisi `CREATE DATABASE`, jadi database dan collation-nya
   (`utf8mb4_unicode_ci`) dibuat otomatis dengan nama yang benar:
   * `database/dump/umkm_pakaian_oltp.sql`
   * `database/dump/umkm_dw.sql`

   Caranya pilih salah satu:
   * HeidiSQL: **File > Run SQL file**, pilih berkasnya.
   * phpMyAdmin: tab **Import** (tidak perlu memilih database dulu).
   * Terminal:

```powershell
cmd /c "mysql -uroot < database\dump\umkm_pakaian_oltp.sql"
```

```powershell
cmd /c "mysql -uroot < database\dump\umkm_dw.sql"
```

3. Cek hasilnya. Harus ada 14 tabel utama di `umkm_pakaian` (3.502 penjualan) dan 9 tabel di `umkm_dw`
   (6.816 baris `fact_penjualan`). Jumlah pasti per tabel: jalankan `ETL/sql/cek_isi_dw.sql`.

Kalau ingin membuat data dari awal tanpa dump: `php artisan migrate:fresh --seed` (OLTP), lalu
`php artisan migrate:fresh --database=dw --path=database/migrations/dw` (tabel DW kosong), lalu ETL.

## 3. Aplikasi Laravel

```powershell
composer install
```

```powershell
copy .env.example .env
```

```powershell
php artisan key:generate
```

Isi `.env` (sudah benar kalau MySQL `root` tanpa password):

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=umkm_pakaian
DB_USERNAME=root
DB_PASSWORD=

DB_DW_HOST=127.0.0.1
DB_DW_PORT=3306
DB_DW_DATABASE=umkm_dw
DB_DW_USERNAME=root
DB_DW_PASSWORD=
```

```powershell
php artisan serve
```

Buka `http://127.0.0.1:8000/login`. Akun: admin `admin` / `admin123`, kasir `siti` / `kasir123`,
customer `budi` / `budi123`. Daftar lengkap ada di README.

## 4. ETL Pentaho

**a. Driver MySQL.** Pentaho 9.4 tidak membawa driver MySQL. Salin
`ETL/koneksi/driver/mysql-connector-j-26.7.0.jar` ke `C:\pentaho\data-integration\lib\`.
Tutup Spoon dulu kalau sedang terbuka.

**b. Koneksi JNDI.** Buka `C:\pentaho\data-integration\simple-jndi\jdbc.properties` dengan Notepad, lalu
tambahkan di baris paling bawah (isi sama dengan `ETL/koneksi/jdbc.properties.contoh`):

```properties
# FORMA UMKM: koneksi ETL Data Warehouse (MySQL Laragon, root tanpa password)
UMKM_OLTP/type=javax.sql.DataSource
UMKM_OLTP/driver=com.mysql.cj.jdbc.Driver
UMKM_OLTP/url=jdbc:mysql://localhost:3306/umkm_pakaian?useSSL=false&allowPublicKeyRetrieval=true&serverTimezone=Asia/Jakarta
UMKM_OLTP/user=root
UMKM_OLTP/password=
UMKM_DW/type=javax.sql.DataSource
UMKM_DW/driver=com.mysql.cj.jdbc.Driver
UMKM_DW/url=jdbc:mysql://localhost:3306/umkm_dw?useSSL=false&allowPublicKeyRetrieval=true&serverTimezone=Asia/Jakarta&rewriteBatchedStatements=true&createDatabaseIfNotExist=true
UMKM_DW/user=root
UMKM_DW/password=
```

Kalau MySQL memakai password, isi `UMKM_OLTP/password=` dan `UMKM_DW/password=`. Kalau port MySQL
bukan 3306, ganti `3306` di kedua URL. Simpan, lalu buka ulang Spoon (berkas ini hanya dibaca saat
Spoon dibuka).

**c. Menjalankan.** Pilih salah satu:
* Spoon: buka `C:\pentaho\data-integration\Spoon.bat`, **File > Open** `ETL/job_etl_umkm_dw.kjb`,
  tekan **F9**, lalu **Run**. Semua langkah harus bercentang hijau.
* Tanpa Spoon: klik dua kali `ETL/jalankan_etl.bat`. Hasilnya harus `Kode keluar: 0`. Kalau Pentaho
  tidak ada di `C:\pentaho\data-integration`, ubah baris `PDI_HOME` di berkas itu. Berkas ini juga
  memeriksa driver dan `jdbc.properties`, lalu memberi tahu kalau ada yang kurang.

**d. Cek koneksi di Spoon (kalau ragu).** Buka salah satu transformasi, misalnya
`ETL/dimensi/02_dim_produk.ktr`. Di panel kiri tab **View**, buka **Database connections**, klik dua
kali `UMKM_OLTP`, lalu **Test**. Harus muncul pesan koneksi berhasil. Ulangi untuk `UMKM_DW`.

Urutan job: buat tabel DW, kosongkan DW, muat 6 dimensi, muat 3 fakta, validasi 16 pemeriksaan
(OLTP dibanding DW), perbarui statistik. Kalau satu pemeriksaan tidak cocok, job berhenti dengan status
gagal. ETL bersifat full load, jadi aman dijalankan berkali-kali.

## 5. OLAP Schema Workbench

**a. Driver.** Salin **kedua** berkas di `ETL/koneksi/driver/` (`mysql-connector-j-26.7.0.jar` dan
`mysql-connector-java-5.1.7-bin.jar`) ke `C:\schema-workbench\drivers\`. Pilihan MySQL di dialog koneksi
Workbench memakai class `org.gjt.mm.mysql.Driver`, dan class itu hanya ada di driver 5.1.7.

**b. Koneksi.** Buka `C:\schema-workbench\workbench.bat`, lalu **Options > Connection**:

| Isian | Nilai |
|---|---|
| Connection type | MySQL |
| Access | Native (JDBC) |
| Host name | localhost |
| Database name | umkm_dw |
| Port | 3306 |
| User name | root |
| Password | (kosong, atau password MySQL kamu) |

Klik **Test**, harus muncul pesan koneksi berhasil, lalu **OK**. Setelan ini tersimpan di
`%USERPROFILE%\.schemaWorkbench\workbench.properties`; di laptop yang sudah diuji isinya
`jdbcConnectionUrl=jdbc:mysql://localhost:3306/umkm_dw`, `jdbcDriverClassName=org.gjt.mm.mysql.Driver`,
`jdbcUsername=root`.

**c. Menjalankan query.** **File > Open** `OLAP/forma_umkm_dw.xml`. Lalu **File > New > MDX Query**,
tempel satu query dari `OLAP/query_olap.mdx` (tanpa baris komentar `--`), klik **Execute**.

**d. Cek tanpa GUI.** Klik dua kali `OLAP/cek_olap.bat`. Kesembilan query dijalankan lewat mesin
Mondrian dan hasilnya harus `9 dari 9 query berjalan`. Kalau Schema Workbench tidak ada di
`C:\schema-workbench`, ubah baris `SW_HOME` di berkas itu.

Angka MDX bisa dicocokkan dengan `OLAP/query_pembanding.sql` (nomor query sama).

## 6. Pemeriksaan

| Pemeriksaan | Cara | Hasil yang benar |
|---|---|---|
| Data OLTP | jalankan `database/audit_oltp.sql` di HeidiSQL, database `umkm_pakaian` | 32 PASS |
| ETL | otomatis di akhir job, atau `ETL/sql/10_validasi_etl.sql` di `umkm_dw` | 16 LULUS |
| OLAP | `OLAP/cek_olap.bat` | 9 dari 9 |
| Aplikasi | `php artisan test` | 30 lulus |
| Dashboard | login admin, buka `/admin` | omzet Rp2.320.730.840, transaksi 3.423 |

Hasil pengujian lengkap dan tangkapan layar: [pengujian/HASIL_PENGUJIAN.md](pengujian/HASIL_PENGUJIAN.md).

## 7. Error yang sering muncul

| Pesan error | Penyebab | Cara mengatasi |
|---|---|---|
| `Driver class 'com.mysql.cj.jdbc.Driver' could not be found` | driver belum ada di Pentaho | salin jar driver ke `data-integration\lib`, buka ulang Spoon |
| `Cannot find JNDI datasource` / `UMKM_OLTP` tidak dikenal | blok koneksi belum ditambahkan atau Spoon belum dibuka ulang | tambahkan blok di `simple-jndi\jdbc.properties`, buka ulang Spoon |
| `Unknown database 'umkm_pakaian'` | database belum diimpor atau namanya beda | impor ulang dump (nama dibuat otomatis) |
| `Table 'umkm_pakaian.detail_penjualan' doesn't exist` saat validasi | database OLTP diberi nama lain | nama harus `umkm_pakaian` |
| `Access denied for user 'root'@'localhost'` | MySQL memakai password | isi password di `.env`, `jdbc.properties`, dan Workbench |
| `Communications link failure` | MySQL belum jalan, atau port bukan 3306 | Start All di Laragon; matikan MySQL XAMPP kalau dua-duanya jalan |
| `Unknown collation: 'utf8mb4_0900_ai_ci'` | dump dari sumber lain diimpor ke MariaDB | pakai dump di repo ini (collation `utf8mb4_unicode_ci`) |
| Workbench: `ClassNotFoundException: org.gjt.mm.mysql.Driver` | driver 5.1.7 belum ada di `drivers` | salin `mysql-connector-java-5.1.7-bin.jar` ke `schema-workbench\drivers`, buka ulang Workbench |
| Workbench: cube kosong / tidak ada data | DW belum diisi | jalankan ETL dulu |
| Spoon tidak mau terbuka | versi Java | pasang Java 11, lalu buka lagi |
| Dashboard: "Data Warehouse belum siap" | `umkm_dw` kosong | jalankan ETL |
| `SQLSTATE[HY000] [1049] Unknown database` di Laravel | nama di `.env` beda | samakan `DB_DATABASE` dan `DB_DW_DATABASE` |

Kalau memakai XAMPP (MariaDB): sistem ini diuji di MySQL 8.0 (Laragon). Dump dan collation-nya sudah
cocok untuk MariaDB, tetapi kalau tetap ada error yang tidak ada di tabel ini, pakai Laragon.

## 8. Alur demo

1. Kasir membuat satu transaksi.
2. Dashboard dimuat ulang: angka belum berubah (dashboard membaca DW).
3. Jalankan ETL.
4. Dashboard dimuat ulang: omzet naik sebesar transaksi tadi, transaksi bertambah 1.
5. Jalankan query OLAP di Schema Workbench.

Pesanan online baru masuk DW setelah berstatus SELESAI. Panduan presentasi dan tanya jawab:
[PANDUAN_PRESENTASI_QNA.md](PANDUAN_PRESENTASI_QNA.md).
