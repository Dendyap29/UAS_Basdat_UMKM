# Keputusan Definisi Data & Audit Masalah (sebelum desain fakta)

Status: **OLTP sudah diperbaiki (D3, D4, M4 diterapkan, lihat bagian 5); DW/ETL/dashboard belum** · Dibuat 30 Nov 2026 · Dasar: rancangan dashboard revisi (KPI 6 + V1–V11).

Dokumen ini mengunci *arti setiap angka* di dashboard sebelum fakta dan dimensi ditentukan. Angka di bagian 1–2 adalah hasil audit data **sebelum** perbaikan. Angka acuan **sesudah** perbaikan OLTP ada di bagian 5.

---

## 1. Keputusan definisi

### D1. Penjualan valid = `status_pembayaran = 'BERHASIL'` **dan** `status_penjualan = 'SELESAI'`

| Status | Masuk DW? | Alasan |
|---|---|---|
| SELESAI + BERHASIL | Ya | Barang sudah diterima pelanggan dan uang sudah masuk. |
| DIPROSES / DIKIRIM (sudah bayar) | **Tidak (belum)** | Menurut PSAK 72 (kini PSAK 115, adopsi IFRS 15), pendapatan diakui saat **pengendalian barang berpindah** ke pelanggan, yaitu saat barang diterima, bukan saat uang masuk. Uang yang sudah dibayar tapi barangnya belum sampai masih berupa *pendapatan diterima di muka*. |
| MENUNGGU / GAGAL / BATAL | Tidak | Tidak ada penjualan yang terjadi. |

* Karena ETL **full load**, pesanan DIKIRIM otomatis masuk DW pada ETL berikutnya setelah berstatus SELESAI. Tidak perlu logika tambahan.
* Dampak ke data sekarang: 3 transaksi online (2 DIPROSES, 1 DIKIRIM, semuanya tanggal 29 Nov 2026, total Rp2.248.800) keluar dari DW.
* **Angka acuan baru:** 3.360 transaksi · 6.737 baris · 10.164 unit · omzet **Rp2.322.614.930** (sebelumnya 3.363 trx / Rp2.324.863.730). Seluruh angka di laporan perlu diperbarui.
* Tanggal yang dipakai tetap `tanggal_penjualan`. Keterbatasan: OLTP tidak punya kolom tanggal selesai, sehingga pesanan online diakui 1–3 hari lebih awal dari tanggal barang diterima. Untuk dashboard bulanan, selisih ini tidak berarti.

### D2. Omzet = uang yang benar-benar diterima (bersih)

```
omzet_kotor  = Σ harga_normal × jumlah          (harga sebelum diskon)
diskon_promo = Σ (harga_normal − harga_satuan) × jumlah
diskon_poin  = potongan poin member (header nota, dialokasikan ke tiap baris)
omzet        = omzet_kotor − diskon_promo − diskon_poin   = Σ nominal_bayar
```

* **Poin yang ditukar dianggap potongan harga** (pengurang pendapatan), bukan beban. Pelanggan memang membayar lebih sedikit, jadi omzet = uang yang masuk. Ini sesuai permintaan "dihitung sesuai yang masuk".
* Sudah dicek: Σ(harga_satuan × jumlah) − diskon_poin = Σ nominal_bayar untuk **seluruh 3.363 nota (0 selisih)**.
* Di DW, fakta hanya menyimpan `omzet` (sudah bersih) dan `diskon_promo` (untuk biaya promo V10). Omzet kotor dan diskon poin tidak disimpan karena tidak dipakai visual; potongan poin tetap dikurangkan oleh ETL. Lihat [KONSEP_STAR_SCHEMA_DW.md](KONSEP_STAR_SCHEMA_DW.md).
* Alokasi poin ke baris: proporsional terhadap subtotal baris; sisa pembulatan diletakkan di baris terakhir nota, sehingga jumlahnya per nota tetap persis sama.
* **Penyederhanaan yang diakui:** IFRS 15 sebenarnya meminta sebagian harga jual ditangguhkan saat poin *diberikan*, lalu diakui saat poin ditukar. Itu tidak diterapkan karena terlalu rumit untuk UMKM dan SAK EMKM tidak mewajibkannya. Catatan untuk dosen: poin yang sudah diberikan 186.672 (≈Rp93,3 juta jika semua ditukar, 1 poin = Rp500), sedangkan yang baru ditukar 9.913 poin (Rp4.956.500).

### D3. HPP = rata-rata tertimbang **bergerak** (moving average), disimpan di OLTP saat penjualan

**Masalah sekarang:** ETL menghitung HPP sebagai rata-rata harga beli varian dari **semua** pembelian DITERIMA sepanjang tahun. Harga beli berubah pada 317 dari 319 varian (selisih sampai 14,5%). Akibatnya, penjualan bulan Desember 2025 ikut memakai harga beli bulan Oktober 2026. Itu *look-ahead*: memakai data dari masa depan.

**Solusi (perubahan OLTP):**
1. Kolom baru `varian_produk.hpp_rata` (DECIMAL 12,2). Setiap pembelian diterima: `hpp_baru = (stok × hpp_lama + qty × harga_beli) ÷ (stok + qty)`.
2. Kolom baru `detail_penjualan.hpp_satuan`, diisi dari `hpp_rata` **saat transaksi terjadi** (snapshot).
3. Seeder menghitung ulang keduanya secara kronologis. ETL tinggal menyalin `hpp_satuan × jumlah`.

Dasar: SAK EMKM (persediaan) mengizinkan FIFO atau rata-rata tertimbang; moving average adalah bentuk rata-rata tertimbang yang dipakai sistem kasir/ERP. HPP di OLTP dan DW jadi sama persis, dan tidak ada data masa depan.

### D4. Aturan promo di OLTP (supaya promo tidak "asal")

Hasil audit data sekarang **sudah aman**: tidak ada baris yang dijual di bawah HPP (margin promo terendah 13,9%, rata-rata 28,4%; non-promo 41%), tidak ada varian yang terjual melebihi stok yang dibeli, saldo stok tidak pernah negatif, tidak ada penjualan sebelum stok pertama diterima, semua harga promo cocok dengan persen diskon, dan tidak ada dua promo aktif bersamaan untuk produk yang sama.

**Tetapi aplikasi belum menjaganya.** `PromoController::validatePromo` mengizinkan diskon 0–100% tanpa pengecekan modal dan tanpa pengecekan tumpang tindih. Jadi data aman hanya karena seeder-nya rapi, bukan karena sistemnya. Aturan yang ditambahkan:

| Aturan | Cara cek |
|---|---|
| Diskon maksimal 50% | validasi `max:50` |
| Harga promo ≥ HPP × 1,10 (margin minimal 10%) untuk **setiap varian** produk promo | `harga_jual × (1 − diskon) ≥ MAX(hpp_rata varian) × 1,10`; tolak dan sebutkan produknya |
| Satu produk hanya boleh ikut satu promo aktif pada tanggal yang sama | cek irisan tanggal di `promo_produk` |
| Stok tetap dikunci saat checkout | sudah ada (`lockForUpdate` di `SaleService`), dipertahankan |

Contoh di permintaan ("dibeli 10, terjual 15 dengan promo, tapi uangnya tidak jadi omzet") tidak mungkin terjadi: stok dikunci saat transaksi, dan aturan margin minimal menjamin setiap penjualan promo tetap untung. Ketiga aturan ini juga dicek ulang di validasi ETL (lihat bagian 3).

### D5. Filter kanal hanya berlaku untuk visual penjualan
Pembelian dan biaya operasional tidak punya kanal. Saat filter kanal aktif:
* KPI 1, 2, 4, 5, 6 dan V1, V4–V10 ikut terfilter.
* KPI Laba operasional, V2, V3 (bagian biaya), dan V11 diberi label **"semua kanal"**, dan angkanya tidak ikut difilter. Tidak boleh dibagi ke kanal secara asal, karena membagi biaya sewa ke kanal online tidak ada dasarnya.

### D6. Pembanding KPI dan rentang waktu
* Data mencakup **1 Des 2025 – 30 Nov 2026** (tepat 12 bulan, bulan terakhir penuh). Akibatnya tahun **2025 hanya berisi Desember**.
* Filter default **"12 bulan terakhir"**, bukan tahun kalender. Pilihan tahun 2025 diberi tanda "1 bulan".
* "% vs periode sebelumnya" = periode yang sama panjangnya tepat sebelumnya (bulan vs bulan lalu, kuartal vs kuartal lalu). Untuk "12 bulan terakhir" dan tahun, tampil "–", karena tidak ada data tahun sebelumnya. Perbandingan tahun-ke-tahun tidak ditampilkan.

### D7. Pesanan batal tidak masuk DW
85 pesanan online GAGAL/BATAL (Rp63.306.760) tidak masuk, sesuai keputusan. Konsekuensinya, dashboard tidak bisa menampilkan tingkat pembatalan. Ini ditulis sebagai **keterbatasan** dan saran pengembangan.

### D8. Member vs guest
* Online: selalu **member** (pelanggan login dengan akun CUSTOMER), 1.461 trx valid.
* Offline: **member** jika ada baris di `penjualan_member` (kasir memasukkan pelanggan), 1.260 trx; sisanya **guest**, 642 trx.
* Di DW, Member/Guest disimpan sebagai atribut `tipe_pelanggan` di `dim_transaksi` (tidak ada dimensi pelanggan, karena tidak ada visual per orang). Angka sesudah perbaikan OLTP: online 1.496, offline member 1.237, offline guest 690 nota.

### D9. Pembelian dan biaya
* Pembelian: hanya `DITERIMA`, tanggal = `tanggal_diterima` (saat stok bertambah dan uang keluar).
* Biaya operasional: `pengeluaran` **tanpa** jenis `PEMBELIAN_PRODUK`. Jenis itu adalah catatan yang sama dengan `pembelian_produk`; kalau ikut dihitung, pembelian terhitung dua kali.
* Laba (V3) memakai HPP; arus kas (V2) memakai pembelian. **Selisih laba operasional − arus kas = pembelian − HPP = kenaikan nilai stok** (barang sudah dibeli tapi belum terjual). Satu kalimat ini dicantumkan di bawah V2.

---

## 2. Audit masalah yang akan datang & solusinya

| # | Masalah | Dampak kalau dibiarkan | Solusi |
|---|---|---|---|
| M1 | Pesanan DIPROSES/DIKIRIM ikut terhitung | Omzet diakui sebelum barang sampai (melanggar PSAK 72/115) | D1: hanya SELESAI |
| M2 | HPP memakai rata-rata setahun (look-ahead) | Margin per bulan dan per promo bergeser; dosen bisa bertanya "HPP Desember dari mana?" | D3: `hpp_rata` + `hpp_satuan` di OLTP |
| M3 | Validasi promo longgar (0–100%, tanpa cek modal dan tumpang tindih) | Admin bisa membuat promo yang rugi atau dua promo bertumpuk; V10 jadi tidak bisa dibaca | D4: 3 aturan baru di `PromoController` |
| M4 | **Jam transaksi seragam** (setiap jam 09–21 berisi 233–286 trx) | Heatmap hari × jam (V9) datar, tidak ada informasi | Perbaiki seeder: puncak jam makan siang dan sore–malam, online lebih banyak di malam hari. Pola hari sudah realistis (Sabtu/Minggu ≈1,45× hari biasa). Kalau seeder tidak diubah, V9 diganti batang per hari. |
| M5 | Baseline promo "30 hari sebelum" tidak cukup: PRM004 mulai 6 Des 2025, padahal data mulai 1 Des (hanya 5 hari) | Uplift PRM004 tidak valid | Baseline = rata-rata unit/hari **produk yang sama pada semua hari tanpa promo**. Penyebut "hari" diambil dari `dim_waktu` (hari tanpa penjualan tetap dihitung), bukan dari jumlah baris fakta. |
| M6 | PRM010 (4 Des 2026) berada di luar rentang data, 0 penjualan | Muncul sebagai titik kosong di V10 | V10 hanya menampilkan promo yang periodenya beririsan dengan data |
| M7 | Tahun 2025 hanya 1 bulan | Perbandingan 2026 vs 2025 menyesatkan | D6: default 12 bulan terakhir, tanpa YoY |
| M8 | Filter kanal diterapkan ke biaya | Laba operasional per kanal jadi angka karangan | D5 |
| M9 | Alokasi poin ke baris menimbulkan selisih pembulatan | Σ omzet DW ≠ Σ nominal_bayar beberapa rupiah | D2: sisa pembulatan ke baris terakhir, lalu divalidasi per nota |
| M10 | `PEMBELIAN_PRODUK` di tabel pengeluaran | Pembelian terhitung dua kali di uang keluar | D9 |
| M11 | Nama kategori/produk diganti di OLTP | Riwayat analisis ikut berubah nama | SCD tipe 1 (timpa) untuk nama: cukup untuk UMKM. Harga tidak terpengaruh karena fakta menyimpan harga transaksi, bukan harga di master produk. |
| M12 | Status pesanan berubah setelah ETL (DIKIRIM → SELESAI) | Pesanan "hilang" kalau ETL incremental | ETL tetap **full load** setiap dijalankan |
| M13 | Tipe angka | Pembulatan float merusak total rupiah | Semua uang `DECIMAL(15,2)`, unit `INT` |
| M14 | Poin yang diberikan belum diakui sebagai kewajiban (≈Rp93 juta) | Dosen akuntansi bisa bertanya | Ditulis sebagai penyederhanaan yang disengaja (D2) |
| M15 | Pesanan batal tidak di DW | Tidak bisa menganalisis kegagalan online | Ditulis sebagai keterbatasan (D7) |

---

## 3. Validasi ETL tambahan (dicek setiap ETL dijalankan, gagal = Abort)

1. Σ omzet fakta = Σ `nominal_bayar` OLTP (BERHASIL + SELESAI), per nota.
2. omzet − hpp = laba_kotor, untuk setiap baris.
3. Tidak ada baris dengan `harga_satuan < hpp_satuan`.
4. Tidak ada baris promo di luar periode promonya, atau untuk produk yang tidak terdaftar di promo itu.
5. Jumlah transaksi, baris, dan unit di DW = OLTP.
6. Σ pembelian fakta = Σ pembelian DITERIMA OLTP; Σ biaya fakta = Σ pengeluaran non-PEMBELIAN_PRODUK.
7. `dim_waktu` berisi setiap tanggal tanpa lubang (diperlukan oleh M5).

Daftar validasi final ada di [KONSEP_STAR_SCHEMA_DW.md](KONSEP_STAR_SCHEMA_DW.md) bagian 7.

---

## 4. Perubahan yang perlu dikerjakan

**OLTP (Orang 1): SELESAI** (commit `acd64f5`, lihat bagian 5):
* Migrasi: `varian_produk.hpp_rata`, `detail_penjualan.hpp_satuan`.
* `PurchaseController::receive` memperbarui `hpp_rata`; `SaleService` mengisi `hpp_satuan`.
* `PromoController::validatePromo`: 3 aturan D4.
* Seeder: hitung HPP secara kronologis, pola jam realistis (M4), promo tetap tidak tumpang tindih.
* Audit `database/audit_oltp.sql` ditambah cek margin promo dan HPP.

**DW/ETL (belum):** mengikuti desain final 3 fakta + 6 dimensi di [KONSEP_STAR_SCHEMA_DW.md](KONSEP_STAR_SCHEMA_DW.md): filter SELESAI, salin `hpp_satuan`, simpan `omzet` dan `diskon_promo`, dan validasi bagian 7 dokumen itu.

**Dashboard:** label "semua kanal" (D5), default 12 bulan terakhir (D6), baseline promo (M5).

---

## Rujukan
* PSAK 72 / PSAK 115, Pendapatan dari Kontrak dengan Pelanggan (adopsi IFRS 15): pendapatan diakui saat pengendalian barang berpindah ke pelanggan.
* IFRS 15 dan IFRIC 13, program loyalitas pelanggan: penangguhan nilai poin dan pengakuan saat poin ditukar.
* SAK EMKM (persediaan): biaya persediaan diukur dengan FIFO atau rata-rata tertimbang.
* Kimball & Ross (2013), *The Data Warehouse Toolkit*, 3rd ed., bab 3 (retail sales): grain baris item, diskon dan harga transaksi disimpan di fakta.

---

## 5. Hasil perbaikan OLTP (30 Nov 2026)

**Yang diubah**
* Migrasi `2026_11_30_000001_add_hpp_columns.php`: `varian_produk.hpp_rata`, `detail_penjualan.hpp_satuan`.
* `PurchaseController::receive`: memperbarui `hpp_rata` dengan rata-rata tertimbang bergerak.
* `SaleService`: `hpp_satuan` diisi saat barang keluar (offline saat checkout, online saat pembayaran berhasil).
* `PromoController::validatePromo`: diskon 1–50%, harga promo ≥ HPP × 1,10 untuk setiap varian, dan tidak boleh ada produk yang ikut dua promo bertanggal beririsan (form promo juga dibatasi maks 50).
* `PrototypeSeeder`: HPP dihitung kronologis; pola jam realistis (offline 09–21, puncak 12 dan 18–19; online 07–23, puncak 20–21); stok diterima pukul 07:00, sebelum transaksi paling awal.
* `database/audit_oltp.sql`: +10 pemeriksaan (HPP, aturan promo, pola jam), dan kewajaran bisnis kini memakai definisi valid = SELESAI. **32/32 PASS.**
* Tes baru `tests/Feature/HppAndPromoRulesTest.php` (7 tes). **Seluruh tes: 27 passed.**

**Angka acuan baru OLTP** (valid = BERHASIL + SELESAI). Data berubah karena urutan acak seeder ikut bergeser:

| Ukuran | Nilai |
|---|---|
| Transaksi / baris / unit | 3.423 / 6.816 / 10.227 |
| Omzet kotor (harga normal) | Rp2.359.647.000 |
| Diskon promo | Rp33.651.160 |
| Diskon poin | Rp5.265.000 |
| **Omzet (= Σ nominal_bayar)** | **Rp2.320.730.840** |
| HPP (moving average) | Rp1.394.291.020 |
| Laba kotor | Rp926.439.820 (39,9%) |
| Biaya operasional (66 baris) | Rp101.561.923 |
| Laba operasional | Rp824.877.897 |
| Pembelian DITERIMA (558 PO; 6 DIPESAN, 30 BATAL) | Rp1.781.839.200 |
| Arus kas (omzet − pembelian − operasional) | Rp437.329.717 |
| Cek identitas: laba op − kas = pembelian − HPP | Rp387.548.180 = Rp387.548.180 ✔ |
| Tidak masuk DW | 70 GAGAL/BATAL (Rp55.183.790), 5 DIPROSES + 4 DIKIRIM (Rp5.549.150) |
| Margin promo terendah / rata-rata | 11,9% / 27,8% (non-promo ±41%) |

**Belum dikerjakan:** ETL Pentaho (filter SELESAI, salin `hpp_satuan`, omzet kotor dan diskon), DW, dashboard, dan dump `database/dump/*.sql`. Dump sengaja belum diperbarui supaya dump OLTP dan DW tetap berpasangan; keduanya diperbarui bersamaan setelah DW selesai. Sampai saat itu, angka di laporan dan dokumen lain masih angka lama.
