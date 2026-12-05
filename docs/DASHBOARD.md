# Dashboard Admin

Alamat: `/admin`. Seluruh KPI dan grafik dibaca dari `umkm_dw`. Daftar stok menipis tidak ada di
dashboard: stok adalah data berjalan (OLTP), jadi ditampilkan di menu Produk.

## Filter

| Filter | Pilihan | Berlaku untuk |
|---|---|---|
| Periode | semua periode (bawaan), 12 bulan terakhir, tahun, kuartal, bulan | semua bagian 1–5 |
| Kanal | semua, Online, Offline | penjualan saja |

Pembelian dan biaya tidak punya kanal, jadi laba operasional, uang masuk/keluar, laba
rugi, supplier, dan biaya selalu menghitung semua kanal. Perbandingan "periode sebelumnya" muncul
saat memilih bulan atau kuartal.

Bawaan "Semua periode" dipilih supaya KPI selalu sama dengan total OLTP. Kalau ada transaksi di bulan baru,
"12 bulan terakhir" akan bergeser dan bulan pertama keluar dari hitungan, jadi tidak dipakai sebagai bawaan.

Pilihan kategori di tabel produk: "Semua kategori" = 10 produk terlaris, satu kategori = semua
produk kategori itu (tiap kategori 4–7 produk). Heatmap ukuran × warna ikut kategori yang dipilih.

## Alur halaman

| Bagian | Visual | Operasi OLAP | Sumber |
|---|---|---|---|
| Ringkasan | 6 KPI + garis tren kecil per bulan | slice | fact_penjualan, fact_biaya_operasional |
| 1. Penjualan | tren omzet dan laba | roll-up (kuartal), drill-down (harian) | fact_penjualan |
| | laba rugi (batang tegak dari nol: omzet, HPP, laba kotor, biaya, laba operasional) | drill-across | penjualan + biaya |
| | uang masuk dan keluar | drill-across | ketiga fakta |
| 2. Produk | tabel 10 produk terlaris + sell-through; pilih kategori = semua produk kategori itu | drill-down, drill-across | penjualan + pembelian |
| | ukuran × warna | pivot, slice kategori | fact_penjualan |
| 3. Pelanggan | kanal dan metode bayar | drill-down | fact_penjualan |
| | donat member dan guest (offline) | dice | fact_penjualan |
| | hari × jam | pivot | fact_penjualan |
| 4. Promo | uplift dan margin | dice | fact_penjualan |
| 5. Pengeluaran | kolom pembelian per supplier | slice | fact_pembelian |
| | biaya per jenis | drill-down | fact_biaya_operasional |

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
