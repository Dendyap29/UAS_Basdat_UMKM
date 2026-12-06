# OLAP Mondrian FORMA UMKM

Sumber: `umkm_dw`. Jalankan ETL lebih dulu.

## Menjalankan

1. Sekali saja: salin `driver/mysql-connector-java-5.1.7-bin.jar` ke `C:\schema-workbench\drivers\`.
2. Nyalakan MySQL di Laragon, lalu buka `C:\schema-workbench\workbench.bat`.
3. **Options > Connection**: tipe MySQL, Native (JDBC), host `localhost`, database `umkm_dw`, port `3306`, user `root`, password kosong. Klik **Test**.
4. **File > Open**: `forma_umkm_dw.xml`.
5. **File > New > MDX Query**, tempel satu query dari `query_olap.mdx`, klik **Execute**.

## Cube

| Cube | Tabel fakta | Dimensi | Measure |
|---|---|---|---|
| Penjualan | fact_penjualan | Waktu, Hari, Produk, Ukuran, Warna, Promo, Transaksi, Pelanggan, Jam | Omzet, HPP, Laba Kotor, Diskon Promo, Unit Terjual, Jumlah Transaksi, Margin Kotor, Rata-rata per Transaksi |
| Pembelian | fact_pembelian | Waktu, Produk, Supplier | Nilai Pembelian, Unit Dibeli |
| Biaya | fact_biaya_operasional | Waktu, Jenis Biaya | Biaya Operasional |
| Keuangan (virtual) | gabungan tiga cube | Waktu, Produk | measure dari tiga cube, Laba Operasional, Arus Kas |

Biaya operasional tidak punya produk. Karena itu Laba Operasional dan Arus Kas di cube Keuangan
hanya diisi kalau Produk tidak dirinci. Per produk atau kategori nilainya kosong.

## Query

| No | Operasi | Pertanyaan |
|---|---|---|
| 1 | Roll-up | omzet dan laba per tahun |
| 2 | Drill-down | kuartal 4 2026 per bulan |
| 3 | Drill-down | kategori Jaket per produk |
| 4 | Slice | per kategori, tahun 2026 |
| 5 | Dice | Jaket dan Celana, per kanal, 2026 |
| 6 | Pivot | ukuran x warna |
| 7 | Drill-across | penjualan, pembelian, biaya per kuartal |
| 8 | | pembelian per supplier |
| 9 | | biaya per kelompok dan jenis |

Untuk mencocokkan angka, jalankan `query_pembanding.sql` di HeidiSQL. Nomornya sama dengan query MDX.
