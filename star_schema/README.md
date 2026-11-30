# Star Schema Data Warehouse UMKM FORMA

Folder ini berisi diagram star schema data warehouse `umkm_dw` (3 tabel fakta + 6 tabel dimensi). Desain lengkapnya ada di [../docs/KONSEP_STAR_SCHEMA_DW.md](../docs/KONSEP_STAR_SCHEMA_DW.md).

## Isi folder

| File | Isi |
|---|---|
| `star_schema_forma.drawio` | File draw.io yang bisa diedit, 4 halaman (satu halaman per diagram) |
| `1_fact_constellation.png` / `.svg` | Ketiga fakta dan keenam dimensi dalam satu gambar |
| `2_star_fakta_penjualan.png` / `.svg` | Star schema fakta penjualan |
| `3_star_fakta_pembelian.png` / `.svg` | Star schema fakta pembelian |
| `4_star_fakta_biaya_operasional.png` / `.svg` | Star schema fakta biaya operasional |

PNG dipakai untuk laporan dan slide. SVG bisa diperbesar tanpa pecah.

## Cara membuka dan mengedit

1. Buka https://app.diagrams.net atau aplikasi draw.io desktop.
2. **File → Open from → Device**, pilih `star_schema_forma.drawio`.
3. Pindah halaman lewat tab di bagian bawah.
4. Setelah diedit, ekspor lewat **File → Export as → PNG** (zoom 200%, centang *Transparent background* jika perlu), lalu ganti file PNG di folder ini.

Kalau ada perubahan nama tabel atau kolom, ubah juga di dokumen konsep supaya tetap sama.

## Cara membaca diagram

* **Kuning** = tabel fakta, **biru** = tabel dimensi.
* **PK** = primary key (digaris bawah), **FK** = foreign key ke tabel dimensi.
* Kolom di tabel fakta dibagi tiga kelompok dengan garis: kunci (PK dan FK), kolom keterangan transaksi (nomor nota, jam), lalu angka yang dijumlahkan.
* Garis relasi memakai notasi crow's foot: dua garis tegak di sisi dimensi (satu), kaki gagak di sisi fakta (banyak). Artinya satu baris dimensi bisa dipakai oleh banyak baris fakta.

## Ringkasan

| Fakta | Grain (1 baris =) | Dimensi |
|---|---|---|
| `fact_penjualan` | 1 barang pada 1 nota valid (BERHASIL + SELESAI) | waktu, produk, promo, transaksi |
| `fact_pembelian` | 1 barang pada 1 pembelian DITERIMA | waktu, produk, supplier |
| `fact_biaya_operasional` | 1 tagihan biaya operasional | waktu, jenis pengeluaran |

`dim_waktu` dipakai ketiga fakta dan `dim_produk` dipakai fakta penjualan dan pembelian (conformed dimension), sehingga bentuk keseluruhannya adalah **fact constellation**. Lewat `dim_waktu`, ketiga fakta bisa dibandingkan per bulan untuk menghitung laba operasional dan arus kas.
