# FORMA Fashion: Sistem Penjualan, Persediaan, dan Data Warehouse UMKM Pakaian

Proyek UAS Basis Data Kelompok F (SD-A1), Teknologi Sains Data, Universitas Airlangga.

Website ini mencatat penjualan online dan offline, pembelian barang, stok per varian (ukuran dan warna),
promo, poin member, dan biaya operasional. Data transaksinya dipindahkan ke data warehouse dengan
Pentaho, dianalisis dengan cube Mondrian, lalu ditampilkan di dashboard admin.

```
umkm_pakaian (OLTP)  --Pentaho ETL-->  umkm_dw (data warehouse)  -->  dashboard admin Laravel
                                                                 -->  OLAP Mondrian (Schema Workbench)
```

Cara memasang dan menjalankan dari nol, termasuk koneksi Pentaho dan Schema Workbench:
[docs/SETUP_AND_RUN.md](docs/SETUP_AND_RUN.md).

## Isi repositori

| Folder | Isi |
|---|---|
| `app/`, `resources/`, `public/`, `routes/` | aplikasi Laravel (customer, kasir, admin, dashboard) |
| `database/migrations/` | 14 tabel OLTP; `database/migrations/dw/` untuk tabel data warehouse |
| `database/seeders/` | data contoh 1 Des 2025 – 30 Nov 2026 |
| `database/dump/` | dump `umkm_pakaian` dan `umkm_dw` (langsung membuat database saat diimpor) |
| `database/audit_oltp.sql` | 32 pemeriksaan kualitas data OLTP |
| `ETL/` | job dan transformasi Pentaho, contoh koneksi, driver MySQL, panduan |
| `OLAP/` | skema Mondrian, 9 query MDX, query SQL pembanding, alat cek tanpa GUI |
| `star_schema/` | diagram fact constellation dan star schema tiap fakta |
| `docs/` | rancangan, panduan menjalankan, dashboard, hasil pengujian |
| `tests/` | pengujian otomatis (PHPUnit) |

## Teknologi

Laravel 12 (PHP 8.2), MySQL 8.0 (Laragon), Pentaho Data Integration 9.4, Mondrian Schema Workbench,
Java 21. Grafik dashboard dibuat dengan SVG tanpa pustaka dari internet.

## Peran pengguna

Satu halaman login (`/login`) untuk tiga peran. Login bisa memakai ID akun, username, atau email.

* Customer (`/customer`): katalog, keranjang, checkout, pembayaran QR simulasi, riwayat pesanan, poin.
* Kasir (`/kasir`): POS untuk member atau guest, bayar tunai atau QR, struk, riwayat transaksi.
* Admin (`/admin`): dashboard dari data warehouse, akun staf, kategori, produk dan varian, supplier,
  pembelian dan penerimaan barang, monitoring penjualan, promo, pengeluaran. Daftar stok yang perlu
  dibeli ulang ada di menu Produk.

## Aturan bisnis utama

* Stok bertambah saat pembelian diterima dan berkurang saat pembayaran penjualan berhasil.
  Setiap perubahan dicatat di `mutasi_stok`.
* HPP memakai rata-rata bergerak (`varian_produk.hpp_rata`) dan disalin ke `detail_penjualan.hpp_satuan`
  saat barang terjual.
* Promo 1–50%, harga promo minimal HPP + 10%, satu produk tidak boleh ikut dua promo yang tanggalnya beririsan.
* Poin: 1 poin tiap Rp10.000 belanja, 1 poin = Rp500 potongan.
* Penjualan dihitung sebagai pendapatan kalau pembayaran BERHASIL dan status SELESAI.

## Data warehouse

| Fakta | Satu baris berarti | Dimensi | Ukuran |
|---|---|---|---|
| `fact_penjualan` | satu barang pada satu nota valid | waktu, produk, promo, transaksi | qty, omzet, diskon_promo, hpp, laba_kotor |
| `fact_pembelian` | satu barang pada pembelian yang diterima | waktu, produk, supplier | qty_beli, nilai_pembelian |
| `fact_biaya_operasional` | satu tagihan biaya (tanpa pembelian barang) | waktu, jenis pengeluaran | nominal |

Dimensi: `dim_waktu`, `dim_produk`, `dim_promo`, `dim_transaksi`, `dim_supplier`, `dim_jenis_pengeluaran`.
Alasan desain: [docs/KONSEP_STAR_SCHEMA_DW.md](docs/KONSEP_STAR_SCHEMA_DW.md). Dashboard:
[docs/DASHBOARD.md](docs/DASHBOARD.md).

## Akun contoh (dari seeder)

| Peran | ID | Username | Password |
|---|---|---|---|
| Admin | ADM021 | `admin` | `admin123` |
| Admin | ADM022 | `dinda_adm` | `admin123` |
| Kasir | KSR001 | `siti` | `kasir123` |
| Kasir | KSR002 | `rizky` | `kasir123` |
| Kasir | KSR003 | `nabila` | `kasir123` (nonaktif) |
| Kasir | KSR004 | `bagas` | `kasir123` |
| Customer | CUST123 | `budi` | `budi123` |
| Customer | CUST124 | `alya` | `alya123` |
| Customer | CUST125 | `raka` | `raka123` |
| Customer | CUST126 | `nadia` | `nadia123` |

Customer lain (`CUST201` sampai `CUST356`) memakai password `customer123`.

## Pengujian

```powershell
php artisan test
```

Hasil terakhir (5 Des 2026): 30 tes otomatis lulus, 42/42 kasus blackbox lulus, validasi ETL 16/16,
audit data OLTP 32/32, 9 query MDX sama dengan SQL. Rincian:
[docs/pengujian/HASIL_PENGUJIAN.md](docs/pengujian/HASIL_PENGUJIAN.md).
