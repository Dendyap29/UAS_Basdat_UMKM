# Dashboard Admin

Alamat: `/admin`. Seluruh KPI dan grafik dibaca dari `umkm_dw`. Pengecualian: daftar stok menipis
di bagian 6, karena stok adalah data berjalan.

## Filter

| Filter | Pilihan | Berlaku untuk |
|---|---|---|
| Periode | 12 bulan terakhir, tahun, kuartal, bulan | semua bagian 1–5 |
| Kanal | semua, Online, Offline | penjualan saja |

Pembelian dan biaya tidak punya kanal, jadi laba operasional, uang masuk/keluar, dari omzet ke
laba, supplier, dan biaya selalu menghitung semua kanal. Perbandingan "periode sebelumnya" muncul
saat memilih bulan atau kuartal.

## Alur halaman

| Bagian | Visual | Operasi OLAP | Sumber |
|---|---|---|---|
| Ringkasan | 6 KPI | slice | fact_penjualan, fact_biaya_operasional |
| 1. Kinerja | tren omzet dan laba | roll-up (kuartal), drill-down (harian) | fact_penjualan |
| | dari omzet ke laba operasional | drill-across | penjualan + biaya |
| | uang masuk dan keluar | drill-across | ketiga fakta |
| 2. Produk | treemap kategori ke produk | drill-down | fact_penjualan |
| | 10 produk teratas + sell-through | drill-across | penjualan + pembelian |
| | ukuran × warna | pivot, slice kategori | fact_penjualan |
| 3. Pelanggan | kanal dan metode bayar | drill-down | fact_penjualan |
| | member dan guest (offline) | dice | fact_penjualan |
| | hari × jam | pivot | fact_penjualan |
| 4. Promo | uplift dan margin | dice | fact_penjualan |
| 5. Pengeluaran | pembelian per supplier | slice | fact_pembelian |
| | biaya per jenis | drill-down | fact_biaya_operasional |
| 6. Stok | stok di bawah minimum | | OLTP |

## Rumus

* Omzet = uang diterima dari pesanan berstatus BERHASIL dan SELESAI.
* Laba kotor = omzet − HPP. Margin = laba kotor ÷ omzet.
* Laba operasional = laba kotor − biaya operasional.
* Sell-through = unit terjual ÷ unit dibeli pada periode yang sama.
* Uplift promo = unit per hari saat promo ÷ unit per hari produk yang sama tanpa promo − 1.
  Hari tanpa promo = hari pada periode − seluruh hari promo produk itu.

## Berkas

* `app/Http/Controllers/AnalyticsController.php` (query)
* `resources/views/admin/dashboard.blade.php` (susunan halaman)
* `public/js/dashboard.js` (grafik SVG, tanpa pustaka luar)
* `public/css/dashboard.css`
* `tests/Feature/DataWarehouseDashboardTest.php`
