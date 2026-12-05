# Hasil Pengujian

Diuji 30 Nov 2026 dan 5 Des 2026 (sesudah revisi dashboard) pada Windows 11, Laragon (MySQL 8.0.30), PHP 8.2, Microsoft Edge, Pentaho 9.4, Schema Workbench.

| Pengujian | Hasil |
|---|---|
| Blackbox per role dan pembaruan data (di browser) | 42/42 lulus |
| `php artisan test` | 30 lulus |
| Validasi ETL (`ETL/sql/10_validasi_etl.sql`) | 16/16 lulus |
| Kualitas data OLTP (`database/audit_oltp.sql`) | 32/32 lulus |
| MDX dibanding SQL (`OLAP/`) | 9 query, angka sama |

Data uji dikembalikan ke kondisi semula sesudah pengujian.

## Autentikasi

| No | Kasus | Hasil yang diharapkan | Hasil sebenarnya | Status |
|---|---|---|---|---|
| 1 | Halaman admin dibuka tanpa login | diarahkan ke halaman login | diarahkan ke /login | Lulus |
| 2 | Login dengan password salah | ditolak, tetap di login | tetap di /login | Lulus |

## Admin

| No | Kasus | Hasil yang diharapkan | Hasil sebenarnya | Status |
|---|---|---|---|---|
| 3 | Login admin | masuk ke /admin | masuk ke /admin | Lulus |
| 4 | KPI dashboard sama dengan OLTP | omzet = total pesanan selesai | dashboard Rp2.320.730.840, OLTP Rp2.320.730.840 | Lulus |
| 5 | Filter bulan November 2026 | periode dan angka mengikuti filter | omzet November Rp232.138.700 | Lulus |
| 6 | Filter kanal Online | omzet hanya kanal online | dashboard Rp1.002.072.300, DW Rp1.002.072.300 | Lulus |
| 7 | Membuka menu Produk | halaman tampil (200) | status 200 | Lulus |
| 8 | Membuka menu Kategori | halaman tampil (200) | status 200 | Lulus |
| 9 | Membuka menu Supplier | halaman tampil (200) | status 200 | Lulus |
| 10 | Membuka menu Pembelian | halaman tampil (200) | status 200 | Lulus |
| 11 | Membuka menu Penjualan | halaman tampil (200) | status 200 | Lulus |
| 12 | Membuka menu Promo | halaman tampil (200) | status 200 | Lulus |
| 13 | Membuka menu Pengeluaran | halaman tampil (200) | status 200 | Lulus |
| 14 | Membuka menu Akun | halaman tampil (200) | status 200 | Lulus |
| 15 | Menu Laporan lama | sudah tidak ada (404) | status 404 | Lulus |
| 16 | Promo diskon 60% | ditolak, promo tidak tersimpan | jumlah promo 10 → 10 | Lulus |
| 17 | Membuka area customer | ditolak (403) | status 403 | Lulus |
| 18 | Ubah status pesanan DIKIRIM lalu SELESAI | status tersimpan SELESAI | PJ03505: SELESAI | Lulus |
| 19 | Pilih kategori Celana pada tabel produk | judul "Produk Celana", tampil semua produk Celana, heatmap ikut Celana | 6 produk, semuanya Celana; heatmap "(Celana)" | Lulus |
| 20 | Kembali ke "Semua kategori" | tampil 10 produk terlaris | 10 produk dari beberapa kategori | Lulus |
| 21 | Kategori yang tidak ada di alamat (kat=Topi) | diabaikan, tampil 10 produk terlaris | 10 produk terlaris | Lulus |
| 22 | Stok menipis di menu Produk | daftar varian di bawah stok minimum tampil di menu Produk, tidak di dashboard | "Stok perlu dibeli ulang (17 varian)"; dashboard tanpa daftar stok | Lulus |

## Kasir

| No | Kasus | Hasil yang diharapkan | Hasil sebenarnya | Status |
|---|---|---|---|---|
| 23 | Login kasir | masuk ke /kasir | masuk ke /kasir | Lulus |
| 24 | Membuka area admin | ditolak (403) | status 403 | Lulus |
| 25 | Tambah barang ke keranjang POS | barang masuk keranjang | varian VAR0003 di keranjang | Lulus |
| 26 | Checkout tunai tanpa member (guest) | nota terbit, stok berkurang 1 | nota PJ03503 Rp107.100, stok 13 → 12 | Lulus |
| 27 | Jam transaksi tercatat | sama dengan jam komputer (WIB) | tercatat pukul 15, komputer pukul 15 | Lulus |
| 28 | Riwayat transaksi | nota baru tercantum | nota PJ03503 ada di riwayat | Lulus |

## Customer

| No | Kasus | Hasil yang diharapkan | Hasil sebenarnya | Status |
|---|---|---|---|---|
| 29 | Login customer | masuk ke /customer | masuk ke /customer | Lulus |
| 30 | Membuka area admin | ditolak (403) | status 403 | Lulus |
| 31 | Cari produk di katalog | produk yang dicari tampil | produk Jacket tampil | Lulus |
| 32 | Pembayaran QR gagal | pesanan batal, stok tidak berubah | PJ03504: GAGAL / BATAL, stok 10 → 10 | Lulus |
| 33 | Pesan dan bayar QR berhasil | status BERHASIL / DIPROSES | PJ03505: BERHASIL / DIPROSES | Lulus |
| 34 | Riwayat pesanan | pesanan baru tercantum | PJ03505 tercantum | Lulus |

## Uji pembaruan data (OLTP → ETL → DW → dashboard)

Kasus 35–40 diulang 5 Des 2026 dengan dashboard baru (nota uji PJ03503 dibuat lewat POS kasir). Kasus 41–42 dari pengujian 30 Nov 2026. Sesudah pengujian, kedua database dikembalikan dari cadangan.

| No | Kasus | Hasil yang diharapkan | Hasil sebenarnya | Status |
|---|---|---|---|---|
| 35 | Dashboard sebelum ETL dijalankan | angka belum berubah | omzet Rp2.320.730.840, transaksi 3.423 | Lulus |
| 36 | Jalankan ETL | job selesai tanpa error, validasi lolos | kode keluar 0, validasi 16/16 | Lulus |
| 37 | Dashboard sesudah ETL | omzet naik sebesar nota, transaksi +1, unit +1 | omzet Rp2.320.730.840 → Rp2.320.837.940 (nota Rp107.100), transaksi 3.423 → 3.424, unit 10.227 → 10.228 | Lulus |
| 38 | Nota baru di fact_penjualan | tercatat tepat satu kali | 1 baris | Lulus |
| 39 | ETL dijalankan dua kali | tidak ada data dobel | 6.817 baris dan omzet tetap | Lulus |
| 40 | Transaksi pada bulan baru (Des 2026) | dim_waktu bertambah, KPI "Semua periode" tetap total seluruh data | dim_waktu 365 → 396 hari, keterangan "data sampai 5 Des 2026" | Lulus |
| 41 | Pesanan DIPROSES belum masuk DW | tidak ada di fact_penjualan | 0 baris | Lulus |
| 42 | Pesanan SELESAI masuk DW sesudah ETL | tercatat, yang gagal tidak ikut | PJ03505: 1 baris, PJ03504: 0 baris | Lulus |

## Tangkapan layar: ETL

**Job utama selesai**

![Job utama selesai](gambar/etl_01_job_utama.jpg)

**Job fakta**

![Job fakta](gambar/etl_02_job_fakta.jpg)

**Transformasi fact_penjualan**

![Transformasi fact_penjualan](gambar/etl_03_fact_penjualan.jpg)

**Step Metrics fact_penjualan**

![Step Metrics fact_penjualan](gambar/etl_04_step_metrics.jpg)

## Tangkapan layar: OLAP

**Cube di Schema Workbench**

![Cube di Schema Workbench](gambar/olap_01_cube.jpg)

**MDX roll-up**

![MDX roll-up](gambar/olap_02_rollup.jpg)

**MDX drill-across**

![MDX drill-across](gambar/olap_03_drill_across.jpg)

## Tangkapan layar: aplikasi

**Login**

![Login](gambar/01_login.png)

**Dashboard admin**

![Dashboard admin](gambar/02_admin_dashboard.png)

**Filter bulan November 2026**

![Filter bulan](gambar/03_admin_filter_bulan.png)

**Pilih kategori Celana**

![Pilih kategori](gambar/13_admin_pilih_kategori.png)

**Stok menipis di menu Produk**

![Stok menipis](gambar/14_admin_stok_menipis.png)

**Monitoring penjualan**

![Monitoring penjualan](gambar/04_admin_penjualan.png)

**Promo di atas 50% ditolak**

![Promo di atas 50% ditolak](gambar/05_admin_promo_ditolak.png)

**POS kasir**

![POS kasir](gambar/06_kasir_pos.png)

**Struk**

![Struk](gambar/07_kasir_struk.png)

**Dashboard sesudah ETL**

![Dashboard sesudah ETL](gambar/08_dashboard_sesudah_etl.png)

**Katalog customer**

![Katalog customer](gambar/09_customer_katalog.png)

**Pembayaran QR**

![Pembayaran QR](gambar/10_customer_pembayaran.png)

**Pesanan customer**

![Pesanan customer](gambar/11_customer_pesanan.png)

**Ubah status pesanan**

![Ubah status pesanan](gambar/12_admin_status_pesanan.png)
